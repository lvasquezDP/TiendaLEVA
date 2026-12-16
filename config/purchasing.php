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
    | el archivo. Los drivers de OCR en la nube e IA están preparados para
    | implementarse en tandas posteriores.
    |
    */

    'extractors' => [
        'cfdi' => [
            'enabled' => true,
        ],
        'tesseract' => [
            'enabled' => false, // Tanda 1B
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

    'disk' => 'local',

    'max_file_size_kb' => 10_240,

];
