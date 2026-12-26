<?php

namespace App\Services\Reports;

class ReportCsvExporter
{
    /**
     * @var list<string>
     */
    public const SECTIONS = [
        'summary',
        'daily_sales',
        'payment_methods',
        'products',
        'cashiers',
        'cash_sessions',
        'inventory',
        'purchases',
        'suppliers',
        'purchase_payments',
    ];

    /**
     * @param  array<string, mixed>  $report
     * @return array{headers: list<string>, rows: list<list<mixed>>}|null
     */
    public function export(array $report, string $section): ?array
    {
        return match ($section) {
            'summary' => $this->summary($report),
            'daily_sales' => $this->dailySales($report),
            'payment_methods' => $this->paymentMethods($report),
            'products' => $this->products($report),
            'cashiers' => $this->cashiers($report),
            'cash_sessions' => $this->cashSessions($report),
            'inventory' => $this->inventory($report),
            'purchases' => $this->purchases($report),
            'suppliers' => $this->suppliers($report),
            'purchase_payments' => $this->purchasePayments($report),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    private function summary(array $report): array
    {
        $summary = $report['summary'];

        return [
            'headers' => ['Métrica', 'Valor'],
            'rows' => [
                ['Ventas registradas', $summary['sales_count']],
                ['Ventas por revisar', $summary['sales_needs_review_count']],
                ['Subtotal vendido', $summary['subtotal']],
                ['Descuentos', $summary['discount_total']],
                ['Impuestos', $summary['tax_total']],
                ['Total vendido', $summary['gross_sales']],
                ['Propinas', $summary['tip_total']],
                ['Ajustes a la cuenta', $summary['adjustment_total']],
                ['Devoluciones (cantidad)', $summary['returns_count']],
                ['Subtotal devoluciones', $summary['returns_subtotal']],
                ['Impuestos devoluciones', $summary['returns_tax_total']],
                ['Ajustes en devoluciones', $summary['returns_adjustment_total']],
                ['Total devoluciones', $summary['returns_total']],
                ['Subtotal neto', $summary['net_subtotal']],
                ['Ajuste neto', $summary['net_adjustment']],
                ['Ventas netas', $summary['net_sales']],
                ['Costo de ventas', $summary['cost_total']],
                ['Costo de devoluciones', $summary['returns_cost_total']],
                ['Costo neto', $summary['net_cost']],
                ['Utilidad bruta', $summary['gross_profit']],
                ['Margen %', $summary['margin_percent']],
                ['Ticket promedio', $summary['average_ticket']],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    private function dailySales(array $report): array
    {
        return [
            'headers' => ['Fecha', 'Ventas', 'Ventas brutas', 'Devoluciones', 'Ventas netas'],
            'rows' => array_map(fn (array $row): array => [
                $row['date'],
                $row['sales_count'],
                $row['gross_sales'],
                $row['returns_total'],
                $row['net_sales'],
            ], $report['daily_sales']),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    private function paymentMethods(array $report): array
    {
        return [
            'headers' => ['Método', 'Cobrado', 'Reembolsado', 'Neto'],
            'rows' => array_map(fn (array $row): array => [
                $this->text($row['label']),
                $row['collected'],
                $row['refunded'],
                $row['net'],
            ], $report['payment_methods']),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    private function products(array $report): array
    {
        return [
            'headers' => ['Producto', 'SKU', 'Cantidad vendida', 'Cantidad devuelta', 'Cantidad neta', 'Ingresos netos', 'Costo neto', 'Utilidad'],
            'rows' => array_map(fn (array $row): array => [
                $this->text($row['product_name']),
                $this->text($row['sku'] ?? ''),
                $row['quantity_sold'],
                $row['quantity_returned'],
                $row['net_quantity'],
                $row['net_revenue'],
                $row['net_cost'],
                $row['profit'],
            ], $report['products']['rows']),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    private function cashiers(array $report): array
    {
        return [
            'headers' => ['Cajero', 'Ventas', 'Subtotal', 'Descuentos', 'Bruto', 'Propinas', 'Ajustes', 'Devoluciones', 'Total devuelto', 'Neto', 'Ticket promedio'],
            'rows' => array_map(fn (array $row): array => [
                $this->text($row['cashier_name']),
                $row['sales_count'],
                $row['subtotal'],
                $row['discount_total'],
                $row['gross_sales'],
                $row['tip_total'],
                $row['adjustment_total'],
                $row['returns_count'],
                $row['returns_total'],
                $row['net_sales'],
                $row['average_ticket'],
            ], $report['cashiers']),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    private function cashSessions(array $report): array
    {
        return [
            'headers' => ['Sesión', 'Estado', 'Terminal', 'Sucursal', 'Cajero apertura', 'Cajero cierre', 'Apertura', 'Cierre', 'Fondo', 'Esperado', 'Contado', 'Diferencia'],
            'rows' => array_map(fn (array $row): array => [
                'Caja #'.$row['id'],
                $this->text($row['status_label']),
                $this->text($row['device'] ?? ''),
                $this->text($row['branch'] ?? ''),
                $this->text($row['opened_by'] ?? ''),
                $this->text($row['closed_by'] ?? ''),
                $row['opened_at'] ?? '',
                $row['closed_at'] ?? '',
                $row['opening_amount'],
                $row['expected_amount'],
                $row['counted_amount'] ?? '',
                $row['difference'] ?? '',
            ], $report['cash_sessions']['rows']),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    private function inventory(array $report): array
    {
        return [
            'headers' => ['Producto', 'SKU', 'Cantidad', 'Costo unitario', 'Valor', 'Almacenes', 'Alertas stock bajo'],
            'rows' => array_map(fn (array $row): array => [
                $this->text($row['product_name']),
                $this->text($row['sku'] ?? ''),
                $row['quantity'],
                $row['unit_cost'],
                $row['value'],
                $row['warehouses_count'],
                $row['low_stock_count'],
            ], $report['inventory']['rows']),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    private function purchases(array $report): array
    {
        return [
            'headers' => ['Fecha', 'Documento', 'Proveedor', 'Almacén', 'Estado', 'Subtotal', 'Impuestos', 'Total', 'Pagado', 'Saldo', 'Estado pago', 'Recibida'],
            'rows' => array_map(fn (array $row): array => [
                $row['purchased_at'],
                $this->text($row['document_number'] ?? ''),
                $this->text($row['supplier']),
                $this->text($row['warehouse']),
                $this->text($row['status_label']),
                $row['subtotal'],
                $row['tax_total'],
                $row['total'],
                $row['paid_total'],
                $row['balance_total'],
                $this->text($row['payment_status_label']),
                $row['received_at'] ?? '',
            ], $report['purchases']['rows']),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    private function suppliers(array $report): array
    {
        return [
            'headers' => ['Proveedor', 'Compras', 'Recibidas', 'Borradores', 'Canceladas', 'Subtotal recibido', 'Impuestos recibidos', 'Total recibido', 'Pagado', 'Saldo pendiente', 'Total borradores', 'Total canceladas', 'Última compra'],
            'rows' => array_map(fn (array $row): array => [
                $this->text($row['supplier_name']),
                $row['purchases_count'],
                $row['received_count'],
                $row['draft_count'],
                $row['canceled_count'],
                $row['received_subtotal'],
                $row['received_tax_total'],
                $row['received_total'],
                $row['received_paid_total'],
                $row['received_balance_total'],
                $row['draft_total'],
                $row['canceled_total'],
                $row['last_purchase_at'],
            ], $report['purchases']['suppliers']),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    private function purchasePayments(array $report): array
    {
        return [
            'headers' => ['Fecha pago', 'Compra', 'Documento', 'Proveedor', 'Almacén', 'Método', 'Referencia', 'Monto', 'Registró', 'Notas'],
            'rows' => array_map(fn (array $row): array => [
                $row['paid_at'],
                'Compra #'.$row['purchase_id'],
                $this->text($row['document_number'] ?? ''),
                $this->text($row['supplier']),
                $this->text($row['warehouse']),
                $this->text($row['method_label']),
                $this->text($row['reference'] ?? ''),
                $row['amount'],
                $this->text($row['created_by'] ?? ''),
                $this->text($row['notes'] ?? ''),
            ], $report['purchases']['payments']),
        ];
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     */
    public function render(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            return '';
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $headers, ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '');
        }

        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        return $contents !== false ? $contents : '';
    }

    private function text(mixed $value): string
    {
        $text = (string) ($value ?? '');

        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }
}
