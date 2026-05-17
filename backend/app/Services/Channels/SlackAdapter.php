<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Conversation;
use App\Services\RAG\GroundedAnswer;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Log;

/**
 * Slack Events API adapter.
 *
 * Inbound: only `app_mention` and DM `message` events become questions.
 * Everything else is filtered at parseIncoming() time.
 *
 * Outbound: Block Kit. Each citation becomes a `context` block with the
 * verbatim quote inline; the answer body has [n] markers and the
 * citations link out to the doc URL when available.
 */
final class SlackAdapter extends ChannelAdapter
{
    public function __construct(
        private readonly HttpFactory $http,
    ) {}

    /**
     * Slack signs the raw request body with a timestamp. We rebuild the
     * exact string they signed (`v0:{timestamp}:{body}`), HMAC-SHA256
     * it with the signing secret, and compare in constant time.
     */
    public function verifyWebhookSignature(string $payload, string $timestamp, string $signature): bool
    {
        if ($timestamp === '' || $signature === '') return false;

        // Reject anything older than 5 minutes — protects against replay.
        if (abs(time() - (int) $timestamp) > 300) return false;

        $secret = (string) config('channels.adapters.slack.signing_secret');
        if ($secret === '') return false;

        $expected = 'v0=' . hash_hmac('sha256', "v0:{$timestamp}:{$payload}", $secret);
        return hash_equals($expected, $signature);
    }

    public function parseIncoming(array $payload): ?IncomingMessage
    {
        $event = $payload['event'] ?? null;
        if (!is_array($event)) return null;

        // Filter to the message types that should become questions.
        if (!in_array($event['type'] ?? '', ['app_mention', 'message'], true)) return null;
        if (isset($event['bot_id'])) return null;            // ignore our own replies
        if (($event['subtype'] ?? '') !== '') return null;   // edits, deletions, joins...

        $teamId  = (string) ($payload['team_id'] ?? '');
        $tenantId = $this->resolveTenantFromTeamId($teamId);
        if ($tenantId === null) {
            Log::warning('Slack event from unknown team', ['team_id' => $teamId]);
            return null;
        }

        // Strip the bot mention out of the text before treating it as a question.
        $rawText  = (string) ($event['text'] ?? '');
        $question = trim((string) preg_replace('/<@[A-Z0-9]+>/', '', $rawText));
        if ($question === '') return null;

        // Thread key: same thread = same Conversation.
        $threadTs = (string) ($event['thread_ts'] ?? $event['ts'] ?? '');
        $threadRef = ($event['channel'] ?? '') . ':' . $threadTs;

        return $this->bootstrapConversation(
            tenantId:           $tenantId,
            channel:            'slack',
            externalThreadRef:  $threadRef,
            userExternalRef:    (string) ($event['user'] ?? ''),
            userDisplayName:    null,
            questionText:       $question,
        );
    }

    public function reply(Conversation $conversation, GroundedAnswer $answer): void
    {
        [$channelId, $threadTs] = array_pad(explode(':', $conversation->external_thread_ref, 2), 2, null);

        $blocks = $this->buildBlocks($answer);

        // TODO: Real implementation uses chat.postMessage with the
        // tenant's bot token (looked up by team_id at install time).
        // Auth header omitted from the example since it's tenant-scoped.
        $this->http->post('https://slack.com/api/chat.postMessage', [
            'channel'   => $channelId,
            'thread_ts' => $threadTs,
            'blocks'    => $blocks,
            'text'      => $answer->plainText(),    // fallback for notifications
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildBlocks(GroundedAnswer $answer): array
    {
        $blocks = [
            [
                'type' => 'section',
                'text' => ['type' => 'mrkdwn', 'text' => $answer->renderedTextWithMarkers()],
            ],
        ];

        if ($answer->hasStaleSources()) {
            $blocks[] = [
                'type'     => 'context',
                'elements' => [['type' => 'mrkdwn', 'text' => '⚠️ Some sources are older than ' .
                    config('rag.staleness.warn_days') . ' days — verify before relying on this.']],
            ];
        }

        // Each citation gets a `context` element with the quote so Slack
        // users see the supporting text without leaving the channel.
        foreach ($answer->citations() as $cite) {
            $quote = trim($cite->verbatim_quote);
            $title = $cite->document->title;
            $url   = $cite->document->canonical_url;

            $titleLine = $url ? "*<{$url}|[{$cite->marker_index}] {$title}>*" : "*[{$cite->marker_index}] {$title}*";

            $blocks[] = [
                'type'     => 'context',
                'elements' => [['type' => 'mrkdwn', 'text' => "{$titleLine}\n> {$quote}"]],
            ];
        }

        return $blocks;
    }

    private function resolveTenantFromTeamId(string $teamId): ?int
    {
        // TODO: lookup against a slack_installations table; for the
        // mock we just return tenant_id=1 so the pipeline runs.
        return 1;
    }
}
