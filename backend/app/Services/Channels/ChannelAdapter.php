<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Answer;
use App\Models\Conversation;
use App\Models\Question;
use App\Services\RAG\GroundedAnswer;
use Illuminate\Support\Facades\DB;

/**
 * Every channel implements this. Three concerns:
 *   • verify the platform's authenticity check (HMAC, JWT, etc.)
 *   • normalise inbound to IncomingMessage
 *   • render outbound replies in the channel's native rich format
 *
 * The reply rendering is the interesting one — a Slack message can
 * have clickable blocks with the source quote in a tooltip, WhatsApp
 * can only do plain text with footnotes, Teams uses adaptive cards.
 * Hiding this behind a single `reply()` method means GroundedAnswerer
 * stays channel-agnostic.
 */
abstract class ChannelAdapter
{
    /**
     * Normalise a webhook payload into IncomingMessage. Return null if
     * the payload is something we don't care about (typing indicators,
     * reactions, bot messages, etc.) — the controller will 200 and
     * move on without queueing work.
     *
     * @param  array<string, mixed>  $payload
     */
    abstract public function parseIncoming(array $payload): ?IncomingMessage;

    /**
     * Send a reply back to the user. Implementations format the answer
     * + citations into channel-native rich content.
     */
    abstract public function reply(Conversation $conversation, GroundedAnswer $answer): void;

    /**
     * Shared helper: get-or-create a Conversation row keyed on the
     * (tenant, channel, external_thread_ref) tuple, plus the Question
     * and pending Answer in one transaction.
     */
    protected function bootstrapConversation(
        int $tenantId,
        string $channel,
        string $externalThreadRef,
        ?string $userExternalRef,
        ?string $userDisplayName,
        string $questionText,
    ): IncomingMessage {
        return DB::transaction(function () use (
            $tenantId, $channel, $externalThreadRef,
            $userExternalRef, $userDisplayName, $questionText,
        ): IncomingMessage {
            $conversation = Conversation::query()
                ->firstOrCreate(
                    [
                        'tenant_id'           => $tenantId,
                        'channel'             => $channel,
                        'external_thread_ref' => $externalThreadRef,
                    ],
                    [
                        'user_external_ref' => $userExternalRef,
                        'user_display_name' => $userDisplayName,
                    ],
                );

            $conversation->touch('last_activity_at');

            $question = Question::create([
                'tenant_id'        => $tenantId,
                'conversation_id'  => $conversation->id,
                'text'             => $questionText,
                'normalised_hash'  => Question::normalise($questionText),
            ]);

            $answer = Answer::create([
                'tenant_id'   => $tenantId,
                'question_id' => $question->id,
            ]);

            return new IncomingMessage(
                channel:          $channel,
                tenantSlug:       (string) $tenantId,
                userExternalRef:  $userExternalRef ?? '',
                userDisplayName:  $userDisplayName,
                threadRef:        $externalThreadRef,
                questionText:     $questionText,
                answer:           $answer,
            );
        });
    }
}
