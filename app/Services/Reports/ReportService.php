<?php

namespace App\Services\Reports;

use App\Enums\CashSessionStatus;
use App\Enums\PurchaseStatus;
use App\Enums\SaleStatus;
use App\Models\CashSession;
use App\Models\PurchasePayment;
use App\Models\Tenant;
use App\Services\Pos\CashSessionManager;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReportService
{
    public function __construct(private readonly CashSessionManager $cashSessionManager) {}

    /**
     * @param  array{from: string, to: string, branch_id: int|null}  $filters
     * @return array<string, mixed>
     */
    public function build(Tenant $tenant, array $filters): array
    {
        $timezone = $tenant->timezone ?: (string) config('app.timezone', 'UTC');
        $from = Carbon::createFromFormat('Y-m-d', $filters['from'], $timezone)->startOfDay();
        $to = Carbon::createFromFormat('Y-m-d', $filters['to'], $timezone)->endOfDay();
        $startUtc = $from->copy()->utc();
        $endUtc = $to->copy()->utc();
        $branchId = $filters['branch_id'] ?? null;
        $tenantId = (int) $tenant->id;

        $salesRow = $this->salesQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->selectRaw('COUNT(*) as sales_count, COALESCE(SUM(subtotal), 0) as subtotal, COALESCE(SUM(discount_total), 0) as discount_total, COALESCE(SUM(tax_total), 0) as tax_total, COALESCE(SUM(total), 0) as total, COALESCE(SUM(tip_amount), 0) as tip_total, COALESCE(SUM(adjustment_amount), 0) as adjustment_total')
            ->first();
        $needsReviewCount = $this->salesQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->where('status', SaleStatus::NeedsReview->value)
            ->count();
        $returnsRow = $this->creditNotesQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->selectRaw('COUNT(*) as returns_count, COALESCE(SUM(subtotal), 0) as subtotal, COALESCE(SUM(tax_total), 0) as tax_total, COALESCE(SUM(total), 0) as total, COALESCE(SUM(adjustment_amount), 0) as adjustment_total')
            ->first();

        $salesCount = (int) ($salesRow->sales_count ?? 0);
        $subtotal = round((float) ($salesRow->subtotal ?? 0), 2);
        $discountTotal = round((float) ($salesRow->discount_total ?? 0), 2);
        $taxTotal = round((float) ($salesRow->tax_total ?? 0), 2);
        $grossSales = round((float) ($salesRow->total ?? 0), 2);
        $tipTotal = round((float) ($salesRow->tip_total ?? 0), 2);
        $adjustmentTotal = round((float) ($salesRow->adjustment_total ?? 0), 2);

        $returnsCount = (int) ($returnsRow->returns_count ?? 0);
        $returnsSubtotal = round((float) ($returnsRow->subtotal ?? 0), 2);
        $returnsTaxTotal = round((float) ($returnsRow->tax_total ?? 0), 2);
        $returnsTotal = round((float) ($returnsRow->total ?? 0), 2);
        $returnsAdjustmentTotal = round((float) ($returnsRow->adjustment_total ?? 0), 2);

        $netSubtotal = round($subtotal - $returnsSubtotal, 2);
        $netAdjustment = round($adjustmentTotal - $returnsAdjustmentTotal, 2);
        $netSales = round($grossSales - $returnsTotal, 2);
        $salesCost = round($this->salesCost($tenantId, $startUtc, $endUtc, $branchId), 2);
        $returnsCost = round($this->returnsCost($tenantId, $startUtc, $endUtc, $branchId), 2);
        $netCost = round($salesCost - $returnsCost, 2);
        $grossProfit = round($netSubtotal + $netAdjustment - $netCost, 2);
        $marginBase = round($netSubtotal + $netAdjustment, 2);
        $margin = $marginBase > 0 ? round(($grossProfit / $marginBase) * 100, 2) : 0.0;
        $averageTicket = $salesCount > 0 ? round($grossSales / $salesCount, 2) : 0.0;

        $cashSessions = $this->cashSessionReport($tenantId, $startUtc, $endUtc, $branchId);
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        return [
            'summary' => [
                'sales_count' => $salesCount,
                'sales_needs_review_count' => $needsReviewCount,
                'subtotal' => $this->money($subtotal),
                'discount_total' => $this->money($discountTotal),
                'tax_total' => $this->money($taxTotal),
                'gross_sales' => $this->money($grossSales),
                'tip_total' => $this->money($tipTotal),
                'adjustment_total' => $this->money($adjustmentTotal),
                'returns_count' => $returnsCount,
                'returns_subtotal' => $this->money($returnsSubtotal),
                'returns_tax_total' => $this->money($returnsTaxTotal),
                'returns_total' => $this->money($returnsTotal),
                'returns_adjustment_total' => $this->money($returnsAdjustmentTotal),
                'net_subtotal' => $this->money($netSubtotal),
                'net_adjustment' => $this->money($netAdjustment),
                'net_sales' => $this->money($netSales),
                'cost_total' => $this->money($salesCost),
                'returns_cost_total' => $this->money($returnsCost),
                'net_cost' => $this->money($netCost),
                'gross_profit' => $this->money($grossProfit),
                'margin_percent' => $this->percent($margin),
                'average_ticket' => $this->money($averageTicket),
            ],
            'daily_sales' => $this->dailySales($tenantId, $startUtc, $endUtc, $branchId, $timezone),
            'payment_methods' => $this->paymentMethods($tenantId, $startUtc, $endUtc, $branchId),
            'products' => $this->products($tenantId, $startUtc, $endUtc, $branchId),
            'cashiers' => $this->cashiers($tenantId, $startUtc, $endUtc, $branchId),
            'cash_sessions' => $cashSessions,
            'inventory' => $this->inventoryReport($tenantId, $branchId, $netCost),
            'purchases' => $this->purchasesReport($tenantId, $fromDate, $toDate, $branchId),
        ];
    }

    private function salesQuery(int $tenantId, Carbon $startUtc, Carbon $endUtc, ?int $branchId): Builder
    {
        return DB::table('sales')
            ->where('sales.tenant_id', $tenantId)
            ->whereBetween('sales.sold_at', [$startUtc, $endUtc])
            ->when($branchId !== null, fn (Builder $query): Builder => $query->where('sales.branch_id', $branchId));
    }

    private function creditNotesQuery(int $tenantId, Carbon $startUtc, Carbon $endUtc, ?int $branchId): Builder
    {
        return DB::table('credit_notes')
            ->where('credit_notes.tenant_id', $tenantId)
            ->whereBetween('credit_notes.returned_at', [$startUtc, $endUtc])
            ->when($branchId !== null, fn (Builder $query): Builder => $query->where('credit_notes.branch_id', $branchId));
    }

    private function saleItemsQuery(int $tenantId, Carbon $startUtc, Carbon $endUtc, ?int $branchId): Builder
    {
        return DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sale_items.tenant_id', $tenantId)
            ->where('sales.tenant_id', $tenantId)
            ->whereBetween('sales.sold_at', [$startUtc, $endUtc])
            ->when($branchId !== null, fn (Builder $query): Builder => $query->where('sales.branch_id', $branchId));
    }

    private function creditNoteItemsQuery(int $tenantId, Carbon $startUtc, Carbon $endUtc, ?int $branchId): Builder
    {
        return DB::table('credit_note_items')
            ->join('credit_notes', 'credit_notes.id', '=', 'credit_note_items.credit_note_id')
            ->join('sale_items', 'sale_items.id', '=', 'credit_note_items.sale_item_id')
            ->where('credit_note_items.tenant_id', $tenantId)
            ->where('credit_notes.tenant_id', $tenantId)
            ->where('sale_items.tenant_id', $tenantId)
            ->whereBetween('credit_notes.returned_at', [$startUtc, $endUtc])
            ->when($branchId !== null, fn (Builder $query): Builder => $query->where('credit_notes.branch_id', $branchId));
    }

    private function salesCost(int $tenantId, Carbon $startUtc, Carbon $endUtc, ?int $branchId): float
    {
        return (float) ($this->saleItemsQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->selectRaw('COALESCE(SUM(sale_items.quantity * sale_items.unit_cost), 0) as value')
            ->value('value') ?? 0);
    }

    private function returnsCost(int $tenantId, Carbon $startUtc, Carbon $endUtc, ?int $branchId): float
    {
        return (float) ($this->creditNoteItemsQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->selectRaw('COALESCE(SUM(credit_note_items.quantity * sale_items.unit_cost), 0) as value')
            ->value('value') ?? 0);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function dailySales(int $tenantId, Carbon $startUtc, Carbon $endUtc, ?int $branchId, string $timezone): array
    {
        $appTimezone = (string) config('app.timezone', 'UTC');
        $daily = [];

        $salesRows = $this->salesQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->select(['sales.sold_at', 'sales.total'])
            ->get();

        foreach ($salesRows as $row) {
            $date = Carbon::parse((string) $row->sold_at, $appTimezone)->setTimezone($timezone)->toDateString();
            $daily[$date] ??= ['sales_count' => 0, 'gross_sales' => 0.0, 'returns_total' => 0.0];
            $daily[$date]['sales_count']++;
            $daily[$date]['gross_sales'] += (float) $row->total;
        }

        $returnRows = $this->creditNotesQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->select(['credit_notes.returned_at', 'credit_notes.total'])
            ->get();

        foreach ($returnRows as $row) {
            $date = Carbon::parse((string) $row->returned_at, $appTimezone)->setTimezone($timezone)->toDateString();
            $daily[$date] ??= ['sales_count' => 0, 'gross_sales' => 0.0, 'returns_total' => 0.0];
            $daily[$date]['returns_total'] += (float) $row->total;
        }

        ksort($daily);

        $result = [];

        foreach ($daily as $date => $values) {
            $grossSales = round($values['gross_sales'], 2);
            $returnsTotal = round($values['returns_total'], 2);

            $result[] = [
                'date' => (string) $date,
                'sales_count' => $values['sales_count'],
                'gross_sales' => $this->money($grossSales),
                'returns_total' => $this->money($returnsTotal),
                'net_sales' => $this->money($grossSales - $returnsTotal),
            ];
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function paymentMethods(int $tenantId, Carbon $startUtc, Carbon $endUtc, ?int $branchId): array
    {
        $collectedRows = DB::table('sale_payments')
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sale_payments.tenant_id', $tenantId)
            ->where('sales.tenant_id', $tenantId)
            ->whereBetween('sales.sold_at', [$startUtc, $endUtc])
            ->when($branchId !== null, fn (Builder $query): Builder => $query->where('sales.branch_id', $branchId))
            ->selectRaw('LOWER(TRIM(sale_payments.method)) as method, COALESCE(SUM(sale_payments.amount), 0) as total')
            ->groupByRaw('LOWER(TRIM(sale_payments.method))')
            ->get();

        $refundRows = $this->creditNotesQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->selectRaw('LOWER(TRIM(credit_notes.refund_method)) as method, COALESCE(SUM(credit_notes.refund_amount), 0) as total')
            ->groupByRaw('LOWER(TRIM(credit_notes.refund_method))')
            ->get();

        $methods = [];

        foreach ($collectedRows as $row) {
            $method = strtolower(trim((string) $row->method)) ?: 'other';
            $methods[$method] ??= ['method' => $method, 'collected' => 0.0, 'refunded' => 0.0];
            $methods[$method]['collected'] += (float) $row->total;
        }

        foreach ($refundRows as $row) {
            $method = strtolower(trim((string) $row->method)) ?: 'other';
            $methods[$method] ??= ['method' => $method, 'collected' => 0.0, 'refunded' => 0.0];
            $methods[$method]['refunded'] += (float) $row->total;
        }

        $order = ['cash' => 0, 'card' => 1, 'transfer' => 2];

        uksort($methods, function (string $left, string $right) use ($order): int {
            return ($order[$left] ?? 99) <=> ($order[$right] ?? 99) ?: strcmp($left, $right);
        });

        $result = [];

        foreach ($methods as $method => $values) {
            $result[] = [
                'method' => $method,
                'label' => $this->paymentMethodLabel($method),
                'collected' => $this->money($values['collected']),
                'refunded' => $this->money($values['refunded']),
                'net' => $this->money($values['collected'] - $values['refunded']),
            ];
        }

        return $result;
    }

    /**
     * @return array{total_count: int, rows: list<array<string, mixed>>}
     */
    private function products(int $tenantId, Carbon $startUtc, Carbon $endUtc, ?int $branchId): array
    {
        $soldRows = $this->saleItemsQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->selectRaw('sale_items.product_uuid as product_uuid, MAX(sale_items.product_name) as product_name, MAX(sale_items.sku) as sku, COALESCE(SUM(sale_items.quantity), 0) as quantity_sold, COALESCE(SUM(sale_items.line_subtotal), 0) as revenue, COALESCE(SUM(sale_items.quantity * sale_items.unit_cost), 0) as cost')
            ->groupBy('sale_items.product_uuid')
            ->get();

        $returnedRows = $this->creditNoteItemsQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->selectRaw('credit_note_items.product_uuid as product_uuid, MAX(credit_note_items.product_name) as product_name, MAX(credit_note_items.sku) as sku, COALESCE(SUM(credit_note_items.quantity), 0) as quantity_returned, COALESCE(SUM(credit_note_items.line_subtotal), 0) as revenue, COALESCE(SUM(credit_note_items.quantity * sale_items.unit_cost), 0) as cost')
            ->groupBy('credit_note_items.product_uuid')
            ->get();

        $rows = [];

        foreach ($soldRows as $row) {
            $key = (string) $row->product_uuid;
            $rows[$key] = [
                'product_uuid' => $key,
                'product_name' => (string) ($row->product_name ?? ''),
                'sku' => $row->sku !== null ? (string) $row->sku : null,
                'quantity_sold' => (float) $row->quantity_sold,
                'sold_revenue' => (float) $row->revenue,
                'sold_cost' => (float) $row->cost,
                'quantity_returned' => 0.0,
                'returns_revenue' => 0.0,
                'returns_cost' => 0.0,
            ];
        }

        foreach ($returnedRows as $row) {
            $key = (string) $row->product_uuid;

            if (! isset($rows[$key])) {
                $rows[$key] = [
                    'product_uuid' => $key,
                    'product_name' => (string) ($row->product_name ?? ''),
                    'sku' => $row->sku !== null ? (string) $row->sku : null,
                    'quantity_sold' => 0.0,
                    'sold_revenue' => 0.0,
                    'sold_cost' => 0.0,
                    'quantity_returned' => 0.0,
                    'returns_revenue' => 0.0,
                    'returns_cost' => 0.0,
                ];
            } elseif ($rows[$key]['product_name'] === '' && (string) ($row->product_name ?? '') !== '') {
                $rows[$key]['product_name'] = (string) $row->product_name;
                $rows[$key]['sku'] = $row->sku !== null ? (string) $row->sku : $rows[$key]['sku'];
            }

            $rows[$key]['quantity_returned'] += (float) $row->quantity_returned;
            $rows[$key]['returns_revenue'] += (float) $row->revenue;
            $rows[$key]['returns_cost'] += (float) $row->cost;
        }

        $products = [];

        foreach ($rows as $row) {
            $netQuantity = round($row['quantity_sold'] - $row['quantity_returned'], 3);
            $netRevenue = round($row['sold_revenue'] - $row['returns_revenue'], 2);
            $netCost = round($row['sold_cost'] - $row['returns_cost'], 2);

            $products[] = [
                'product_uuid' => $row['product_uuid'],
                'product_name' => $row['product_name'] !== '' ? $row['product_name'] : 'Producto',
                'sku' => $row['sku'],
                'quantity_sold' => $this->quantity($row['quantity_sold']),
                'quantity_returned' => $this->quantity($row['quantity_returned']),
                'net_quantity' => $this->quantity($netQuantity),
                'net_revenue' => $this->money($netRevenue),
                'net_cost' => $this->money($netCost),
                'profit' => $this->money($netRevenue - $netCost),
            ];
        }

        usort($products, function (array $left, array $right): int {
            return (float) $right['net_revenue'] <=> (float) $left['net_revenue']
                ?: (float) $right['net_quantity'] <=> (float) $left['net_quantity']
                ?: strcmp((string) $left['product_name'], (string) $right['product_name']);
        });

        return [
            'total_count' => count($products),
            'rows' => array_slice($products, 0, 10),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cashiers(int $tenantId, Carbon $startUtc, Carbon $endUtc, ?int $branchId): array
    {
        $salesRows = $this->salesQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->selectRaw('sales.cashier_uuid as cashier_uuid, MAX(sales.cashier_name) as cashier_name, COUNT(*) as sales_count, COALESCE(SUM(sales.subtotal), 0) as subtotal, COALESCE(SUM(sales.discount_total), 0) as discount_total, COALESCE(SUM(sales.total), 0) as gross_sales, COALESCE(SUM(sales.tip_amount), 0) as tip_total, COALESCE(SUM(sales.adjustment_amount), 0) as adjustment_total')
            ->groupBy('sales.cashier_uuid')
            ->get();

        $returnRows = $this->creditNotesQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->selectRaw('credit_notes.cashier_uuid as cashier_uuid, MAX(credit_notes.cashier_name) as cashier_name, COUNT(*) as returns_count, COALESCE(SUM(credit_notes.total), 0) as returns_total')
            ->groupBy('credit_notes.cashier_uuid')
            ->get();

        $cashiers = [];

        foreach ($salesRows as $row) {
            $key = $row->cashier_uuid !== null && $row->cashier_uuid !== '' ? (string) $row->cashier_uuid : '';
            $cashiers[$key] = [
                'cashier_uuid' => $key !== '' ? $key : null,
                'cashier_name' => (string) ($row->cashier_name ?: 'Sin cajero'),
                'sales_count' => (int) $row->sales_count,
                'subtotal' => (float) $row->subtotal,
                'discount_total' => (float) $row->discount_total,
                'gross_sales' => (float) $row->gross_sales,
                'tip_total' => (float) $row->tip_total,
                'adjustment_total' => (float) $row->adjustment_total,
                'returns_count' => 0,
                'returns_total' => 0.0,
            ];
        }

        foreach ($returnRows as $row) {
            $key = $row->cashier_uuid !== null && $row->cashier_uuid !== '' ? (string) $row->cashier_uuid : '';

            if (! isset($cashiers[$key])) {
                $cashiers[$key] = [
                    'cashier_uuid' => $key !== '' ? $key : null,
                    'cashier_name' => (string) ($row->cashier_name ?: 'Sin cajero'),
                    'sales_count' => 0,
                    'subtotal' => 0.0,
                    'discount_total' => 0.0,
                    'gross_sales' => 0.0,
                    'tip_total' => 0.0,
                    'adjustment_total' => 0.0,
                    'returns_count' => 0,
                    'returns_total' => 0.0,
                ];
            } elseif ($cashiers[$key]['cashier_name'] === 'Sin cajero' && $row->cashier_name) {
                $cashiers[$key]['cashier_name'] = (string) $row->cashier_name;
            }

            $cashiers[$key]['returns_count'] += (int) $row->returns_count;
            $cashiers[$key]['returns_total'] += (float) $row->returns_total;
        }

        $result = [];

        foreach ($cashiers as $row) {
            $netSales = round($row['gross_sales'] - $row['returns_total'], 2);

            $result[] = [
                'cashier_uuid' => $row['cashier_uuid'],
                'cashier_name' => $row['cashier_name'],
                'sales_count' => $row['sales_count'],
                'subtotal' => $this->money($row['subtotal']),
                'discount_total' => $this->money($row['discount_total']),
                'gross_sales' => $this->money($row['gross_sales']),
                'tip_total' => $this->money($row['tip_total']),
                'adjustment_total' => $this->money($row['adjustment_total']),
                'returns_count' => $row['returns_count'],
                'returns_total' => $this->money($row['returns_total']),
                'net_sales' => $this->money($netSales),
                'average_ticket' => $this->money($row['sales_count'] > 0 ? $row['gross_sales'] / $row['sales_count'] : 0),
            ];
        }

        usort($result, function (array $left, array $right): int {
            return (float) $right['net_sales'] <=> (float) $left['net_sales']
                ?: (float) $right['gross_sales'] <=> (float) $left['gross_sales']
                ?: strcmp((string) $left['cashier_name'], (string) $right['cashier_name']);
        });

        return $result;
    }

    /**
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    private function cashSessionReport(int $tenantId, Carbon $startUtc, Carbon $endUtc, ?int $branchId): array
    {
        $sessions = CashSession::query()
            ->with(['posDevice:id,name', 'branch:id,name'])
            ->where('tenant_id', $tenantId)
            ->whereBetween('opened_at', [$startUtc, $endUtc])
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->get();

        $summary = [
            'sessions_count' => 0,
            'open_count' => 0,
            'closed_count' => 0,
            'difference_count' => 0,
            'opening_total' => 0.0,
            'expected_total' => 0.0,
            'counted_total' => 0.0,
            'difference_total' => 0.0,
        ];
        $rows = [];

        foreach ($sessions as $session) {
            $isClosed = $session->status === CashSessionStatus::Closed;
            $expected = $isClosed
                ? (float) ($session->expected_amount ?? 0)
                : $this->cashSessionManager->expectedAmount($session);
            $counted = $session->counted_amount !== null ? (float) $session->counted_amount : null;
            $difference = $session->difference !== null ? (float) $session->difference : null;
            $opening = (float) $session->opening_amount;

            $summary['sessions_count']++;
            $summary[$isClosed ? 'closed_count' : 'open_count']++;
            $summary['opening_total'] += $opening;
            $summary['expected_total'] += $expected;

            if ($counted !== null) {
                $summary['counted_total'] += $counted;
            }

            if ($difference !== null) {
                $summary['difference_total'] += $difference;

                if (abs($difference) > 0.005) {
                    $summary['difference_count']++;
                }
            }

            $rows[] = [
                'id' => $session->id,
                'status' => $session->status->value,
                'status_label' => $session->status->label(),
                'device' => $session->posDevice?->name,
                'branch' => $session->branch?->name,
                'opened_by' => $session->opened_by_name,
                'closed_by' => $session->closed_by_name,
                'opened_at' => $session->opened_at?->toIso8601String(),
                'closed_at' => $session->closed_at?->toIso8601String(),
                'opening_amount' => $this->money($opening),
                'expected_amount' => $this->money($expected),
                'counted_amount' => $counted !== null ? $this->money($counted) : null,
                'difference' => $difference !== null ? $this->money($difference) : null,
            ];
        }

        return [
            'summary' => [
                'sessions_count' => $summary['sessions_count'],
                'open_count' => $summary['open_count'],
                'closed_count' => $summary['closed_count'],
                'difference_count' => $summary['difference_count'],
                'opening_total' => $this->money($summary['opening_total']),
                'expected_total' => $this->money($summary['expected_total']),
                'counted_total' => $this->money($summary['counted_total']),
                'difference_total' => $this->money($summary['difference_total']),
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Valorización actual del inventario (stock × costo del producto) y una
     * rotación estimada del periodo: costo neto de ventas / valor actual.
     * No hay snapshots históricos de inventario, por lo que es una referencia.
     *
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    private function inventoryReport(int $tenantId, ?int $branchId, float $netCost): array
    {
        $stockRows = DB::table('stocks')
            ->join('products', 'products.id', '=', 'stocks.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'stocks.warehouse_id')
            ->where('stocks.tenant_id', $tenantId)
            ->where('products.tenant_id', $tenantId)
            ->where('warehouses.tenant_id', $tenantId)
            ->when($branchId !== null, fn (Builder $query): Builder => $query->where('warehouses.branch_id', $branchId))
            ->get([
                'stocks.product_id',
                'stocks.warehouse_id',
                'stocks.quantity',
                'stocks.min_quantity',
                'products.uuid as product_uuid',
                'products.name as product_name',
                'products.sku as sku',
                'products.cost as unit_cost',
            ]);

        $products = [];
        $lowStockCount = 0;

        foreach ($stockRows as $row) {
            $productId = (int) $row->product_id;
            $quantity = round((float) $row->quantity, 3);
            $minQuantity = round((float) $row->min_quantity, 3);

            if (! isset($products[$productId])) {
                $products[$productId] = [
                    'product_uuid' => (string) $row->product_uuid,
                    'product_name' => (string) $row->product_name,
                    'sku' => $row->sku !== null ? (string) $row->sku : null,
                    'quantity' => 0.0,
                    'unit_cost' => round((float) $row->unit_cost, 2),
                    'warehouses' => [],
                    'low_stock_count' => 0,
                ];
            }

            $products[$productId]['quantity'] = round($products[$productId]['quantity'] + $quantity, 3);
            $products[$productId]['warehouses'][(int) $row->warehouse_id] = true;

            if ($minQuantity > 0 && $quantity <= $minQuantity) {
                $products[$productId]['low_stock_count']++;
                $lowStockCount++;
            }
        }

        $rows = [];
        $totalUnits = 0.0;
        $totalValue = 0.0;

        foreach ($products as $product) {
            $quantity = round($product['quantity'], 3);
            $unitCost = round($product['unit_cost'], 2);
            $value = round($quantity * $unitCost, 2);
            $totalUnits = round($totalUnits + $quantity, 3);
            $totalValue = round($totalValue + $value, 2);

            $rows[] = [
                'product_uuid' => $product['product_uuid'],
                'product_name' => $product['product_name'],
                'sku' => $product['sku'],
                'quantity' => $this->quantity($quantity),
                'unit_cost' => $this->money($unitCost),
                'value' => $this->money($value),
                'warehouses_count' => count($product['warehouses']),
                'low_stock_count' => $product['low_stock_count'],
            ];
        }

        usort($rows, function (array $left, array $right): int {
            return (float) $right['value'] <=> (float) $left['value']
                ?: (float) $right['quantity'] <=> (float) $left['quantity']
                ?: strcmp((string) $left['product_name'], (string) $right['product_name']);
        });

        $rotation = $totalValue > 0 ? round($netCost / $totalValue, 2) : 0.0;

        return [
            'summary' => [
                'products_count' => count($rows),
                'total_units' => $this->quantity($totalUnits),
                'total_value' => $this->money($totalValue),
                'low_stock_count' => $lowStockCount,
                'cogs_net' => $this->money($netCost),
                'rotation' => number_format($rotation, 2, '.', ''),
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Compras del periodo (por fecha de compra) agrupadas por proveedor, con
     * pagos aplicados y saldo pendiente real. También lista los pagos realizados
     * dentro del rango por fecha de pago.
     *
     * @return array{summary: array<string, mixed>, suppliers: list<array<string, mixed>>, rows: list<array<string, mixed>>, payments: list<array<string, mixed>>}
     */
    private function purchasesReport(int $tenantId, string $fromDate, string $toDate, ?int $branchId): array
    {
        $rows = DB::table('purchases')
            ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->join('warehouses', 'warehouses.id', '=', 'purchases.warehouse_id')
            ->where('purchases.tenant_id', $tenantId)
            ->where('suppliers.tenant_id', $tenantId)
            ->where('warehouses.tenant_id', $tenantId)
            ->whereBetween('purchases.purchased_at', [$fromDate, $toDate])
            ->when($branchId !== null, fn (Builder $query): Builder => $query->where('warehouses.branch_id', $branchId))
            ->orderByDesc('purchases.purchased_at')
            ->orderByDesc('purchases.id')
            ->get([
                'purchases.id',
                'purchases.document_number',
                'purchases.purchased_at',
                'purchases.received_at',
                'purchases.status',
                'purchases.subtotal',
                'purchases.tax_total',
                'purchases.total',
                'suppliers.id as supplier_id',
                'suppliers.name as supplier_name',
                'warehouses.name as warehouse_name',
            ]);

        $purchaseIds = $rows->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $paidTotals = $purchaseIds === []
            ? collect()
            : DB::table('purchase_payments')
                ->where('tenant_id', $tenantId)
                ->whereIn('purchase_id', $purchaseIds)
                ->selectRaw('purchase_id, COALESCE(SUM(amount), 0) as paid_total')
                ->groupBy('purchase_id')
                ->pluck('paid_total', 'purchase_id');

        $appTimezone = (string) config('app.timezone', 'UTC');
        $summary = [
            'purchases_count' => 0,
            'received_count' => 0,
            'draft_count' => 0,
            'canceled_count' => 0,
            'suppliers_count' => 0,
            'received_subtotal' => 0.0,
            'received_tax_total' => 0.0,
            'received_total' => 0.0,
            'received_paid_total' => 0.0,
            'received_balance_total' => 0.0,
            'draft_total' => 0.0,
            'canceled_total' => 0.0,
        ];
        $suppliers = [];
        $purchaseRows = [];

        foreach ($rows as $row) {
            $status = (string) $row->status;
            $total = round((float) $row->total, 2);
            $subtotal = round((float) $row->subtotal, 2);
            $taxTotal = round((float) $row->tax_total, 2);
            $paid = round((float) ($paidTotals[$row->id] ?? 0), 2);
            $balance = round(max(0, $total - $paid), 2);
            $supplierId = (int) $row->supplier_id;
            $purchaseDate = Carbon::parse((string) $row->purchased_at, $appTimezone)->toDateString();

            if (! isset($suppliers[$supplierId])) {
                $suppliers[$supplierId] = [
                    'supplier_id' => $supplierId,
                    'supplier_name' => (string) $row->supplier_name,
                    'purchases_count' => 0,
                    'received_count' => 0,
                    'draft_count' => 0,
                    'canceled_count' => 0,
                    'received_subtotal' => 0.0,
                    'received_tax_total' => 0.0,
                    'received_total' => 0.0,
                    'received_paid_total' => 0.0,
                    'received_balance_total' => 0.0,
                    'draft_total' => 0.0,
                    'canceled_total' => 0.0,
                    'last_purchase_at' => $purchaseDate,
                ];
            }

            $summary['purchases_count']++;
            $summary['suppliers_count'] = count($suppliers);
            $suppliers[$supplierId]['purchases_count']++;
            $suppliers[$supplierId]['last_purchase_at'] = max($suppliers[$supplierId]['last_purchase_at'], $purchaseDate);

            if ($status === PurchaseStatus::Received->value) {
                $summary['received_count']++;
                $summary['received_subtotal'] = round($summary['received_subtotal'] + $subtotal, 2);
                $summary['received_tax_total'] = round($summary['received_tax_total'] + $taxTotal, 2);
                $summary['received_total'] = round($summary['received_total'] + $total, 2);
                $summary['received_paid_total'] = round($summary['received_paid_total'] + $paid, 2);
                $summary['received_balance_total'] = round($summary['received_balance_total'] + $balance, 2);

                $suppliers[$supplierId]['received_count']++;
                $suppliers[$supplierId]['received_subtotal'] = round($suppliers[$supplierId]['received_subtotal'] + $subtotal, 2);
                $suppliers[$supplierId]['received_tax_total'] = round($suppliers[$supplierId]['received_tax_total'] + $taxTotal, 2);
                $suppliers[$supplierId]['received_total'] = round($suppliers[$supplierId]['received_total'] + $total, 2);
                $suppliers[$supplierId]['received_paid_total'] = round($suppliers[$supplierId]['received_paid_total'] + $paid, 2);
                $suppliers[$supplierId]['received_balance_total'] = round($suppliers[$supplierId]['received_balance_total'] + $balance, 2);
            } elseif ($status === PurchaseStatus::Draft->value) {
                $summary['draft_count']++;
                $summary['draft_total'] = round($summary['draft_total'] + $total, 2);
                $suppliers[$supplierId]['draft_count']++;
                $suppliers[$supplierId]['draft_total'] = round($suppliers[$supplierId]['draft_total'] + $total, 2);
            } elseif ($status === PurchaseStatus::Canceled->value) {
                $summary['canceled_count']++;
                $summary['canceled_total'] = round($summary['canceled_total'] + $total, 2);
                $suppliers[$supplierId]['canceled_count']++;
                $suppliers[$supplierId]['canceled_total'] = round($suppliers[$supplierId]['canceled_total'] + $total, 2);
            }

            $paymentStatus = 'not_applicable';
            $paymentStatusLabel = 'No aplica';

            if ($status === PurchaseStatus::Received->value) {
                if ($balance < 0.005) {
                    $paymentStatus = 'paid';
                    $paymentStatusLabel = 'Pagada';
                } elseif ($paid > 0.005) {
                    $paymentStatus = 'partial';
                    $paymentStatusLabel = 'Pago parcial';
                } else {
                    $paymentStatus = 'pending';
                    $paymentStatusLabel = 'Pago pendiente';
                }
            }

            $purchaseRows[] = [
                'id' => (int) $row->id,
                'document_number' => $row->document_number !== null ? (string) $row->document_number : null,
                'purchased_at' => $purchaseDate,
                'received_at' => $row->received_at !== null
                    ? Carbon::parse((string) $row->received_at, $appTimezone)->toIso8601String()
                    : null,
                'supplier' => (string) $row->supplier_name,
                'warehouse' => (string) $row->warehouse_name,
                'status' => $status,
                'status_label' => PurchaseStatus::tryFrom($status)?->label() ?? $status,
                'subtotal' => $this->money($subtotal),
                'tax_total' => $this->money($taxTotal),
                'total' => $this->money($total),
                'paid_total' => $this->money($paid),
                'balance_total' => $this->money($balance),
                'payment_status' => $paymentStatus,
                'payment_status_label' => $paymentStatusLabel,
            ];
        }

        $supplierRows = [];

        foreach ($suppliers as $supplier) {
            $supplierRows[] = [
                'supplier_id' => $supplier['supplier_id'],
                'supplier_name' => $supplier['supplier_name'],
                'purchases_count' => $supplier['purchases_count'],
                'received_count' => $supplier['received_count'],
                'draft_count' => $supplier['draft_count'],
                'canceled_count' => $supplier['canceled_count'],
                'received_subtotal' => $this->money($supplier['received_subtotal']),
                'received_tax_total' => $this->money($supplier['received_tax_total']),
                'received_total' => $this->money($supplier['received_total']),
                'received_paid_total' => $this->money($supplier['received_paid_total']),
                'received_balance_total' => $this->money($supplier['received_balance_total']),
                'draft_total' => $this->money($supplier['draft_total']),
                'canceled_total' => $this->money($supplier['canceled_total']),
                'last_purchase_at' => $supplier['last_purchase_at'],
            ];
        }

        usort($supplierRows, function (array $left, array $right): int {
            return (float) $right['received_balance_total'] <=> (float) $left['received_balance_total']
                ?: (float) $right['received_total'] <=> (float) $left['received_total']
                ?: (int) $right['purchases_count'] <=> (int) $left['purchases_count']
                ?: strcmp((string) $left['supplier_name'], (string) $right['supplier_name']);
        });

        $paymentRows = DB::table('purchase_payments')
            ->join('purchases', 'purchases.id', '=', 'purchase_payments.purchase_id')
            ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->join('warehouses', 'warehouses.id', '=', 'purchases.warehouse_id')
            ->where('purchase_payments.tenant_id', $tenantId)
            ->where('purchases.tenant_id', $tenantId)
            ->where('suppliers.tenant_id', $tenantId)
            ->where('warehouses.tenant_id', $tenantId)
            ->whereBetween('purchase_payments.paid_at', [$fromDate, $toDate])
            ->when($branchId !== null, fn (Builder $query): Builder => $query->where('warehouses.branch_id', $branchId))
            ->orderByDesc('purchase_payments.paid_at')
            ->orderByDesc('purchase_payments.id')
            ->get([
                'purchase_payments.id',
                'purchase_payments.purchase_id',
                'purchase_payments.amount',
                'purchase_payments.method',
                'purchase_payments.reference',
                'purchase_payments.notes',
                'purchase_payments.paid_at',
                'purchase_payments.created_by_name',
                'purchases.document_number',
                'suppliers.name as supplier_name',
                'warehouses.name as warehouse_name',
            ]);

        $payments = [];
        $paymentsTotal = 0.0;

        foreach ($paymentRows as $payment) {
            $amount = round((float) $payment->amount, 2);
            $paymentsTotal = round($paymentsTotal + $amount, 2);

            $payments[] = [
                'id' => (int) $payment->id,
                'purchase_id' => (int) $payment->purchase_id,
                'document_number' => $payment->document_number !== null ? (string) $payment->document_number : null,
                'supplier' => (string) $payment->supplier_name,
                'warehouse' => (string) $payment->warehouse_name,
                'paid_at' => Carbon::parse((string) $payment->paid_at, $appTimezone)->toDateString(),
                'amount' => $this->money($amount),
                'method' => (string) $payment->method,
                'method_label' => PurchasePayment::methodLabel((string) $payment->method),
                'reference' => $payment->reference !== null ? (string) $payment->reference : null,
                'notes' => $payment->notes !== null ? (string) $payment->notes : null,
                'created_by' => $payment->created_by_name !== null ? (string) $payment->created_by_name : null,
            ];
        }

        return [
            'summary' => [
                'purchases_count' => $summary['purchases_count'],
                'received_count' => $summary['received_count'],
                'draft_count' => $summary['draft_count'],
                'canceled_count' => $summary['canceled_count'],
                'suppliers_count' => $summary['suppliers_count'],
                'received_subtotal' => $this->money($summary['received_subtotal']),
                'received_tax_total' => $this->money($summary['received_tax_total']),
                'received_total' => $this->money($summary['received_total']),
                'received_paid_total' => $this->money($summary['received_paid_total']),
                'received_balance_total' => $this->money($summary['received_balance_total']),
                'draft_total' => $this->money($summary['draft_total']),
                'canceled_total' => $this->money($summary['canceled_total']),
                'accounts_payable_total' => $this->money($summary['received_balance_total']),
                'payments_period_count' => count($payments),
                'payments_period_total' => $this->money($paymentsTotal),
            ],
            'suppliers' => $supplierRows,
            'rows' => $purchaseRows,
            'payments' => $payments,
        ];
    }

    private function paymentMethodLabel(string $method): string
    {
        return match ($method) {
            'cash' => 'Efectivo',
            'card' => 'Tarjeta',
            'transfer' => 'Transferencia',
            default => $method,
        };
    }

    private function money(float $value): string
    {
        return number_format(round($value, 2), 2, '.', '');
    }

    private function percent(float $value): string
    {
        return number_format(round($value, 2), 2, '.', '');
    }

    private function quantity(float $value): string
    {
        return number_format(round($value, 3), 3, '.', '');
    }
}
