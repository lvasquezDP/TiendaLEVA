<?php

namespace App\Services\Reports;

use App\Models\ReportSchedule;
use App\Models\Tenant;

class ReportScheduleManager
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Tenant $tenant, array $data): ReportSchedule
    {
        return $tenant->reportSchedules()->create($this->normalize($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ReportSchedule $schedule, array $data): ReportSchedule
    {
        $schedule->update($this->normalize($data));

        return $schedule->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $frequency = in_array($data['frequency'] ?? null, ReportSchedule::FREQUENCIES, true)
            ? (string) $data['frequency']
            : ReportSchedule::FREQUENCY_MONTHLY;
        $contentMode = ($data['content_mode'] ?? null) === ReportSchedule::MODE_CUSTOM
            ? ReportSchedule::MODE_CUSTOM
            : ReportSchedule::MODE_ALL;
        $validSections = array_keys(ReportScheduleService::SECTION_LABELS);
        $sections = $contentMode === ReportSchedule::MODE_CUSTOM
            ? collect($data['sections'] ?? [])
                ->filter(fn ($section): bool => is_string($section) && in_array($section, $validSections, true))
                ->unique()
                ->values()
                ->all()
            : [];
        $formats = collect($data['formats'] ?? [])
            ->filter(fn ($format): bool => in_array($format, ['csv', 'xls'], true))
            ->unique()
            ->values()
            ->all();
        $recipients = collect($data['recipients'] ?? [])
            ->filter(fn ($email): bool => is_string($email))
            ->map(fn (string $email): string => strtolower(trim($email)))
            ->filter(fn (string $email): bool => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values()
            ->all();
        $branchId = isset($data['branch_id']) && $data['branch_id'] !== null && $data['branch_id'] !== ''
            ? (int) $data['branch_id']
            : null;

        return [
            'name' => trim((string) ($data['name'] ?? '')),
            'enabled' => (bool) ($data['enabled'] ?? false),
            'frequency' => $frequency,
            'weekday' => $frequency === ReportSchedule::FREQUENCY_WEEKLY ? (int) ($data['weekday'] ?? 1) : null,
            'day_of_month' => $frequency === ReportSchedule::FREQUENCY_MONTHLY ? (int) ($data['day_of_month'] ?? 1) : null,
            'send_time' => (string) ($data['send_time'] ?? '08:00'),
            'branch_id' => $branchId,
            'include_owners' => (bool) ($data['include_owners'] ?? false),
            'recipients' => $recipients,
            'content_mode' => $contentMode,
            'sections' => $sections,
            'formats' => $formats !== [] ? $formats : ['xls'],
        ];
    }
}
