<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\RecordingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRecordingRequest;
use App\Jobs\ParseRecordingJob;
use App\Models\Recording;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class RecordingController extends Controller
{
    /**
     * Upload a screen recording. Stores the file to S3, creates the
     * Recording row, and (unless the client opts out) dispatches the
     * parse job. We return 202 because the parse is async.
     */
    public function store(StoreRecordingRequest $request): JsonResponse
    {
        $file = $request->file('recording');

        $recording = DB::transaction(function () use ($request, $file): Recording {
            $path = Storage::disk(config('filesystems.default'))->putFileAs(
                path:     'recordings/' . $request->user()->id,
                file:     $file,
                name:     uniqid('rec_', true) . '.' . $file->extension(),
                options:  ['visibility' => 'private']
            );

            return Recording::create([
                'user_id'           => $request->user()->id,
                'original_filename' => $file->getClientOriginalName(),
                'storage_path'      => $path,
                'mime_type'         => $file->getMimeType() ?? 'application/octet-stream',
                'size_bytes'        => $file->getSize(),
                'status'            => RecordingStatus::Uploaded,
            ]);
        });

        if ($request->boolean('auto_parse', true)) {
            $recording->transitionTo(RecordingStatus::Queued);
            ParseRecordingJob::dispatch($recording);
        }

        return response()->json([
            'id'     => $recording->id,
            'status' => $recording->status->value,
        ], 202);
    }

    /**
     * Lightweight status endpoint for clients that aren't using the WS
     * channel (e.g. CLI tooling, webhooks).
     */
    public function show(Recording $recording): JsonResponse
    {
        $this->authorize('view', $recording);

        return response()->json([
            'id'           => $recording->id,
            'status'       => $recording->status->value,
            'workflow_id'  => $recording->workflow?->id,
            'failure_reason' => $recording->failure_reason,
        ]);
    }
}
