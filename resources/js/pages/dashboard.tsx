import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { tenantUrl } from '@/lib/tenancy';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowUpRight, CheckCircle2, Clock3, CreditCard, ExternalLink, Store, Wallet } from 'lucide-react';
import { useState } from 'react';

interface SubscriptionSummary {
    status: string;
    status_label: string;
    plan: string | null;
    current_period_start: string | null;
    current_period_end: string | null;
    billing_provider: string | null;
    provider_status: string | null;
    cancel_at_period_end: boolean;
    grace_ends_at: string | null;
    last_payment_at: string | null;
    last_payment_failed_at: string | null;
}

interface PlanSummary {
    id: number;
    name: string;
    description: string | null;
    price: string;
    currency: string;
    interval: string;
    features: string[];
}

interface UsageItem {
    label: string;
    used: number;
    limit: number | null;
}

interface BillingActions {
    active_provider: string | null;
    configured: boolean;
    can_manage: boolean;
    can_checkout: boolean;
    can_portal: boolean;
    can_cancel: boolean;
}

interface TenantSummary {
    id: number;
    name: string;
    slug: string;
    status: string;
    currency: string;
    trial_ends_at: string | null;
    subscription: SubscriptionSummary | null;
    plan: PlanSummary | null;
    usage: Record<string, UsageItem>;
    billing: BillingActions;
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

const featureLabels: Record<string, string> = {
    supplier_documents: 'Facturas de proveedor',
    advanced_reports: 'Reportes avanzados y exportaciones',
    scheduled_reports: 'Reportes programados',
    support_chat: 'Chat de soporte',
};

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

function formatMoney(amount: string, currency: string): string {
    const value = Number(amount);

    try {
        return new Intl.NumberFormat('es', {
            style: 'currency',
            currency,
            minimumFractionDigits: 2,
        }).format(value);
    } catch {
        return `${value.toFixed(2)} ${currency}`;
    }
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

function providerLabel(provider: string | null | undefined): string {
    switch (provider) {
        case 'stripe':
            return 'Stripe';
        case 'mercadopago':
            return 'MercadoPago';
        default:
            return 'Manual';
    }
}

export default function Dashboard({ tenants, centralDomain }: DashboardProps) {
    const { isPlatformAdmin, flash } = usePage<SharedProps>().props;
    const [processing, setProcessing] = useState<string | null>(null);
    const activeTenants = tenants.filter((tenant) => tenant.status === 'active');
    const firstSubscription = tenants.find((tenant) => tenant.subscription)?.subscription ?? null;
    const trialDays = daysLeft(tenants.find((tenant) => tenant.subscription?.status === 'trialing')?.trial_ends_at ?? null);

    const subscriptionDescription =
        firstSubscription?.status === 'trialing' && trialDays !== null
            ? `Prueba: ${trialDays} días restantes`
            : firstSubscription?.status === 'active'
              ? `Hasta ${formatDate(firstSubscription.current_period_end)}`
              : firstSubscription?.status === 'past_due'
                ? `Gracia hasta ${formatDate(firstSubscription?.grace_ends_at ?? null)}`
                : 'Estado de facturación de la tienda';

    const postAction = (url: string): void => {
        setProcessing(url);
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                onFinish: () => setProcessing(null),
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-col gap-2">
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold tracking-tight">Bienvenido a TiendaLEVA</h1>
                        <Badge variant="secondary" className="gap-1">
                            <CheckCircle2 className="size-3.5 text-emerald-500" />
                            Facturación automática
                        </Badge>
                    </div>
                    <p className="text-muted-foreground text-sm">
                        Administra tus tiendas, revisa el consumo de tu paquete y gestiona tu suscripción. Los precios se muestran con IVA incluido.
                    </p>
                </div>

                {flash?.success && (
                    <div className="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-300">
                        {flash.success}
                    </div>
                )}

                {flash?.error && (
                    <div className="border-destructive/30 bg-destructive/10 text-destructive rounded-lg border px-4 py-3 text-sm">{flash.error}</div>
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
                            <CardDescription>Paquete</CardDescription>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <CreditCard className="size-4 text-emerald-500" />
                                {firstSubscription?.plan ?? '—'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">Paquete asignado a tu tienda</CardContent>
                    </Card>
                </div>

                <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
                    <Card>
                        <CardHeader>
                            <CardTitle>Mis tiendas</CardTitle>
                            <CardDescription>Accede a la administración de cada tienda, revisa límites y gestiona tu paquete.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {tenants.length === 0 ? (
                                <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                    No tienes tiendas asignadas todavía.
                                </div>
                            ) : (
                                <div className="space-y-4">
                                    {tenants.map((tenant) => {
                                        const remaining = daysLeft(tenant.trial_ends_at);
                                        const isActive = tenant.status === 'active';
                                        const subscription = tenant.subscription;
                                        const plan = tenant.plan;
                                        const billing = tenant.billing;
                                        const canShowBilling = billing.can_manage;
                                        const usageEntries = Object.entries(tenant.usage);
                                        const isProcessingTenant = processing !== null;

                                        return (
                                            <div key={tenant.id} className="rounded-lg border p-4">
                                                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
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
                                                                {subscription && (
                                                                    <Badge variant={subscriptionVariant(subscription.status)}>
                                                                        {subscription.status_label}
                                                                    </Badge>
                                                                )}
                                                                {subscription?.plan && <Badge variant="outline">{subscription.plan}</Badge>}
                                                                {subscription?.status === 'trialing' && remaining !== null && (
                                                                    <Badge variant="secondary">
                                                                        {remaining === 0 ? 'Prueba vence hoy' : `Prueba: ${remaining} días`}
                                                                    </Badge>
                                                                )}
                                                                {subscription?.status === 'active' && subscription.current_period_end && (
                                                                    <Badge variant="outline">
                                                                        Hasta {formatDate(subscription.current_period_end)}
                                                                    </Badge>
                                                                )}
                                                                {subscription?.status === 'past_due' && (
                                                                    <Badge variant="destructive">
                                                                        Gracia hasta {formatDate(subscription.grace_ends_at)}
                                                                    </Badge>
                                                                )}
                                                                {subscription?.cancel_at_period_end && (
                                                                    <Badge variant="destructive">Cancela al final del periodo</Badge>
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

                                                {plan && (
                                                    <div className="bg-muted/20 mt-4 grid gap-4 rounded-md border p-3 lg:grid-cols-2">
                                                        <div className="space-y-2">
                                                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                                                <div>
                                                                    <p className="text-sm font-semibold">{plan.name}</p>
                                                                    <p className="text-muted-foreground text-xs">
                                                                        {formatMoney(plan.price, plan.currency)} / mes ·{' '}
                                                                        <span className="font-medium">IVA incluido</span>
                                                                    </p>
                                                                </div>
                                                                {subscription?.billing_provider && (
                                                                    <Badge variant="outline">
                                                                        {providerLabel(subscription.billing_provider)}
                                                                        {subscription.provider_status ? ` · ${subscription.provider_status}` : ''}
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                            {plan.description && <p className="text-muted-foreground text-xs">{plan.description}</p>}
                                                            <div className="flex flex-wrap gap-1.5">
                                                                {plan.features.length === 0 ? (
                                                                    <Badge variant="outline">Sin funciones adicionales</Badge>
                                                                ) : (
                                                                    plan.features.map((feature) => (
                                                                        <Badge key={feature} variant="secondary">
                                                                            {featureLabels[feature] ?? feature}
                                                                        </Badge>
                                                                    ))
                                                                )}
                                                            </div>
                                                        </div>

                                                        <div className="space-y-2">
                                                            <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">
                                                                Uso del paquete
                                                            </p>
                                                            <div className="grid gap-1.5 sm:grid-cols-2">
                                                                {usageEntries.map(([key, item]) => (
                                                                    <div
                                                                        key={key}
                                                                        className="bg-background flex items-center justify-between gap-2 rounded-md border px-2 py-1.5 text-xs"
                                                                    >
                                                                        <span className="text-muted-foreground">{item.label}</span>
                                                                        <span className="font-medium">
                                                                            {item.used} / {item.limit === null ? 'Ilimitado' : item.limit}
                                                                        </span>
                                                                    </div>
                                                                ))}
                                                            </div>
                                                        </div>
                                                    </div>
                                                )}

                                                {canShowBilling && (
                                                    <div className="mt-3 flex flex-wrap items-center gap-2">
                                                        {billing.can_checkout && (
                                                            <Button
                                                                size="sm"
                                                                disabled={isProcessingTenant}
                                                                onClick={() => postAction(route('billing.checkout', tenant.id))}
                                                            >
                                                                <CreditCard className="size-4" />
                                                                Pagar paquete
                                                                {billing.active_provider ? ` con ${billing.active_provider}` : ''}
                                                            </Button>
                                                        )}
                                                        {billing.can_portal && (
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={isProcessingTenant}
                                                                onClick={() => postAction(route('billing.portal', tenant.id))}
                                                            >
                                                                <ExternalLink className="size-4" />
                                                                Gestionar método de pago
                                                            </Button>
                                                        )}
                                                        {billing.can_cancel && (
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                disabled={isProcessingTenant}
                                                                onClick={() => {
                                                                    if (
                                                                        window.confirm(
                                                                            '¿Cancelar la suscripción al final del periodo actual? Conservarás el acceso hasta esa fecha.',
                                                                        )
                                                                    ) {
                                                                        postAction(route('billing.cancel', tenant.id));
                                                                    }
                                                                }}
                                                            >
                                                                Cancelar al final del periodo
                                                            </Button>
                                                        )}
                                                        {!billing.configured && (
                                                            <span className="text-muted-foreground flex items-center gap-1 text-xs">
                                                                <Wallet className="size-3.5" />
                                                                El cobro automático no está configurado. Un administrador puede activar tu paquete
                                                                manualmente.
                                                            </span>
                                                        )}
                                                    </div>
                                                )}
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
                                    <CardDescription>Administración global de tiendas y paquetes.</CardDescription>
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
                                <CardTitle>Suscripción</CardTitle>
                                <CardDescription>Resumen de facturación</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-2 text-sm">
                                {firstSubscription ? (
                                    <>
                                        <div className="flex justify-between gap-2">
                                            <span className="text-muted-foreground">Estado</span>
                                            <span>{firstSubscription.status_label}</span>
                                        </div>
                                        <div className="flex justify-between gap-2">
                                            <span className="text-muted-foreground">Periodo actual</span>
                                            <span>
                                                {formatDate(firstSubscription.current_period_start)} –{' '}
                                                {formatDate(firstSubscription.current_period_end)}
                                            </span>
                                        </div>
                                        <div className="flex justify-between gap-2">
                                            <span className="text-muted-foreground">Proveedor</span>
                                            <span>{providerLabel(firstSubscription.billing_provider)}</span>
                                        </div>
                                        {firstSubscription.last_payment_at && (
                                            <div className="flex justify-between gap-2">
                                                <span className="text-muted-foreground">Último pago</span>
                                                <span>{formatDate(firstSubscription.last_payment_at)}</span>
                                            </div>
                                        )}
                                        {firstSubscription.grace_ends_at && (
                                            <div className="flex justify-between gap-2">
                                                <span className="text-muted-foreground">Fin de gracia</span>
                                                <span>{formatDate(firstSubscription.grace_ends_at)}</span>
                                            </div>
                                        )}
                                    </>
                                ) : (
                                    <p className="text-muted-foreground text-xs">Aún no hay una suscripción registrada.</p>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
