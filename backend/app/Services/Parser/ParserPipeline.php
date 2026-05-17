<?php

declare(strict_types=1);

namespace App\Services\Parser;

use App\Enums\RecordingStatus;
use App\Events\StepParsed;
use App\Events\WorkflowReady;
use App\Exceptions\ParseFailedException;
use App\Models\Recording;
use App\Models\Step;
use App\Models\Workflow;
use App\Services\AI\ModelRouter;
use App\Services\AI\VisionParser;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Top-level parse orchestrator. Composes FrameExtractor, VisionParser,
 * and ConfidenceScorer into a streaming pipeline that broadcasts each
 * step as it's produced so the UI can render it in real time.
 *
 * Called from ParseRecordingJob — never directly from a controller.
 */
final class ParserPipeline
{
    public function __construct(
        private readonly FrameExtractor    $frames,
        private readonly VisionParser      $vision,
        private readonly ConfidenceScorer  $scorer,
        private readonly ModelRouter       $router,
    ) {}

    public function run(Recording $recording): Workflow
    {
        $startedAt = microtime(true);

        $recording->update(['parse_started_at' => now()]);
        $recording->transitionTo(RecordingStatus::Parsing);

        $workflow = Workflow::create([
            'recording_id' => $recording->id,
            'user_id'      => $recording->user_id,
            'name'         => $recording->original_filename,
        ]);

        try {
            $framesByT = $this->prepareFrames($recording);
            $context   = ['target_url' => null, 'prior_steps' => []];
            $ordinal   = 0;

            // Stride: pair each frame with the next for before/after action inference.
            for ($i = 0; $i < count($framesByT) - 1; $i++) {
                $before = $framesByT[$i];
                $after  = $framesByT[$i + 1];

                $candidates = $this->vision->inferAction($before['path'], $after['path'], $context);

                foreach ($candidates as $candidate) {
                    $step = $this->persistStep($workflow, $candidate, ++$ordinal, $after['t_ms']);

                    // Stream to the UI immediately.
                    event(new StepParsed($workflow, $step));

                    // Update context for the next inference.
                    $context['prior_steps'][] = "{$step->ordinal}. {$step->label}";
                    if ($context['target_url'] === null && $step->action->value === 'navigate') {
                        $context['target_url'] = $candidate['value']['url'] ?? null;
                    }
                }
            }

            $this->finaliseWorkflow($workflow, $recording, $startedAt);
            event(new WorkflowReady($workflow));

            $recording->update(['parse_completed_at' => now()]);
            $recording->transitionTo(RecordingStatus::Ready);

            return $workflow;
        } catch (\Throwable $e) {
            Log::error('Parse pipeline failed', [
                'recording_id' => $recording->id,
                'workflow_id'  => $workflow->id,
                'message'      => $e->getMessage(),
            ]);

            $recording->update(['failure_reason' => Str::limit($e->getMessage(), 500)]);
            $recording->transitionTo(RecordingStatus::Failed);

            throw $e;
        }
    }

    /**
     * Download the recording locally and extract frames.
     *
     * @return list<array{path: string, t_ms: int}>
     */
    private function prepareFrames(Recording $recording): array
    {
        $tmpDir   = sys_get_temp_dir() . '/sfr_' . $recording->id;
        $videoLocal = $tmpDir . '/source.' . pathinfo($recording->original_filename, PATHINFO_EXTENSION);

        if (!is_dir($tmpDir) && !mkdir($tmpDir, 0755, true)) {
            throw new ParseFailedException("Cannot create tmp dir: {$tmpDir}");
        }

        file_put_contents($videoLocal, Storage::disk(config('filesystems.default'))->get($recording->storage_path));

        return $this->frames->extract($videoLocal, $tmpDir . '/frames');
    }

    /**
     * @param  array<string, mixed>  $candidate
     */
    private function persistStep(Workflow $workflow, array $candidate, int $ordinal, int $frameMs): Step
    {
        $conf = $this->scorer->score($candidate);

        return Step::create([
            'workflow_id'      => $workflow->id,
            'ordinal'          => $ordinal,
            'action'           => $candidate['action'],
            'label'            => $candidate['label'],
            'selector'         => $candidate['selector'] ?? null,
            'target_box'       => $candidate['target_box'] ?? null,
            'value'            => $candidate['value'] ?? null,
            'frame_ms'         => $frameMs,
            'conf_element'     => $conf['element'],
            'conf_action'      => $conf['action'],
            'conf_value'       => $conf['value'],
            'conf_safety'      => $conf['safety'],
            'conf_overall'     => $conf['overall'],
            'needs_review'     => $conf['needs_review'],
            'ambiguity_reason' => $conf['ambiguity_reason'],
            'reasoning'        => ['model_explanation' => $candidate['reasoning'] ?? ''],
            'resolved_by_tier' => $candidate['tier'] ?? null,
        ]);
    }

    private function finaliseWorkflow(Workflow $workflow, Recording $recording, float $startedAt): void
    {
        $workflow->update([
            'target_url'        => $recording->fresh()->metadata['target_url'] ?? null,
            'parse_cost_usd'    => round($this->router->totalSpent(), 4),
            'parse_duration_ms' => (int) ((microtime(true) - $startedAt) * 1000),
            'model_usage'       => $this->router->usage(),
        ]);

        $workflow->recomputeAggregates();
    }
}
