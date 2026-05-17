<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Jobs\AnswerQuestionJob;
use App\Services\Channels\TeamsAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Teams Bot Framework — auth is via JWT in the Authorization header
 * (not HMAC like Slack/WhatsApp). The adapter handles validation.
 */
final class TeamsWebhookController extends Controller
{
    public function __construct(
        private readonly TeamsAdapter $adapter,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        if (! $this->adapter->verifyJwt($request->bearerToken() ?? '')) {
            return response()->json(['error' => 'unauthenticated'], 401);
        }

        $message = $this->adapter->parseIncoming($request->all());
        if ($message === null) return response()->json(['ok' => true]);

        AnswerQuestionJob::dispatchAfterResponse($message->answer)->onQueue('answer');
        return response()->json(['ok' => true]);
    }
}
