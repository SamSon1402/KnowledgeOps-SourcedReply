<?php

declare(strict_types=1);

namespace App\Services\RAG;

use App\Services\AI\ModelRouter;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Log;

/**
 * Reranks the candidate chunks from HybridRetriever using a cross-
 * encoder. Hybrid retrieval is good at "this chunk is *about* the
 * topic", reranking is good at "this chunk *answers* the specific
 * question" — they're cheap-then-expensive layers.
 *
 * Provider:
 *   • Default — call a hosted cross-encoder (e.g. Cohere rerank API or
 *     a self-hosted bge-reranker-v2 endpoint).
 *   • Fallback — if the reranker is down, pass through retrieval order.
 *     Better to ship slightly worse retrieval than to ship 500s.
 */
final class Reranker
{
    public function __construct(
        private readonly ModelRouter $router,
        private readonly HttpFactory $http,
    ) {}

    /**
     * @param  list<RetrievedChunk>  $candidates
     * @return list<RetrievedChunk>  top-N by rerank score, capped at `rerank_keep`
     */
    public function rerank(string $query, array $candidates): array
    {
        $keep = (int) config('rag.retrieval.rerank_keep');
        if (count($candidates) <= $keep) return $candidates;

        try {
            $scores = $this->scoreViaCrossEncoder($query, $candidates);
        } catch (\Throwable $e) {
            Log::warning('Reranker failed — passing retrieval order through', ['error' => $e->getMessage()]);
            return array_slice($candidates, 0, $keep);
        }

        // Re-pair scores with chunks, sort, take top-N.
        $paired = [];
        foreach ($candidates as $i => $c) {
            $paired[] = ['chunk' => $c, 'score' => $scores[$i] ?? 0.0];
        }
        usort($paired, fn ($a, $b) => $b['score'] <=> $a['score']);

        $top = array_slice($paired, 0, $keep);
        return array_map(
            fn (array $p) => new RetrievedChunk(
                chunk:     $p['chunk']->chunk,
                score:     (float) $p['score'],
                rankDense: $p['chunk']->rankDense,
                rankBm25:  $p['chunk']->rankBm25,
            ),
            $top,
        );
    }

    /**
     * @param  list<RetrievedChunk>  $candidates
     * @return array<int, float>      score per candidate index
     */
    private function scoreViaCrossEncoder(string $query, array $candidates): array
    {
        $tier = $this->router->tierFor('rerank_fallback');
        $this->router->recordCall($tier);

        // TODO: Real implementation:
        //   POST https://api.cohere.com/v1/rerank
        //     {"model": "rerank-english-v3.0",
        //      "query": $query,
        //      "documents": [c.chunk.content for c in candidates],
        //      "top_n": $keep}
        //   Map response.results[i].relevance_score back to indices.
        //
        // Mock: re-shuffle based on the fused retrieval score with a
        // small perturbation, so the test exercises the path.
        $scores = [];
        foreach ($candidates as $i => $c) {
            $scores[$i] = $c->score + (mt_rand(0, 100) / 10000.0);
        }
        return $scores;
    }
}
