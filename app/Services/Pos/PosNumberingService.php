<?php

namespace App\Services\Pos;

use App\Models\PosDevice;
use App\Models\PosNumberRange;
use App\Models\PosNumberSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PosNumberingService
{
    public function defaultSeries(): string
    {
        return Str::upper(trim((string) config('pos.numbering_series', 'POS'))) ?: 'POS';
    }

    public function defaultRangeSize(): int
    {
        return max(1, (int) config('pos.numbering_range_size', 100));
    }

    public function maxRangeSize(): int
    {
        return max($this->defaultRangeSize(), (int) config('pos.numbering_max_range_size', 1000));
    }

    /**
     * @return array{series: string, start: int, end: int, size: int}
     */
    public function claimRange(PosDevice $device, ?string $series = null, ?int $size = null): array
    {
        $series = Str::upper(trim($series ?? $this->defaultSeries()));

        if ($series === '' || preg_match('/^[A-Z0-9-]{1,10}$/', $series) !== 1) {
            throw ValidationException::withMessages([
                'series' => 'La serie debe tener entre 1 y 10 caracteres (letras, números o guiones).',
            ]);
        }

        $size = $size ?? $this->defaultRangeSize();

        if ($size < 1 || $size > $this->maxRangeSize()) {
            throw ValidationException::withMessages([
                'size' => 'El tamaño del rango debe estar entre 1 y '.$this->maxRangeSize().'.',
            ]);
        }

        return DB::transaction(function () use ($device, $series, $size): array {
            $sequence = PosNumberSequence::query()
                ->where('tenant_id', $device->tenant_id)
                ->where('series', $series)
                ->lockForUpdate()
                ->first();

            if ($sequence === null) {
                $sequence = PosNumberSequence::query()->create([
                    'tenant_id' => $device->tenant_id,
                    'series' => $series,
                    'last_number' => 0,
                ]);
            }

            $start = $sequence->last_number + 1;
            $end = $start + $size - 1;

            $sequence->update(['last_number' => $end]);

            PosNumberRange::query()->create([
                'tenant_id' => $device->tenant_id,
                'pos_device_id' => $device->id,
                'series' => $series,
                'start_number' => $start,
                'end_number' => $end,
            ]);

            return [
                'series' => $series,
                'start' => $start,
                'end' => $end,
                'size' => $size,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function deviceInfo(PosDevice $device): array
    {
        return [
            'default_series' => $this->defaultSeries(),
            'default_range_size' => $this->defaultRangeSize(),
            'max_range_size' => $this->maxRangeSize(),
            'claim_endpoint' => '/api/pos/sync/numbering/claim',
            'ranges' => $device->numberRanges()
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (PosNumberRange $range): array => [
                    'series' => $range->series,
                    'start' => $range->start_number,
                    'end' => $range->end_number,
                ])
                ->values()
                ->all(),
        ];
    }
}
