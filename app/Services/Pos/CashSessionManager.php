<?php

namespace App\Services\Pos;

use App\Enums\CashSessionStatus;
use App\Models\CashMovement;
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
     * de la sesión - devoluciones en efectivo + movimientos manuales
     * (depósitos, retiros y ajustes). Los retiros restan, los depósitos suman y
     * los ajustes usan el signo de su monto.
     */
    public function expectedAmount(CashSession $session): float
    {
        return round(
            (float) $session->opening_amount
            + $this->cashSalesNet($session)
            + $this->movementsNet($session),
            2,
        );
    }

    public function cashSalesNet(CashSession $session): float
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

        return round($cashSales - $cashRefunds, 2);
    }

    public function movementsNet(CashSession $session): float
    {
        $movements = DB::table('cash_movements')
            ->where('tenant_id', $session->tenant_id)
            ->where('cash_session_id', $session->id)
            ->get(['type', 'amount']);

        $net = 0.0;

        foreach ($movements as $movement) {
            $amount = round((float) $movement->amount, 2);

            $net += match ($movement->type) {
                CashMovement::TYPE_WITHDRAWAL => -abs($amount),
                CashMovement::TYPE_DEPOSIT => abs($amount),
                CashMovement::TYPE_ADJUSTMENT => $amount,
                default => 0.0,
            };
        }

        return round($net, 2);
    }

    /**
     * Aplica movimientos manuales de efectivo enviados por una terminal. El
     * UUID del movimiento es la clave de idempotencia; el cajero se valida con
     * PosCashierResolver y la sesión debe estar abierta y pertenecer a la
     * terminal autenticada.
     *
     * @param  array<int, array<string, mixed>>  $movements
     * @return array<string, mixed>
     */
    public function pushMovements(PosDevice $device, array $movements): array
    {
        $results = [];

        foreach ($movements as $movementData) {
            $results[] = $this->pushMovement($device, $movementData);
        }

        return [
            'api_version' => '1',
            'server_time' => now()->toIso8601String(),
            'results' => $results,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function pushMovement(PosDevice $device, array $data): array
    {
        $uuid = Str::lower(trim((string) ($data['uuid'] ?? '')));
        $type = Str::lower(trim((string) ($data['type'] ?? '')));
        $sessionUuid = Str::lower(trim((string) ($data['cash_session_uuid'] ?? '')));

        $existing = CashMovement::query()->where('uuid', $uuid)->first();

        if ($existing !== null) {
            $existingSession = $existing->cashSession;

            if ($existingSession === null || (int) $existingSession->pos_device_id !== (int) $device->id) {
                return $this->movementResult($uuid, $type, 'rejected', null, null, ['El movimiento pertenece a otra terminal.']);
            }

            return $this->movementResult($uuid, $type, 'duplicate', $existing, $this->loadRelations($existingSession));
        }

        if (! in_array($type, array_keys(CashMovement::typeLabels()), true)) {
            return $this->movementResult($uuid, $type, 'rejected', null, null, ['El tipo de movimiento no es válido.']);
        }

        $amountInput = $data['amount'] ?? null;

        if (! is_numeric($amountInput)) {
            return $this->movementResult($uuid, $type, 'rejected', null, null, ['El monto del movimiento debe ser numérico.']);
        }

        $amount = round((float) $amountInput, 2);

        if (in_array($type, [CashMovement::TYPE_WITHDRAWAL, CashMovement::TYPE_DEPOSIT], true) && $amount <= 0) {
            return $this->movementResult($uuid, $type, 'rejected', null, null, ['El monto debe ser mayor que cero.']);
        }

        if ($type === CashMovement::TYPE_ADJUSTMENT && abs($amount) < 0.005) {
            return $this->movementResult($uuid, $type, 'rejected', null, null, ['El ajuste no puede ser cero.']);
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            return $this->movementResult($uuid, $type, 'rejected', null, null, ['El motivo del movimiento es obligatorio.']);
        }

        $reason = mb_substr($reason, 0, 255);
        $cashier = $this->cashierResolver->resolve((int) $device->tenant_id, $data['cashier_uuid'] ?? null);

        if ($cashier === null) {
            return $this->movementResult($uuid, $type, 'rejected', null, null, ['El cajero no existe o no puede operar el POS en esta tienda.']);
        }

        try {
            $occurredAt = isset($data['occurred_at']) && $data['occurred_at'] !== null
                ? Carbon::parse((string) $data['occurred_at'])->setTimezone((string) config('app.timezone', 'UTC'))
                : now();
        } catch (Throwable) {
            return $this->movementResult($uuid, $type, 'rejected', null, null, ['La fecha del movimiento no es válida.']);
        }

        $session = CashSession::query()
            ->where('uuid', $sessionUuid)
            ->where('pos_device_id', $device->id)
            ->first();

        if ($session === null || $session->status !== CashSessionStatus::Open) {
            return $this->movementResult(
                $uuid,
                $type,
                'rejected',
                null,
                null,
                ['La sesión de caja no existe, está cerrada o no pertenece a esta terminal.'],
            );
        }

        try {
            /** @var array{0: CashMovement, 1: bool} $outcome */
            $outcome = DB::transaction(function () use (
                $device,
                $uuid,
                $type,
                $amount,
                $reason,
                $cashier,
                $occurredAt,
                $session,
            ): array {
                /** @var CashSession $lockedSession */
                $lockedSession = CashSession::query()
                    ->whereKey($session->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedSession->status !== CashSessionStatus::Open) {
                    throw ValidationException::withMessages([
                        'cash_session' => 'La sesión de caja ya está cerrada.',
                    ]);
                }

                $existingInTransaction = CashMovement::query()->where('uuid', $uuid)->first();

                if ($existingInTransaction !== null) {
                    return [$existingInTransaction, false];
                }

                $movement = CashMovement::query()->create([
                    'tenant_id' => $device->tenant_id,
                    'uuid' => $uuid,
                    'cash_session_id' => $lockedSession->id,
                    'type' => $type,
                    'amount' => number_format($amount, 2, '.', ''),
                    'reason' => $reason,
                    'cashier_membership_id' => $cashier->id,
                    'cashier_uuid' => $cashier->uuid,
                    'cashier_name' => $cashier->user?->name,
                    'occurred_at' => $occurredAt,
                    'synced_at' => now(),
                ]);

                return [$movement, true];
            });
        } catch (ValidationException $exception) {
            return $this->movementResult(
                $uuid,
                $type,
                'rejected',
                null,
                null,
                collect($exception->errors())->flatten()->values()->all(),
            );
        } catch (Throwable $exception) {
            report($exception);

            return $this->movementResult($uuid, $type, 'rejected', null, null, ['No se pudo registrar el movimiento de caja.']);
        }

        [$movement, $created] = $outcome;
        $freshSession = $this->loadRelations($session);

        return $this->movementResult($uuid, $type, $created ? 'accepted' : 'duplicate', $movement, $freshSession);
    }

    /**
     * @param  array<int, string>  $errors
     * @return array<string, mixed>
     */
    private function movementResult(
        string $uuid,
        string $type,
        string $status,
        ?CashMovement $movement,
        ?CashSession $session,
        array $errors = [],
    ): array {
        return [
            'uuid' => $uuid,
            'type' => $type,
            'status' => $status,
            'movement' => $movement !== null ? $this->movementPayload($movement, $session) : null,
            'session' => $session !== null ? $this->sessionPayload($session) : null,
            'errors' => $errors,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function movementPayload(CashMovement $movement, ?CashSession $session = null): array
    {
        $session ??= $movement->cashSession;

        return [
            'uuid' => $movement->uuid,
            'cash_session_uuid' => $session?->uuid,
            'type' => $movement->type,
            'type_label' => CashMovement::typeLabel($movement->type),
            'amount' => (string) $movement->amount,
            'effect_amount' => number_format($movement->effectAmount(), 2, '.', ''),
            'reason' => $movement->reason,
            'cashier_uuid' => $movement->cashier_uuid,
            'cashier_name' => $movement->cashier_name,
            'occurred_at' => $movement->occurred_at?->toIso8601String(),
            'synced_at' => $movement->synced_at?->toIso8601String(),
        ];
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
