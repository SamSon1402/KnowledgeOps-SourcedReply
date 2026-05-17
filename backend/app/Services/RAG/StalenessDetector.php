<?php

declare(strict_types=1);

namespace App\Services\RAG;

use App\Enums\DocumentStatus;
use App\Models\Document;

/**
 * Decides whether an answer should carry a "may be out of date" warning
 * based on the freshness of its cited documents. Two outcomes:
 *
 *   • Any cited doc older than `warn_days` → answer tagged with warning
 *   • Any cited doc older than `refuse_days` → that *citation* gets
 *     dropped pre-validation (better than warning on something we know
 *     is too old to trust).
 *
 * The refuse step happens upstream (HybridRetriever filters at query
 * time); this class is the warn step.
 */
final class StalenessDetector
{
    /**
     * @param  list<RetrievedChunk>  $cited
     */
    public function shouldWarn(array $cited): bool
    {
        $threshold = (int) config('rag.staleness.warn_days');

        foreach ($cited as $c) {
            $doc = $c->chunk->document;
            if ($doc->ageDays() > $threshold) return true;
            if ($doc->status === DocumentStatus::Stale)   return true;
        }
        return false;
    }

    /**
     * Tagger run as part of the daily housekeeping job. Walks documents
     * and flips them to Stale where appropriate.
     */
    public function tagStaleDocuments(int $tenantId): int
    {
        $threshold = now()->subDays((int) config('rag.staleness.warn_days'));

        return Document::query()
            ->where('tenant_id', $tenantId)
            ->where('status', DocumentStatus::Indexed)
            ->where('last_updated_at', '<', $threshold)
            ->update(['status' => DocumentStatus::Stale->value]);
    }
}
