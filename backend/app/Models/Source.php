<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SourceKind;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

/**
 * @property string $id
 * @property int    $tenant_id
 * @property SourceKind $kind
 * @property string $name
 * @property array<string,mixed> $config
 * @property array<string,string>|null $credentials_encrypted
 * @property \Carbon\Carbon|null $last_synced_at
 * @property int    $document_count
 * @property int    $chunk_count
 */
final class Source extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind'                  => SourceKind::class,
            'config'                => 'array',
            'credentials_encrypted' => 'array',
            'last_synced_at'        => 'datetime',
        ];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * @return array<string, string>
     */
    public function decryptedCredentials(): array
    {
        if (empty($this->credentials_encrypted)) return [];
        return array_map(
            static fn (string $cipher) => Crypt::decryptString($cipher),
            $this->credentials_encrypted,
        );
    }
}
