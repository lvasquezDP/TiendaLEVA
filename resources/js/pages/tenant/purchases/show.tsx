import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantFeatures, useTenantPermissions } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Pencil, XCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

interface PurchaseItemRow {
    id: number;
    product_name: string;
    sku: string | null;
    quantity: number;
    unit_cost: string;
    tax_rate: string;
    tax_included: boolean;
    line_subtotal: string;
    line_tax: string;
    line_total: string;
}

interface PurchasePaymentRow {
    id: number;
    amount: string;
    method: string;
    method_label: string;
    reference: string | null;
    notes: string | null;
    paid_at: string | null;
    created_by: string | null;
    created_at: string | null;
}

interface PurchaseShowProps {
    purchase: {
        id: number;
        status: string;
        status_label: string;
        document_number: string | null;
        purchased_at: string | null;
        received_at: string | null;
        notes: string | null;
        subtotal: string;
        tax_total: string;
        total: string;
        paid_total: string;
        balance_total: string;
        supplier: { id: number; name: string } | null;
        warehouse: { id: number; name: string } | null;
        user: { id: number; name: string } | null;
        items: PurchaseItemRow[];
        payments: PurchasePaymentRow[];
    };
    paymentMethods: Record<string, string>;
    today: string;
}

interface PaymentForm {
    [key: string]: string;
    amount: string;
    method: string;
    paid_at: string;
    reference: string;
    notes: string;
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        currency: string;
    } | null;
}

function formatDate(iso: string | null, withTime = false): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', {
        dateStyle: 'medium',
        ...(withTime ? { timeStyle: 'short' } : {}),
    }).format(new Date(iso.length === 10 ? `${iso}T12:00:00` : iso));
}

function statusVariant(status: string): 'default' | 'secondary' | 'outline' | 'destructive' {
    switch (status) {
        case 'received':
            return 'default';
        case 'draft':
            return 'secondary';
        case 'canceled':
            return 'destructive';
        default:
            return 'outline';
    }
}

