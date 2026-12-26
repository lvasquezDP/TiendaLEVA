import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantFeatures, useTenantPermissions } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, BarChart3, Boxes, Building2, Package, ReceiptText, Settings, ShoppingCart, Store, Truck, Warehouse } from 'lucide-react';

interface BranchSummary {
    id: number;
    name: string;
    is_active: boolean;
    warehouses_count: number;
}

interface WarehouseSummary {
    id: number;
    name: string;
    code: string | null;
    is_default: boolean;
    branch: {
        id: number;
        name: string;
    } | null;
}

interface SubscriptionSummary {
    status: string;
    status_label: string;
    plan: string | null;
    current_period_end: string | null;
}

interface DashboardProps {
    branches: BranchSummary[];
    warehouses: WarehouseSummary[];
    subscription: SubscriptionSummary | null;
    lowStockCount: number;
    onboarding?: boolean;
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        id: number;
        name: string;
        slug: string;
        currency: string;
        timezone: string;
    } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
];

const modules = [
    {
        title: 'Productos',
        description: 'Catálogo, precios, impuestos y códigos de barras.',
        href: '/app/products',
        icon: Package,
        permission: 'catalog.view',
    },
    {
        title: 'Inventario',
        description: 'Control de existencias, entradas, salidas y ajustes.',
        href: '/app/inventory',
        icon: Boxes,
        permission: 'inventory.view',
    },
    {
        title: 'Proveedores',
        description: 'Directorio de proveedores y compras.',
        href: '/app/suppliers',
        icon: Truck,
        permission: 'purchasing.view',
    },
    {
        title: 'Compras',
        description: 'Órdenes de compra y recepción de mercancía.',
        href: '/app/purchases',
        icon: ShoppingCart,
        permission: 'purchasing.view',
    },
    {
        title: 'Reportes',
        description: 'Ventas, utilidad, productos, cajeros y cierres de caja.',
        href: '/app/reports',
        icon: BarChart3,
        permission: 'reports.view',
    },
];

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(iso));
}

function subscriptionVariant(status?: string): 'default' | 'secondary' | 'outline' | 'destructive' {
    switch (status) {
        case 'active':
            return 'default';
        case 'trialing':
            return 'secondary';
        case 'suspended':
        case 'canceled':
            return 'destructive';
        default:
            return 'outline';
    }
}

