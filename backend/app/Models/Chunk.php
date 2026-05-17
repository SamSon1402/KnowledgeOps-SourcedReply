<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pgvector\Laravel\Vector;

/**
 * @property string $id
 * @property int    $tenant_id
 * @property string $document_id
 * @property int    $ordinal
 * @property string $content
 * @property int    $char_start
 * @property int    $char_end
 * @property int|null $token_count
 * @property string|null $section_path
 * @property int    $content_version
 * @property Vector|null $embedding
 */
final class Chunk extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            // pgvector/pgvector ships a Laravel cast that handles the
            // vector ↔ PHP array round-trip. content_fts is read-only
            // (generated column) and never set from PHP.
            'embedding' => Vector::class,
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * Extract a verbatim substring from this chunk's content for
     * citation. Throws when the requested span is out of bounds —
     * CitationValidator turns that into a validation failure.
     */
    public function substring(int $start, int $end): string
    {
        $len = strlen($this->content);
        if ($start < 0 || $end > $len || $start >= $end) {
            throw new \OutOfRangeException(
                "Span [{$start}..{$end}] outside chunk of length {$len}"
            );
        }
        return substr($this->content, $start, $end - $start);
    }
}
