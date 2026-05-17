<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $answer_id
 * @property string $chunk_id
 * @property string $document_id
 * @property int    $marker_index
 * @property int    $span_start
 * @property int    $span_end
 * @property string $verbatim_quote
 * @property int    $chunk_version_at_cite
 * @property bool   $validated
 * @property string|null $validation_note
 */
final class Citation extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['validated' => 'boolean'];
    }

    public function answer(): BelongsTo
    {
        return $this->belongsTo(Answer::class);
    }

    public function chunk(): BelongsTo
    {
        return $this->belongsTo(Chunk::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * True if the chunk's content has changed since this citation was
     * recorded. The cache layer treats `true` as a miss; the UI shows
     * a "may be out of date" hint.
     */
    public function chunkHasChanged(): bool
    {
        return $this->chunk_version_at_cite !== $this->chunk->content_version;
    }
}