export default function TenantDashboard({ branches, warehouses, subscription, lowStockCount, onboarding = false }: DashboardProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { can } = useTenantPermissions();
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    const settingsUrl = tenant ? route('tenant.settings.edit', tenant.id) : '/dashboard';
    const visibleModules = modules.filter((module) => can(module.permission));

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Panel de la tienda" />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-col gap-2">
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold tracking-tight">Panel de {tenant?.name ?? 'tu tienda'}</h1>
                        {subscription && <Badge variant={subscriptionVariant(subscription.status)}>{subscription.status_label}</Badge>}
                    </div>
                    <p className="text-muted-foreground text-sm">Administra el catálogo, el inventario y las compras de tu negocio.</p>
                </div>

                {onboarding && can('settings.manage') && (
                    <div className="flex flex-col gap-3 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p className="font-medium text-emerald-700 dark:text-emerald-300">Tu tienda está creada</p>
                            <p className="text-muted-foreground mt-1 text-sm">
                                Completa la configuración inicial (nombre, moneda, zona horaria y pie de ticket) para empezar con buen pie.
                            </p>
                        </div>
                        <Button asChild size="sm">
                            <Link href={`${settingsUrl}${settingsUrl.includes('?') ? '&' : '?'}onboarding=1`}>
                                <Settings className="size-4" />
                                Completar configuración
                            </Link>
                        </Button>
                    </div>
                )}

                {lowStockCount > 0 && can('inventory.view') && (
                    <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-700 dark:text-amber-300">
                        Hay {lowStockCount} {lowStockCount === 1 ? 'producto' : 'productos'} con stock bajo.{' '}
                        <Link href={route('tenant.inventory.index', { low_stock: 1 })} className="font-medium underline">
                            Revisar inventario
                        </Link>
                    </div>
                )}

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    {showLocations && (
                        <>
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardDescription>Sucursales</CardDescription>
                                    <CardTitle className="flex items-center gap-2 text-3xl">
                                        <Building2 className="size-5 text-emerald-500" />
                                        {branches.length}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="text-muted-foreground text-xs">Puntos de operación del negocio</CardContent>
                            </Card>
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardDescription>Almacenes</CardDescription>
                                    <CardTitle className="flex items-center gap-2 text-3xl">
                                        <Warehouse className="size-5 text-emerald-500" />
                                        {warehouses.length}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="text-muted-foreground text-xs">Lugares donde vive el stock</CardContent>
                            </Card>
                        </>
                    )}
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Plan</CardDescription>
                            <CardTitle className="text-lg">{subscription?.plan ?? '—'}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">
                            {subscription?.status === 'trialing'
                                ? `Prueba hasta ${formatDate(subscription.current_period_end)}`
                                : subscription?.status === 'active'
                                  ? `Activa hasta ${formatDate(subscription?.current_period_end ?? null)}`
                                  : 'Suscripción de la tienda'}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Moneda y zona horaria</CardDescription>
                            <CardTitle className="text-lg">
                                {tenant?.currency ?? '—'} · {tenant?.timezone ?? '—'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">Se usan en tickets y reportes</CardContent>
                    </Card>
                </div>

                <div className={`grid gap-4 ${showLocations ? 'lg:grid-cols-2' : ''}`}>
                    {showLocations && (
                        <Card>
                            <CardHeader>
                                <CardTitle>Sucursales y almacenes</CardTitle>
                                <CardDescription>La estructura inicial de tu tienda.</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {branches.length === 0 && warehouses.length === 0 ? (
                                    <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                        Todavía no hay sucursales ni almacenes configurados.
                                    </div>
                                ) : (
                                    <>
                                        <div className="space-y-2">
                                            {branches.map((branch) => (
                                                <div key={branch.id} className="flex items-center justify-between rounded-lg border p-3">
                                                    <div className="flex items-center gap-3">
                                                        <div className="bg-muted rounded-md border p-2">
                                                            <Store className="size-4" />
                                                        </div>
                                                        <div>
                                                            <p className="text-sm font-medium">{branch.name}</p>
                                                            <p className="text-muted-foreground text-xs">
                                                                {branch.warehouses_count} {branch.warehouses_count === 1 ? 'almacén' : 'almacenes'}
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <Badge variant={branch.is_active ? 'default' : 'destructive'}>
                                                        {branch.is_active ? 'Activa' : 'Inactiva'}
                                                    </Badge>
                                                </div>
                                            ))}
                                        </div>

                                        <div className="space-y-2">
                                            {warehouses.map((warehouse) => (
                                                <div key={warehouse.id} className="flex items-center justify-between rounded-lg border p-3">
                                                    <div className="flex items-center gap-3">
                                                        <div className="bg-muted rounded-md border p-2">
                                                            <Warehouse className="size-4" />
                                                        </div>
                                                        <div>
                                                            <p className="text-sm font-medium">{warehouse.name}</p>
                                                            <p className="text-muted-foreground text-xs">{warehouse.branch?.name ?? 'Sin sucursal'}</p>
                                                        </div>
                                                    </div>
                                                    {warehouse.is_default && <Badge variant="outline">Principal</Badge>}
                                                </div>
                                            ))}
                                        </div>
                                    </>
                                )}
                                {can('locations.manage') && (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={route('tenant.locations.index')}>Gestionar sucursales y almacenes</Link>
                                    </Button>
                                )}
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader>
                            <CardTitle>Accesos rápidos</CardTitle>
                            <CardDescription>Accesos a los módulos disponibles para tu rol.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {visibleModules.map((module) => (
                                    <Link
                                        key={module.title}
                                        href={module.href}
                                        className="bg-muted/40 hover:bg-muted flex items-start gap-3 rounded-lg border p-3 transition-colors"
                                    >
                                        <div className="bg-background rounded-md border p-2">
                                            <module.icon className="size-4" />
                                        </div>
                                        <div>
                                            <p className="text-sm font-medium">{module.title}</p>
                                            <p className="text-muted-foreground text-xs">{module.description}</p>
                                        </div>
                                    </Link>
                                ))}
                            </div>

                            {can('settings.manage') && (
                                <div className="mt-4 flex flex-wrap gap-2">
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={settingsUrl}>
                                            <Settings className="size-4" />
                                            Configurar tienda
                                        </Link>
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Estado del workspace</CardTitle>
                        <CardDescription>Lo que ya está listo en esta tanda.</CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-3 text-sm sm:grid-cols-2">
                        {showLocations ? (
                            <div className="flex items-center gap-2">
                                <ReceiptText className="size-4 text-emerald-500" />
                                Sucursal y almacén principal creados automáticamente.
                            </div>
                        ) : (
                            <div className="flex items-center gap-2">
                                <ReceiptText className="size-4 text-emerald-500" />
                                Tu tienda está lista para vender y operar desde este panel.
                            </div>
                        )}
                        <div className="flex items-center gap-2">
                            <ArrowUpRight className="size-4 text-emerald-500" />
                            Navegación preparada para productos, inventario y compras.
                        </div>
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
