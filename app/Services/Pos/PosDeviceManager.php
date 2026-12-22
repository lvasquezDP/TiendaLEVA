<?php

namespace App\Services\Pos;

use App\Models\Branch;
use App\Models\PosDevice;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Services\Billing\PlanAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PosDeviceManager
{
    public function __construct(private readonly PlanAccess $planAccess) {}

    public static function hashSecret(string $secret): string
    {
        return hash_hmac('sha256', $secret, (string) config('app.key'));
    }

    /**
     * @return array{device: PosDevice, code: string}
     */
    public function create(Tenant $tenant, Branch $branch, Warehouse $warehouse, string $name): array
    {
        if ((int) $branch->tenant_id !== (int) $tenant->id
            || (int) $warehouse->tenant_id !== (int) $tenant->id
            || (int) $warehouse->branch_id !== (int) $branch->id) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'El almacén no pertenece a la sucursal seleccionada.',
            ]);
        }

        return DB::transaction(function () use ($tenant, $branch, $warehouse, $name): array {
            $this->planAccess->ensureWithinLimit(
                $tenant,
                'max_pos_devices',
                $tenant->posDevices()->count(),
            );

            $device = $tenant->posDevices()->create([
                'uuid' => (string) Str::uuid(),
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'name' => $name,
            ]);

            $code = $this->refreshPairingCode($device);

            return [
                'device' => $device->fresh(),
                'code' => $code,
            ];
        });
    }

    public function refreshPairingCode(PosDevice $device): string
    {
        $code = $this->generatePairingCode();

        $device->update([
            'pairing_code_hash' => self::hashSecret($code),
            'pairing_expires_at' => now()->addMinutes(max(1, (int) config('pos.pairing_code_ttl_minutes', 15))),
            'api_token_hash' => null,
            'paired_at' => null,
            'last_seen_at' => null,
            'revoked_at' => null,
        ]);

        return $code;
    }

    /**
     * @return array{device: PosDevice, token: string}
     */
    public function pair(Tenant $tenant, string $code): array
    {
        $normalized = Str::upper(trim($code));

        $device = $tenant->posDevices()
            ->where('pairing_code_hash', self::hashSecret($normalized))
            ->whereNotNull('pairing_expires_at')
            ->where('pairing_expires_at', '>', now())
            ->whereNull('revoked_at')
            ->first();

        if ($device === null) {
            throw ValidationException::withMessages([
                'code' => 'El código de emparejamiento es inválido o expiró.',
            ]);
        }

        $token = Str::random(64);

        $device->update([
            'api_token_hash' => self::hashSecret($token),
            'paired_at' => now(),
            'last_seen_at' => now(),
            'pairing_code_hash' => null,
            'pairing_expires_at' => null,
        ]);

        return [
            'device' => $device->fresh(['branch', 'warehouse', 'tenant']),
            'token' => $token,
        ];
    }

    public function revoke(PosDevice $device): void
    {
        $device->update([
            'pairing_code_hash' => null,
            'pairing_expires_at' => null,
            'api_token_hash' => null,
            'paired_at' => null,
            'revoked_at' => now(),
        ]);
    }

    private function generatePairingCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $length = 8;
        $code = '';

        for ($index = 0; $index < $length; $index++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }
}
