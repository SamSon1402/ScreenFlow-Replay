<?php

declare(strict_types=1);

namespace App\Services\Parser;

use App\Exceptions\ParseFailedException;
use Symfony\Component\Process\Process;

/**
 * Wraps ffmpeg to extract frames from a recording at the moments that
 * matter. Naively sampling at e.g. 5fps wastes tokens — most frames
 * are identical. So we sample at the configured rate, then run a cheap
 * frame-diff to keep only "interesting" frames before they go to the
 * vision model.
 *
 * The simple version (here) just samples at a fixed rate. The diff
 * step is sketched but commented out — it would use ffmpeg's scene
 * filter (`scene>0.04`) to keep changes only.
 */
final class FrameExtractor
{
    public function __construct(
        private readonly string $ffmpegBinary,
        private readonly int    $sampleRateHz,
    ) {}

    /**
     * Extract frames from $videoPath into $outDir. Returns an ordered
     * list of frame file paths, paired with their timestamp in ms.
     *
     * @return list<array{path: string, t_ms: int}>
     */
    public function extract(string $videoPath, string $outDir): array
    {
        if (!is_dir($outDir) && !mkdir($outDir, 0755, true) && !is_dir($outDir)) {
            throw new ParseFailedException("Cannot create frame output dir: {$outDir}");
        }

        $pattern = $outDir . '/frame_%06d.png';

        $process = new Process([
            $this->ffmpegBinary,
            '-y',                            // overwrite
            '-i',     $videoPath,
            '-vf',    "fps={$this->sampleRateHz}",
            // Production: replace fps filter with:
            // '-vf',  "select='gt(scene,0.04)',showinfo",
            // and parse showinfo output to keep only frames that actually changed.
            '-q:v',   '2',                   // visually lossless-ish PNG quality
            $pattern,
        ]);
        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new ParseFailedException('ffmpeg failed: ' . $process->getErrorOutput());
        }

        return $this->collectFrames($outDir);
    }

    /**
     * @return list<array{path: string, t_ms: int}>
     */
    private function collectFrames(string $dir): array
    {
        $frames = glob($dir . '/frame_*.png') ?: [];
        sort($frames);

        $msPerFrame = (int) (1000 / $this->sampleRateHz);

        return array_map(
            fn (string $path, int $idx) => ['path' => $path, 't_ms' => $idx * $msPerFrame],
            $frames,
            array_keys($frames),
        );
    }
}
