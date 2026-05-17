<?php

declare(strict_types=1);

namespace App\Services\RAG;

use App\Services\AI\EmbeddingClient;
use Illuminate\Support\Facades\DB;
use Pgvector\Laravel\Vector;

/**
 * Hybrid retrieval. Runs BM25 (Postgres FTS via ts_rank_cd) and dense
 * (pgvector cosine) in parallel, then merges with Reciprocal Rank
 * Fusion:
 *
 *     score(d) = Σ over retrievers r:  1 / (k + rank_r(d))
 *
 * RRF is robust to score-scale mismatch (BM25 ranks are unbounded,
 * cosine is in [0,1]) — using either raw score would let one dominate.
 *
 * Per-tenant scope is enforced on both retrievers — no path through
 * this method can return another tenant's chunks.
 */
final class HybridRetriever
{
    public function __construct(
        private readonly EmbeddingClient $embeddings,
    ) {}

    /**
     * @return list<RetrievedChunk>  fused, sorted descending, capped at k
     */
    public function retrieve(int $tenantId, string $query): array
    {
        $k    = (int) config('rag.retrieval.k');
        $rrfK = (int) config('rag.retrieval.rrf_k');

        $queryVec = $this->embeddings->embed($query);

        $denseRanks = $this->denseSearch($tenantId, $queryVec, $k);
        $bm25Ranks  = $this->bm25Search($tenantId, $query, $k);

        return $this->fuse($denseRanks, $bm25Ranks, $rrfK, $k);
    }

    /**
     * @return array<string, array{chunk_id: string, rank: int}>  keyed by chunk_id
     */
    private function denseSearch(int $tenantId, Vector $queryVec, int $k): array
    {
        // `<=>` is pgvector's cosine distance operator. Lower = closer.
        $rows = DB::select(
            'SELECT id AS chunk_id
               FROM chunks
              WHERE tenant_id = ?
              ORDER BY embedding <=> ?::vector
              LIMIT ?',
            [$tenantId, (string) $queryVec, $k],
        );

        $out = [];
        foreach ($rows as $i => $r) {
            $out[$r->chunk_id] = ['chunk_id' => $r->chunk_id, 'rank' => $i + 1];
        }
        return $out;
    }

    /**
     * @return array<string, array{chunk_id: string, rank: int}>
     */
    private function bm25Search(int $tenantId, string $query, int $k): array
    {
        // websearch_to_tsquery handles user-style queries gracefully
        // ("ny times" → 'ny' & 'times'; quoted phrases preserved).
        $rows = DB::select(
            "SELECT id AS chunk_id
               FROM chunks
              WHERE tenant_id = ?
                AND content_fts @@ websearch_to_tsquery('english', ?)
              ORDER BY ts_rank_cd(content_fts, websearch_to_tsquery('english', ?)) DESC
              LIMIT ?",
            [$tenantId, $query, $query, $k],
        );

        $out = [];
        foreach ($rows as $i => $r) {
            $out[$r->chunk_id] = ['chunk_id' => $r->chunk_id, 'rank' => $i + 1];
        }
        return $out;
    }

    /**
     * Reciprocal rank fusion. Combines two ranked lists into one,
     * scoring each chunk by sum of 1/(k+rank) across retrievers it
     * appears in.
     *
     * @param  array<string, array{chunk_id: string, rank: int}>  $dense
     * @param  array<string, array{chunk_id: string, rank: int}>  $bm25
     * @return list<RetrievedChunk>
     */
    private function fuse(array $dense, array $bm25, int $rrfK, int $keep): array
    {
        $combined = [];
        foreach ($dense as $id => $row) {
            $combined[$id] = ['score' => 1 / ($rrfK + $row['rank']), 'rd' => $row['rank'], 'rb' => 9999];
        }
        foreach ($bm25 as $id => $row) {
            if (isset($combined[$id])) {
                $combined[$id]['score'] += 1 / ($rrfK + $row['rank']);
                $combined[$id]['rb'] = $row['rank'];
            } else {
                $combined[$id] = ['score' => 1 / ($rrfK + $row['rank']), 'rd' => 9999, 'rb' => $row['rank']];
            }
        }

        uasort($combined, fn ($a, $b) => $b['score'] <=> $a['score']);
        $topIds = array_slice(array_keys($combined), 0, $keep);

        // Single DB roundtrip for the chunk rows.
        $chunks = \App\Models\Chunk::query()
            ->whereIn('id', $topIds)
            ->with('document:id,title,canonical_url,status,last_updated_at')
            ->get()
            ->keyBy('id');

        $out = [];
        foreach ($topIds as $id) {
            $chunk = $chunks->get($id);
            if ($chunk === null) continue;
            $meta = $combined[$id];
            $out[] = new RetrievedChunk(
                chunk:     $chunk,
                score:     $meta['score'],
                rankDense: $meta['rd'],
                rankBm25:  $meta['rb'],
            );
        }
        return $out;
    }
}
