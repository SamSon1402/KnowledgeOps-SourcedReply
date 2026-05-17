<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Conversation;
use App\Services\RAG\GroundedAnswer;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * WhatsApp Business Cloud API adapter.
 *
 * WhatsApp has no rich blocks like Slack — it's text + (optional) buttons
 * with at most 3 items and 20 chars each. Citations become numbered
 * footnotes at the bottom of the message, with URLs inline where the
 * doc has one.
 */
final class WhatsAppAdapter extends ChannelAdapter
{
    public function __construct(
        private readonly HttpFactory $http,
    ) {}

    /**
     * Meta signs with x-hub-signature-256, format `sha256=<hex>`.
     */
    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        if ($signature === '') return false;

        // App secret. (Distinct from the verify_token used at GET-handshake time.)
        $secret = (string) (config('services.whatsapp.app_secret') ?? '');
        if ($secret === '') return false;

        $expected = 'sha256=' . hash_hmac('sha256', $payload, $secret);
        return hash_equals($expected, $signature);
    }

    public function parseIncoming(array $payload): ?IncomingMessage
    {
        // Meta wraps everything in entry[].changes[].value.messages[].
        $messages = $payload['entry'][0]['changes'][0]['value']['messages'] ?? [];
        $contacts = $payload['entry'][0]['changes'][0]['value']['contacts'] ?? [];

        if (empty($messages)) return null;

        $msg = $messages[0];
        if (($msg['type'] ?? '') !== 'text') return null;     // ignore media for now

        $phone  = (string) ($msg['from'] ?? '');
        $name   = $contacts[0]['profile']['name'] ?? null;
        $text   = (string) ($msg['text']['body'] ?? '');
        $rawId  = (string) ($msg['id'] ?? '');

        if ($text === '') return null;

        $tenantId = $this->resolveTenantFromPhoneNumber($payload);
        if ($tenantId === null) return null;

        return $this->bootstrapConversation(
            tenantId:          $tenantId,
            channel:           'whatsapp',
            externalThreadRef: $phone,        // one conversation per WA user
            userExternalRef:   $phone,
            userDisplayName:   $name,
            questionText:      $text,
        );
    }

    public function reply(Conversation $conversation, GroundedAnswer $answer): void
    {
        $body = $answer->renderedTextWithMarkers();

        if ($answer->hasStaleSources()) {
            $body .= "\n\n⚠️ Some sources are >"
                . config('rag.staleness.warn_days') . " days old — please verify.";
        }

        // Footnotes.
        $body .= "\n\n_Sources:_";
        foreach ($answer->citations() as $cite) {
            $url = $cite->document->canonical_url;
            $body .= "\n[{$cite->marker_index}] {$cite->document->title}";
            if ($url) $body .= " — {$url}";
        }

        // TODO: Real call to /v17.0/{phone-number-id}/messages with the
        // tenant's permanent access token (looked up per tenant).
        $this->http->post('https://graph.facebook.com/v17.0/PHONE_NUMBER_ID/messages', [
            'messaging_product' => 'whatsapp',
            'to'                => $conversation->user_external_ref,
            'type'              => 'text',
            'text'              => ['body' => $body],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveTenantFromPhoneNumber(array $payload): ?int
    {
        // TODO: tenant lookup by Meta phone_number_id; mock for now.
        return 1;
    }
}
