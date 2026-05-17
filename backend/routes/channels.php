<?php

declare(strict_types=1);

use App\Models\Conversation;
use Illuminate\Support\Facades\Broadcast;

/*
| Conversation channel — tenant-scoped. Subscribers stream the answer
| as it's generated (AnswerStreamed events) so the UI shows progressive
| reveal rather than a 4-second pause.
*/

Broadcast::channel('conversation.{conversationId}', function ($user, string $conversationId): bool {
    return Conversation::query()
        ->whereKey($conversationId)
        ->where('tenant_id', $user->tenant_id)
        ->exists();
});
