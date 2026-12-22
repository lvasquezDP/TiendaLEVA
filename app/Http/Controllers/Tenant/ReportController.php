<?php

namespace App\Http\Controllers\Tenant;

use App\Models\Branch;
use App\Services\Reports\ReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends TenantController
{
    public function index(Request $request, ReportService $reportService): Response
    {
        $tenant = $this->tenant();
        $timezone = $tenant->timezone ?: (string) config('app.timezone', 'UTC');
        $today = Carbon::now($timezone);
        $from = $this->parseDate($request->query('from'))?->toDateString()
            ?? $today->copy()->startOfMonth()->toDateString();
        $to = $this->parseDate($request->query('to'))?->toDateString()
            ?? $today->toDateString();
        $branchId = $request->integer('branch_id');

        $branches = $tenant->branches()
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($branchId <= 0 || ! $branches->contains('id', $branchId)) {
            $branchId = null;
        }

        return Inertia::render('tenant/reports/index', [
            'report' => $reportService->build($tenant, [
                'from' => $from,
                'to' => $to,
                'branch_id' => $branchId,
            ]),
            'branches' => $branches
                ->map(fn (Branch $branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                ])
                ->values(),
            'filters' => [
                'from' => $from,
                'to' => $to,
                'branch_id' => $branchId,
            ],
        ]);
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! Carbon::hasFormat($value, 'Y-m-d')) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value, (string) config('app.timezone', 'UTC'))->startOfDay();
    }
}
