import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export function hasTenantPermission(permissions: string[] | undefined, permission: string): boolean {
    return (permissions ?? []).includes(permission);
}

export function useTenantPermissions() {
    const { tenantPermissions, tenantRole } = usePage<SharedData>().props;
    const permissions = tenantPermissions ?? [];

    return {
        role: tenantRole ?? null,
        permissions,
        can: (permission: string) => hasTenantPermission(permissions, permission),
    };
}
