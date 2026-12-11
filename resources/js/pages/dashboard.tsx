import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { tenantUrl } from '@/lib/tenancy';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    BarChart3,
    Boxes,
    CheckCircle2,
    Clock3,
    CreditCard,
    MessageSquare,
    Package,
    ReceiptText,
    Store,
    Truck,
    Users,
} from 'lucide-react';

interface SubscriptionSummary {
    status: string;
    status_label: string;
    plan: string | null;
    current_period_end: string | null;
}

interface TenantSummary {
    id: number;
    name: string;
    slug: string;
    status: string;
    currency: string;
    trial_ends_at: string | null;
    subscription: SubscriptionSummary | null;
}

interface DashboardProps {
    tenants: TenantSummary[];
    centralDomain: string;
}

interface SharedProps {
    [key: string]: unknown;
    isPlatformAdmin?: boolean;
    flash?: {
        success?: string | null;
        error?: string | null;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

const modules = [
    {
        title: 'Punto de venta',
        description: 'Ventas, caja, tickets y devoluciones.',
        icon: ReceiptText,
    },
    {
        title: 'Productos',
        description: 'Catálogo, precios, impuestos y códigos de barras.',
        icon: Package,
    },
    {
        title: 'Inventario',
        description: 'Stock por almacén, movimientos y alertas.',
        icon: Boxes,
    },
    {
        title: 'Proveedores',
        description: 'Compras y recepción de facturas.',
        icon: Truck,
    },
    {
        title: 'Empleados',
        description: 'Roles, permisos y ventas por empleado.',
        icon: Users,
    },
    {
        title: 'Reportes',
        description: 'Ventas, utilidad, cierres y exportaciones.',
        icon: BarChart3,
    },
    {
        title: 'Chat',
        description: 'Soporte en tiempo real entre tienda y plataforma.',
        icon: MessageSquare,
    },
];

const foundations = [
    'Laravel 12 + React 19 + Inertia + TypeScript',
    'Autenticación y perfil de usuario',
    'Multi-tenant con contexto y aislamiento',
    'Panel de plataforma en /admin',
    'Registro con tienda, trial de 14 días y dueño',
    'Planes y suscripciones con activación manual',
    'WebSockets con Laravel Reverb',
];

function daysLeft(iso: string | null): number | null {
    if (!iso) {
        return null;
    }

    return Math.max(Math.ceil((new Date(iso).getTime() - Date.now()) / 86_400_000), 0);
}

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

export default function Dashboard({ tenants, centralDomain }: DashboardProps) {
    const { isPlatformAdmin, flash } = usePage<SharedProps>().props;
    const activeTenants = tenants.filter((tenant) => tenant.status === 'active');
    const firstSubscription = tenants.find((tenant) => tenant.subscription)?.subscription ?? null;
    const trialDays = daysLeft(tenants.find((tenant) => tenant.subscription?.status === 'trialing')?.trial_ends_at ?? null);

    const subscriptionDescription =
        firstSubscription?.status === 'trialing' && trialDays !== null
            ? `Prueba: ${trialDays} días restantes`
            : firstSubscription?.status === 'active'
              ? `Hasta ${formatDate(firstSubscription.current_period_end)}`
              : 'Estado de facturación de la tienda';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-col gap-2">
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold tracking-tight">Bienvenido a TiendaLEVA</h1>
                        <Badge variant="secondary" className="gap-1">
                            <CheckCircle2 className="size-3.5 text-emerald-500" />
                            Fase 1
                        </Badge>
                    </div>
                    <p className="text-muted-foreground text-sm">
                        Tu cuenta, tu tienda y tu suscripción están listas. Los módulos de negocio se construyen en las siguientes fases.
                    </p>
                </div>

                {flash?.success && (
                    <div className="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-300">
                        {flash.success}
                    </div>
                )}

                {flash?.error && (
                    <div className="border-destructive/30 bg-destructive/10 text-destructive rounded-lg border px-4 py-3 text-sm">
                        {flash.error}
                    </div>
                )}

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Mis tiendas</CardDescription>
                            <CardTitle className="text-3xl">{tenants.length}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">
                            {tenants.length === 1 ? 'Una tienda vinculada a tu cuenta' : 'Tiendas vinculadas a tu cuenta'}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Tiendas activas</CardDescription>
                            <CardTitle className="text-3xl">{activeTenants.length}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">Estado operativo de tus tiendas</CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Suscripción</CardDescription>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Clock3 className="size-4 text-amber-500" />
                                {firstSubscription?.status_label ?? 'Sin suscripción'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">{subscriptionDescription}</CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Plan</CardDescription>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <CreditCard className="size-4 text-emerald-500" />
                                {firstSubscription?.plan ?? '—'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">Plan asignado a tu tienda</CardContent>
                    </Card>
                </div>

                <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
                    <Card>
                        <CardHeader>
                            <CardTitle>Mis tiendas</CardTitle>
                            <CardDescription>Accede a la administración de cada tienda.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {tenants.length === 0 ? (
                                <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                    No tienes tiendas asignadas todavía.
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {tenants.map((tenant) => {
                                        const remaining = daysLeft(tenant.trial_ends_at);
                                        const isActive = tenant.status === 'active';

                                        return (
                                            <div
                                                key={tenant.id}
                                                className="flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-center sm:justify-between"
                                            >
                                                <div className="flex items-start gap-3">
                                                    <div className="bg-muted rounded-md border p-2">
                                                        <Store className="size-4" />
                                                    </div>
                                                    <div>
                                                        <p className="font-medium">{tenant.name}</p>
                                                        <p className="text-muted-foreground text-xs">
                                                            {tenant.slug}.{centralDomain}
                                                        </p>
                                                        <div className="mt-2 flex flex-wrap gap-2">
                                                            <Badge variant={isActive ? 'default' : 'destructive'}>
                                                                {isActive ? 'Activa' : 'Suspendida'}
                                                            </Badge>
                                                            {tenant.subscription && (
                                                                <Badge variant={subscriptionVariant(tenant.subscription.status)}>
                                                                    {tenant.subscription.status_label}
                                                                </Badge>
                                                            )}
                                                            {tenant.subscription?.plan && (
                                                                <Badge variant="outline">{tenant.subscription.plan}</Badge>
                                                            )}
                                                            {tenant.subscription?.status === 'trialing' && remaining !== null && (
                                                                <Badge variant="secondary">
                                                                    {remaining === 0 ? 'Prueba vence hoy' : `Prueba: ${remaining} días`}
                                                                </Badge>
                                                            )}
                                                            {tenant.subscription?.status === 'active' &&
                                                                tenant.subscription.current_period_end && (
                                                                    <Badge variant="outline">
                                                                        Hasta {formatDate(tenant.subscription.current_period_end)}
                                                                    </Badge>
                                                                )}
                                                            <Badge variant="outline">{tenant.currency}</Badge>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div className="flex flex-wrap gap-2">
                                                    <Button asChild variant="secondary" size="sm">
                                                        <Link href={route('tenant.settings.edit', tenant.id)}>Configurar</Link>
                                                    </Button>
                                                    <Button asChild variant="outline" size="sm">
                                                        <a href={`${tenantUrl(tenant.slug, centralDomain)}/app`}>
                                                            Abrir tienda
                                                            <ArrowUpRight className="size-4" />
                                                        </a>
                                                    </Button>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <div className="flex flex-col gap-4">
                        {isPlatformAdmin && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Panel de plataforma</CardTitle>
                                    <CardDescription>Administración global de tiendas.</CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <Button asChild className="w-full">
                                        <a href="/admin">Abrir /admin</a>
                                    </Button>
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle>Fundaciones</CardTitle>
                                <CardDescription>Completado hasta ahora</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <ul className="space-y-2 text-sm">
                                    {foundations.map((item) => (
                                        <li key={item} className="flex items-start gap-2">
                                            <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-500" />
                                            <span>{item}</span>
                                        </li>
                                    ))}
                                </ul>
                            </CardContent>
                        </Card>
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Próximos módulos</CardTitle>
                        <CardDescription>Hoja de ruta del producto</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {modules.map((module) => (
                                <div key={module.title} className="bg-muted/40 flex items-start gap-3 rounded-lg border p-3">
                                    <div className="bg-background rounded-md border p-2">
                                        <module.icon className="size-4" />
                                    </div>
                                    <div>
                                        <p className="text-sm font-medium">{module.title}</p>
                                        <p className="text-muted-foreground text-xs">{module.description}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
