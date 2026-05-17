<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Jobs\AnswerQuestionJob;
use App\Services\Channels\SlackAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Slack Events API endpoint. Slack expects:
 *   1. URL verification challenge → echo back `challenge`
 *   2. Signed payloads (X-Slack-Signature, X-Slack-Request-Timestamp)
 *
 * We verify the signature *before* the adapter touches the payload —
 * an unsigned request gets a 401 with no body, the same shape as
 * Slack expects when something's wrong.
 */
final class SlackWebhookController extends Controller
{
    public function __construct(
        private readonly SlackAdapter $adapter,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        // URL verification (one-time setup handshake).
        if ($request->input('type') === 'url_verification') {
            return response()->json(['challenge' => $request->string('challenge')]);
        }

        if (! $this->adapter->verifyWebhookSignature(
            payload:   (string) $request->getContent(),
            timestamp: $request->header('X-Slack-Request-Timestamp', ''),
            signature: $request->header('X-Slack-Signature', ''),
        )) {
            return response()->json(['error' => 'bad signature'], 401);
        }

        // Slack sends retries when we don't 200 fast enough. Idempotency
        // is keyed on event_id; we set the ack immediately and do real
        // work in the queue.
        $message = $this->adapter->parseIncoming($request->all());

        if ($message === null) {
            // Slack sends a lot we don't care about (typing, reactions, etc.)
            return response()->json(['ok' => true]);
        }

        AnswerQuestionJob::dispatchAfterResponse($message->answer)
            ->onQueue('answer');

        return response()->json(['ok' => true]);
    }
}
