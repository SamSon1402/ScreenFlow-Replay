<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Workflow;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class WorkflowReady implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Workflow $workflow,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("workflow.{$this->workflow->id}")];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'workflow_id'        => $this->workflow->id,
            'step_count'         => $this->workflow->step_count,
            'overall_confidence' => $this->workflow->overall_confidence,
            'ambiguous_count'    => $this->workflow->ambiguous_count,
            'replay_safe'        => $this->workflow->replay_safe,
            'parse_cost_usd'     => $this->workflow->parse_cost_usd,
        ];
    }

    public function broadcastAs(): string
    {
        return 'workflow.ready';
    }
}
