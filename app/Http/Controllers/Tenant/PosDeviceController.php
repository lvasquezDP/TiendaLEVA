<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\PosDeviceRequest;
use App\Models\Branch;
use App\Models\PosDevice;
use App\Models\Warehouse;
use App\Services\Pos\PosDeviceManager;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PosDeviceController extends TenantController
{
    public function index(): Response
    {
        $tenant = $this->tenant();

        $devices = $tenant->posDevices()
            ->with(['branch:id,name', 'warehouse:id,name'])
            ->orderBy('name')
            ->get()
            ->map(fn (PosDevice $device): array => [
                'id' => $device->id,
                'uuid' => $device->uuid,
                'name' => $device->name,
                'status' => $device->status(),
                'status_label' => $device->statusLabel(),
                'branch' => $device->branch?->only(['id', 'name']),
                'warehouse' => $device->warehouse?->only(['id', 'name']),
                'pairing_expires_at' => $device->pairing_expires_at?->toIso8601String(),
                'paired_at' => $device->paired_at?->toIso8601String(),
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            ]);

        return Inertia::render('tenant/pos-devices/index', [
            'devices' => $devices,
            'branches' => $tenant->branches()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Branch $branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                ]),
            'warehouses' => $tenant->warehouses()
                ->orderBy('name')
                ->get(['id', 'name', 'branch_id'])
                ->map(fn (Warehouse $warehouse): array => [
                    'id' => $warehouse->id,
                    'name' => $warehouse->name,
                    'branch_id' => $warehouse->branch_id,
                ]),
            'pairingCode' => session('pairing_code'),
            'pairingDeviceId' => session('pairing_device_id'),
            'pairingCodeTtlMinutes' => (int) config('pos.pairing_code_ttl_minutes', 15),
        ]);
    }

    public function store(PosDeviceRequest $request, PosDeviceManager $manager): RedirectResponse
    {
        $validated = $request->validated();
        $tenant = $this->tenant();

        $branch = $tenant->branches()->findOrFail($validated['branch_id']);
        $warehouse = $tenant->warehouses()->findOrFail($validated['warehouse_id']);

        $result = $manager->create($tenant, $branch, $warehouse, $validated['name']);

        return $this->redirectWithPairingCode(
            $result['device'],
            $result['code'],
            'Terminal POS creada. Comparte el código de emparejamiento con el dispositivo.',
        );
    }

    public function refreshPairing(PosDevice $posDevice, PosDeviceManager $manager): RedirectResponse
    {
        $code = $manager->refreshPairingCode($posDevice);

        return $this->redirectWithPairingCode(
            $posDevice,
            $code,
            'Código de emparejamiento generado. El token anterior de esta terminal quedó invalidado.',
        );
    }

    public function revoke(PosDevice $posDevice, PosDeviceManager $manager): RedirectResponse
    {
        $manager->revoke($posDevice);

        return to_route('tenant.pos-devices.index')
            ->with('success', 'Terminal POS revocada. Deberá emparejarse de nuevo para usarse.');
    }

    private function redirectWithPairingCode(PosDevice $device, string $code, string $message): RedirectResponse
    {
        return to_route('tenant.pos-devices.index')
            ->with('success', $message)
            ->with('pairing_code', $code)
            ->with('pairing_device_id', $device->id);
    }
}
