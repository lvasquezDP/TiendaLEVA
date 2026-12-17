<?php

namespace App\Http\Middleware;

use App\Models\PosDevice;
use App\Services\Pos\PosDeviceManager;
use App\Tenancy\PosDeviceContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticatePosDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(PosDeviceContext::class);
        $context->forget();

        $token = $request->bearerToken();

        if (! is_string($token) || $token === '') {
            return response()->json(['message' => 'Token de terminal requerido.'], 401);
        }

        $device = PosDevice::query()
            ->where('api_token_hash', PosDeviceManager::hashSecret($token))
            ->whereNotNull('paired_at')
            ->whereNull('revoked_at')
            ->first();

        if ($device === null) {
            return response()->json(['message' => 'Token de terminal inválido o revocado.'], 401);
        }

        $seenAt = now();
        PosDevice::query()->whereKey($device->getKey())->update(['last_seen_at' => $seenAt]);
        $device->setAttribute('last_seen_at', $seenAt);
        $context->set($device);
        $request->attributes->set('pos_device', $device);

        try {
            return $next($request);
        } finally {
            $context->forget();
        }
    }
}
