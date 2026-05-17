<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Services\Telemetry\CoverageTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TelemetryController extends Controller
{
    public function __construct(
        private readonly CoverageTracker $coverage,
    ) {}

    /**
     * Coverage map: which documents are being cited, which questions
     * came back empty (the second list is the most valuable — those
     * are the docs that *need* to exist).
     */
    public function coverage(Request $request): JsonResponse
    {
        $since = $request->date('since', tz: 'UTC') ?? now()->subDays(7);

        return response()->json([
            'since'           => $since->toIso8601String(),
            'top_cited'       => $this->coverage->topCited($request->user()->tenant_id, $since, limit: 25),
            'unanswered_topics' => $this->coverage->unansweredTopics($request->user()->tenant_id, $since, limit: 25),
            'citation_density' => $this->coverage->citationDensity($request->user()->tenant_id, $since),
        ]);
    }

    /**
     * Stale-doc report. The list of documents that are old enough to
     * warn on but still being retrieved from — these are the docs ops
     * should refresh next.
     */
    public function staleness(Request $request): JsonResponse
    {
        $stale = Document::query()
            ->where('tenant_id', $request->user()->tenant_id)
            ->stale()
            ->orderBy('last_updated_at')
            ->limit(100)
            ->get();

        return response()->json([
            'threshold_days' => config('rag.staleness.warn_days'),
            'documents'      => $stale->map(fn ($d) => [
                'id'              => $d->id,
                'title'           => $d->title,
                'age_days'        => $d->ageDays(),
                'last_updated_at' => $d->last_updated_at?->toIso8601String(),
                'chunk_count'     => $d->chunk_count,
            ]),
        ]);
    }
}
