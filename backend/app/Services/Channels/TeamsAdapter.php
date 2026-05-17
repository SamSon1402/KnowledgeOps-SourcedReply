<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Conversation;
use App\Services\RAG\GroundedAnswer;

/**
 * Microsoft Teams Bot Framework adapter — sketched. Teams uses JWT
 * Bearer auth on inbound webhooks (issued by login.microsoftonline.com)
 * and Adaptive Cards for outbound rich replies. The shape mirrors
 * SlackAdapter; only verification + rendering differ.
 */
final class TeamsAdapter extends ChannelAdapter
{
    /**
     * TODO: Validate the JWT against MS public keys (JWKS), check the
     * issuer is botframework.com, the audience matches our app id,
     * and the token isn't expired.
     */
    public function verifyJwt(string $token): bool
    {
        // For the mock driver, accept anything non-empty so the pipeline
        // can run end-to-end. The real impl uses firebase/php-jwt or
        // similar against the MS JWKS endpoint.
        return $token !== '';
    }

    public function parseIncoming(array $payload): ?IncomingMessage
    {
        if (($payload['type'] ?? '') !== 'message') return null;
        $text = trim((string) ($payload['text'] ?? ''));
        if ($text === '') return null;

        $tenantId = $this->resolveTenantFromActivity($payload);
        if ($tenantId === null) return null;

        return $this->bootstrapConversation(
            tenantId:          $tenantId,
            channel:           'teams',
            externalThreadRef: (string) ($payload['conversation']['id'] ?? ''),
            userExternalRef:   (string) ($payload['from']['id'] ?? ''),
            userDisplayName:   $payload['from']['name'] ?? null,
            questionText:      $text,
        );
    }

    public function reply(Conversation $conversation, GroundedAnswer $answer): void
    {
        // TODO: Build an AdaptiveCard, POST to the conversation's
        // serviceUrl with a bot-framework access token. Each citation
        // becomes a `Action.OpenUrl` if the doc has a canonical_url,
        // otherwise an expandable `TextBlock` showing the quote.
    }

    private function resolveTenantFromActivity(array $payload): ?int
    {
        return 1;
    }
}
