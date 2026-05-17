<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Answer;

/**
 * The canonical shape every ChannelAdapter::parseIncoming() returns.
 * Once a payload becomes an IncomingMessage, the downstream pipeline
 * is channel-agnostic — only the reply path knows which adapter it is.
 *
 * `answer` is the pending Answer row already created in DB so the
 * caller can dispatch the queued job without another lookup.
 */
final readonly class IncomingMessage
{
    public function __construct(
        public string $channel,           // 'slack' | 'teams' | 'whatsapp'
        public string $tenantSlug,        // matches a Tenant we route by
        public string $userExternalRef,
        public ?string $userDisplayName,
        public string $threadRef,
        public string $questionText,
        public Answer $answer,
        public ?string $rawEventId = null,  // for idempotent webhook replays
    ) {}
}
