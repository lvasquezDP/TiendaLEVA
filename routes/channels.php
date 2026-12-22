<?php

use App\Models\SupportConversation;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantAccess;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('support.tenant.{tenant}', function (User $user, int|string $tenant): bool {
    $tenantId = (int) $tenant;

    if ($user->is_platform_admin) {
        return true;
    }

    $tenantModel = Tenant::query()->find($tenantId);

    return $tenantModel !== null
        && app(TenantAccess::class)->can($user, $tenantModel, 'support.view');
});

Broadcast::channel('support.platform', function (User $user): bool {
    return (bool) $user->is_platform_admin;
});

Broadcast::channel('support.conversation.{conversation}', function (User $user, int|string $conversation): array|bool {
    $conversationModel = SupportConversation::query()
        ->withoutGlobalScope('tenant')
        ->find((int) $conversation);

    if ($conversationModel === null) {
        return false;
    }

    if ($user->is_platform_admin) {
        $type = 'platform';
        $role = 'Soporte';
    } else {
        $tenant = Tenant::query()->find($conversationModel->tenant_id);
        $access = app(TenantAccess::class);

        if ($tenant === null || ! $access->can($user, $tenant, 'support.view')) {
            return false;
        }

        $type = 'tenant';
        $role = $access->role($user, $tenant)?->label() ?? 'Tienda';
    }

    return [
        'id' => $user->id,
        'name' => $user->name,
        'type' => $type,
        'role' => $role,
    ];
});
