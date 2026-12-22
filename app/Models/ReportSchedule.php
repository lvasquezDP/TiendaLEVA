<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReportSchedule extends Model
{
    use BelongsToTenant;

    public const FREQUENCY_DAILY = 'daily';

    public const FREQUENCY_WEEKLY = 'weekly';

    public const FREQUENCY_MONTHLY = 'monthly';

    public const FREQUENCIES = [
        self::FREQUENCY_DAILY,
        self::FREQUENCY_WEEKLY,
        self::FREQUENCY_MONTHLY,
    ];

    public const MODE_ALL = 'all';

    public const MODE_CUSTOM = 'custom';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'enabled',
        'frequency',
        'weekday',
        'day_of_month',
        'send_time',
        'branch_id',
        'include_owners',
        'recipients',
        'content_mode',
        'sections',
        'formats',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'include_owners' => 'boolean',
            'weekday' => 'integer',
            'day_of_month' => 'integer',
            'recipients' => 'array',
            'sections' => 'array',
            'formats' => 'array',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ReportScheduleRun::class);
    }

    public function latestRun(): HasOne
    {
        return $this->hasOne(ReportScheduleRun::class)->latestOfMany();
    }

    /**
     * @return array<string, string>
     */
    public static function frequencyLabels(): array
    {
        return [
            self::FREQUENCY_DAILY => 'Diario',
            self::FREQUENCY_WEEKLY => 'Semanal',
            self::FREQUENCY_MONTHLY => 'Mensual',
        ];
    }

    public static function frequencyLabel(string $frequency): string
    {
        return self::frequencyLabels()[$frequency] ?? $frequency;
    }

    /**
     * @return array<int, string>
     */
    public static function weekdayLabels(): array
    {
        return [
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sábado',
            7 => 'Domingo',
        ];
    }

    public static function weekdayLabel(?int $weekday): ?string
    {
        return $weekday !== null ? (self::weekdayLabels()[$weekday] ?? null) : null;
    }
}
