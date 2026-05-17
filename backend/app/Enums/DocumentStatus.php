<?php

declare(strict_types=1);

namespace App\Enums;

enum DocumentStatus: string
{
    case Pending  = 'pending';     // discovered, not yet ingested
    case Ingesting = 'ingesting';
    case Indexed  = 'indexed';
    case Stale    = 'stale';       // not refreshed in > config('rag.staleness.warn_days')
    case Quarantined = 'quarantined'; // pulled from retrieval by an admin
    case Failed   = 'failed';

    public function isRetrievable(): bool
    {
        return $this === self::Indexed || $this === self::Stale;
    }

    public function showsStaleWarning(): bool
    {
        return $this === self::Stale;
    }
}