export default function PurchaseShow({ purchase, paymentMethods, today }: PurchaseShowProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { can } = useTenantPermissions();
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    const paidTotal = Number(purchase.paid_total);
    const balanceTotal = Number(purchase.balance_total);
    const isReceived = purchase.status === 'received';
    const isPaid = isReceived && balanceTotal < 0.005;
    const isPartialPayment = isReceived && paidTotal > 0 && !isPaid;
    const canRegisterPayment = can('purchasing.manage') && isReceived && !isPaid;

    const paymentForm = useForm<PaymentForm>({
        amount: balanceTotal > 0 ? balanceTotal.toFixed(2) : '',
        method: 'transfer',
        paid_at: today,
        reference: '',
        notes: '',
    });

    const submitPayment: FormEventHandler = (event) => {
        event.preventDefault();

        paymentForm.post(route('tenant.purchases.payments.store', purchase.id), {
            preserveScroll: true,
            onSuccess: () => paymentForm.reset('amount', 'reference', 'notes'),
        });
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Panel',
            href: '/app',
        },
        {
            title: 'Compras',
            href: '/app/purchases',
        },
        {
            title: `Compra #${purchase.id}`,
            href: `/app/purchases/${purchase.id}`,
        },
    ];

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'USD',
        minimumFractionDigits: 2,
    });

    const receive = () => {
        if (!window.confirm(showLocations ? '¿Recibir esta compra? Se sumará el stock al almacén seleccionado.' : '¿Recibir esta compra? Se sumará el stock al inventario.')) {
            return;
        }

        router.post(route('tenant.purchases.receive', purchase.id), {}, { preserveScroll: true });
    };

    const cancel = () => {
        if (!window.confirm('¿Cancelar esta compra? No se modificará el stock.')) {
            return;
        }

        router.post(route('tenant.purchases.cancel', purchase.id), {}, { preserveScroll: true });
    };

    const isDraft = purchase.status === 'draft';

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title={`Compra #${purchase.id}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold tracking-tight">Compra #{purchase.id}</h1>
                            <Badge variant={statusVariant(purchase.status)}>{purchase.status_label}</Badge>
                            {isReceived && (
                                <Badge variant={isPaid ? 'default' : isPartialPayment ? 'secondary' : 'outline'}>
                                    {isPaid ? 'Pagada' : isPartialPayment ? 'Pago parcial' : 'Pago pendiente'}
                                </Badge>
                            )}
                        </div>
                        <p className="text-muted-foreground text-sm">
                            {purchase.purchased_at ? formatDate(purchase.purchased_at) : 'Sin fecha'}
                            {purchase.document_number ? ` · ${purchase.document_number}` : ''}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={route('tenant.purchases.index')}>
                                <ArrowLeft className="size-4" />
                                Volver a compras
                            </Link>
                        </Button>
                        {isDraft && (
                            <>
                                <Button asChild variant="outline">
                                    <Link href={route('tenant.purchases.edit', purchase.id)}>
                                        <Pencil className="size-4" />
                                        Editar
                                    </Link>
                                </Button>
                                <Button variant="secondary" onClick={cancel}>
                                    <XCircle className="size-4" />
                                    Cancelar
                                </Button>
                                <Button onClick={receive}>
                                    <CheckCircle2 className="size-4" />
                                    Recibir compra
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
                    <div className="flex flex-col gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>Productos</CardTitle>
                                <CardDescription>{purchase.items.length} líneas.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[720px] text-sm">
                                        <thead>
                                            <tr className="text-muted-foreground border-b text-left">
                                                <th className="px-3 py-2 font-medium">Producto</th>
                                                <th className="px-3 py-2 text-right font-medium">Cantidad</th>
                                                <th className="px-3 py-2 text-right font-medium">Costo</th>
                                                <th className="px-3 py-2 text-right font-medium">Impuesto</th>
                                                <th className="px-3 py-2 text-right font-medium">Subtotal</th>
                                                <th className="px-3 py-2 text-right font-medium">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {purchase.items.map((item) => (
                                                <tr key={item.id} className="border-b last:border-0">
                                                    <td className="px-3 py-3">
                                                        <p className="font-medium">{item.product_name}</p>
                                                        <p className="text-muted-foreground text-xs">{item.sku ?? '—'}</p>
                                                    </td>
                                                    <td className="px-3 py-3 text-right">
                                                        {item.quantity.toLocaleString('es', { maximumFractionDigits: 3 })}
                                                    </td>
                                                    <td className="px-3 py-3 text-right">{money.format(Number(item.unit_cost))}</td>
                                                    <td className="px-3 py-3 text-right">
                                                        {Number(item.tax_rate)}%
                                                        <span className="text-muted-foreground ml-1 text-xs">
                                                            {item.tax_included ? 'incl.' : 'adic.'}
                                                        </span>
                                                    </td>
                                                    <td className="px-3 py-3 text-right">{money.format(Number(item.line_subtotal))}</td>
                                                    <td className="px-3 py-3 text-right font-medium">{money.format(Number(item.line_total))}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        <Card data-testid="purchase-payments">
                            <CardHeader>
                                <CardTitle>Pagos a proveedor</CardTitle>
                                <CardDescription>
                                    {purchase.payments.length === 0
                                        ? 'Aún no hay pagos registrados para esta compra.'
                                        : `${purchase.payments.length} ${purchase.payments.length === 1 ? 'pago registrado' : 'pagos registrados'} · Pagado ${money.format(paidTotal)} · Saldo ${money.format(balanceTotal)}`}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {purchase.payments.length > 0 ? (
                                    <div className="overflow-x-auto">
                                        <table className="w-full min-w-[720px] text-sm">
                                            <thead>
                                                <tr className="text-muted-foreground border-b text-left">
                                                    <th className="px-3 py-2 font-medium">Fecha</th>
                                                    <th className="px-3 py-2 font-medium">Método</th>
                                                    <th className="px-3 py-2 font-medium">Referencia</th>
                                                    <th className="px-3 py-2 font-medium">Notas</th>
                                                    <th className="px-3 py-2 font-medium">Registró</th>
                                                    <th className="px-3 py-2 text-right font-medium">Monto</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {purchase.payments.map((payment) => (
                                                    <tr key={payment.id} className="border-b last:border-0">
                                                        <td className="px-3 py-2">{formatDate(payment.paid_at)}</td>
                                                        <td className="px-3 py-2">
                                                            <Badge variant="outline">{payment.method_label}</Badge>
                                                        </td>
                                                        <td className="px-3 py-2 font-mono text-xs">{payment.reference ?? '—'}</td>
                                                        <td className="px-3 py-2">{payment.notes ?? '—'}</td>
                                                        <td className="px-3 py-2">{payment.created_by ?? '—'}</td>
                                                        <td className="px-3 py-2 text-right font-medium">{money.format(Number(payment.amount))}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                ) : (
                                    <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                        {isReceived
                                            ? 'Registra el primer pago para llevar el saldo pendiente.'
                                            : 'Los pagos se pueden registrar cuando la compra esté recibida.'}
                                    </div>
                                )}

                                {canRegisterPayment && (
                                    <form onSubmit={submitPayment} className="space-y-3 rounded-xl border p-4">
                                        <div>
                                            <h3 className="font-medium">Registrar pago</h3>
                                            <p className="text-muted-foreground text-xs">
                                                Saldo pendiente: {money.format(balanceTotal)}. No se pueden registrar pagos mayores al saldo.
                                            </p>
                                        </div>

                                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                            <div className="grid gap-2">
                                                <Label htmlFor="payment_amount">Monto</Label>
                                                <Input
                                                    id="payment_amount"
                                                    data-testid="purchase-payment-amount"
                                                    type="number"
                                                    min="0.01"
                                                    max={balanceTotal.toFixed(2)}
                                                    step="0.01"
                                                    value={paymentForm.data.amount}
                                                    onChange={(event) => paymentForm.setData('amount', event.target.value)}
                                                    disabled={paymentForm.processing}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="payment_method">Método</Label>
                                                <select
                                                    id="payment_method"
                                                    data-testid="purchase-payment-method"
                                                    value={paymentForm.data.method}
                                                    onChange={(event) => paymentForm.setData('method', event.target.value)}
                                                    disabled={paymentForm.processing}
                                                    className="border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                                >
                                                    {Object.entries(paymentMethods).map(([value, label]) => (
                                                        <option key={value} value={value}>
                                                            {label}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="payment_paid_at">Fecha del pago</Label>
                                                <Input
                                                    id="payment_paid_at"
                                                    data-testid="purchase-payment-date"
                                                    type="date"
                                                    value={paymentForm.data.paid_at}
                                                    onChange={(event) => paymentForm.setData('paid_at', event.target.value)}
                                                    disabled={paymentForm.processing}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="payment_reference">Referencia (opcional)</Label>
                                                <Input
                                                    id="payment_reference"
                                                    data-testid="purchase-payment-reference"
                                                    value={paymentForm.data.reference}
                                                    onChange={(event) => paymentForm.setData('reference', event.target.value)}
                                                    maxLength={120}
                                                    disabled={paymentForm.processing}
                                                />
                                            </div>
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="payment_notes">Notas (opcional)</Label>
                                            <Input
                                                id="payment_notes"
                                                data-testid="purchase-payment-notes"
                                                value={paymentForm.data.notes}
                                                onChange={(event) => paymentForm.setData('notes', event.target.value)}
                                                maxLength={1000}
                                                disabled={paymentForm.processing}
                                            />
                                        </div>

                                        <InputError
                                            message={
                                                paymentForm.errors.amount ??
                                                paymentForm.errors.method ??
                                                paymentForm.errors.paid_at ??
                                                paymentForm.errors.reference ??
                                                paymentForm.errors.notes
                                            }
                                        />

                                        <div className="flex justify-end">
                                            <Button type="submit" data-testid="purchase-payment-submit" disabled={paymentForm.processing}>
                                                {paymentForm.processing ? 'Registrando…' : 'Registrar pago'}
                                            </Button>
                                        </div>
                                    </form>
                                )}
                            </CardContent>
                        </Card>

                        {purchase.notes && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Notas</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-sm whitespace-pre-line">{purchase.notes}</p>
                                </CardContent>
                            </Card>
                        )}
                    </div>

                    <div className="flex flex-col gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>Resumen</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2 text-sm">
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Subtotal</span>
                                    <span>{money.format(Number(purchase.subtotal))}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Impuestos</span>
                                    <span>{money.format(Number(purchase.tax_total))}</span>
                                </div>
                                <div className="flex justify-between border-t pt-2 text-base font-semibold">
                                    <span>Total</span>
                                    <span>{money.format(Number(purchase.total))}</span>
                                </div>
                                {isReceived && (
                                    <>
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">Pagado</span>
                                            <span>{money.format(paidTotal)}</span>
                                        </div>
                                        <div className="flex justify-between border-t pt-2 font-semibold">
                                            <span>Saldo pendiente</span>
                                            <span className={isPaid ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}>
                                                {money.format(balanceTotal)}
                                            </span>
                                        </div>
                                    </>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Información</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm">
                                <div>
                                    <p className="text-muted-foreground text-xs">Proveedor</p>
                                    <p className="font-medium">{purchase.supplier?.name ?? '—'}</p>
                                </div>
                                {showLocations && (
                                    <div>
                                        <p className="text-muted-foreground text-xs">Almacén de destino</p>
                                        <p className="font-medium">{purchase.warehouse?.name ?? '—'}</p>
                                    </div>
                                )}
                                <div>
                                    <p className="text-muted-foreground text-xs">Creada por</p>
                                    <p className="font-medium">{purchase.user?.name ?? '—'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground text-xs">Fecha de compra</p>
                                    <p className="font-medium">{formatDate(purchase.purchased_at)}</p>
                                </div>
                                {purchase.received_at && (
                                    <div>
                                        <p className="text-muted-foreground text-xs">Recibida</p>
                                        <p className="font-medium">{formatDate(purchase.received_at, true)}</p>
                                    </div>
                                )}
                                {purchase.document_number && (
                                    <div>
                                        <p className="text-muted-foreground text-xs">Documento</p>
                                        <p className="font-mono text-xs">{purchase.document_number}</p>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </TenantLayout>
    );
}
