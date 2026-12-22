<?php

namespace App\Services\Reports;

use App\Mail\ScheduledReportMail;
use App\Models\ReportSchedule;
use App\Models\ReportScheduleRun;
use App\Models\Tenant;
use App\Services\Billing\PlanAccess;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class ReportScheduleService
{
    /**
     * @var array<string, string>
     */
    public const SECTION_LABELS = [
        'summary' => 'Resumen y utilidad',
        'daily_sales' => 'Ventas por día',
        'payment_methods' => 'Métodos de pago',
        'products' => 'Top productos',
        'cashiers' => 'Ventas por cajero',
        'cash_sessions' => 'Cierres de caja',
        'inventory' => 'Inventario valorizado',
        'purchases' => 'Compras del periodo',
        'suppliers' => 'Compras por proveedor',
        'purchase_payments' => 'Pagos a proveedores',
    ];

    public function __construct(
        private readonly ReportService $reportService,
        private readonly ReportCsvExporter $csvExporter,
        private readonly ReportSpreadsheetExporter $spreadsheetExporter,
        private readonly PlanAccess $planAccess,
    ) {}

    /**
     * @return list<string>
     */
    public function ownerEmails(Tenant $tenant): array
    {
        return $tenant->memberships()
            ->where('role', 'owner')
            ->with('user:id,email')
            ->get()
            ->map(fn ($membership): string => strtolower(trim((string) ($membership->user?->email ?? ''))))
            ->filter(fn (string $email): bool => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function resolveRecipients(ReportSchedule $schedule): array
    {
        $schedule->loadMissing('tenant');
        $emails = collect($schedule->recipients ?? [])
            ->filter(fn ($email): bool => is_string($email))
            ->map(fn (string $email): string => strtolower(trim($email)));

        if ($schedule->include_owners && $schedule->tenant !== null) {
            $emails = $emails->merge($this->ownerEmails($schedule->tenant));
        }

        return $emails
            ->filter(fn (string $email): bool => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values()
            ->all();
    }

    public function isDue(ReportSchedule $schedule, Carbon $localNow): bool
    {
        if (! $schedule->enabled) {
            return false;
        }

        if ($schedule->send_time > $localNow->format('H:i')) {
            return false;
        }

        return match ($schedule->frequency) {
            ReportSchedule::FREQUENCY_DAILY => true,
            ReportSchedule::FREQUENCY_WEEKLY => (int) $schedule->weekday === $localNow->dayOfWeekIso,
            ReportSchedule::FREQUENCY_MONTHLY => (int) $schedule->day_of_month === $localNow->day,
            default => false,
        };
    }

    /**
     * @return array{from: string, to: string, label: string, key: string}
     */
    public function periodFor(string $frequency, Carbon $localNow): array
    {
        $today = $localNow->copy()->startOfDay();

        if ($frequency === ReportSchedule::FREQUENCY_DAILY) {
            $from = $today->copy()->subDay();
            $to = $from->copy();
            $label = 'Día '.$from->format('Y-m-d');
        } elseif ($frequency === ReportSchedule::FREQUENCY_WEEKLY) {
            $from = $today->copy()->startOfWeek(Carbon::MONDAY)->subWeek();
            $to = $from->copy()->addDays(6);
            $label = 'Semana '.$from->format('Y-m-d').' a '.$to->format('Y-m-d');
        } else {
            $from = $today->copy()->startOfMonth()->subMonthNoOverflow();
            $to = $from->copy()->endOfMonth();
            $label = 'Mes '.$from->format('Y-m');
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'label' => $label,
            'key' => $from->toDateString().'|'.$to->toDateString(),
        ];
    }

    public function sendScheduled(ReportSchedule $schedule, Carbon $localNow): ?ReportScheduleRun
    {
        return $this->send($schedule, $localNow, false);
    }

    public function sendTest(ReportSchedule $schedule): ReportScheduleRun
    {
        $schedule->loadMissing('tenant');
        $timezone = $schedule->tenant?->timezone ?: (string) config('app.timezone', 'UTC');
        $run = $this->send($schedule, Carbon::now($timezone), true);

        if ($run === null) {
            throw ValidationException::withMessages([
                'recipients' => 'No se pudo preparar el envío de prueba.',
            ]);
        }

        return $run;
    }

    private function send(ReportSchedule $schedule, Carbon $localNow, bool $test): ?ReportScheduleRun
    {
        $schedule->loadMissing('tenant');
        $tenant = $schedule->tenant;

        if ($tenant === null) {
            return null;
        }

        if (! $this->planAccess->hasFeature($tenant, 'scheduled_reports')) {
            return null;
        }

        $recipients = $this->resolveRecipients($schedule);

        if ($recipients === []) {
            if ($test) {
                throw ValidationException::withMessages([
                    'recipients' => 'Agrega al menos un destinatario o activa el envío a dueños.',
                ]);
            }

            return null;
        }

        $period = $this->periodFor($schedule->frequency, $localNow);
        $sections = $this->sectionsFor($schedule);
        $formats = $this->formatsFor($schedule);
        $context = app(TenantContext::class);
        $previousTenant = $context->get();
        $context->set($tenant);
        $run = null;

        try {
            if ($test) {
                $run = ReportScheduleRun::query()->create([
                    'tenant_id' => $tenant->id,
                    'report_schedule_id' => $schedule->id,
                    'kind' => 'test',
                    'period_from' => $period['from'],
                    'period_to' => $period['to'],
                    'period_key' => null,
                    'recipients' => $recipients,
                    'formats' => $formats,
                    'sections' => $sections,
                    'status' => ReportScheduleRun::STATUS_QUEUED,
                    'error' => null,
                ]);
            } else {
                $run = DB::transaction(function () use ($schedule, $tenant, $period, $recipients, $formats, $sections): ?ReportScheduleRun {
                    $locked = ReportSchedule::withoutGlobalScope('tenant')
                        ->whereKey($schedule->id)
                        ->lockForUpdate()
                        ->first();

                    if ($locked === null) {
                        return null;
                    }

                    $existing = ReportScheduleRun::withoutGlobalScope('tenant')
                        ->where('report_schedule_id', $schedule->id)
                        ->where('period_key', $period['key'])
                        ->first();

                    if ($existing !== null) {
                        return null;
                    }

                    return ReportScheduleRun::withoutGlobalScope('tenant')->create([
                        'tenant_id' => $tenant->id,
                        'report_schedule_id' => $schedule->id,
                        'kind' => 'scheduled',
                        'period_from' => $period['from'],
                        'period_to' => $period['to'],
                        'period_key' => $period['key'],
                        'recipients' => $recipients,
                        'formats' => $formats,
                        'sections' => $sections,
                        'status' => ReportScheduleRun::STATUS_QUEUED,
                        'error' => null,
                    ]);
                });

                if ($run === null) {
                    return null;
                }
            }

            try {
                $attachments = $this->buildAttachments($tenant, $schedule, $period, $sections, $formats);

                foreach ($recipients as $email) {
                    Mail::to($email)->queue(new ScheduledReportMail(
                        tenant: $tenant,
                        scheduleName: $schedule->name,
                        periodLabel: $period['label'],
                        periodFrom: $period['from'],
                        periodTo: $period['to'],
                        attachmentsData: $attachments,
                        isTest: $test,
                    ));
                }
            } catch (Throwable $exception) {
                $run->update([
                    'status' => ReportScheduleRun::STATUS_FAILED,
                    'error' => mb_substr($exception->getMessage(), 0, 1000),
                ]);

                throw $exception;
            }

            return $run->fresh();
        } finally {
            if ($previousTenant !== null) {
                $context->set($previousTenant);
            } else {
                $context->forget();
            }
        }
    }

    /**
     * @return list<string>
     */
    private function sectionsFor(ReportSchedule $schedule): array
    {
        if ($schedule->content_mode === ReportSchedule::MODE_ALL) {
            return ReportCsvExporter::SECTIONS;
        }

        $selected = collect($schedule->sections ?? [])
            ->filter(fn ($section): bool => is_string($section) && array_key_exists($section, self::SECTION_LABELS))
            ->unique()
            ->values()
            ->all();

        return $selected !== [] ? $selected : ['summary'];
    }

    /**
     * @return list<string>
     */
    private function formatsFor(ReportSchedule $schedule): array
    {
        $formats = collect($schedule->formats ?? [])
            ->filter(fn ($format): bool => in_array($format, ['csv', 'xls'], true))
            ->unique()
            ->values()
            ->all();

        return $formats !== [] ? $formats : ['xls'];
    }

    /**
     * @param  array{from: string, to: string, label: string, key: string}  $period
     * @param  list<string>  $sections
     * @param  list<string>  $formats
     * @return list<array{filename: string, content: string, mime: string}>
     */
    private function buildAttachments(
        Tenant $tenant,
        ReportSchedule $schedule,
        array $period,
        array $sections,
        array $formats,
    ): array {
        $report = $this->reportService->build($tenant, [
            'from' => $period['from'],
            'to' => $period['to'],
            'branch_id' => $schedule->branch_id,
        ]);
        $exports = [];
        $attachments = [];

        foreach ($sections as $section) {
            $export = $this->csvExporter->export($report, $section);

            if ($export === null) {
                continue;
            }

            $exports[$section] = $export;

            if (in_array('csv', $formats, true)) {
                $attachments[] = [
                    'filename' => 'reporte-'.$section.'-'.$period['from'].'-a-'.$period['to'].'.csv',
                    'content' => $this->csvExporter->render($export['headers'], $export['rows']),
                    'mime' => 'text/csv; charset=UTF-8',
                ];
            }
        }

        if (in_array('xls', $formats, true) && $exports !== []) {
            $sheets = [];

            foreach ($exports as $section => $export) {
                $sheets[] = [
                    'name' => self::sectionLabel($section),
                    'headers' => $export['headers'],
                    'rows' => $export['rows'],
                ];
            }

            $attachments[] = [
                'filename' => 'reporte-programado-'.$period['from'].'-a-'.$period['to'].'.xls',
                'content' => $this->spreadsheetExporter->renderSheets($sheets),
                'mime' => 'application/vnd.ms-excel; charset=UTF-8',
            ];
        }

        return $attachments;
    }

    public static function sectionLabel(string $section): string
    {
        return self::SECTION_LABELS[$section] ?? $section;
    }
}
