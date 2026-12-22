<?php

namespace App\Services\Pos;

use App\Enums\CashSessionStatus;
use App\Models\CashSession;
use App\Models\PosDevice;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CashSessionManager
{
    public function __construct(private readonly PosCashierResolver $cashierResolver) {}

    /**
     * @param  array<int, array<string, mixed>>  $events
     * @return array<string, mixed>
     */
    public function push(PosDevice $device, array $events): array
    {
        $results = [];

        foreach ($events as $event) {
            $results[] = $this->pushEvent($device, $event);
        }

        return [
            'api_version' => '1',
            'server_time' => now()->toIso8601String(),
            'results' => $results,
        ];
    }

    /**
     * Importe esperado en caja: fondo inicial + pagos en efectivo de las ventas
     * de la sesión. En el futuro los movimientos manuales de efectivo
     * (retiros/depósitos/ajustes) se sumarán aquí.
     */
    public function expectedAmount(CashSession $session): float
    {
        $cashSales = (float) DB::table('sale_payments')
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sales.tenant_id', $session->tenant_id)
            ->where('sales.cash_session_id', $session->id)
            ->where('sale_payments.method', 'cash')
            ->sum('sale_payments.amount');

        $cashRefunds = (float) DB::table('credit_notes')
            ->where('tenant_id', $session->tenant_id)
            ->where('cash_session_id', $session->id)
            ->where('refund_method', 'cash')
            ->sum('refund_amount');

        return round((float) $session->opening_amount + $cashSales - $cashRefunds, 2);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private function pushEvent(PosDevice $device, array $event): array
    {
        $uuid = Str::lower(trim((string) ($event['uuid'] ?? '')));
        $type = trim((string) ($event['type'] ?? ''));

        if ($type === 'opened') {
            return $this->openSession($device, $uuid, $event);
        }

        if ($type === 'closed') {
            return $this->closeSession($device, $uuid, $event);
        }

        return $this->result($uuid, $type, 'rejected', null, ['El tipo de evento de caja no es válido.']);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private function openSession(PosDevice $device, string $uuid, array $event): array
    {
        $existing = CashSession::query()->where('uuid', $uuid)->first();

        if ($existing !== null) {
            if ((int) $existing->pos_device_id !== (int) $device->id) {
                return $this->result($uuid, 'opened', 'rejected', null, ['La sesión de caja pertenece a otra terminal.']);
            }

            return $this->result($uuid, 'opened', 'duplicate', $this->loadRelations($existing));
        }

        $openingAmount = $event['opening_amount'] ?? null;

        if (! is_numeric($openingAmount) || (float) $openingAmount < 0) {
            return $this->result($uuid, 'opened', 'rejected', null, ['El fondo inicial debe ser un número mayor o igual a cero.']);
        }

        $cashier = null;

        if (isset($event['cashier_uuid']) && trim((string) $event['cashier_uuid']) !== '') {
            $cashier = $this->cashierResolver->resolve((int) $device->tenant_id, $event['cashier_uuid']);

            if ($cashier === null) {
                return $this->result($uuid, 'opened', 'rejected', null, ['El cajero no existe o no puede operar el POS en esta tienda.']);
            }
        }

        try {
            $openedAt = isset($event['opened_at']) && $event['opened_at'] !== null
                ? Carbon::parse((string) $event['opened_at'])->setTimezone((string) config('app.timezone', 'UTC'))
                : now();
        } catch (Throwable) {
            return $this->result($uuid, 'opened', 'rejected', null, ['La fecha de apertura no es válida.']);
        }

        try {
            $session = DB::transaction(function () use ($device, $uuid, $openingAmount, $openedAt, $cashier): CashSession {
                $hasOpen = CashSession::query()
                    ->where('pos_device_id', $device->id)
                    ->where('status', CashSessionStatus::Open->value)
                    ->lockForUpdate()
                    ->exists();

                if ($hasOpen) {
                    throw ValidationException::withMessages([
                        'session' => 'Ya hay una sesión de caja abierta para esta terminal.',
                    ]);
                }

                return CashSession::query()->create([
                    'tenant_id' => $device->tenant_id,
                    'uuid' => $uuid,
                    'branch_id' => $device->branch_id,
                    'warehouse_id' => $device->warehouse_id,
                    'pos_device_id' => $device->id,
                    'opened_by_membership_id' => $cashier?->id,
                    'opened_by_uuid' => $cashier?->uuid,
                    'opened_by_name' => $cashier?->user?->name,
                    'status' => CashSessionStatus::Open,
                    'opening_amount' => number_format((float) $openingAmount, 2, '.', ''),
                    'opened_at' => $openedAt,
                ]);
            });
        } catch (ValidationException $exception) {
            return $this->result($uuid, 'opened', 'rejected', null, collect($exception->errors())->flatten()->values()->all());
        }

        return $this->result($uuid, 'opened', 'accepted', $this->loadRelations($session));
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private function closeSession(PosDevice $device, string $uuid, array $event): array
    {
        $existing = CashSession::query()
            ->where('uuid', $uuid)
            ->where('pos_device_id', $device->id)
            ->first();

        if ($existing === null) {
            return $this->result($uuid, 'closed', 'rejected', null, ['La sesión de caja no existe para esta terminal.']);
        }

        if ($existing->status === CashSessionStatus::Closed) {
            return $this->result($uuid, 'closed', 'duplicate', $this->loadRelations($existing));
        }

        $countedAmount = $event['counted_amount'] ?? null;

        if (! is_numeric($countedAmount) || (float) $countedAmount < 0) {
            return $this->result($uuid, 'closed', 'rejected', null, ['El efectivo contado debe ser un número mayor o igual a cero.']);
        }

        $cashier = null;

        if (isset($event['cashier_uuid']) && trim((string) $event['cashier_uuid']) !== '') {
            $cashier = $this->cashierResolver->resolve((int) $device->tenant_id, $event['cashier_uuid']);

            if ($cashier === null) {
                return $this->result($uuid, 'closed', 'rejected', null, ['El cajero no existe o no puede operar el POS en esta tienda.']);
            }
        }

        try {
            $closedAt = isset($event['closed_at']) && $event['closed_at'] !== null
                ? Carbon::parse((string) $event['closed_at'])->setTimezone((string) config('app.timezone', 'UTC'))
                : now();
        } catch (Throwable) {
            return $this->result($uuid, 'closed', 'rejected', null, ['La fecha de cierre no es válida.']);
        }

        $notes = isset($event['notes']) && trim((string) $event['notes']) !== ''
            ? mb_substr(trim((string) $event['notes']), 0, 1000)
            : null;

        try {
            $session = DB::transaction(function () use ($uuid, $countedAmount, $closedAt, $notes, $cashier): CashSession {
                $session = CashSession::query()
                    ->where('uuid', $uuid)
                    ->lockForUpdate()
                    ->firstOrFail();

                $expected = $this->expectedAmount($session);
                $counted = round((float) $countedAmount, 2);

                $session->update([
                    'status' => CashSessionStatus::Closed,
                    'expected_amount' => number_format($expected, 2, '.', ''),
                    'counted_amount' => number_format($counted, 2, '.', ''),
                    'difference' => number_format(round($counted - $expected, 2), 2, '.', ''),
                    'closed_by_membership_id' => $cashier?->id,
                    'closed_by_uuid' => $cashier?->uuid,
                    'closed_by_name' => $cashier?->user?->name,
                    'closed_at' => $closedAt,
                    'notes' => $notes,
                ]);

                return $session;
            });
        } catch (Throwable) {
            return $this->result($uuid, 'closed', 'rejected', null, ['No se pudo cerrar la sesión de caja.']);
        }

        return $this->result($uuid, 'closed', 'accepted', $this->loadRelations($session));
    }

    private function loadRelations(CashSession $session): CashSession
    {
        return $session->fresh(['branch', 'warehouse', 'posDevice']);
    }

    /**
     * @param  array<int, string>  $errors
     * @return array<string, mixed>
     */
    private function result(string $uuid, string $type, string $status, ?CashSession $session, array $errors = []): array
    {
        return [
            'uuid' => $uuid,
            'type' => $type,
            'status' => $status,
            'session' => $session !== null ? $this->sessionPayload($session) : null,
            'errors' => $errors,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sessionPayload(CashSession $session): array
    {
        $session->loadMissing(['branch', 'warehouse', 'posDevice']);
        $expected = $session->status === CashSessionStatus::Closed
            ? (float) $session->expected_amount
            : $this->expectedAmount($session);

        return [
            'uuid' => $session->uuid,
            'status' => $session->status->value,
            'status_label' => $session->status->label(),
            'branch_uuid' => $session->branch?->uuid,
            'warehouse_uuid' => $session->warehouse?->uuid,
            'device_uuid' => $session->posDevice?->uuid,
            'opening_amount' => (string) $session->opening_amount,
            'expected_amount' => number_format($expected, 2, '.', ''),
            'counted_amount' => $session->counted_amount !== null ? (string) $session->counted_amount : null,
            'difference' => $session->difference !== null ? (string) $session->difference : null,
            'opened_at' => $session->opened_at?->toIso8601String(),
            'closed_at' => $session->closed_at?->toIso8601String(),
            'opened_by' => $session->opened_by_uuid !== null
                ? ['uuid' => $session->opened_by_uuid, 'name' => $session->opened_by_name]
                : null,
            'closed_by' => $session->closed_by_uuid !== null
                ? ['uuid' => $session->closed_by_uuid, 'name' => $session->closed_by_name]
                : null,
            'notes' => $session->notes,
        ];
    }
}
