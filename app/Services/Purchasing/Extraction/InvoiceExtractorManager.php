<?php

namespace App\Services\Purchasing\Extraction;

use App\Models\SupplierDocument;
use Illuminate\Contracts\Container\Container;
use RuntimeException;

class InvoiceExtractorManager
{
    public function __construct(private readonly Container $container) {}

    public function extract(SupplierDocument $document): ExtractedInvoice
    {
        $drivers = (array) config('purchasing.drivers', []);
        $enabled = (array) config('purchasing.extractors', []);

        foreach ($drivers as $key => $class) {
            if (! (bool) data_get($enabled, $key.'.enabled', false)) {
                continue;
            }

            if (! is_string($class) || ! class_exists($class)) {
                continue;
            }

            $extractor = $this->container->make($class);

            if ($extractor instanceof InvoiceExtractor && $extractor->supports($document)) {
                return $extractor->extract($document);
            }
        }

        throw new RuntimeException(
            'No hay un lector habilitado para este tipo de archivo. Por ahora solo se pueden importar facturas XML CFDI; PDF y fotos se habilitarán próximamente.'
        );
    }
}
