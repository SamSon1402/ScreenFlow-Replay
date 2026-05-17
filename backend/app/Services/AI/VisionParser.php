<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Enums\ModelTier;
use App\Enums\StepAction;
use App\Exceptions\ModelUnavailableException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Log;

/**
 * Calls the configured vision model with a frame (or pair of frames for
 * before/after comparison) and gets back candidate actions.
 *
 * The driver indirection (mock / anthropic / openai) means tests don't
 * pay for tokens and we can swap providers without touching call sites.
 */
final class VisionParser
{
    public function __construct(
        private readonly ModelRouter $router,
        private readonly HttpFactory $http,
    ) {}

    /**
     * Infer the action shown by the transition from $beforeFrame to
     * $afterFrame. Returns an array of candidate actions with raw
     * confidences — the caller (ConfidenceScorer) finalises them.
     *
     * @param  string  $beforeFrame  Local path to the pre-action frame.
     * @param  string  $afterFrame   Local path to the post-action frame.
     * @param  array<string, mixed>  $context  Prior steps, target URL, etc.
     * @return array<int, array{
     *     action: StepAction,
     *     label: string,
     *     selector: string|null,
     *     value: array<string,mixed>|null,
     *     target_box: array{x:int,y:int,w:int,h:int}|null,
     *     raw_confidence: float,
     *     reasoning: string,
     *     tier: ModelTier,
     * }>
     */
    public function inferAction(string $beforeFrame, string $afterFrame, array $context = []): array
    {
        $tier = $this->router->tierFor('action_inference');

        return match (config('ai.vision_driver')) {
            'mock'      => $this->callMock($tier),
            'anthropic' => $this->callAnthropic($tier, $beforeFrame, $afterFrame, $context),
            default     => throw new ModelUnavailableException(
                'Unsupported vision driver: ' . config('ai.vision_driver')
            ),
        };
    }

    /**
     * Real call to Anthropic's messages API with vision blocks.
     * Sketched here — the wire protocol is well documented; the only
     * non-obvious bit is that we always ask for a JSON-only reply so
     * we don't have to parse prose.
     */
    private function callAnthropic(ModelTier $tier, string $beforeFrame, string $afterFrame, array $context): array
    {
        $tierConfig = config($tier->configKey());

        $response = $this->http
            ->withHeaders([
                'x-api-key'         => config('services.anthropic.key'),
                'anthropic-version' => '2023-06-01',
                'content-type'      => 'application/json',
            ])
            ->timeout($tierConfig['timeout'])
            ->post('https://api.anthropic.com/v1/messages', [
                'model'      => $tierConfig['model'],
                'max_tokens' => 1024,
                'system'     => $this->systemPrompt(),
                'messages'   => [[
                    'role'    => 'user',
                    'content' => [
                        ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/png', 'data' => base64_encode(file_get_contents($beforeFrame))]],
                        ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/png', 'data' => base64_encode(file_get_contents($afterFrame))]],
                        ['type' => 'text',  'text' => $this->userPromptFor($context)],
                    ],
                ]],
            ]);

        if ($response->failed()) {
            Log::error('Vision call failed', ['status' => $response->status(), 'body' => $response->body()]);
            throw new ModelUnavailableException("Anthropic returned {$response->status()}");
        }

        $usage = $response->json('usage', []);
        $this->router->recordCost($tier, (int) ($usage['input_tokens'] ?? 0), (int) ($usage['output_tokens'] ?? 0));
        $this->router->recordCall($tier);

        return $this->parseModelResponse($response->json('content.0.text'), $tier);
    }

    /**
     * Mock driver — returns a plausible step so the pipeline runs end to
     * end without burning tokens. The shape matches what Anthropic gives
     * back so we can swap drivers without changing downstream code.
     */
    private function callMock(ModelTier $tier): array
    {
        $this->router->recordCall($tier);
        // Vary it a bit so tests don't assert on identical data.
        $samples = [
            [
                'action' => StepAction::Click,
                'label' => 'Click email field',
                'selector' => 'input[name="email"]',
                'value' => null,
                'target_box' => ['x' => 120, 'y' => 240, 'w' => 320, 'h' => 36],
                'raw_confidence' => 0.94,
                'reasoning' => 'Cursor moved to the email input; element gained focus ring in after-frame.',
                'tier' => $tier,
            ],
            [
                'action' => StepAction::Type,
                'label' => 'Type quantity',
                'selector' => 'input[name="qty"]',
                'value' => ['text' => '48'],
                'target_box' => ['x' => 480, 'y' => 240, 'w' => 80, 'h' => 36],
                'raw_confidence' => 0.78,
                'reasoning' => 'Text appears in input; value (48) may come from PO line 1 or sum across lines.',
                'tier' => $tier,
            ],
        ];
        return [$samples[array_rand($samples)]];
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
            You are a precise UI action extractor. You see two consecutive frames
            from a screen recording. Identify the single action the user performed
            between them. Respond with JSON only:

            {
              "action": "click|type|navigate|select|upload|scroll|wait|submit",
              "label":  "<short human label>",
              "selector": "<CSS selector if identifiable, else null>",
              "value": <object|null>,
              "target_box": {"x":0,"y":0,"w":0,"h":0} or null,
              "raw_confidence": 0.0-1.0,
              "reasoning": "<one sentence on why>"
            }

            If the action is ambiguous — for example a click that could trigger
            either of two visible buttons — set raw_confidence below 0.80 and
            explain the ambiguity in reasoning. Do not guess.
            PROMPT;
    }

    private function userPromptFor(array $context): string
    {
        $prior = $context['prior_steps'] ?? [];
        $target = $context['target_url'] ?? 'unknown';
        $priorSummary = empty($prior) ? 'none' : implode('; ', array_slice($prior, -3));

        return "Target site: {$target}\nLast 3 steps: {$priorSummary}\nExtract the next action.";
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseModelResponse(string $text, ModelTier $tier): array
    {
        $decoded = json_decode($text, associative: true);
        if (!is_array($decoded)) {
            Log::warning('Vision response was not JSON', ['text' => $text]);
            return [];
        }
        $decoded['action'] = StepAction::from($decoded['action']);
        $decoded['tier']   = $tier;
        return [$decoded];
    }
}
