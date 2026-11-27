<?php

return [

    /*
    |--------------------------------------------------------------------------
    | LLM provider
    |--------------------------------------------------------------------------
    |
    | OpenAI-compatible chat completions API (OpenRouter by default).
    | The API key stays on the server and must never be written to logs.
    |
    */

    'base_url' => env('LLM_BASE_URL', 'https://openrouter.ai/api/v1'),

    'api_key' => env('LLM_API_KEY'),

    'model' => env('LLM_MODEL'),

    'timeout' => (int) env('LLM_TIMEOUT', 30),

    // json_schema | json_object
    'response_format' => env('LLM_RESPONSE_FORMAT', 'json_schema'),

];
