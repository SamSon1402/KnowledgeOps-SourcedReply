<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Jobs\AnswerQuestionJob;
use App\Services\Channels\WhatsAppAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as ResponseAlias;

final class WhatsAppWebhookController extends Controller
{
    public function __construct(
        private readonly WhatsAppAdapter $adapter,
    ) {}

    /**
     * Meta uses GET for the verification handshake at setup time
     * (`hub.mode=subscribe&hub.verify_token=X&hub.challenge=Y`) and
     * POST for actual message events.
     */
    public function handle(Request $request): ResponseAlias
    {
        if ($request->isMethod('GET')) {
            if ($request->string('hub_mode')->value() === 'subscribe'
                && $request->string('hub_verify_token')->value() === (string) config('channels.adapters.whatsapp.verify_token')) {
                return new Response($request->string('hub_challenge')->value(), 200);
            }
            return new Response('forbidden', 403);
        }

        // Meta signs with x-hub-signature-256 (HMAC-SHA256 hex).
        if (! $this->adapter->verifyWebhookSignature(
            payload:   (string) $request->getContent(),
            signature: $request->header('X-Hub-Signature-256', ''),
        )) {
            return response()->json(['error' => 'bad signature'], 401);
        }

        $message = $this->adapter->parseIncoming($request->all());
        if ($message === null) {
            return response()->json(['ok' => true]);
        }

        AnswerQuestionJob::dispatchAfterResponse($message->answer)->onQueue('answer');
        return response()->json(['ok' => true]);
    }
}
