<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Flow Time-To-Live
    |--------------------------------------------------------------------------
    | How long (in seconds) an ephemeral authentication flow remains valid.
    */
    'flow_ttl' => (int) env('GAS_FLOW_TTL', 300),

    /*
    |--------------------------------------------------------------------------
    | Risk Thresholds
    |--------------------------------------------------------------------------
    | Scores are 0 (no risk) .. 100 (critical). Requests at or above the block
    | threshold are rejected; at or above the step-up threshold an extra factor
    | is required.
    */
    'risk_block_threshold' => (int) env('GAS_RISK_BLOCK_THRESHOLD', 80),
    'risk_stepup_threshold' => (int) env('GAS_RISK_STEPUP_THRESHOLD', 50),

    /*
    |--------------------------------------------------------------------------
    | reCAPTCHA
    |--------------------------------------------------------------------------
    */
    'recaptcha' => [
        'secret' => env('GAS_RECAPTCHA_SECRET'),
        'site_key' => env('GAS_RECAPTCHA_SITE_KEY'),
    ],

];
