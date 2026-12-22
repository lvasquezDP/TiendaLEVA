<?php

namespace App\Http\Controllers\Api\Pos;

use App\Enums\CashSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Pos\StorePosPairingRequest;
use App\Models\CashSession;
use App\Models\PosDevice;
use App\Services\Pos\CashSessionManager;
use App\Services\Pos\PosDeviceManager;
use App\Services\Pos\PosDiscountPolicy;
use App\Services\Pos\PosNumberingService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PosAuthController extends Controller
{
    public function pair(
        StorePosPairingRequest $request,
        PosDeviceManager $manager,
        PosNumberingService $numbering,
        CashSessionManager $cashSessions,
        PosDiscountPolicy $discountPolicy,
    ): JsonResponse {
        $tenant = app(TenantContext::class)->get();
        abort_if($tenant === null, 404);

        $validated = $request->validated();
        $result = $manager->pair($tenant, (string) $validated['code']);

        return response()->json([
            'api_version' => '1',
            'token_type' => 'Bearer',
            'token' => $result['token'],
            'device' => $this->devicePayload($result['device']),
            'numbering' => $numbering->deviceInfo($result['device']),
            'cash_session' => $this->openCashSessionPayload($result['device'], $cashSessions),
            'discounts' => $discountPolicy->info(),
            'server_time' => now()->toIso8601String(),
        ], 201);
    }

    public function me(
        Request $request,
        PosNumberingService $numbering,
        CashSessionManager $cashSessions,
        PosDiscountPolicy $discountPolicy,
    ): JsonResponse {
        $device = $request->attributes->get('pos_device');

        abort_unless($device instanceof PosDevice, 401);

        $device->loadMissing(['branch', 'warehouse', 'tenant']);

        return response()->json([
            'api_version' => '1',
            'device' => $this->devicePayload($device),
            'numbering' => $numbering->deviceInfo($device),
            'cash_session' => $this->openCashSessionPayload($device, $cashSessions),
            'discounts' => $discountPolicy->info(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function openCashSessionPayload(PosDevice $device, CashSessionManager $manager): ?array
    {
        $session = CashSession::query()
            ->where('pos_device_id', $device->id)
            ->where('status', CashSessionStatus::Open->value)
            ->with(['branch', 'warehouse', 'posDevice'])
            ->latest('opened_at')
            ->first();

        return $session !== null ? $manager->sessionPayload($session) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function devicePayload(PosDevice $device): array
    {
        return [
            'uuid' => $device->uuid,
            'name' => $device->name,
            'paired_at' => $device->paired_at?->toIso8601String(),
            'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            'branch' => [
                'uuid' => $device->branch?->uuid,
                'name' => $device->branch?->name,
            ],
            'warehouse' => [
                'uuid' => $device->warehouse?->uuid,
                'name' => $device->warehouse?->name,
            ],
            'tenant' => [
                'slug' => $device->tenant?->slug,
                'name' => $device->tenant?->name,
                'currency' => $device->tenant?->currency,
                'timezone' => $device->tenant?->timezone,
            ],
        ];
    }
}
