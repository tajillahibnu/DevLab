<?php

namespace Modules\Dashboard\Controllers;

use App\Http\Controllers\Controller;

use Modules\License\Models\Activation;
use Modules\Billing\Models\BalanceLedger;
use Modules\Client\Models\Installation;
use Modules\Billing\Models\Order;
use Modules\Client\Models\Organization;
use App\Models\User;
use Modules\Auth\Support\Rbac;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function roles(): JsonResponse
    {
        return response()->json([
            'roles' => Rbac::roles(),
            'permissions' => Rbac::PERMISSIONS,
        ]);
    }

    public function overview(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $orgId = $user->isClientScoped() ? $user->organization_id : null;

        $orgQuery = Organization::query()->when($orgId !== null, fn ($q) => $q->where('id', $orgId));
        $instQuery = Installation::query()->when($orgId !== null, fn ($q) => $q->where('organization_id', $orgId));
        $orderQuery = Order::query()->when($orgId !== null, fn ($q) => $q->where('organization_id', $orgId));
        $actQuery = Activation::query()->when(
            $orgId !== null,
            fn ($q) => $q->whereHas('installation', fn ($iq) => $iq->where('organization_id', $orgId)),
        );

        $recentActivations = (clone $actQuery)
            ->with(['installation.organization', 'package'])
            ->latest('id')
            ->limit(5)
            ->get();

        $recentResets = BalanceLedger::query()
            ->with(['installation.organization', 'actor'])
            ->when(
                $orgId !== null,
                fn ($q) => $q->whereHas('installation', fn ($iq) => $iq->where('organization_id', $orgId)),
            )
            ->where('event_type', 'reset_forfeited')
            ->latest('id')
            ->limit(5)
            ->get();

        return response()->json([
            'summary' => [
                'organizations_total' => (clone $orgQuery)->count(),
                'installations_total' => (clone $instQuery)->count(),
                'installations_active' => (clone $instQuery)->where('license_status', 'active')->count(),
                'installations_online' => (clone $instQuery)->where('connectivity_mode', 'online')->count(),
                'installations_offline' => (clone $instQuery)->where('connectivity_mode', 'offline')->count(),
                'orders_pending' => (clone $orderQuery)->where('payment_status', 'pending')->count(),
                'activations_total' => (clone $actQuery)->count(),
            ],
            'recent_activations' => $recentActivations,
            'recent_balance_resets' => $recentResets,
        ]);
    }
}
