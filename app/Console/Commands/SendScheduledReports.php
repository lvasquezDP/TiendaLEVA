<?php

namespace App\Console\Commands;

use App\Models\ReportSchedule;
use App\Services\Reports\ReportScheduleService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

class SendScheduledReports extends Command
{
    protected $signature = 'reports:send-scheduled';

    protected $description = 'Envía los reportes programados cuya fecha y hora ya vencieron';

    public function handle(ReportScheduleService $scheduleService): int
    {
        $schedules = ReportSchedule::withoutGlobalScope('tenant')
            ->where('enabled', true)
            ->with('tenant')
            ->orderBy('id')
            ->get();
        $sent = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($schedules as $schedule) {
            $tenant = $schedule->tenant;

            if ($tenant === null || $tenant->status !== 'active') {
                $skipped++;

                continue;
            }

            $timezone = $tenant->timezone ?: (string) config('app.timezone', 'UTC');
            $localNow = Carbon::now($timezone);

            if (! $scheduleService->isDue($schedule, $localNow)) {
                $skipped++;

                continue;
            }

            try {
                $run = $scheduleService->sendScheduled($schedule, $localNow);

                if ($run === null) {
                    $skipped++;

                    continue;
                }

                if ($run->status === 'queued') {
                    $sent++;
                } else {
                    $failed++;
                }
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $this->info("Reportes programados: {$sent} enviados, {$skipped} omitidos, {$failed} con error.");

        return self::SUCCESS;
    }
}
