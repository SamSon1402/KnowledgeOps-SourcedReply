<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Enums\ModelTier;
use App\Exceptions\EmbeddingFailedException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Pgvector\Laravel\Vector;

/**
 * Embeds text for retrieval and ingestion. Separate from ModelRouter
 * because the embedding provider (OpenAI) is usually a different
 * account than the generation provider (Anthropic) — and the auth /
 * rate-limit story is different enough to warrant its own seam.
 */
final class EmbeddingClient
{
    public function __construct(
        private readonly ModelRouter $router,
        private readonly HttpFactory $http,
    ) {}

    public function embed(string $text): Vector
    {
        return $this->embedMany([$text])[0]
            ?? throw new EmbeddingFailedException('Provider returned no embedding');
    }

    /**
     * Batch embed. Embedding APIs charge per call, not per item — so
     * a 100-chunk doc is one call with `input: [...]`, not 100 calls.
     *
     * @param  list<string>  $texts
     * @return list<Vector>
     */
    public function embedMany(array $texts): array
    {
        if (empty($texts)) return [];

        $tier = ModelTier::Embedding;

        return match (config('ai.vision_driver')) {
            'mock'   => array_map(fn (string $t) => $this->deterministicMock($t), $texts),
            'openai' => $this->callOpenAI($texts, $tier),
            default  => throw new EmbeddingFailedException('Unsupported embedding driver'),
        };
    }

    /**
     * @param  list<string>  $texts
     * @return list<Vector>
     */
    private function callOpenAI(array $texts, ModelTier $tier): array
    {
        $cfg = config($tier->configKey());

        $response = $this->http
            ->withHeaders([
                'Authorization' => 'Bearer ' . config('services.openai.key'),
                'Content-Type'  => 'application/json',
            ])
            ->timeout($cfg['timeout'])
            ->post('https://api.openai.com/v1/embeddings', [
                'model'      => $cfg['model'],
                'input'      => $texts,
                'dimensions' => (int) config('rag.embedding.dimensions'),
            ]);

        if ($response->failed()) {
            throw new EmbeddingFailedException("OpenAI returned {$response->status()}");
        }

        $usage = $response->json('usage', []);
        $this->router->recordCost($tier, (int) ($usage['total_tokens'] ?? 0), 0);
        $this->router->recordCall($tier);

        // OpenAI returns one embedding per input item in order.
        $data = (array) $response->json('data', []);
        return array_map(
            static fn (array $row) => new Vector((array) $row['embedding']),
            $data,
        );
    }

    /**
     * Deterministic mock: hash-derived vector. Identical inputs always
     * produce identical vectors so retrieval tests are stable.
     */
    private function deterministicMock(string $text): Vector
    {
        $dim = (int) config('rag.embedding.dimensions');
        $seed = crc32($text);
        $vec = [];
        for ($i = 0; $i < $dim; $i++) {
            // PHP's mt_srand + mt_rand is reproducible per seed.
            mt_srand($seed + $i);
            $vec[] = (mt_rand(-1000, 1000) / 1000.0);
        }
        return new Vector($vec);
    }
}
