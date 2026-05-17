<?php

declare(strict_types=1);

namespace App\Services\RAG;

use App\Exceptions\GenerationFailedException;
use App\Services\AI\ModelRouter;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * Generates a grounded answer from the reranked chunks. The contract
 * with the model is strict:
 *
 *   • System prompt forbids unsourced claims.
 *   • Output must be JSON: { "text": "...", "citations": [...] }
 *   • Each citation must point to a chunk in the provided context AND
 *     give the exact character span within it.
 *   • If the chunks don't support an answer, the model must refuse.
 *
 * We don't trust the model to obey — CitationValidator runs after this
 * and rejects answers that don't actually match. This class is
 * responsible for *getting* the structured payload; the validator is
 * responsible for *trusting* it.
 */
final class GroundedAnswerer
{
    public function __construct(
        private readonly ModelRouter $router,
        private readonly HttpFactory $http,
    ) {}

    /**
     * @param  list<RetrievedChunk>  $context
     * @return array{
     *     refused: bool,
     *     refusal_reason: string|null,
     *     text: string,
     *     citations: array<int, array{marker: int, chunk_id: string, span_start: int, span_end: int, quote: string}>,
     *     model_confidence: float,
     * }
     */
    public function generate(string $question, array $context): array
    {
        if (empty($context)) {
            return $this->refuse('No retrieved context — refusing to answer from priors.');
        }

        $tier = $this->router->tierFor('generate_grounded_answer');

        return match (config('ai.vision_driver')) {
            'mock'      => $this->callMock($question, $context, $tier),
            'anthropic' => $this->callAnthropic($question, $context, $tier),
            default     => throw new GenerationFailedException('Unknown AI driver'),
        };
    }

    private function callAnthropic(string $question, array $context, $tier): array
    {
        $cfg = config($tier->configKey());

        $contextBlock = $this->formatContext($context);

        $response = $this->http
            ->withHeaders([
                'x-api-key'         => config('services.anthropic.key'),
                'anthropic-version' => '2023-06-01',
                'content-type'      => 'application/json',
            ])
            ->timeout($cfg['timeout'])
            ->post('https://api.anthropic.com/v1/messages', [
                'model'      => $cfg['model'],
                'max_tokens' => 1024,
                'system'     => $this->systemPrompt(),
                'messages'   => [['role' => 'user', 'content' => "QUESTION:\n{$question}\n\nCONTEXT:\n{$contextBlock}"]],
            ]);

        if ($response->failed()) {
            throw new GenerationFailedException("Anthropic returned {$response->status()}");
        }

        $usage = $response->json('usage', []);
        $this->router->recordCost($tier, (int) ($usage['input_tokens'] ?? 0), (int) ($usage['output_tokens'] ?? 0));
        $this->router->recordCall($tier);

        return $this->parsePayload((string) $response->json('content.0.text'));
    }

    private function callMock(string $question, array $context, $tier): array
    {
        $this->router->recordCall($tier);

        // Deterministic mock: cite the first chunk verbatim. This makes
        // the validator pass in tests; swap to a fault-injecting mock to
        // exercise the validator's reject path.
        $first = $context[0];
        $quote = trim(mb_substr($first->chunk->content, 0, 120));
        $end = mb_strlen($quote);

        return [
            'refused'           => false,
            'refusal_reason'    => null,
            'text'              => "Based on the retrieved sources: {$quote} [1]",
            'citations'         => [[
                'marker'      => 1,
                'chunk_id'    => $first->chunk->id,
                'span_start'  => 0,
                'span_end'    => $end,
                'quote'       => $quote,
            ]],
            'model_confidence'  => 0.88,
        ];
    }

    /**
     * @param  list<RetrievedChunk>  $context
     */
    private function formatContext(array $context): string
    {
        $blocks = [];
        foreach ($context as $i => $c) {
            $doc = $c->chunk->document;
            $blocks[] = "<chunk id=\"{$c->chunk->id}\" doc=\"{$doc->title}\" updated=\"{$doc->last_updated_at?->toIso8601String()}\">\n{$c->chunk->content}\n</chunk>";
        }
        return implode("\n\n", $blocks);
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
            You answer questions ONLY from the provided context chunks. Hard rules:

            1. Every factual claim MUST be supported by a citation that points to
               a chunk in CONTEXT, with the exact character span (`span_start`,
               `span_end`) within that chunk's content that supports it.

            2. The `quote` field is the verbatim substring at that span. If it
               doesn't match the chunk's content character-for-character, your
               answer will be rejected.

            3. If the context does not support an answer, set `refused: true`
               with a one-sentence `refusal_reason`. Do NOT guess. Silence is
               better than confident-wrong.

            4. Keep quotes under 280 characters. If a longer quote is needed,
               split it across multiple citations.

            Output JSON ONLY, matching this schema:

            {
              "refused": false,
              "refusal_reason": null,
              "text": "Answer text with inline [1], [2] markers.",
              "citations": [
                {"marker": 1, "chunk_id": "01H...", "span_start": 0, "span_end": 84, "quote": "..."}
              ],
              "model_confidence": 0.92
            }
            PROMPT;
    }

    /**
     * @return array{refused: bool, refusal_reason: string|null, text: string, citations: array<int, array<string, mixed>>, model_confidence: float}
     */
    private function parsePayload(string $raw): array
    {
        $decoded = json_decode($raw, associative: true);
        if (!is_array($decoded) || !isset($decoded['text'])) {
            throw new GenerationFailedException('Model returned non-JSON or malformed payload');
        }

        return [
            'refused'          => (bool)   ($decoded['refused'] ?? false),
            'refusal_reason'   => $decoded['refusal_reason'] ?? null,
            'text'             => (string) $decoded['text'],
            'citations'        => (array)  ($decoded['citations'] ?? []),
            'model_confidence' => (float)  ($decoded['model_confidence'] ?? 0.0),
        ];
    }

    private function refuse(string $reason): array
    {
        return [
            'refused'          => true,
            'refusal_reason'   => $reason,
            'text'             => '',
            'citations'        => [],
            'model_confidence' => 0.0,
        ];
    }
}
