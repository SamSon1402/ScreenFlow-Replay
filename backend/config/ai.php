<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Vision parsing driver
    |--------------------------------------------------------------------------
    | `mock` returns canned data — useful for tests and local dev when you
    | don't want to burn tokens. `anthropic` and `openai` hit the real APIs.
    */
    'vision_driver' => env('AI_VISION_DRIVER', 'mock'),

    'default_tier' => env('AI_DEFAULT_TIER', 'sonnet'),

    /*
    |--------------------------------------------------------------------------
    | Model tiers
    |--------------------------------------------------------------------------
    | Each tier maps to a concrete model + an estimated per-call cost. The
    | ModelRouter picks a tier based on task type, then routes to whichever
    | provider holds that tier in `providers`.
    |
    | Costs are USD, rough. Override per-env if pricing shifts.
    */
    'tiers' => [
        'haiku_vision' => [
            'provider'   => 'anthropic',
            'model'      => 'claude-haiku-4-5',
            'cost_in'    => 0.00025,  // per 1k input tokens
            'cost_out'   => 0.00125,
            'timeout'    => 12,
            'use_for'    => ['element_detection', 'drift_classification'],
        ],
        'sonnet' => [
            'provider'   => 'anthropic',
            'model'      => 'claude-sonnet-4-6',
            'cost_in'    => 0.003,
            'cost_out'   => 0.015,
            'timeout'    => 30,
            'use_for'    => ['action_inference', 'refinement_apply'],
        ],
        'opus' => [
            'provider'   => 'anthropic',
            'model'      => 'claude-opus-4-7',
            'cost_in'    => 0.015,
            'cost_out'   => 0.075,
            'timeout'    => 60,
            'use_for'    => ['ambiguity_resolution', 'exception_recovery'],
        ],
        'local_slm' => [
            'provider'   => 'local',
            'model'      => 'qwen2.5-vl-7b',
            'cost_in'    => 0.0,
            'cost_out'   => 0.0,
            'timeout'    => 8,
            'use_for'    => ['quick_classification'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Budget guardrail
    |--------------------------------------------------------------------------
    | If a single parse projects to exceed this budget, ModelRouter downgrades
    | further calls to the next cheaper tier. Stops $9 parses from happening
    | because someone uploaded a 45-minute recording.
    */
    'budget_per_parse_usd' => (float) env('AI_COST_BUDGET_USD_PER_PARSE', 0.50),

    /*
    |--------------------------------------------------------------------------
    | Confidence thresholds
    |--------------------------------------------------------------------------
    | If overall confidence is below `ambiguous_below`, the step is flagged
    | for human review. If below `unsafe_below`, replay is blocked.
    */
    'confidence' => [
        'ambiguous_below' => 0.80,
        'unsafe_below'    => 0.55,
    ],

];
