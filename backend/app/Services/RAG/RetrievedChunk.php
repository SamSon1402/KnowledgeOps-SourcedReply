<?php

declare(strict_types=1);

namespace App\Services\RAG;

use App\Models\Chunk;

/**
 * Carries a Chunk together with its retrieval score, the score's origin
 * (which retriever produced it), and its rank in that retriever's
 * results. HybridRetriever needs the rank info to apply RRF; downstream
 * consumers only care about the score.
 */
final readonly class RetrievedChunk
{
    public function __construct(
        public Chunk $chunk,
        public float $score,         // already fused if from HybridRetriever
        public int   $rankDense,
        public int   $rankBm25,
    ) {}
}
