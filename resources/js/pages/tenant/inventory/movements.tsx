import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, History } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface MovementRow {
    id: number;
    product: {
        name: string;
        sku: string;
    } | null;
    warehouse: {
        name: string;
    } | null;
    type: string;
    type_label: string;
    quantity: number;
    notes: string | null;
    user: string | null;
    created_at: string;
}

interface WarehouseOption {
    id: number;
    name: string;
    branch: {
        id: number;
        name: string;
    } | null;
}

interface MovementsProps {
    movements: Paginated<MovementRow>;
    warehouses: WarehouseOption[];
    types: Record<string, string>;
    filters: {
        warehouse_id: number | null;
        type: string | null;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Inventario',
        href: '/app/inventory',
    },
    {
        title: 'Movimientos',
        href: '/app/inventory/movements',
    },
];

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

function formatDate(iso: string): string {
    return new Intl.DateTimeFormat('es', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(iso));
}

function formatQuantity(value: number): string {
    return `${value > 0 ? '+' : ''}${value.toLocaleString('es', { maximumFractionDigits: 3 })}`;
}

function typeVariant(type: string): 'default' | 'secondary' | 'outline' | 'destructive' {
    switch (type) {
        case 'initial':
        case 'purchase':
            return 'default';
        case 'transfer_in':
        case 'return':
            return 'secondary';
        case 'transfer_out':
            return 'outline';
        case 'adjustment':
            return 'outline';
        default:
            return 'outline';
    }
}

export default function InventoryMovements({ movements, warehouses, types, filters }: MovementsProps) {
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    const showWarehouseFilter = showLocations && warehouses.length > 1;
    const [warehouseId, setWarehouseId] = useState(filters.warehouse_id ? String(filters.warehouse_id) : '');
    const [type, setType] = useState(filters.type ?? '');

    const applyFilters: FormEventHandler = (event) => {
        event.preventDefault();

        router.get(
            route('tenant.inventory.movements'),
            {
                warehouse_id: warehouseId || '',
                type: type || '',
            },
            { preserveState: true, replace: true },
        );
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Movimientos de inventario" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Movimientos de inventario</h1>
                        <p className="text-muted-foreground text-sm">Historial de entradas, salidas y ajustes.</p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('tenant.inventory.index')}>
                            <ArrowLeft className="size-4" />
                            Volver al inventario
                        </Link>
                    </Button>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Historial</CardTitle>
                        <CardDescription>{movements.total} movimientos registrados.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={applyFilters} className="mb-4 flex flex-wrap items-end gap-3">
                            {showWarehouseFilter && (
                                <div className="grid w-full max-w-xs gap-2">
                                    <Label htmlFor="filter_warehouse">Almacén</Label>
                                    <select
                                        id="filter_warehouse"
                                        value={warehouseId}
                                        onChange={(event) => setWarehouseId(event.target.value)}
                                        className={selectClassName}
                                    >
                                        <option value="">Todos los almacenes</option>
                                        {warehouses.map((warehouse) => (
                                            <option key={warehouse.id} value={String(warehouse.id)}>
                                                {warehouse.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}

                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="filter_type">Tipo</Label>
                                <select
                                    id="filter_type"
                                    value={type}
                                    onChange={(event) => setType(event.target.value)}
                                    className={selectClassName}
                                >
                                    <option value="">Todos los tipos</option>
                                    {Object.entries(types).map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <Button type="submit" variant="secondary">
                                <History className="size-4" />
                                Filtrar
                            </Button>

                            {(filters.warehouse_id || filters.type) && (
                                <Button asChild variant="ghost">
                                    <Link href={route('tenant.inventory.movements')}>Limpiar</Link>
                                </Button>
                            )}
                        </form>

                        <div className="overflow-x-auto">
                            <table className={`w-full ${showLocations ? 'min-w-[900px]' : 'min-w-[760px]'} text-sm`}>
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="px-3 py-2 font-medium">Fecha</th>
                                        <th className="px-3 py-2 font-medium">Producto</th>
                                        {showLocations && <th className="px-3 py-2 font-medium">Almacén</th>}
                                        <th className="px-3 py-2 font-medium">Tipo</th>
                                        <th className="px-3 py-2 text-right font-medium">Cantidad</th>
                                        <th className="px-3 py-2 font-medium">Usuario</th>
                                        <th className="px-3 py-2 font-medium">Nota</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {movements.data.map((movement) => (
                                        <tr key={movement.id} className="hover:bg-muted/40 border-b last:border-0">
                                            <td className="px-3 py-3 text-xs">{formatDate(movement.created_at)}</td>
                                            <td className="px-3 py-3">
                                                <p className="font-medium">{movement.product?.name ?? 'Producto eliminado'}</p>
                                                <p className="text-muted-foreground text-xs">{movement.product?.sku ?? ''}</p>
                                            </td>
                                            {showLocations && <td className="px-3 py-3">{movement.warehouse?.name ?? '—'}</td>}
                                            <td className="px-3 py-3">
                                                <Badge variant={typeVariant(movement.type)}>{movement.type_label}</Badge>
                                            </td>
                                            <td className="px-3 py-3 text-right font-medium">{formatQuantity(movement.quantity)}</td>
                                            <td className="px-3 py-3 text-xs">{movement.user ?? 'Sistema'}</td>
                                            <td className="text-muted-foreground max-w-52 truncate px-3 py-3 text-xs">
                                                {movement.notes ?? '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {movements.data.length === 0 && (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                No hay movimientos con esos filtros.
                            </div>
                        )}

                        <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                            <p className="text-muted-foreground text-xs">
                                Página {movements.current_page} de {movements.last_page}
                            </p>
                            <div className="flex gap-2">
                                {movements.prev_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={movements.prev_page_url}>Anterior</Link>
                                    </Button>
                                ) : (
                                    <Button variant="outline" size="sm" disabled>
                                        Anterior
                                    </Button>
                                )}
                                {movements.next_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={movements.next_page_url}>Siguiente</Link>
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
