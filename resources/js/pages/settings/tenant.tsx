import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import TenantLayout from '@/layouts/tenant-layout';
import { tenantUrl } from '@/lib/tenancy';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowUpRight, Store } from 'lucide-react';
import { FormEventHandler } from 'react';

interface TenantSettingsProps {
    tenant: {
        id: number;
        name: string;
        slug: string;
        domain: string | null;
        currency: string;
        timezone: string;
        subscription: {
            status_label: string;
            plan: string | null;
            current_period_end: string | null;
        } | null;
    };
    receiptFooter: string;
    currencies: Record<string, string>;
    timezones: string[];
    centralDomain: string;
    onboarding: boolean;
    workspace: boolean;
}

interface TenantSettingsForm {
    [key: string]: string;
    name: string;
    currency: string;
    timezone: string;
    receipt_footer: string;
}

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(iso));
}

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

export default function TenantSettings({ tenant, receiptFooter, currencies, timezones, centralDomain, onboarding, workspace }: TenantSettingsProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: workspace ? 'Panel' : 'Dashboard',
            href: workspace ? '/app' : '/dashboard',
        },
        {
            title: 'Configuración de tienda',
            href: `/stores/${tenant.id}/settings`,
        },
    ];

    const { data, setData, put, processing, errors } = useForm<TenantSettingsForm>({
        name: tenant.name,
        currency: tenant.currency,
        timezone: tenant.timezone,
        receipt_footer: receiptFooter,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('tenant.settings.update', tenant.id));
    };

    const storeUrl = `${tenantUrl(tenant.slug, centralDomain)}/app`;
    const PageLayout = workspace ? TenantLayout : AppLayout;

    return (
        <PageLayout breadcrumbs={breadcrumbs}>
            <Head title="Configuración de la tienda" />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-col gap-2">
                    <h1 className="text-2xl font-semibold tracking-tight">Configuración de la tienda</h1>
                    <p className="text-muted-foreground text-sm">
                        Ajusta los datos básicos que se usarán en la tienda, los tickets y los reportes.
                    </p>
                </div>

                {onboarding && (
                    <div className="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3">
                        <p className="font-medium text-emerald-700 dark:text-emerald-300">Tu tienda está creada</p>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Completa estos datos para empezar con buen pie. Puedes cambiarlos después.
                        </p>
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-[1fr_340px]">
                    <Card>
                        <CardHeader>
                            <CardTitle>Datos de la tienda</CardTitle>
                            <CardDescription>Nombre, moneda y zona horaria.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="grid gap-5">
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Nombre de la tienda</Label>
                                    <Input
                                        id="name"
                                        value={data.name}
                                        onChange={(event) => setData('name', event.target.value)}
                                        disabled={processing}
                                        required
                                        maxLength={255}
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="currency">Moneda</Label>
                                        <select
                                            id="currency"
                                            value={data.currency}
                                            onChange={(event) => setData('currency', event.target.value)}
                                            disabled={processing}
                                            className={selectClassName}
                                        >
                                            {Object.entries(currencies).map(([code, label]) => (
                                                <option key={code} value={code}>
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.currency} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="timezone">Zona horaria</Label>
                                        <select
                                            id="timezone"
                                            value={data.timezone}
                                            onChange={(event) => setData('timezone', event.target.value)}
                                            disabled={processing}
                                            className={selectClassName}
                                        >
                                            {timezones.map((timezone) => (
                                                <option key={timezone} value={timezone}>
                                                    {timezone}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.timezone} />
                                    </div>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="receipt_footer">Pie del ticket</Label>
                                    <Input
                                        id="receipt_footer"
                                        value={data.receipt_footer}
                                        onChange={(event) => setData('receipt_footer', event.target.value)}
                                        disabled={processing}
                                        maxLength={255}
                                        placeholder="Gracias por su compra"
                                    />
                                    <p className="text-muted-foreground text-xs">Se imprimirá al final de cada ticket.</p>
                                    <InputError message={errors.receipt_footer} />
                                </div>

                                <div className="flex flex-wrap items-center gap-3">
                                    <Button type="submit" disabled={processing}>
                                        Guardar configuración
                                    </Button>
                                    {onboarding &&
                                        (workspace ? (
                                            <Button asChild variant="ghost">
                                                <Link href="/app">Saltar por ahora</Link>
                                            </Button>
                                        ) : (
                                            <Button asChild variant="ghost">
                                                <a href={storeUrl}>Saltar por ahora</a>
                                            </Button>
                                        ))}
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Store className="size-4" />
                                Tu tienda
                            </CardTitle>
                            <CardDescription>Información de acceso y suscripción.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            <div>
                                <p className="text-muted-foreground text-xs">Dirección</p>
                                <a href={storeUrl} className="text-primary flex items-center gap-1 break-all hover:underline">
                                    {tenant.slug}.{centralDomain}
                                    <ArrowUpRight className="size-3.5 shrink-0" />
                                </a>
                            </div>
                            <div>
                                <p className="text-muted-foreground text-xs">Plan</p>
                                <p className="font-medium">{tenant.subscription?.plan ?? 'Por asignar'}</p>
                            </div>
                            <div>
                                <p className="text-muted-foreground text-xs">Estado</p>
                                <p className="font-medium">{tenant.subscription?.status_label ?? 'Sin suscripción'}</p>
                            </div>
                            <div>
                                <p className="text-muted-foreground text-xs">Periodo hasta</p>
                                <p className="font-medium">{formatDate(tenant.subscription?.current_period_end ?? null)}</p>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </PageLayout>
    );
}
