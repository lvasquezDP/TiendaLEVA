import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, Plus, Search, Upload } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface PurchaseRow {
    id: number;
    document_number: string | null;
    purchased_at: string | null;
    supplier: string | null;
    warehouse: string | null;
    items_count: number;
    subtotal: string;
    tax_total: string;
    total: string;
    status: string;
    status_label: string;
}

interface SupplierOption {
    id: number;
    name: string;
}

interface PurchasesIndexProps {
    purchases: Paginated<PurchaseRow>;
    suppliers: SupplierOption[];
    statuses: Record<string, string>;
    filters: {
        status: string | null;
        supplier_id: number | null;
        from: string | null;
        to: string | null;
    };
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        currency: string;
    } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Compras',
        href: '/app/purchases',
    },
];

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { day: '2-digit', month: 'short', year: 'numeric' }).format(
        new Date(iso.length === 10 ? `${iso}T12:00:00` : iso),
    );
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

export default function PurchasesIndex({ purchases, suppliers, statuses, filters }: PurchasesIndexProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    const [supplierId, setSupplierId] = useState(filters.supplier_id ? String(filters.supplier_id) : '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'USD',
        minimumFractionDigits: 2,
    });

    const applyFilters: FormEventHandler = (event) => {
        event.preventDefault();

        router.get(
            route('tenant.purchases.index'),
            {
                supplier_id: supplierId || '',
                status: status || '',
                from: from || '',
                to: to || '',
            },
            { preserveState: true, replace: true },
        );
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Compras" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Compras</h1>
                        <p className="text-muted-foreground text-sm">Órdenes de compra y recepción de mercancía.</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {hasFeature('supplier_documents') && (
                            <Button asChild variant="outline">
                                <Link href={route('tenant.supplier-documents.create')}>
                                    <Upload className="size-4" />
                                    Importar ticket
                                </Link>
                            </Button>
                        )}
                        <Button asChild>
                            <Link href={route('tenant.purchases.create')}>
                                <Plus className="size-4" />
                                Nueva compra
                            </Link>
                        </Button>
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Historial de compras</CardTitle>
                        <CardDescription>{purchases.total} compras registradas.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={applyFilters} className="mb-4 flex flex-wrap items-end gap-3">
                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="filter_supplier">Proveedor</Label>
                                <select
                                    id="filter_supplier"
                                    value={supplierId}
                                    onChange={(event) => setSupplierId(event.target.value)}
                                    className={selectClassName}
                                >
                                    <option value="">Todos los proveedores</option>
                                    {suppliers.map((supplier) => (
                                        <option key={supplier.id} value={String(supplier.id)}>
                                            {supplier.name}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="filter_status">Estado</Label>
                                <select
                                    id="filter_status"
                                    value={status}
                                    onChange={(event) => setStatus(event.target.value)}
                                    className={selectClassName}
                                >
                                    <option value="">Todos los estados</option>
                                    {Object.entries(statuses).map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="filter_from">Desde</Label>
                                <Input id="filter_from" type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
                            </div>

                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="filter_to">Hasta</Label>
                                <Input id="filter_to" type="date" value={to} onChange={(event) => setTo(event.target.value)} />
                            </div>

                            <Button type="submit" variant="secondary">
                                <Search className="size-4" />
                                Filtrar
                            </Button>

                            {(filters.supplier_id || filters.status || filters.from || filters.to) && (
                                <Button asChild variant="ghost">
                                    <Link href={route('tenant.purchases.index')}>Limpiar</Link>
                                </Button>
                            )}
                        </form>

                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[900px] text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="px-3 py-2 font-medium">Compra</th>
                                        <th className="px-3 py-2 font-medium">Fecha</th>
                                        <th className="px-3 py-2 font-medium">Proveedor</th>
                                        {showLocations && <th className="px-3 py-2 font-medium">Almacén</th>}
                                        <th className="px-3 py-2 text-right font-medium">Ítems</th>
                                        <th className="px-3 py-2 text-right font-medium">Total</th>
                                        <th className="px-3 py-2 font-medium">Estado</th>
                                        <th className="px-3 py-2 text-right font-medium">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {purchases.data.map((purchase) => (
                                        <tr key={purchase.id} className="hover:bg-muted/40 border-b last:border-0">
                                            <td className="px-3 py-3">
                                                <p className="font-medium">#{purchase.id}</p>
                                                {purchase.document_number && (
                                                    <p className="text-muted-foreground text-xs">{purchase.document_number}</p>
                                                )}
                                            </td>
                                            <td className="px-3 py-3">{formatDate(purchase.purchased_at)}</td>
                                            <td className="px-3 py-3">{purchase.supplier ?? '-'}</td>
                                            {showLocations && <td className="px-3 py-3">{purchase.warehouse ?? '-'}</td>}
                                            <td className="px-3 py-3 text-right">{purchase.items_count}</td>
                                            <td className="px-3 py-3 text-right">{money.format(Number(purchase.total))}</td>
                                            <td className="px-3 py-3">
                                                <Badge variant={statusVariant(purchase.status)}>{purchase.status_label}</Badge>
                                            </td>
                                            <td className="px-3 py-3">
                                                <div className="flex justify-end">
                                                    <Button asChild variant="ghost" size="sm">
                                                        <Link href={route('tenant.purchases.show', purchase.id)}>
                                                            <Eye className="size-4" />
                                                            <span className="sr-only">Ver</span>
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {purchases.data.length === 0 && (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                {filters.status || filters.supplier_id || filters.from || filters.to
                                    ? 'No hay compras con esos filtros.'
                                    : 'Todavía no hay compras registradas.'}
                            </div>
                        )}

                        <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                            <p className="text-muted-foreground text-xs">
                                Página {purchases.current_page} de {purchases.last_page}
                            </p>
                            <div className="flex gap-2">
                                {purchases.prev_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={purchases.prev_page_url}>Anterior</Link>
                                    </Button>
                                ) : (
                                    <Button variant="outline" size="sm" disabled>
                                        Anterior
                                    </Button>
                                )}
                                {purchases.next_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={purchases.next_page_url}>Siguiente</Link>
                                    </Button>
                                ) : (
                                    <Button variant="outline" size="sm" disabled>
                                        Siguiente
                                    </Button>
                                )}
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
