<?php

declare(strict_types=1);

namespace App\Services\Parser;

use App\Enums\StepAction;

/**
 * Computes the 4-axis confidence breakdown that drives the "needs review"
 * flag. Kept as a separate service because the policy here will change
 * often once we have real replay-failure data to train on, and we don't
 * want changes leaking into the orchestrator.
 *
 *   element : can we re-find this UI element on replay?
 *   action  : are we sure it was a click vs. a hover or drag?
 *   value   : did we extract the typed text / selected option correctly?
 *   safety  : if we got this wrong, how bad would it be? (state-changing
 *             actions are riskier; navigates are mostly safe.)
 *
 * Overall = weighted product, not average — a near-zero on any axis
 * should poison the whole step.
 */
final class ConfidenceScorer
{
    /**
     * @param  array<string, mixed>  $candidate  Output from VisionParser::inferAction
     * @return array{
     *     element: int,
     *     action:  int,
     *     value:   int,
     *     safety:  int,
     *     overall: int,
     *     needs_review: bool,
     *     ambiguity_reason: string|null,
     * }
     */
    public function score(array $candidate): array
    {
        $raw       = (float) ($candidate['raw_confidence'] ?? 0.0);
        $action    = $candidate['action'] ?? StepAction::Click;
        $selector  = $candidate['selector'] ?? null;
        $hasValue  = !empty($candidate['value']);

        // Element confidence — penalise heavily if we don't have a stable selector.
        $element = $selector === null
            ? (int) round($raw * 60)
            : (int) round($raw * 100);

        // Action confidence is the raw signal from the model.
        $actionScore = (int) round($raw * 100);

        // Value confidence — only relevant for value-bearing actions.
        $value = match (true) {
            !in_array($action, [StepAction::Type, StepAction::Select, StepAction::Upload], true) => 100,
            !$hasValue => 40,
            default    => (int) round($raw * 95),
        };

        // Safety — for state-changing actions, demand higher confidence.
        $safety = $action instanceof StepAction && $action->isStateChanging()
            ? (int) round($raw * 90)
            : (int) round($raw * 100);

        // Weighted product so a single near-zero kills the overall.
        $overall = (int) round(
            pow($element / 100.0, 0.30)
            * pow($actionScore / 100.0, 0.30)
            * pow($value / 100.0, 0.20)
            * pow($safety / 100.0, 0.20)
            * 100
        );

        $threshold = (int) (config('ai.confidence.ambiguous_below', 0.80) * 100);

        return [
            'element' => $element,
            'action'  => $actionScore,
            'value'   => $value,
            'safety'  => $safety,
            'overall' => $overall,
            'needs_review' => $overall < $threshold,
            'ambiguity_reason' => $overall < $threshold
                ? ($candidate['reasoning'] ?? 'Confidence below threshold')
                : null,
        ];
    }
}
