<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Embedding
    |--------------------------------------------------------------------------
    | Dimensions must match what's in the migration. Changing this in
    | prod is a re-embed migration, not a config flip.
    */
    'embedding' => [
        'model'      => env('EMBEDDING_MODEL', 'text-embedding-3-small'),
        'dimensions' => (int) env('EMBEDDING_DIMENSIONS', 1536),
    ],

    /*
    |--------------------------------------------------------------------------
    | Chunking
    |--------------------------------------------------------------------------
    | Semantic-aware chunker prefers paragraph and sentence boundaries
    | over hard token cuts. Overlap is small but non-zero so claims that
    | span a chunk boundary don't get orphaned.
    */
    'chunking' => [
        'size_tokens'    => (int) env('RAG_CHUNK_SIZE_TOKENS', 512),
        'overlap_tokens' => (int) env('RAG_CHUNK_OVERLAP_TOKENS', 64),
        'min_chunk_chars' => 80,    // discard sub-token noise (page numbers, headers)
    ],

    /*
    |--------------------------------------------------------------------------
    | Retrieval
    |--------------------------------------------------------------------------
    | Hybrid = BM25 (Postgres tsvector) + dense (pgvector cosine), merged
    | via Reciprocal Rank Fusion. RRF k = 60 is the canonical Cormack/Clarke
    | default; tuning it down (~10) sharpens dense, up (~100) softens.
    */
    'retrieval' => [
        'k'         => (int) env('RAG_RETRIEVE_K', 20),       // candidates per retriever
        'rrf_k'     => (int) env('RAG_RRF_K', 60),
        'rerank_keep' => (int) env('RAG_RERANK_KEEP', 5),     // top-N after rerank → into context
        'min_score' => 0.05,                                  // below this, drop
    ],

    /*
    |--------------------------------------------------------------------------
    | Citation policy
    |--------------------------------------------------------------------------
    | Hard limits applied by CitationValidator. Verbatim quotes longer
    | than `max_quote_chars` are rejected — long quotes look like the
    | model has memorised the doc and is reproducing rather than citing.
    */
    'citation' => [
        'min_per_claim'        => 1,
        'max_quote_chars'      => 280,
        'quote_match_tolerance' => 5,    // chars of whitespace/punct difference allowed
        'reject_if_invalid'    => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Staleness
    |--------------------------------------------------------------------------
    | Docs older than `warn_days` show a yellow stale-warning on answers
    | that cite them. Older than `refuse_days`, retrieval drops them
    | entirely (better silence than confident wrong).
    */
    'staleness' => [
        'warn_days'   => (int) env('RAG_STALE_THRESHOLD_DAYS', 180),
        'refuse_days' => 730,   // 2 years
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    | Keyed on (tenant, normalised-question, chunk-version-fingerprint).
    | Invalidates whenever any cited chunk is re-ingested.
    */
    'cache' => [
        'ttl_seconds' => 3600,
        'enabled'     => true,
    ],

];
