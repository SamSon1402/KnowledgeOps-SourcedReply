<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Document */
final class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'title'         => $this->title,
            'url'           => $this->canonical_url,
            'mime_type'     => $this->mime_type,
            'status'        => $this->status->value,
            'is_stale'      => $this->status->showsStaleWarning(),
            'age_days'      => $this->ageDays(),
            'chunk_count'   => $this->chunk_count,
            'last_updated_at' => $this->last_updated_at?->toIso8601String(),
            'last_indexed_at' => $this->last_indexed_at?->toIso8601String(),
        ];
    }
}
