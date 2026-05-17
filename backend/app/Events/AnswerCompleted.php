<?php

declare(strict_types=1);

namespace App\Events;

use App\Http\Resources\AnswerResource;
use App\Models\Answer;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class AnswerCompleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly Answer $answer) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("conversation.{$this->answer->question->conversation_id}")];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        // Use the resource so wire shape matches the REST API exactly —
        // a single TS type binds both.
        return [
            'answer' => (new AnswerResource($this->answer->load('citations.document')))->resolve(),
        ];
    }

    public function broadcastAs(): string { return 'answer.completed'; }
}
