<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Recording;
use App\Services\AI\ModelRouter;
use App\Services\AI\VisionParser;
use App\Services\Parser\ConfidenceScorer;
use App\Services\Parser\FrameExtractor;
use App\Services\Parser\ParserPipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ParseRecordingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Long parses are normal — give it room.
     */
    public int $timeout = 900;          // 15 minutes
    public int $tries   = 2;
    public int $backoff = 30;

    public function __construct(
        public readonly Recording $recording,
    ) {}

    /**
     * We construct the pipeline here (rather than as a constructor
     * dependency) so the job stays serialisable. Container resolution
     * happens at handle-time inside the worker.
     */
    public function handle(HttpFactory $http): void
    {
        $router = new ModelRouter(
            budgetUsd: (float) config('ai.budget_per_parse_usd'),
        );

        $pipeline = new ParserPipeline(
            frames: new FrameExtractor(
                ffmpegBinary: (string) env('FFMPEG_BINARY', '/usr/bin/ffmpeg'),
                sampleRateHz: (int)    env('FRAME_SAMPLE_RATE_HZ', 2),
            ),
            vision: new VisionParser($router, $http),
            scorer: new ConfidenceScorer(),
            router: $router,
        );

        $pipeline->run($this->recording);
    }

    /**
     * Failure hook — called by the queue worker after all retries.
     * Marks the recording as failed and lets the user know.
     */
    public function failed(\Throwable $exception): void
    {
        $this->recording->update([
            'failure_reason' => 'Parse failed: ' . $exception->getMessage(),
        ]);
    }

    /**
     * Unique-job key — prevents accidental duplicate dispatches for the
     * same recording (e.g. user re-clicks "parse").
     */
    public function uniqueId(): string
    {
        return "parse-recording-{$this->recording->id}";
    }
}
