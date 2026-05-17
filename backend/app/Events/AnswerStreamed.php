<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Answer;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Per-stage progress event so the UI can light up its pipeline view
 * (embed → retrieve → rerank → generate → validate) as the worker
 * moves through them. Cheaper than re-fetching the Answer row after
 * each stage.
 */
final class AnswerStreamed implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Answer $answer,
        public readonly string $stage,   // 'embed' | 'retrieve' | 'rerank' | 'generate' | 'validate'
        public readonly int    $durationMs,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("conversation.{$this->answer->question->conversation_id}")];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'answer_id'    => $this->answer->id,
            'stage'        => $this->stage,
            'duration_ms'  => $this->durationMs,
        ];
    }

    public function broadcastAs(): string { return 'answer.streamed'; }
}
