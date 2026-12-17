<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Pos\ClaimPosNumberRangeRequest;
use App\Models\PosDevice;
use App\Services\Pos\PosNumberingService;
use Illuminate\Http\JsonResponse;

class NumberingController extends Controller
{
    public function claim(ClaimPosNumberRangeRequest $request, PosNumberingService $numbering): JsonResponse
    {
        $device = $request->attributes->get('pos_device');

        abort_unless($device instanceof PosDevice, 401);

        $validated = $request->validated();
        $range = $numbering->claimRange(
            $device,
            $validated['series'] ?? null,
            isset($validated['size']) ? (int) $validated['size'] : null,
        );

        return response()->json([
            'api_version' => '1',
            'device_uuid' => $device->uuid,
            'series' => $range['series'],
            'start' => $range['start'],
            'end' => $range['end'],
            'size' => $range['size'],
            'server_time' => now()->toIso8601String(),
        ], 201);
    }
}
