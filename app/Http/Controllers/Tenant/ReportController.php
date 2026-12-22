<?php

namespace App\Http\Controllers\Tenant;

use App\Models\Branch;
use App\Models\Tenant;
use App\Services\Reports\ReportCsvExporter;
use App\Services\Reports\ReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends TenantController
{
    public function index(Request $request, ReportService $reportService): Response
    {
        $tenant = $this->tenant();
        $filters = $this->filters($request, $tenant);

        $branches = $tenant->branches()
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('tenant/reports/index', [
            'report' => $reportService->build($tenant, $filters),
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
        ReportService $reportService,
        ReportCsvExporter $exporter,
    ): StreamedResponse {
        abort_unless(in_array($section, ReportCsvExporter::SECTIONS, true), 404);

        $tenant = $this->tenant();
        $filters = $this->filters($request, $tenant);
        $report = $reportService->build($tenant, $filters);
        $export = $exporter->export($report, $section);

        abort_if($export === null, 404);

        $filename = 'reporte-'.$section.'-'.$filters['from'].'-a-'.$filters['to'].'.csv';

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
        }, $filename, [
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
