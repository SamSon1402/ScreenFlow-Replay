<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Enums\ModelTier;
use App\Exceptions\ModelUnavailableException;
use Illuminate\Support\Facades\Log;

/**
 * Decides which model tier handles which task, with a per-parse budget
 * guardrail. When projected spend approaches the budget, the router
 * silently downgrades subsequent calls to the next cheaper tier.
 *
 * This is the single seam where we negotiate cost vs quality. Adding a
 * new model is a config change, not a code change.
 */
final class ModelRouter
{
    /**
     * Tasks → preferred tier. Pulled from config so it can be tuned
     * without a deploy.
     *
     * @var array<string, ModelTier>
     */
    private array $taskMap = [];

    private float $spentUsd = 0.0;

    public function __construct(
        private readonly float $budgetUsd,
    ) {
        foreach (config('ai.tiers') as $tierKey => $tierConfig) {
            $tier = ModelTier::from($tierKey);
            foreach ($tierConfig['use_for'] ?? [] as $task) {
                // Only set if not already mapped to a cheaper tier
                $this->taskMap[$task] ??= $tier;
            }
        }
    }

    /**
     * Pick the tier for a given task, downgrading if we're over budget.
     *
     * @throws ModelUnavailableException when nothing reasonable is available.
     */
    public function tierFor(string $task): ModelTier
    {
        $tier = $this->taskMap[$task] ?? ModelTier::from(config('ai.default_tier'));

        while ($this->isOverBudget($tier)) {
            $downgrade = $tier->downgrade();
            if ($downgrade === null) {
                throw new ModelUnavailableException(
                    "Budget exhausted; no tier cheap enough to handle '{$task}'."
                );
            }
            Log::warning('ModelRouter downgrade', [
                'task' => $task,
                'from' => $tier->value,
                'to'   => $downgrade->value,
                'spent_usd' => $this->spentUsd,
            ]);
            $tier = $downgrade;
        }

        return $tier;
    }

    /**
     * Record actual spend after a call returns. Called by drivers, not
     * by orchestration code, so cost accounting stays close to the
     * thing being accounted for.
     */
    public function recordCost(ModelTier $tier, int $tokensIn, int $tokensOut): void
    {
        $config = config($tier->configKey());
        $cost = ($tokensIn  / 1000.0) * ($config['cost_in']  ?? 0)
              + ($tokensOut / 1000.0) * ($config['cost_out'] ?? 0);

        $this->spentUsd += $cost;
    }

    public function totalSpent(): float
    {
        return $this->spentUsd;
    }

    /**
     * @return array<string, int>  tier value → call count
     */
    public function usage(): array
    {
        // Drivers report their call counts; the router aggregates.
        return $this->callCounts;
    }

    /** @var array<string, int> */
    private array $callCounts = [];

    public function recordCall(ModelTier $tier): void
    {
        $this->callCounts[$tier->value] = ($this->callCounts[$tier->value] ?? 0) + 1;
    }

    /**
     * Projects whether one more call at this tier would blow the budget.
     * Uses an optimistic average — exact projection is impossible without
     * knowing the prompt size, so we assume a typical step.
     */
    private function isOverBudget(ModelTier $tier): bool
    {
        $config = config($tier->configKey());
        // Assume a typical 2k in / 400 out per call.
        $projected = (2000  / 1000.0) * ($config['cost_in']  ?? 0)
                   + (400   / 1000.0) * ($config['cost_out'] ?? 0);

        return ($this->spentUsd + $projected) > $this->budgetUsd;
    }
}
