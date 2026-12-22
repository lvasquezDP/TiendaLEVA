<?php

namespace App\Http\Controllers\Tenant;

use App\Models\Branch;
use App\Models\Tenant;
use App\Services\Billing\PlanAccess;
use App\Services\Reports\ReportCsvExporter;
use App\Services\Reports\ReportService;
use App\Services\Reports\ReportSpreadsheetExporter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends TenantController
{
    public function index(Request $request, ReportService $reportService, PlanAccess $planAccess): Response
    {
        $tenant = $this->tenant();
        $filters = $this->filters($request, $tenant);
        $report = $reportService->build($tenant, $filters);
        $advancedEnabled = $planAccess->hasFeature($tenant, 'advanced_reports');

        if (! $advancedEnabled) {
            $report['inventory'] = [
                'summary' => [
                    'products_count' => 0,
                    'total_units' => '0.000',
                    'total_value' => '0.00',
                    'low_stock_count' => 0,
                    'cogs_net' => '0.00',
                    'rotation' => '0.00',
                ],
                'rows' => [],
            ];
            $report['purchases'] = [
                'summary' => [
                    'purchases_count' => 0,
                    'received_count' => 0,
                    'draft_count' => 0,
                    'canceled_count' => 0,
                    'suppliers_count' => 0,
                    'received_subtotal' => '0.00',
                    'received_tax_total' => '0.00',
                    'received_total' => '0.00',
                    'received_paid_total' => '0.00',
                    'received_balance_total' => '0.00',
                    'draft_total' => '0.00',
                    'canceled_total' => '0.00',
                    'accounts_payable_total' => '0.00',
                    'payments_period_count' => 0,
                    'payments_period_total' => '0.00',
                ],
                'suppliers' => [],
                'rows' => [],
                'payments' => [],
            ];
        }

        $branches = $tenant->branches()
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('tenant/reports/index', [
            'report' => $report,
            'advancedEnabled' => $advancedEnabled,
            'branches' => $branches
                ->map(fn (Branch $branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                ])
                ->values(),
            'filters' => $filters,
        ]);
    }

    public function export(
        Request $request,
        string $section,
        string $format = 'csv',
        ?ReportService $reportService = null,
        ?ReportCsvExporter $exporter = null,
        ?ReportSpreadsheetExporter $spreadsheet = null,
        ?PlanAccess $planAccess = null,
    ): StreamedResponse|HttpResponse {
        abort_unless(in_array($section, ReportCsvExporter::SECTIONS, true), 404);
        abort_unless(in_array($format, ['csv', 'xls'], true), 404);

        $tenant = $this->tenant();
        $planAccess ??= app(PlanAccess::class);

        abort_unless(
            $planAccess->hasFeature($tenant, 'advanced_reports'),
            403,
            'Los reportes avanzados y las exportaciones no están incluidos en tu paquete actual.',
        );

        $reportService ??= app(ReportService::class);
        $exporter ??= app(ReportCsvExporter::class);
        $spreadsheet ??= app(ReportSpreadsheetExporter::class);

        $filters = $this->filters($request, $tenant);
        $report = $reportService->build($tenant, $filters);
        $export = $exporter->export($report, $section);

        abort_if($export === null, 404);

        $baseName = 'reporte-'.$section.'-'.$filters['from'].'-a-'.$filters['to'];

        if ($format === 'xls') {
            $contents = $spreadsheet->render($export['headers'], $export['rows']);

            return response($contents, 200, [
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$baseName.'.xls"',
            ]);
        }

        return response()->streamDownload(function () use ($export): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $export['headers'], ',', '"', '');

            foreach ($export['rows'] as $row) {
                fputcsv($output, $row, ',', '"', '');
            }

            fclose($output);
        }, $baseName.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{from: string, to: string, branch_id: int|null}
     */
    private function filters(Request $request, Tenant $tenant): array
    {
        $timezone = $tenant->timezone ?: (string) config('app.timezone', 'UTC');
        $today = Carbon::now($timezone);
        $from = $this->parseDate($request->query('from'))?->toDateString()
            ?? $today->copy()->startOfMonth()->toDateString();
        $to = $this->parseDate($request->query('to'))?->toDateString()
            ?? $today->toDateString();
        $branchId = $request->integer('branch_id');

        if ($branchId <= 0 || ! $tenant->branches()->whereKey($branchId)->exists()) {
            $branchId = null;
        }

        return [
            'from' => $from,
            'to' => $to,
            'branch_id' => $branchId,
        ];
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! Carbon::hasFormat($value, 'Y-m-d')) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value, (string) config('app.timezone', 'UTC'))->startOfDay();
    }
}
