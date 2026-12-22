import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export function hasTenantPermission(permissions: string[] | undefined, permission: string): boolean {
    return (permissions ?? []).includes(permission);
}

export function hasTenantFeature(features: Record<string, boolean> | undefined, feature: string): boolean {
    return features?.[feature] !== false;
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

export function useTenantFeatures() {
    const { tenantFeatures } = usePage<SharedData>().props;
    const features = tenantFeatures ?? {};

    return {
        features,
        hasFeature: (feature: string) => hasTenantFeature(features, feature),
    };
}
