<?php

declare(strict_types=1);

return [

    'vision_driver' => env('AI_VISION_DRIVER', 'mock'),
    'default_tier'  => env('AI_DEFAULT_TIER', 'sonnet'),

    /*
    |--------------------------------------------------------------------------
    | Model tiers for the RAG workload
    |--------------------------------------------------------------------------
    | Generation is the only really expensive step here. Reranking can
    | use a cross-encoder (cheap) or Haiku as a fallback. Embedding is
    | a separate provider entirely (OpenAI) but tracked here for cost
    | rollups.
    */
    'tiers' => [
        'embedding' => [
            'provider' => 'openai',
            'model'    => env('EMBEDDING_MODEL', 'text-embedding-3-small'),
            'cost_in'  => 0.00002,
            'cost_out' => 0,
            'timeout'  => 10,
            'use_for'  => ['embed_query', 'embed_chunks'],
        ],
        'haiku' => [
            'provider' => 'anthropic',
            'model'    => 'claude-haiku-4-5',
            'cost_in'  => 0.00025,
            'cost_out' => 0.00125,
            'timeout'  => 12,
            'use_for'  => ['rerank_fallback', 'citation_quick_check'],
        ],
        'sonnet' => [
            'provider' => 'anthropic',
            'model'    => 'claude-sonnet-4-6',
            'cost_in'  => 0.003,
            'cost_out' => 0.015,
            'timeout'  => 30,
            'use_for'  => ['generate_grounded_answer'],
        ],
        'opus' => [
            'provider' => 'anthropic',
            'model'    => 'claude-opus-4-7',
            'cost_in'  => 0.015,
            'cost_out' => 0.075,
            'timeout'  => 60,
            'use_for'  => ['hard_question_retry'],   // when first answer fails validation
        ],
    ],

    'budget_per_answer_usd' => (float) env('AI_COST_BUDGET_USD_PER_ANSWER', 0.10),

];
