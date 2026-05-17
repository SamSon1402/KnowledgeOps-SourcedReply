<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AskRequest;
use App\Http\Resources\AnswerResource;
use App\Jobs\AnswerQuestionJob;
use App\Models\Answer;
use App\Models\Conversation;
use App\Models\Question;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AskController extends Controller
{
    /**
     * Direct ask endpoint. Creates Conversation+Question+pending Answer,
     * dispatches AnswerQuestionJob, returns 202 immediately. The client
     * subscribes to conversation.{id} and receives streamed updates.
     *
     * Sync would block the request for 2–5 seconds which is bad UX in
     * a chat surface — the WebSocket path lets us start streaming
     * tokens within ~200ms of receipt.
     */
    public function ask(AskRequest $request): JsonResponse
    {
        [$conversation, $question, $answer] = DB::transaction(function () use ($request): array {
            $conversation = $request->filled('conversation_id')
                ? Conversation::query()->where('tenant_id', $request->user()->tenant_id)
                    ->where('id', $request->string('conversation_id'))
                    ->firstOrFail()
                : Conversation::create([
                    'tenant_id'           => $request->user()->tenant_id,
                    'channel'             => $request->input('channel', 'web'),
                    'external_thread_ref' => 'web-' . Str::ulid(),
                    'user_external_ref'   => (string) $request->user()->id,
                    'user_display_name'   => $request->user()->name ?? null,
                ]);

            $question = Question::create([
                'tenant_id'        => $request->user()->tenant_id,
                'conversation_id'  => $conversation->id,
                'text'             => $request->string('question'),
                'normalised_hash'  => Question::normalise((string) $request->string('question')),
            ]);

            $answer = Answer::create([
                'tenant_id'   => $request->user()->tenant_id,
                'question_id' => $question->id,
            ]);

            return [$conversation, $question, $answer];
        });

        AnswerQuestionJob::dispatch(
            $answer,
            refuseIfLowConfidence: $request->boolean('refuse_if_low_confidence', true),
        )->onQueue('answer');

        return response()->json([
            'data' => [
                'conversation_id' => $conversation->id,
                'question_id'     => $question->id,
                'answer_id'       => $answer->id,
                'status'          => 'queued',
            ],
        ], 202);
    }
}
