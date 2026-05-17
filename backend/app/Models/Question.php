<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $id
 * @property int    $tenant_id
 * @property string $conversation_id
 * @property string $text
 * @property string $normalised_hash
 * @property array<string,mixed>|null $embedding_meta
 */
final class Question extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['embedding_meta' => 'array'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function answer(): HasOne
    {
        return $this->hasOne(Answer::class);
    }

    /**
     * Canonical normalisation used for caching. Aggressive enough to
     * catch "When does our Acme contract renew?" ≡ "when does our
     * acme contract renew", but not so aggressive that meaning shifts.
     */
    public static function normalise(string $text): string
    {
        $lower = mb_strtolower(trim($text));
        $collapsed = (string) preg_replace('/\s+/', ' ', $lower);
        return hash('sha256', $collapsed);
    }
}
