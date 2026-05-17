<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WorkflowResource;
use App\Models\Workflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class WorkflowController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $workflows = Workflow::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(perPage: 20);

        return WorkflowResource::collection($workflows);
    }

    public function show(Workflow $workflow): WorkflowResource
    {
        $this->authorize('view', $workflow);

        return new WorkflowResource($workflow->load('steps'));
    }

    /**
     * Export the workflow as JSON for the runtime to replay.
     * Kept separate from `show` so we can version this schema independently
     * of the API resource — replayers may be on older clients.
     */
    public function export(Workflow $workflow): JsonResponse
    {
        $this->authorize('view', $workflow);

        $workflow->loadMissing('steps');

        return response()->json([
            'schema_version' => '1.0',
            'workflow_id'    => $workflow->id,
            'name'           => $workflow->name,
            'target_url'     => $workflow->target_url,
            'replay_safe'    => $workflow->replay_safe,
            'steps'          => $workflow->steps->map(fn ($s) => [
                'n'         => $s->ordinal,
                'action'    => $s->action->value,
                'selector'  => $s->selector,
                'value'     => $s->value,
                'box'       => $s->target_box,
                'wait_for'  => null, // TODO: post-step assertion when we have one
                'on_fail'   => $s->needs_review ? 'pause_for_human' : 'retry_then_pause',
            ])->all(),
        ]);
    }
}
