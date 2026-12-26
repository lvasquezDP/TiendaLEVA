import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, CheckCircle2, CreditCard, ExternalLink, Wallet, XCircle } from 'lucide-react';
import { useState } from 'react';

interface SubscriptionSummary {
    status: string;
    status_label: string;
    current_period_start: string | null;
    current_period_end: string | null;
    billing_provider: string | null;
    provider_status: string | null;
    cancel_at_period_end: boolean;
    grace_ends_at: string | null;
    last_payment_at: string | null;
    last_payment_failed_at: string | null;
    canceled_at: string | null;
    trial_ends_at: string | null;
}

interface PlanSummary {
    id: number;
    name: string;
    description: string | null;
    price: string;
    currency: string;
    interval: string;
    features: Array<{ key: string; label: string }>;
}

interface UsageItem {
    label: string;
    used: number;
    limit: number | null;
}

interface BillingActions {
    active_provider: string | null;
    configured: boolean;
    manual: boolean;
    can_manage: boolean;
    can_checkout: boolean;
    can_portal: boolean;
    can_cancel: boolean;
}

interface SubscriptionPageProps {
    tenantStatus: string;
    subscription: SubscriptionSummary | null;
    plan: PlanSummary | null;
    usage: Record<string, UsageItem>;
    billing: BillingActions;
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        id: number;
        name: string;
        slug: string;
        currency: string;
        timezone: string;
        status?: string;
    } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Suscripción',
        href: '/app/suscripcion',
    },
];

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(iso));
}

