<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DocumentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int    $tenant_id
 * @property string $source_id
 * @property string $external_ref
 * @property string $content_hash
 * @property string $title
 * @property string $mime_type
 * @property string|null $canonical_url
 * @property DocumentStatus $status
 * @property int    $chunk_count
 * @property \Carbon\Carbon|null $last_updated_at
 * @property \Carbon\Carbon|null $last_indexed_at
 * @property array<string,mixed>|null $metadata
 */
final class Document extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status'           => DocumentStatus::class,
            'metadata'         => 'array',
            'last_updated_at'  => 'datetime',
            'last_indexed_at'  => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(Chunk::class);
    }

    /**
     * Query scope: docs that haven't been updated in `warn_days`.
     * Used by StalenessDetector and the staleness telemetry endpoint.
     */
    public function scopeStale(Builder $query): Builder
    {
        $cutoff = now()->subDays((int) config('rag.staleness.warn_days'));
        return $query->where('last_updated_at', '<', $cutoff);
    }

    public function ageDays(): int
    {
        return $this->last_updated_at?->diffInDays(now()) ?? PHP_INT_MAX;
    }
}
