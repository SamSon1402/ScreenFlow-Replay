<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * Simple value object returned by RefinementApplier::apply().
 */
final readonly class RefinementResult
{
    public function __construct(
        public string $status,
        public string $llmResponse,
        /** @var array<int, string> */
        public array  $affectedStepIds,
    ) {}
}
