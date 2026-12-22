<?php

namespace App\Services\Reports;

use App\Enums\CashSessionStatus;
use App\Enums\SaleStatus;
use App\Models\CashSession;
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
            ->selectRaw('COUNT(*) as sales_count, COALESCE(SUM(subtotal), 0) as subtotal, COALESCE(SUM(discount_total), 0) as discount_total, COALESCE(SUM(tax_total), 0) as tax_total, COALESCE(SUM(total), 0) as total, COALESCE(SUM(tip_amount), 0) as tip_total')
            ->first();
        $needsReviewCount = $this->salesQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->where('status', SaleStatus::NeedsReview->value)
            ->count();
        $returnsRow = $this->creditNotesQuery($tenantId, $startUtc, $endUtc, $branchId)
            ->selectRaw('COUNT(*) as returns_count, COALESCE(SUM(subtotal), 0) as subtotal, COALESCE(SUM(tax_total), 0) as tax_total, COALESCE(SUM(total), 0) as total')
            ->first();

        $salesCount = (int) ($salesRow->sales_count ?? 0);
        $subtotal = round((float) ($salesRow->subtotal ?? 0), 2);
        $discountTotal = round((float) ($salesRow->discount_total ?? 0), 2);
        $taxTotal = round((float) ($salesRow->tax_total ?? 0), 2);
        $grossSales = round((float) ($salesRow->total ?? 0), 2);
        $tipTotal = round((float) ($salesRow->tip_total ?? 0), 2);

        $returnsCount = (int) ($returnsRow->returns_count ?? 0);
        $returnsSubtotal = round((float) ($returnsRow->subtotal ?? 0), 2);
        $returnsTaxTotal = round((float) ($returnsRow->tax_total ?? 0), 2);
        $returnsTotal = round((float) ($returnsRow->total ?? 0), 2);

        $netSubtotal = round($subtotal - $returnsSubtotal, 2);
        $netSales = round($grossSales - $returnsTotal, 2);
        $salesCost = round($this->salesCost($tenantId, $startUtc, $endUtc, $branchId), 2);
        $returnsCost = round($this->returnsCost($tenantId, $startUtc, $endUtc, $branchId), 2);
        $netCost = round($salesCost - $returnsCost, 2);
        $grossProfit = round($netSubtotal - $netCost, 2);
        $margin = $netSubtotal > 0 ? round(($grossProfit / $netSubtotal) * 100, 2) : 0.0;
        $averageTicket = $salesCount > 0 ? round($grossSales / $salesCount, 2) : 0.0;

        $cashSessions = $this->cashSessionReport($tenantId, $startUtc, $endUtc, $branchId);

        return [
            'summary' => [
                'sales_count' => $salesCount,
                'sales_needs_review_count' => $needsReviewCount,
                'subtotal' => $this->money($subtotal),
                'discount_total' => $this->money($discountTotal),
                'tax_total' => $this->money($taxTotal),
                'gross_sales' => $this->money($grossSales),
                'tip_total' => $this->money($tipTotal),
                'returns_count' => $returnsCount,
                'returns_subtotal' => $this->money($returnsSubtotal),
                'returns_tax_total' => $this->money($returnsTaxTotal),
                'returns_total' => $this->money($returnsTotal),
                'net_subtotal' => $this->money($netSubtotal),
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
            ->selectRaw('sales.cashier_uuid as cashier_uuid, MAX(sales.cashier_name) as cashier_name, COUNT(*) as sales_count, COALESCE(SUM(sales.subtotal), 0) as subtotal, COALESCE(SUM(sales.discount_total), 0) as discount_total, COALESCE(SUM(sales.total), 0) as gross_sales, COALESCE(SUM(sales.tip_amount), 0) as tip_total')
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
