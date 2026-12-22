<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\CashSessionStatus;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Sale;
use App\Services\Pos\CashSessionManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashSessionController extends TenantController
{
    public function index(Request $request, CashSessionManager $manager): Response
    {
        $tenant = $this->tenant();
        $status = (string) $request->query('status', '');
        $deviceId = $request->integer('device_id');
        $from = $this->parseDate($request->query('from'));
        $to = $this->parseDate($request->query('to'));

        if (! array_key_exists($status, CashSessionStatus::options())) {
            $status = '';
        }

        $sessions = CashSession::query()
            ->with(['posDevice:id,name', 'branch:id,name', 'warehouse:id,name'])
            ->withCount(['sales', 'movements'])
            ->when($status !== '', fn (Builder $query): Builder => $query->where('status', $status))
            ->when($deviceId > 0, fn (Builder $query): Builder => $query->where('pos_device_id', $deviceId))
            ->when($from !== null, fn (Builder $query): Builder => $query->whereDate('opened_at', '>=', $from))
            ->when($to !== null, fn (Builder $query): Builder => $query->whereDate('opened_at', '<=', $to))
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(function (CashSession $session) use ($manager): array {
                $expected = $session->status === CashSessionStatus::Closed
                    ? (float) ($session->expected_amount ?? 0)
                    : $manager->expectedAmount($session);

                return [
                    'id' => $session->id,
                    'uuid' => $session->uuid,
                    'status' => $session->status->value,
                    'status_label' => $session->status->label(),
                    'opening_amount' => $session->opening_amount,
                    'expected_amount' => number_format($expected, 2, '.', ''),
                    'counted_amount' => $session->counted_amount,
                    'difference' => $session->difference,
                    'opened_at' => $session->opened_at?->toIso8601String(),
                    'closed_at' => $session->closed_at?->toIso8601String(),
                    'sales_count' => $session->sales_count,
                    'movements_count' => $session->movements_count,
                    'device' => $session->posDevice?->name,
                    'branch' => $session->branch?->name,
                    'warehouse' => $session->warehouse?->name,
                    'opened_by' => $session->opened_by_name,
                    'closed_by' => $session->closed_by_name,
                ];
            });

        return Inertia::render('tenant/cash-sessions/index', [
            'sessions' => $sessions,
            'devices' => $tenant->posDevices()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($device): array => [
                    'id' => $device->id,
                    'name' => $device->name,
                ]),
            'statuses' => CashSessionStatus::options(),
            'filters' => [
                'status' => $status !== '' ? $status : null,
                'device_id' => $deviceId > 0 ? $deviceId : null,
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
            ],
        ]);
    }

    public function show(CashSession $cashSession, CashSessionManager $manager): Response
    {
        $cashSession->load([
            'posDevice:id,name',
            'branch:id,name',
            'warehouse:id,name',
        ]);

        $expected = $cashSession->status === CashSessionStatus::Closed
            ? (float) ($cashSession->expected_amount ?? 0)
            : $manager->expectedAmount($cashSession);
        $cashSalesNet = $manager->cashSalesNet($cashSession);
        $movementsNet = $manager->movementsNet($cashSession);
        $movements = $cashSession->movements()
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();

        $sales = $cashSession->sales()
            ->withCount('items')
            ->withSum(['payments as cash_paid' => fn (Builder $query): Builder => $query->where('method', 'cash')], 'amount')
            ->orderBy('sold_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Sale $sale): array => [
                'id' => $sale->id,
                'folio' => $sale->folio(),
                'sold_at' => $sale->sold_at?->toIso8601String(),
                'status' => $sale->status->value,
                'status_label' => $sale->status->label(),
                'items_count' => $sale->items_count,
                'total' => $sale->total,
                'cash_paid' => number_format((float) ($sale->cash_paid ?? 0), 2, '.', ''),
            ]);

        return Inertia::render('tenant/cash-sessions/show', [
            'session' => [
                'id' => $cashSession->id,
                'uuid' => $cashSession->uuid,
                'status' => $cashSession->status->value,
                'status_label' => $cashSession->status->label(),
                'opening_amount' => $cashSession->opening_amount,
                'expected_amount' => number_format($expected, 2, '.', ''),
                'cash_sales_total' => number_format($cashSalesNet, 2, '.', ''),
                'movements_net' => number_format($movementsNet, 2, '.', ''),
                'movements_count' => $movements->count(),
                'counted_amount' => $cashSession->counted_amount,
                'difference' => $cashSession->difference,
                'opened_at' => $cashSession->opened_at?->toIso8601String(),
                'closed_at' => $cashSession->closed_at?->toIso8601String(),
                'notes' => $cashSession->notes,
                'device' => $cashSession->posDevice?->only(['id', 'name']),
                'branch' => $cashSession->branch?->only(['id', 'name']),
                'warehouse' => $cashSession->warehouse?->only(['id', 'name']),
                'opened_by' => $cashSession->opened_by_name,
                'closed_by' => $cashSession->closed_by_name,
                'sales' => $sales,
                'movements' => $movements->map(fn ($movement): array => [
                    'id' => $movement->id,
                    'uuid' => $movement->uuid,
                    'type' => $movement->type,
                    'type_label' => CashMovement::typeLabel($movement->type),
                    'amount' => (string) $movement->amount,
                    'effect_amount' => number_format($movement->effectAmount(), 2, '.', ''),
                    'reason' => $movement->reason,
                    'cashier' => $movement->cashier_name,
                    'occurred_at' => $movement->occurred_at?->toIso8601String(),
                    'synced_at' => $movement->synced_at?->toIso8601String(),
                ])->values(),
            ],
        ]);
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! Carbon::hasFormat($value, 'Y-m-d')) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
    }
}
