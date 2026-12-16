<?php

namespace App\Services\Purchasing\Extraction;

use App\Enums\SupplierDocumentSource;
use App\Models\SupplierDocument;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class CfdiXmlExtractor implements InvoiceExtractor
{
    public function name(): string
    {
        return 'cfdi';
    }

    public function supports(SupplierDocument $document): bool
    {
        return $document->source === SupplierDocumentSource::Xml;
    }

    public function extract(SupplierDocument $document): ExtractedInvoice
    {
        $disk = Storage::disk((string) config('purchasing.disk', 'local'));
        $contents = $disk->get($document->file_path);

        if (! is_string($contents) || trim($contents) === '') {
            throw new RuntimeException('No se pudo leer el archivo XML.');
        }

        if (stripos($contents, '<!DOCTYPE') !== false) {
            throw new RuntimeException('El XML contiene una declaración DOCTYPE no permitida.');
        }

        $previousUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $dom = new DOMDocument;
        $loaded = $dom->loadXML($contents, LIBXML_NONET | LIBXML_COMPACT);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previousUseErrors);

        $root = $dom->documentElement;

        if (! $loaded || $root === null || $root->localName !== 'Comprobante') {
            $detail = $errors[0]->message ?? 'El archivo no es un CFDI válido.';

            throw new RuntimeException('No se pudo interpretar el CFDI: '.trim($detail));
        }

        $xpath = new DOMXPath($dom);

        $version = $this->attribute($root, 'Version');
        $serie = $this->attribute($root, 'Serie');
        $folio = $this->attribute($root, 'Folio');
        $fecha = $this->attribute($root, 'Fecha');
        $currency = $this->attribute($root, 'Moneda');
        $subtotal = (float) ($this->attribute($root, 'SubTotal') ?? 0);
        $total = (float) ($this->attribute($root, 'Total') ?? 0);

        $emisor = $xpath->query('./*[local-name()="Emisor"]', $root)?->item(0);
        $emisorElement = $emisor instanceof DOMElement ? $emisor : null;
        $rfc = $emisorElement ? $this->attribute($emisorElement, 'Rfc') : null;
        $supplierName = $emisorElement ? $this->attribute($emisorElement, 'Nombre') : null;

        $timbre = $xpath->query('.//*[local-name()="TimbreFiscalDigital"]', $root)?->item(0);
        $uuid = $timbre instanceof DOMElement ? $this->attribute($timbre, 'UUID') : null;

        $globalTaxes = $xpath->query('./*[local-name()="Impuestos"]', $root)?->item(0);
        $globalTaxesElement = $globalTaxes instanceof DOMElement ? $globalTaxes : null;
        $totalTrasladados = $globalTaxesElement ? $this->attribute($globalTaxesElement, 'TotalImpuestosTrasladados') : null;
        $totalRetenidos = $globalTaxesElement ? $this->attribute($globalTaxesElement, 'TotalImpuestosRetenidos') : null;
        $taxTotal = $totalTrasladados !== null ? (float) $totalTrasladados : max(0, $total - $subtotal);
        $globalEffectiveRate = $subtotal > 0 ? round(($taxTotal / $subtotal) * 100, 2) : 0.0;

        $conceptNodes = $xpath->query('./*[local-name()="Conceptos"]/*[local-name()="Concepto"]', $root);

        if ($conceptNodes === false || $conceptNodes->length === 0) {
            throw new RuntimeException('El CFDI no contiene conceptos.');
        }

        $lines = [];
        $lineNumber = 1;

        foreach ($conceptNodes as $conceptNode) {
            if (! $conceptNode instanceof DOMElement) {
                continue;
            }

            $quantity = (float) ($this->attribute($conceptNode, 'Cantidad') ?? 0);
            $unitCost = (float) ($this->attribute($conceptNode, 'ValorUnitario') ?? 0);
            $code = $this->attribute($conceptNode, 'NoIdentificacion');
            $description = $this->attribute($conceptNode, 'Descripcion');

            $taxRate = $this->lineTaxRate($xpath, $conceptNode);

            if ($taxRate === null) {
                $taxRate = $globalEffectiveRate;
            }

            $lines[] = new ExtractedInvoiceLine(
                lineNumber: $lineNumber++,
                code: $code !== null && $code !== '' ? $code : null,
                description: $description,
                quantity: round($quantity, 3),
                unitCost: round($unitCost, 2),
                taxRate: round($taxRate, 2),
                taxIncluded: false,
                raw: [
                    'clave_prod_serv' => $this->attribute($conceptNode, 'ClaveProdServ'),
                    'clave_unidad' => $this->attribute($conceptNode, 'ClaveUnidad'),
                    'unidad' => $this->attribute($conceptNode, 'Unidad'),
                    'objeto_imp' => $this->attribute($conceptNode, 'ObjetoImp'),
                    'importe' => $this->attribute($conceptNode, 'Importe'),
                ],
            );
        }

        $documentNumber = $folio !== null && $folio !== ''
            ? ($serie !== null && $serie !== '' ? $serie.'-'.$folio : $folio)
            : $uuid;

        if ($documentNumber !== null) {
            $documentNumber = Str::limit($documentNumber, 80, '');
        }

        $purchasedAt = null;

        if ($fecha !== null && $fecha !== '') {
            try {
                $purchasedAt = Carbon::parse($fecha)->toDateString();
            } catch (\Throwable) {
                $purchasedAt = null;
            }
        }

        return new ExtractedInvoice(
            supplierName: $supplierName ?? 'Proveedor sin nombre',
            supplierDocument: $rfc,
            documentNumber: $documentNumber,
            purchasedAt: $purchasedAt,
            currency: $currency,
            lines: $lines,
            subtotal: round($subtotal, 2),
            taxTotal: round($taxTotal, 2),
            total: round($total, 2),
            meta: [
                'version' => $version,
                'uuid' => $uuid,
                'serie' => $serie,
                'folio' => $folio,
                'tipo_comprobante' => $this->attribute($root, 'TipoDeComprobante'),
                'metodo_pago' => $this->attribute($root, 'MetodoPago'),
                'forma_pago' => $this->attribute($root, 'FormaPago'),
                'moneda' => $currency,
                'emisor_rfc' => $rfc,
                'emisor_nombre' => $supplierName,
                'total_impuestos_trasladados' => $totalTrasladados,
                'total_impuestos_retenidos' => $totalRetenidos,
            ],
        );
    }

    private function attribute(DOMElement $element, string $name): ?string
    {
        if (! $element->hasAttribute($name)) {
            return null;
        }

        $value = trim($element->getAttribute($name));

        return $value === '' ? null : $value;
    }

    private function lineTaxRate(DOMXPath $xpath, DOMElement $concept): ?float
    {
        $transfers = $xpath->query(
            './*[local-name()="Impuestos"]/*[local-name()="Traslados"]/*[local-name()="Traslado"]',
            $concept
        );

        if ($transfers === false || $transfers->length === 0) {
            return null;
        }

        $rate = 0.0;
        $found = false;

        foreach ($transfers as $transfer) {
            if (! $transfer instanceof DOMElement) {
                continue;
            }

            $quota = $this->attribute($transfer, 'TasaOCuota');

            if ($quota !== null) {
                $rate += ((float) $quota) * 100;
                $found = true;

                continue;
            }

            $base = (float) ($this->attribute($transfer, 'Base') ?? 0);
            $amount = (float) ($this->attribute($transfer, 'Importe') ?? 0);

            if ($base > 0 && $amount > 0) {
                $rate += ($amount / $base) * 100;
                $found = true;
            }
        }

        return $found ? $rate : null;
    }
}
