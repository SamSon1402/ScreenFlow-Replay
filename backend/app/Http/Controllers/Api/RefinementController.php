<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApplyRefinementRequest;
use App\Models\Refinement;
use App\Models\Workflow;
use App\Services\AI\RefinementApplier;
use Illuminate\Http\JsonResponse;

final class RefinementController extends Controller
{
    public function __construct(
        private readonly RefinementApplier $applier,
    ) {}

    /**
     * Apply a natural-language refinement to a workflow. The applier
     * interprets the instruction, computes a structured patch, and
     * mutates the workflow steps inside a transaction.
     *
     * Synchronous on purpose — refinements are short, and users expect
     * to see the workflow update as soon as they hit send. If we ever
     * need to apply 100-step batch refinements, this moves to a job.
     */
    public function store(ApplyRefinementRequest $request, Workflow $workflow): JsonResponse
    {
        $refinement = Refinement::create([
            'workflow_id' => $workflow->id,
            'user_id'     => $request->user()->id,
            'instruction' => $request->string('instruction')->value(),
            'status'      => Refinement::STATUS_PENDING,
        ]);

        $result = $this->applier->apply(
            workflow:    $workflow,
            refinement:  $refinement,
            scopedStepIds: $request->input('step_ids', []),
        );

        return response()->json([
            'id'          => $refinement->id,
            'status'      => $result->status,
            'response'    => $result->llmResponse,
            'affected'    => $result->affectedStepIds,
            'workflow'    => [
                'overall_confidence' => $workflow->fresh()->overall_confidence,
                'replay_safe'        => $workflow->fresh()->replay_safe,
            ],
        ]);
    }
}
