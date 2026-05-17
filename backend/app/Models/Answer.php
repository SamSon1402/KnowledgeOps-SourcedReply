<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AnswerStatus;
use App\Enums\ConfidenceBand;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int    $tenant_id
 * @property string $question_id
 * @property AnswerStatus $status
 * @property string|null $text
 * @property ConfidenceBand $confidence_band
 * @property float  $confidence_score
 * @property int    $embed_ms
 * @property int    $retrieve_ms
 * @property int    $rerank_ms
 * @property int    $generate_ms
 * @property int    $validate_ms
 * @property float  $cost_usd
 * @property array<string,int>|null $model_usage
 * @property bool   $has_stale_sources
 * @property bool   $refused
 * @property string|null $refusal_reason
 */
final class Answer extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status'              => AnswerStatus::class,
            'confidence_band'     => ConfidenceBand::class,
            'confidence_score'    => 'float',
            'cost_usd'            => 'float',
            'model_usage'         => 'array',
            'has_stale_sources'   => 'boolean',
            'refused'             => 'boolean',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function citations(): HasMany
    {
        return $this->hasMany(Citation::class)->orderBy('marker_index');
    }

    public function totalLatencyMs(): int
    {
        return $this->embed_ms + $this->retrieve_ms + $this->rerank_ms
             + $this->generate_ms + $this->validate_ms;
    }
}