function formatMoney(amount: string, currency: string): string {
    const value = Number(amount);

    try {
        return new Intl.NumberFormat('es', { style: 'currency', currency, minimumFractionDigits: 2 }).format(value);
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

export default function TenantSubscription({ tenantStatus, subscription, plan, usage, billing }: SubscriptionPageProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { hasFeature } = useTenantFeatures();
    const [processing, setProcessing] = useState<string | null>(null);
    const showLocations = hasFeature('locations');

    const tenantId = tenant?.id;
    const usageEntries = Object.entries(usage).filter(([key]) => showLocations || !['max_branches', 'max_warehouses'].includes(key));
    const isCanceled = subscription?.status === 'canceled';
    const isSuspended = tenantStatus !== 'active' || subscription?.status === 'suspended';

    const postAction = (url: string) => {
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

    const cancelSubscription = () => {
        if (!tenantId) {
            return;
        }

        if (
            window.confirm(
                '¿Cancelar la suscripción al final del periodo actual? Conservarás el acceso hasta esa fecha y después la tienda quedará suspendida.',
            )
        ) {
            postAction(route('billing.cancel', tenantId));
        }
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Suscripción" />
            <div className="flex flex-1 flex-col gap-6 p-4" data-testid="tenant-subscription">
                <div className="flex flex-col gap-2">
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold tracking-tight">Suscripción</h1>
                        {subscription && <Badge variant={subscriptionVariant(subscription.status)}>{subscription.status_label}</Badge>}
                        {subscription?.cancel_at_period_end && <Badge variant="destructive">Cancela al final del periodo</Badge>}
                    </div>
                    <p className="text-muted-foreground text-sm">
                        Revisa el paquete de {tenant?.name ?? 'tu tienda'}, el uso de tus límites y el estado del periodo actual.
                    </p>
                </div>

                {isSuspended && (
                    <div className="border-destructive/30 bg-destructive/10 text-destructive flex items-start gap-2 rounded-lg border px-4 py-3 text-sm">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        <div>
                            <p className="font-medium">La tienda está suspendida.</p>
                            <p className="text-muted-foreground mt-1">
                                Comunícate con soporte o espera la reactivación de tu paquete para volver a usar TiendaLEVA.
                            </p>
                        </div>
                    </div>
                )}

                {subscription?.cancel_at_period_end && !isCanceled && (
                    <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-700 dark:text-amber-300">
                        La suscripción se cancelará al final del periodo actual
                        {subscription.current_period_end ? ` (${formatDate(subscription.current_period_end)})` : ''}. Hasta entonces conservas el acceso.
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <CreditCard className="size-5" />
                                {plan?.name ?? 'Paquete actual'}
                            </CardTitle>
                            <CardDescription>{plan?.description ?? 'Sin descripción configurada.'}</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {plan ? (
                                <>
                                    <div className="flex flex-wrap items-baseline gap-2">
                                        <p className="text-3xl font-semibold">{formatMoney(plan.price, plan.currency)}</p>
                                        <span className="text-muted-foreground text-sm">/ mes · IVA incluido</span>
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground mb-2 text-xs font-medium tracking-wide uppercase">Funciones incluidas</p>
                                        <div className="flex flex-wrap gap-1.5">
                                            {plan.features.length === 0 ? (
                                                <Badge variant="outline">Sin funciones adicionales</Badge>
                                            ) : (
                                                plan.features.map((feature) => (
                                                    <Badge key={feature.key} variant="secondary" className="gap-1">
                                                        <CheckCircle2 className="size-3" />
                                                        {feature.label}
                                                    </Badge>
                                                ))
                                            )}
                                        </div>
                                    </div>
                                </>
                            ) : (
                                <p className="text-muted-foreground text-sm">La tienda aún no tiene un paquete asignado.</p>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <CalendarClock className="size-5" />
                                Periodo y estado
                            </CardTitle>
                            <CardDescription>Vigencia de la suscripción actual.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">Estado</span>
                                <span>{subscription?.status_label ?? 'Sin suscripción'}</span>
                            </div>
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">Proveedor</span>
                                <span>{providerLabel(subscription?.billing_provider)}</span>
                            </div>
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">Inicio</span>
                                <span>{formatDate(subscription?.current_period_start ?? null)}</span>
                            </div>
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">
                                    {subscription?.status === 'trialing' ? 'Fin de prueba' : 'Fin del periodo'}
                                </span>
                                <span>{formatDate(subscription?.current_period_end ?? null)}</span>
                            </div>
                            {subscription?.grace_ends_at && (
                                <div className="flex justify-between gap-2">
                                    <span className="text-muted-foreground">Fin de gracia</span>
                                    <span>{formatDate(subscription.grace_ends_at)}</span>
                                </div>
                            )}
                            {subscription?.last_payment_at && (
                                <div className="flex justify-between gap-2">
                                    <span className="text-muted-foreground">Último pago</span>
                                    <span>{formatDate(subscription.last_payment_at)}</span>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Uso vs límites</CardTitle>
                        <CardDescription>El límite personalizado de tu tienda, si existe, tiene prioridad sobre el del paquete.</CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {usageEntries.map(([key, item]) => {
                            const limit = item.limit;
                            const percent = limit === null ? 0 : limit === 0 ? 100 : Math.min(100, Math.round((item.used / limit) * 100));

                            return (
                                <div key={key} className="rounded-lg border p-4" data-testid={`subscription-usage-${key}`}>
                                    <div className="flex items-baseline justify-between gap-2">
                                        <p className="text-sm font-medium">{item.label}</p>
                                        <p className="text-sm font-semibold">
                                            {item.used} / {limit === null ? 'Ilimitado' : limit}
                                        </p>
                                    </div>
                                    {limit !== null && (
                                        <div className="bg-muted mt-3 h-2 overflow-hidden rounded-full">
                                            <div
                                                className={`h-full rounded-full ${percent >= 100 ? 'bg-destructive' : 'bg-emerald-500'}`}
                                                style={{ width: `${percent}%` }}
                                            />
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Gestión de la suscripción</CardTitle>
                        <CardDescription>
                            {billing.configured
                                ? `Cobro automático con ${billing.active_provider ?? 'pasarela configurada'}.`
                                : 'El cobro automático no está configurado; la activación es manual.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-wrap items-center gap-2">
                        {billing.configured && billing.can_checkout && tenantId && (
                            <Button disabled={processing !== null} onClick={() => postAction(route('billing.checkout', tenantId))}>
                                <CreditCard className="size-4" />
                                Pagar paquete{billing.active_provider ? ` con ${billing.active_provider}` : ''}
                            </Button>
                        )}
                        {billing.configured && billing.can_portal && tenantId && (
                            <Button variant="outline" disabled={processing !== null} onClick={() => postAction(route('billing.portal', tenantId))}>
                                <ExternalLink className="size-4" />
                                Gestionar método de pago
                            </Button>
                        )}
                        {billing.can_cancel && tenantId && (
                            <Button variant="ghost" disabled={processing !== null} onClick={cancelSubscription}>
                                <XCircle className="size-4" />
                                Cancelar al final del periodo
                            </Button>
                        )}
                        {!billing.configured && (
                            <span className="text-muted-foreground flex items-center gap-1 text-xs">
                                <Wallet className="size-3.5" />
                                Un administrador de la plataforma puede activar tu paquete manualmente. También puedes cancelar al final del periodo.
                            </span>
                        )}
                        {subscription && subscription.status !== 'active' && subscription.status !== 'trialing' && !billing.can_cancel && (
                            <span className="text-muted-foreground text-xs">No hay acciones disponibles para el estado actual.</span>
                        )}
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
