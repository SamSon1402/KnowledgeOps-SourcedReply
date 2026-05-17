<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Answer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Answer
 */
final class AnswerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'status'     => $this->status->value,
            'text'       => $this->text,
            'refused'    => $this->refused,
            'refusal_reason' => $this->refusal_reason,
            'confidence' => [
                'band'  => $this->confidence_band->value,
                'label' => $this->confidence_band->label(),
                'score' => round($this->confidence_score, 3),
            ],
            'has_stale_sources' => $this->has_stale_sources,
            'citations' => $this->whenLoaded('citations', fn () =>
                $this->citations->map(fn ($c) => [
                    'marker'   => $c->marker_index,
                    'chunk_id' => $c->chunk_id,
                    'document' => [
                        'id'    => $c->document->id,
                        'title' => $c->document->title,
                        'url'   => $c->document->canonical_url,
                        'updated_at'  => $c->document->last_updated_at?->toIso8601String(),
                        'is_stale'    => $c->document->status->showsStaleWarning(),
                    ],
                    'span'    => ['start' => $c->span_start, 'end' => $c->span_end],
                    'quote'   => $c->verbatim_quote,
                    'validated' => $c->validated,
                ])
            ),
            'pipeline'  => [
                'embed_ms'    => $this->embed_ms,
                'retrieve_ms' => $this->retrieve_ms,
                'rerank_ms'   => $this->rerank_ms,
                'generate_ms' => $this->generate_ms,
                'validate_ms' => $this->validate_ms,
                'total_ms'    => $this->totalLatencyMs(),
            ],
            'cost'      => [
                'usd'         => $this->cost_usd,
                'model_usage' => $this->model_usage ?? [],
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
