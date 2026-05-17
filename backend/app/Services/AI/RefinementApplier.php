<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\Refinement;
use App\Models\Step;
use App\Models\Workflow;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Translates plain-language refinements into structured patches against
 * the workflow graph. The LLM doesn't directly mutate the DB — it emits
 * a JSON patch, we validate it, then we apply it inside a transaction.
 * This keeps the model on a short leash.
 *
 * Supported patch actions:
 *   • skip_step              — flag step.skipped = true
 *   • replace_value          — change typed value on a step
 *   • add_conditional        — wrap step in an if/then guard
 *   • remove_step            — drop a step entirely
 *   • mark_safe              — clear needs_review when user verifies
 */
final class RefinementApplier
{
    public function __construct(
        private readonly ModelRouter $router,
        private readonly HttpFactory $http,
    ) {}

    /**
     * @param  array<int, string>  $scopedStepIds  optional whitelist of step IDs
     */
    public function apply(Workflow $workflow, Refinement $refinement, array $scopedStepIds = []): RefinementResult
    {
        $patch = $this->interpret($workflow, $refinement, $scopedStepIds);

        if (!$this->validatePatch($patch)) {
            $refinement->update([
                'status'           => Refinement::STATUS_REJECTED,
                'rejection_reason' => 'Patch failed validation',
                'llm_response'     => $patch['response'] ?? null,
            ]);

            return new RefinementResult(
                status: Refinement::STATUS_REJECTED,
                llmResponse: 'I couldn\'t safely apply that change — could you rephrase?',
                affectedStepIds: [],
            );
        }

        $affected = DB::transaction(function () use ($workflow, $patch): array {
            return $this->applyPatch($workflow, $patch);
        });

        $refinement->update([
            'status'             => Refinement::STATUS_APPLIED,
            'interpreted_action' => $patch['action'],
            'patch'              => $patch,
            'affected_step_ids'  => $affected,
            'llm_response'       => $patch['response'] ?? null,
        ]);

        $workflow->recomputeAggregates();

        return new RefinementResult(
            status: Refinement::STATUS_APPLIED,
            llmResponse: $patch['response'] ?? 'Done.',
            affectedStepIds: $affected,
        );
    }

    /**
     * Ask the LLM to interpret the instruction. For the mock driver,
     * we return a plausible patch shape. In production this calls Sonnet
     * with the full workflow as JSON context.
     *
     * @return array<string, mixed>
     */
    private function interpret(Workflow $workflow, Refinement $refinement, array $scopedStepIds): array
    {
        $tier = $this->router->tierFor('refinement_apply');

        if (config('ai.vision_driver') === 'mock') {
            $this->router->recordCall($tier);
            // Cheap pattern matching for the demo. Real version goes to Anthropic.
            $instruction = strtolower($refinement->instruction);
            return match (true) {
                str_contains($instruction, 'skip')   => ['action' => 'skip_step',     'step_ordinal' => 3, 'response' => 'Got it — step 3 will be skipped on replay.'],
                str_contains($instruction, 'change') => ['action' => 'replace_value', 'step_ordinal' => 2, 'new_value' => '50', 'response' => 'Updated. Step 2 value is now 50.'],
                str_contains($instruction, 'if')     => ['action' => 'add_conditional', 'step_ordinal' => 1, 'condition' => 'popup_visible', 'then' => 'dismiss', 'response' => 'Added — at runtime we\'ll dismiss the popup first.'],
                default                              => ['action' => 'mark_safe',    'step_ordinal' => 1, 'response' => 'Confirmed as safe.'],
            };
        }

        // TODO: Anthropic call. Same shape as VisionParser::callAnthropic
        // but with the workflow JSON in the user message instead of frames.
        return ['action' => 'noop', 'response' => 'Anthropic driver not yet wired.'];
    }

    /**
     * @param  array<string, mixed>  $patch
     */
    private function validatePatch(array $patch): bool
    {
        return isset($patch['action'])
            && in_array($patch['action'], ['skip_step', 'replace_value', 'add_conditional', 'remove_step', 'mark_safe'], true);
    }

    /**
     * @param  array<string, mixed>  $patch
     * @return array<int, string>   IDs of mutated steps
     */
    private function applyPatch(Workflow $workflow, array $patch): array
    {
        $step = Step::query()
            ->where('workflow_id', $workflow->id)
            ->where('ordinal', $patch['step_ordinal'] ?? 0)
            ->first();

        if ($step === null) {
            return [];
        }

        match ($patch['action']) {
            'mark_safe'       => $step->update(['needs_review' => false, 'ambiguity_reason' => null]),
            'skip_step'       => $step->update(['value' => array_merge($step->value ?? [], ['skipped' => true])]),
            'replace_value'   => $step->update(['value' => ['text' => $patch['new_value'] ?? '']]),
            'add_conditional' => $step->update(['value' => array_merge($step->value ?? [], [
                'guarded_by' => $patch['condition'],
                'then'       => $patch['then'],
            ])]),
            'remove_step'     => $step->delete(),
            default           => null,
        };

        return [$step->id];
    }
}
