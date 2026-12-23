<?php

use App\Services\Purchasing\Extraction\AiVisionExtractor;
use App\Services\Purchasing\Extraction\CfdiXmlExtractor;
use App\Services\Purchasing\Extraction\CloudOcrExtractor;
use App\Services\Purchasing\Extraction\TesseractOcrExtractor;

return [

    /*
    |--------------------------------------------------------------------------
    | Drivers de extracción de facturas de proveedor
    |--------------------------------------------------------------------------
    |
    | El manager recorre los drivers habilitados y usa el primero que soporte
    | el archivo. CFDI XML y el OCR local con Tesseract están activos por
    | defecto; pueden deshabilitarse desde .env si el entorno no tiene los
    | binarios instalados. Los drivers en la nube/IA quedan deshabilitados hasta
    | configurar sus credenciales.
    |
    */

    'extractors' => [
        'cfdi' => [
            'enabled' => true,
        ],
        'tesseract' => [
            'enabled' => (bool) env('PURCHASING_TESSERACT_ENABLED', true),
        ],
        'cloud_ocr' => [
            'enabled' => (bool) env('PURCHASING_CLOUD_OCR_ENABLED', false),
        ],
        'ai_vision' => [
            'enabled' => (bool) env('PURCHASING_AI_VISION_ENABLED', false),
        ],
    ],

    'drivers' => [
        'cfdi' => CfdiXmlExtractor::class,
        'tesseract' => TesseractOcrExtractor::class,
        'cloud_ocr' => CloudOcrExtractor::class,
        'ai_vision' => AiVisionExtractor::class,
    ],

    'ocr' => [
        'languages' => env('PURCHASING_OCR_LANGUAGES', 'spa+eng'),
        'preprocess' => (bool) env('PURCHASING_OCR_PREPROCESS', true),
        'pdf_dpi' => (int) env('PURCHASING_OCR_PDF_DPI', 200),
        'psm' => (int) env('PURCHASING_OCR_PSM', 6),
        'timeout' => (int) env('PURCHASING_OCR_TIMEOUT', 120),
        'binaries' => [
            'tesseract' => env('PURCHASING_TESSERACT_BINARY', 'tesseract'),
            'pdftotext' => env('PURCHASING_PDFTOTEXT_BINARY', 'pdftotext'),
            'pdftoppm' => env('PURCHASING_PDFTOPPM_BINARY', 'pdftoppm'),
        ],
    ],

    'qr' => [
        'enabled' => (bool) env('PURCHASING_QR_ENABLED', true),
        'binaries' => [
            'zbarimg' => env('PURCHASING_ZBARIMG_BINARY', 'zbarimg'),
        ],
        'timeout' => (int) env('PURCHASING_QR_TIMEOUT', 30),
    ],

    'cloud_ocr' => [
        'endpoint' => env('PURCHASING_CLOUD_OCR_ENDPOINT', 'https://vision.googleapis.com/v1/images:annotate'),
        'api_key' => env('PURCHASING_CLOUD_OCR_API_KEY'),
        'timeout' => (int) env('PURCHASING_CLOUD_OCR_TIMEOUT', 60),
    ],

    'ai_vision' => [
        'base_url' => env('PURCHASING_AI_VISION_BASE_URL', 'https://api.openai.com/v1'),
        'api_key' => env('PURCHASING_AI_VISION_API_KEY'),
        'model' => env('PURCHASING_AI_VISION_MODEL', 'gpt-4o-mini'),
        'timeout' => (int) env('PURCHASING_AI_VISION_TIMEOUT', 120),
    ],

    'disk' => 'local',

    'max_file_size_kb' => 10_240,

];
