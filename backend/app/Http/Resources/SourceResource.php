<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Source;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Source */
final class SourceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'kind'            => $this->kind->value,
            'kind_label'      => $this->kind->label(),
            'name'            => $this->name,
            'document_count'  => $this->document_count,
            'chunk_count'     => $this->chunk_count,
            'last_synced_at'  => $this->last_synced_at?->toIso8601String(),
            // Credentials are write-only.
        ];
    }
}
