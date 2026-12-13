<?php

namespace Modules\Dashboard\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\Support\Rbac;
use Modules\Billing\Models\BalanceLedger;
use Modules\Billing\Models\Order;
use Modules\Client\Models\Installation;
use Modules\Client\Models\Organization;
use Modules\License\Models\Activation;

class DashboardController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isClient = $user->isClientScoped();
        $orgId = $user->organization_id;

        $orgQuery = Organization::query();
        $instQuery = Installation::query();
        $orderQuery = Order::query();
        $actQuery = Activation::query()->with(['installation.organization', 'package']);
        $ledgerQuery = BalanceLedger::query()->with(['installation.organization', 'actor'])
            ->where('event_type', 'reset_forfeited');

        if ($isClient) {
            $orgQuery->whereKey($orgId);
            $instQuery->where('organization_id', $orgId);
            $orderQuery->where('organization_id', $orgId);
            $instIds = Installation::where('organization_id', $orgId)->pluck('id');
            $actQuery->whereIn('installation_id', $instIds);
            $ledgerQuery->whereIn('installation_id', $instIds);
        }

        return response()->json([
            'summary' => [
                'organizations_total' => $orgQuery->count(),
                'installations_total' => (clone $instQuery)->count(),
                'installations_active' => (clone $instQuery)->where('license_status', 'active')->count(),
                'installations_online' => (clone $instQuery)->where('connectivity_mode', 'online')->count(),
                'installations_offline' => (clone $instQuery)->where('connectivity_mode', 'offline')->count(),
                'orders_pending' => (clone $orderQuery)->where('payment_status', 'pending')->count(),
                'activations_total' => (clone $actQuery)->count(),
            ],
            'recent_activations' => $actQuery->latest('id')->limit(6)->get(),
            'recent_balance_resets' => $ledgerQuery->latest('id')->limit(6)->get(),
        ]);
    }

    public function roles(): JsonResponse
    {
        return response()->json([
            'roles' => Rbac::roles(),
            'permissions' => Rbac::PERMISSIONS,
        ]);
    }
}
