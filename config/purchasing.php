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
    | el archivo. CFDI XML y Tesseract local están activos. Los drivers de OCR
    | en la nube e IA multimodal quedan para tandas posteriores.
    |
    */

    'extractors' => [
        'cfdi' => [
            'enabled' => true,
        ],
        'tesseract' => [
            'enabled' => true, // Tanda 1B
        ],
        'cloud_ocr' => [
            'enabled' => false, // Pendiente: Google Vision / AWS Textract
        ],
        'ai_vision' => [
            'enabled' => false, // Pendiente: OpenAI / Claude / Gemini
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
        'pdf_dpi' => (int) env('PURCHASING_OCR_PDF_DPI', 200),
        'psm' => (int) env('PURCHASING_OCR_PSM', 6),
        'timeout' => (int) env('PURCHASING_OCR_TIMEOUT', 120),
        'binaries' => [
            'tesseract' => env('PURCHASING_TESSERACT_BINARY', 'tesseract'),
            'pdftotext' => env('PURCHASING_PDFTOTEXT_BINARY', 'pdftotext'),
            'pdftoppm' => env('PURCHASING_PDFTOPPM_BINARY', 'pdftoppm'),
        ],
    ],

    'disk' => 'local',

    'max_file_size_kb' => 10_240,

];
