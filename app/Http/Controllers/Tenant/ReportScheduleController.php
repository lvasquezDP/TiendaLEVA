<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\MembershipRole;
use App\Http\Requests\Tenant\SaveReportScheduleRequest;
use App\Models\ReportSchedule;
use App\Models\ReportScheduleRun;
use App\Services\Reports\ReportScheduleManager;
use App\Services\Reports\ReportScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ReportScheduleController extends TenantController
{
    public function index(): Response
    {
        $tenant = $this->tenant();

        $schedules = $tenant->reportSchedules()
            ->with(['branch:id,name', 'latestRun'])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (ReportSchedule $schedule): array => [
                'id' => $schedule->id,
                'name' => $schedule->name,
                'enabled' => $schedule->enabled,
                'frequency' => $schedule->frequency,
                'frequency_label' => ReportSchedule::frequencyLabel($schedule->frequency),
                'weekday' => $schedule->weekday,
                'weekday_label' => ReportSchedule::weekdayLabel($schedule->weekday),
                'day_of_month' => $schedule->day_of_month,
                'send_time' => $schedule->send_time,
                'branch_id' => $schedule->branch_id,
                'branch_name' => $schedule->branch?->name,
                'include_owners' => $schedule->include_owners,
                'recipients' => $schedule->recipients ?? [],
                'content_mode' => $schedule->content_mode,
                'sections' => $schedule->sections ?? [],
                'formats' => $schedule->formats ?? [],
                'last_run' => $schedule->latestRun !== null ? $this->runPayload($schedule->latestRun) : null,
            ]);

        $recentRuns = ReportScheduleRun::query()
            ->with('schedule:id,name')
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (ReportScheduleRun $run): array => $this->runPayload($run, $run->schedule?->name));

        $owners = $tenant->memberships()
            ->where('role', MembershipRole::Owner->value)
            ->with('user:id,name,email')
            ->get()
            ->map(fn ($membership): array => [
                'name' => $membership->user?->name,
                'email' => $membership->user?->email,
            ])
            ->filter(fn (array $owner): bool => is_string($owner['email']) && $owner['email'] !== '')
            ->values();

        return Inertia::render('tenant/reports/schedule', [
            'schedules' => $schedules,
            'branches' => $tenant->branches()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                ]),
            'options' => [
                'frequencies' => ReportSchedule::frequencyLabels(),
                'weekdays' => ReportSchedule::weekdayLabels(),
                'sections' => ReportScheduleService::SECTION_LABELS,
                'formats' => [
                    'csv' => 'CSV (UTF-8)',
                    'xls' => 'Excel (.xls)',
                ],
            ],
            'owners' => $owners,
            'recentRuns' => $recentRuns,
            'timezone' => $tenant->timezone,
        ]);
    }

    public function store(SaveReportScheduleRequest $request, ReportScheduleManager $manager): RedirectResponse
    {
        $manager->create($this->tenant(), $request->validated());

        return to_route('tenant.reports.schedule.index')
            ->with('success', 'Reporte programado creado.');
    }

    public function update(
        SaveReportScheduleRequest $request,
        ReportSchedule $reportSchedule,
        ReportScheduleManager $manager,
    ): RedirectResponse {
        $manager->update($reportSchedule, $request->validated());

        return to_route('tenant.reports.schedule.index')
            ->with('success', 'Reporte programado actualizado.');
    }

    public function destroy(ReportSchedule $reportSchedule): RedirectResponse
    {
        $name = $reportSchedule->name;
        $reportSchedule->delete();

        return to_route('tenant.reports.schedule.index')
            ->with('success', "Reporte programado \"{$name}\" eliminado.");
    }

    public function test(ReportSchedule $reportSchedule, ReportScheduleService $scheduleService): RedirectResponse
    {
        try {
            $run = $scheduleService->sendTest($reportSchedule);
            $count = count($run->recipients ?? []);

            return back()->with(
                'success',
                'Reporte de prueba en cola para '.$count.' '.($count === 1 ? 'destinatario.' : 'destinatarios.'),
            );
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first()
                ?? 'No se pudo preparar el envío de prueba.';

            return back()->with('error', (string) $message);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'No se pudo preparar el reporte de prueba.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function runPayload(ReportScheduleRun $run, ?string $scheduleName = null): array
    {
        return [
            'id' => $run->id,
            'kind' => $run->kind,
            'schedule_name' => $scheduleName,
            'period_from' => $run->period_from?->toDateString(),
            'period_to' => $run->period_to?->toDateString(),
            'recipients_count' => count($run->recipients ?? []),
            'formats' => $run->formats ?? [],
            'status' => $run->status,
            'status_label' => $run->status === ReportScheduleRun::STATUS_QUEUED ? 'En cola' : 'Error',
            'error' => $run->error,
            'created_at' => $run->created_at?->toIso8601String(),
        ];
    }
}
