<?php

declare(strict_types=1);

namespace App\Services\Telemetry;

use App\Models\Answer;
use App\Models\Citation;
use App\Models\Question;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The "what does the KB look like in practice" telemetry. Three views:
 *
 *   topCited()        — docs being referenced most. Likely to drift —
 *                       prioritise them for freshness checks.
 *   unansweredTopics() — questions where the answerer refused or
 *                       returned low-confidence. These are the docs
 *                       that *need to exist* — strongest product signal.
 *   citationDensity() — citations-per-answer histogram. Sudden drops
 *                       mean retrieval is degrading; spikes mean the
 *                       model is over-quoting (validator-rejection risk).
 */
final class CoverageTracker
{
    /**
     * @return list<array{document_id: string, title: string, cites: int}>
     */
    public function topCited(int $tenantId, Carbon $since, int $limit = 25): array
    {
        return Citation::query()
            ->select('citations.document_id', 'documents.title', DB::raw('COUNT(*) AS cites'))
            ->join('documents', 'documents.id', '=', 'citations.document_id')
            ->whereHas('answer', fn ($q) => $q
                ->where('tenant_id', $tenantId)
                ->where('created_at', '>=', $since))
            ->groupBy('citations.document_id', 'documents.title')
            ->orderByDesc('cites')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'document_id' => $r->document_id,
                'title'       => $r->title,
                'cites'       => (int) $r->cites,
            ])
            ->all();
    }

    /**
     * @return list<array{question: string, count: int}>
     */
    public function unansweredTopics(int $tenantId, Carbon $since, int $limit = 25): array
    {
        // Group by normalised_hash so semantically-identical questions
        // ("when does our acme contract renew" asked 12 times by 12 users)
        // appear as one row with count=12 instead of cluttering the list.
        return Question::query()
            ->join('answers', 'answers.question_id', '=', 'questions.id')
            ->where('questions.tenant_id', $tenantId)
            ->where('questions.created_at', '>=', $since)
            ->where('answers.refused', true)
            ->select(
                DB::raw('MIN(questions.text) AS sample_text'),
                'questions.normalised_hash',
                DB::raw('COUNT(*) AS c'),
            )
            ->groupBy('questions.normalised_hash')
            ->orderByDesc('c')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['question' => $r->sample_text, 'count' => (int) $r->c])
            ->all();
    }

    /**
     * @return array{avg: float, p50: int, p95: int}
     */
    public function citationDensity(int $tenantId, Carbon $since): array
    {
        $counts = Answer::query()
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', $since)
            ->whereNotNull('text')
            ->withCount('citations')
            ->pluck('citations_count')
            ->sort()
            ->values();

        if ($counts->isEmpty()) {
            return ['avg' => 0.0, 'p50' => 0, 'p95' => 0];
        }

        return [
            'avg' => round($counts->avg(), 2),
            'p50' => (int) $counts->get((int) floor($counts->count() * 0.50), 0),
            'p95' => (int) $counts->get((int) floor($counts->count() * 0.95), 0),
        ];
    }
}
