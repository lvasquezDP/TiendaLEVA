<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Pos\PullPosSyncRequest;
use App\Services\Pos\PosSyncService;
use Illuminate\Http\JsonResponse;

class SyncController extends Controller
{
    public function pull(PullPosSyncRequest $request, PosSyncService $sync): JsonResponse
    {
        $validated = $request->validated();

        return response()->json($sync->pull(
            $validated['resources'] ?? null,
            $validated['cursor'] ?? null,
        ));
    }
}
