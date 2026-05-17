<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Enums\ModelTier;
use App\Exceptions\ModelUnavailableException;
use Illuminate\Support\Facades\Log;

/**
 * Per-answer model router with budget guardrail. One instance per
 * AnswerQuestionJob — accumulates spend across embed → retrieve →
 * rerank → generate. The default tasks are:
 *
 *   embed_query              → embedding
 *   embed_chunks             → embedding
 *   rerank_fallback          → haiku
 *   citation_quick_check     → haiku
 *   generate_grounded_answer → sonnet
 *   hard_question_retry      → opus
 *
 * Same shape as the orchestrator/parser projects — different task mix.
 */
final class ModelRouter
{
    /** @var array<string, ModelTier> */
    private array $taskMap = [];

    private float $spentUsd = 0.0;
    /** @var array<string, int> */
    private array $callCounts = [];

    public function __construct(
        private readonly float $budgetUsd,
    ) {
        foreach (config('ai.tiers') as $tierKey => $tierConfig) {
            $tier = ModelTier::from($tierKey);
            foreach ($tierConfig['use_for'] ?? [] as $task) {
                $this->taskMap[$task] ??= $tier;
            }
        }
    }

    public function tierFor(string $task): ModelTier
    {
        $tier = $this->taskMap[$task] ?? ModelTier::from(config('ai.default_tier'));

        while ($this->isOverBudget($tier)) {
            $next = $tier->downgrade();
            if ($next === null) {
                throw new ModelUnavailableException(
                    "Answer budget exhausted; no tier cheap enough for '{$task}'.",
                );
            }
            Log::warning('ModelRouter downgrade', [
                'task' => $task, 'from' => $tier->value, 'to' => $next->value,
                'spent_usd' => $this->spentUsd,
            ]);
            $tier = $next;
        }

        return $tier;
    }

    public function recordCost(ModelTier $tier, int $tokensIn, int $tokensOut): void
    {
        $c = config($tier->configKey());
        $this->spentUsd += ($tokensIn  / 1000.0) * ($c['cost_in']  ?? 0)
                        + ($tokensOut / 1000.0) * ($c['cost_out'] ?? 0);
    }

    public function recordCall(ModelTier $tier): void
    {
        $this->callCounts[$tier->value] = ($this->callCounts[$tier->value] ?? 0) + 1;
    }

    public function totalSpent(): float       { return $this->spentUsd; }

    /** @return array<string, int> */
    public function usage(): array            { return $this->callCounts; }

    private function isOverBudget(ModelTier $tier): bool
    {
        $c = config($tier->configKey());
        // RAG generation calls run ~3-4k in / 400 out on average.
        $projected = (3500 / 1000.0) * ($c['cost_in']  ?? 0)
                   + (400  / 1000.0) * ($c['cost_out'] ?? 0);
        return ($this->spentUsd + $projected) > $this->budgetUsd;
    }
}
