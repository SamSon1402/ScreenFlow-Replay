<?php

declare(strict_types=1);

use App\Models\Workflow;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
| Only the workflow's owner can subscribe to its private channel. This
| is the security boundary for step-streaming — any user could otherwise
| listen to another tenant's parses.
*/

Broadcast::channel('workflow.{workflowId}', function ($user, string $workflowId): bool {
    return Workflow::query()
        ->whereKey($workflowId)
        ->where('user_id', $user->id)
        ->exists();
});
