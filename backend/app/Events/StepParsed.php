<?php

declare(strict_types=1);

namespace App\Events;

use App\Http\Resources\StepResource;
use App\Models\Step;
use App\Models\Workflow;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcast each time a step is parsed. The frontend subscribes to the
 * workflow's private channel and renders steps as they arrive — no
 * polling, no waiting for the whole parse to finish.
 */
final class StepParsed implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Workflow $workflow,
        public readonly Step     $step,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("workflow.{$this->workflow->id}")];
    }

    /**
     * Use the resource so the payload shape matches the REST API exactly.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'step'              => (new StepResource($this->step))->resolve(),
            'workflow_progress' => [
                'parsed_so_far' => $this->workflow->steps()->count(),
            ],
        ];
    }

    public function broadcastAs(): string
    {
        return 'step.parsed';
    }
}
