<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Pos\PullPosSyncRequest;
use App\Http\Requests\Api\Pos\PushCashMovementsRequest;
use App\Http\Requests\Api\Pos\PushCashSessionsRequest;
use App\Http\Requests\Api\Pos\PushReturnsRequest;
use App\Http\Requests\Api\Pos\PushSalesRequest;
use App\Models\PosDevice;
use App\Services\Pos\CashSessionManager;
use App\Services\Pos\PosSyncService;
use App\Services\Pos\SaleSyncService;
use App\Services\Sales\CreditNoteManager;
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

    public function push(PushSalesRequest $request, SaleSyncService $sales): JsonResponse
    {
        $device = $request->attributes->get('pos_device');

        abort_unless($device instanceof PosDevice, 401);

        $validated = $request->validated();

        return response()->json($sales->push($device, $validated['sales']));
    }

    public function pushCashSessions(PushCashSessionsRequest $request, CashSessionManager $cashSessions): JsonResponse
    {
        $device = $request->attributes->get('pos_device');

        abort_unless($device instanceof PosDevice, 401);

        $validated = $request->validated();

        return response()->json($cashSessions->push($device, $validated['events']));
    }

    public function pushCashMovements(PushCashMovementsRequest $request, CashSessionManager $cashSessions): JsonResponse
    {
        $device = $request->attributes->get('pos_device');

        abort_unless($device instanceof PosDevice, 401);

        $validated = $request->validated();

        return response()->json($cashSessions->pushMovements($device, $validated['movements']));
    }

    public function pushReturns(PushReturnsRequest $request, CreditNoteManager $creditNotes): JsonResponse
    {
        $device = $request->attributes->get('pos_device');

        abort_unless($device instanceof PosDevice, 401);

        $validated = $request->validated();

        return response()->json($creditNotes->pushFromPos($device, $validated['returns']));
    }
}
