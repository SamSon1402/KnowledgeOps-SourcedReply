<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int    $tenant_id
 * @property string $channel
 * @property string $external_thread_ref
 * @property string|null $user_external_ref
 * @property string|null $user_display_name
 * @property \Carbon\Carbon $last_activity_at
 */
final class Conversation extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_activity_at' => 'datetime'];
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }
}
