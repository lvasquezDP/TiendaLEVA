<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Discordancia / archivos del chat de soporte
    |--------------------------------------------------------------------------
    */

    'disk' => env('SUPPORT_DISK', 'local'),

    'max_file_size_kb' => (int) env('SUPPORT_MAX_FILE_SIZE_KB', 10_240),

    'max_attachments' => (int) env('SUPPORT_MAX_ATTACHMENTS', 3),

    'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],

    /*
    |--------------------------------------------------------------------------
    | Asistente IA de primera línea
    |--------------------------------------------------------------------------
    |
    | Compatible con la API de Chat Completions de OpenAI y proveedores
    | compatibles (OpenAI, DeepSeek, OpenRouter, Ollama, etc.). Si no hay
    | API key o el servicio falla, la conversación se escala a soporte humano.
    |
    */

    'ai' => [
        'enabled' => (bool) env('SUPPORT_AI_ENABLED', false),
        'base_url' => env('SUPPORT_AI_BASE_URL', 'https://api.openai.com/v1'),
        'api_key' => env('SUPPORT_AI_API_KEY'),
        'model' => env('SUPPORT_AI_MODEL', 'gpt-4o-mini'),
        'timeout' => (int) env('SUPPORT_AI_TIMEOUT', 45),
        'temperature' => (float) env('SUPPORT_AI_TEMPERATURE', 0.2),
        'max_tokens' => (int) env('SUPPORT_AI_MAX_TOKENS', 700),
        'max_history' => (int) env('SUPPORT_AI_MAX_HISTORY', 20),
        'auto_assign' => (bool) env('SUPPORT_AUTO_ASSIGN', true),
        'guide_path' => resource_path('support/ai-guide.md'),
    ],

];
