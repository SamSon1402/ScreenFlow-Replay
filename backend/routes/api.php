<?php

declare(strict_types=1);

use App\Http\Controllers\Api\RecordingController;
use App\Http\Controllers\Api\RefinementController;
use App\Http\Controllers\Api\WorkflowController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
| All routes are versioned and guarded with Sanctum. The route group is
| kept flat on purpose — there's no nested resource gymnastics here.
| Refinements belong to workflows and are read via workflow.refinements,
| but they're created via their own POST so we can validate them
| independently from the workflow payload.
*/

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function (): void {

    // Recordings
    Route::post   ('/recordings',                [RecordingController::class, 'store'])->name('recordings.store');
    Route::get    ('/recordings/{recording}',    [RecordingController::class, 'show'])->name('recordings.show');

    // Workflows
    Route::get    ('/workflows',                 [WorkflowController::class, 'index'])->name('workflows.index');
    Route::get    ('/workflows/{workflow}',      [WorkflowController::class, 'show'])->name('workflows.show');
    Route::get    ('/workflows/{workflow}/export', [WorkflowController::class, 'export'])->name('workflows.export');

    // Refinements (natural-language edits applied to a workflow graph)
    Route::post   ('/workflows/{workflow}/refinements', [RefinementController::class, 'store'])->name('refinements.store');
});

Route::get('/health', fn () => ['status' => 'ok', 'time' => now()->toIso8601String()]);
