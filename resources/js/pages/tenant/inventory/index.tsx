import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeftRight, Building2, History, SlidersHorizontal } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface StockRow {
    id: number;
    product: {
        id: number;
        name: string;
        sku: string;
        unit: string;
    };
    warehouse: {
        id: number;
        name: string;
        branch: {
            id: number;
            name: string;
        } | null;
    };
    quantity: number;
    min_quantity: number;
    is_low: boolean;
}

interface WarehouseOption {
    id: number;
    name: string;
    branch: {
        id: number;
        name: string;
    } | null;
}

interface ProductOption {
    id: number;
    name: string;
    sku: string;
}

interface InventoryProps {
    stocks: Paginated<StockRow>;
    warehouses: WarehouseOption[];
    products: ProductOption[];
    filters: {
        warehouse_id: number | null;
        low_stock: boolean;
    };
    lowStockCount: number;
}

interface AdjustmentForm {
    [key: string]: string;
    product_id: string;
    warehouse_id: string;
    new_quantity: string;
    notes: string;
}

interface TransferForm {
    [key: string]: string;
    product_id: string;
    from_warehouse_id: string;
    to_warehouse_id: string;
    quantity: string;
    notes: string;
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
];

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

function formatQuantity(value: number): string {
    return value.toLocaleString('es', { maximumFractionDigits: 3 });
}

export default function InventoryIndex({ stocks, warehouses, products, filters, lowStockCount }: InventoryProps) {
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    const showWarehousePicker = showLocations && warehouses.length > 1;
    const [warehouseId, setWarehouseId] = useState(filters.warehouse_id ? String(filters.warehouse_id) : '');
    const [lowStock, setLowStock] = useState(filters.low_stock);

    const defaultWarehouseId = filters.warehouse_id
        ? String(filters.warehouse_id)
        : warehouses[0]
          ? String(warehouses[0].id)
          : '';

    const adjustment = useForm<AdjustmentForm>({
        product_id: '',
        warehouse_id: defaultWarehouseId,
        new_quantity: '',
        notes: '',
    });

    const transfer = useForm<TransferForm>({
        product_id: '',
        from_warehouse_id: defaultWarehouseId,
        to_warehouse_id: '',
        quantity: '',
        notes: '',
    });

    const applyFilters: FormEventHandler = (event) => {
        event.preventDefault();

        router.get(
            route('tenant.inventory.index'),
            {
                warehouse_id: warehouseId || '',
                low_stock: lowStock ? 1 : '',
            },
            { preserveState: true, replace: true },
        );
    };

    const submitAdjustment: FormEventHandler = (event) => {
        event.preventDefault();

        adjustment.post(route('tenant.inventory.adjust'), {
            preserveScroll: true,
            onSuccess: () => adjustment.reset('new_quantity', 'notes'),
        });
    };

    const submitTransfer: FormEventHandler = (event) => {
        event.preventDefault();

        transfer.post(route('tenant.inventory.transfer'), {
            preserveScroll: true,
            onSuccess: () => transfer.reset('quantity', 'notes'),
        });
    };

    const noProducts = products.length === 0;
    const noWarehouses = warehouses.length === 0;

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Inventario" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Inventario</h1>
                        <p className="text-muted-foreground text-sm">
                            {showLocations ? 'Stock por almacén, ajustes y transferencias.' : 'Control de existencias, entradas y ajustes.'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {showLocations && (
                            <Button asChild variant="outline">
                                <Link href={route('tenant.locations.index')}>
                                    <Building2 className="size-4" />
                                    Sucursales y almacenes
                                </Link>
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href={route('tenant.inventory.movements')}>
                                <History className="size-4" />
                                Ver movimientos
                            </Link>
                        </Button>
                    </div>
                </div>

                {lowStockCount > 0 && (
                    <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-700 dark:text-amber-300">
                        Hay {lowStockCount} {lowStockCount === 1 ? 'producto' : 'productos'} con stock bajo.{' '}
                        <Link href={route('tenant.inventory.index', { low_stock: 1 })} className="font-medium underline">
                            Mostrar solo esos
                        </Link>
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>Stock actual</CardTitle>
                        <CardDescription>{showLocations ? 'Existencias por producto y almacén.' : 'Existencias por producto.'}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={applyFilters} className="mb-4 flex flex-wrap items-end gap-3">
                            {showWarehousePicker && (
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
                                                {showLocations && warehouse.branch ? ` · ${warehouse.branch.name}` : ''}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}

                            <label className="flex h-9 items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={lowStock}
                                    onChange={(event) => setLowStock(event.target.checked)}
                                    className="border-input size-4 rounded"
                                />
                                Solo stock bajo
                            </label>

                            <Button type="submit" variant="secondary">
                                <SlidersHorizontal className="size-4" />
                                Filtrar
                            </Button>

                            {(filters.warehouse_id || filters.low_stock) && (
                                <Button asChild variant="ghost">
                                    <Link href={route('tenant.inventory.index')}>Limpiar</Link>
                                </Button>
                            )}
                        </form>

                        <div className="overflow-x-auto">
                            <table className={`w-full ${showLocations ? 'min-w-[760px]' : 'min-w-[600px]'} text-sm`}>
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="px-3 py-2 font-medium">Producto</th>
                                        {showLocations && <th className="px-3 py-2 font-medium">Almacén / sucursal</th>}
                                        <th className="px-3 py-2 text-right font-medium">Cantidad</th>
                                        <th className="px-3 py-2 text-right font-medium">Mínimo</th>
                                        <th className="px-3 py-2 font-medium">Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {stocks.data.map((stock) => (
                                        <tr key={stock.id} className="hover:bg-muted/40 border-b last:border-0">
                                            <td className="px-3 py-3">
                                                <p className="font-medium">{stock.product.name}</p>
                                                <p className="text-muted-foreground text-xs">{stock.product.sku}</p>
                                            </td>
                                            {showLocations && (
                                                <td className="px-3 py-3">
                                                    <p>{stock.warehouse.name}</p>
                                                    <p className="text-muted-foreground text-xs">
                                                        {stock.warehouse.branch?.name ?? 'Sin sucursal'}
                                                    </p>
                                                </td>
                                            )}
                                            <td className="px-3 py-3 text-right">
                                                {formatQuantity(stock.quantity)} {stock.product.unit}
                                            </td>
                                            <td className="px-3 py-3 text-right">{formatQuantity(stock.min_quantity)}</td>
                                            <td className="px-3 py-3">
                                                <Badge variant={stock.is_low ? 'destructive' : 'secondary'}>
                                                    {stock.is_low ? 'Stock bajo' : 'OK'}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {stocks.data.length === 0 && (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                {filters.low_stock || filters.warehouse_id
                                    ? 'No hay existencias con esos filtros.'
                                    : 'Todavía no hay stock registrado. Crea productos con stock inicial.'}
                            </div>
                        )}

                        <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                            <p className="text-muted-foreground text-xs">
                                Página {stocks.current_page} de {stocks.last_page}
                            </p>
                            <div className="flex gap-2">
                                {stocks.prev_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={stocks.prev_page_url}>Anterior</Link>
                                    </Button>
                                ) : (
                                    <Button variant="outline" size="sm" disabled>
                                        Anterior
                                    </Button>
                                )}
                                {stocks.next_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={stocks.next_page_url}>Siguiente</Link>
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

                <div className={`grid gap-4 ${showLocations ? 'lg:grid-cols-2' : ''}`}>
                    <Card>
                        <CardHeader>
                            <CardTitle>Ajuste manual</CardTitle>
                            <CardDescription>
                                Escribe la cantidad contada. Se registrará la diferencia como movimiento de ajuste.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {noProducts || noWarehouses ? (
                                <p className="text-muted-foreground text-sm">
                                    Necesitas al menos un producto para ajustar stock.
                                </p>
                            ) : (
                                <form onSubmit={submitAdjustment} className="grid gap-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="adjust_product">Producto</Label>
                                        <select
                                            id="adjust_product"
                                            value={adjustment.data.product_id}
                                            onChange={(event) => adjustment.setData('product_id', event.target.value)}
                                            disabled={adjustment.processing}
                                            className={selectClassName}
                                            required
                                        >
                                            <option value="">Selecciona un producto</option>
                                            {products.map((product) => (
                                                <option key={product.id} value={String(product.id)}>
                                                    {product.name} · {product.sku}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={adjustment.errors.product_id} />
                                    </div>

                                    {showWarehousePicker && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="adjust_warehouse">Almacén</Label>
                                            <select
                                                id="adjust_warehouse"
                                                value={adjustment.data.warehouse_id}
                                                onChange={(event) => adjustment.setData('warehouse_id', event.target.value)}
                                                disabled={adjustment.processing}
                                                className={selectClassName}
                                                required
                                            >
                                                <option value="">Selecciona un almacén</option>
                                                {warehouses.map((warehouse) => (
                                                    <option key={warehouse.id} value={String(warehouse.id)}>
                                                        {warehouse.name}
                                                        {showLocations && warehouse.branch ? ` · ${warehouse.branch.name}` : ''}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError message={adjustment.errors.warehouse_id} />
                                        </div>
                                    )}

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="adjust_quantity">Cantidad contada</Label>
                                            <Input
                                                id="adjust_quantity"
                                                type="number"
                                                step="0.001"
                                                min="0"
                                                value={adjustment.data.new_quantity}
                                                onChange={(event) => adjustment.setData('new_quantity', event.target.value)}
                                                disabled={adjustment.processing}
                                                required
                                            />
                                            <InputError message={adjustment.errors.new_quantity} />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="adjust_notes">Nota</Label>
                                            <Input
                                                id="adjust_notes"
                                                value={adjustment.data.notes}
                                                onChange={(event) => adjustment.setData('notes', event.target.value)}
                                                disabled={adjustment.processing}
                                                maxLength={500}
                                                placeholder="Conteo físico"
                                            />
                                            <InputError message={adjustment.errors.notes} />
                                        </div>
                                    </div>

                                    <Button type="submit" disabled={adjustment.processing}>
                                        Guardar ajuste
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>

                    {showLocations && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Transferencia</CardTitle>
                            <CardDescription>Mueve stock entre almacenes o sucursales.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {noProducts || noWarehouses || warehouses.length < 2 ? (
                                <p className="text-muted-foreground text-sm">
                                    Necesitas al menos un producto y dos almacenes para transferir stock.
                                </p>
                            ) : (
                                <form onSubmit={submitTransfer} className="grid gap-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="transfer_product">Producto</Label>
                                        <select
                                            id="transfer_product"
                                            value={transfer.data.product_id}
                                            onChange={(event) => transfer.setData('product_id', event.target.value)}
                                            disabled={transfer.processing}
                                            className={selectClassName}
                                            required
                                        >
                                            <option value="">Selecciona un producto</option>
                                            {products.map((product) => (
                                                <option key={product.id} value={String(product.id)}>
                                                    {product.name} · {product.sku}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={transfer.errors.product_id} />
                                    </div>

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="transfer_from">Origen</Label>
                                            <select
                                                id="transfer_from"
                                                value={transfer.data.from_warehouse_id}
                                                onChange={(event) => transfer.setData('from_warehouse_id', event.target.value)}
                                                disabled={transfer.processing}
                                                className={selectClassName}
                                                required
                                            >
                                                <option value="">Origen</option>
                                                {warehouses.map((warehouse) => (
                                                    <option key={warehouse.id} value={String(warehouse.id)}>
                                                        {warehouse.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError message={transfer.errors.from_warehouse_id} />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="transfer_to">Destino</Label>
                                            <select
                                                id="transfer_to"
                                                value={transfer.data.to_warehouse_id}
                                                onChange={(event) => transfer.setData('to_warehouse_id', event.target.value)}
                                                disabled={transfer.processing}
                                                className={selectClassName}
                                                required
                                            >
                                                <option value="">Destino</option>
                                                {warehouses.map((warehouse) => (
                                                    <option key={warehouse.id} value={String(warehouse.id)}>
                                                        {warehouse.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError message={transfer.errors.to_warehouse_id} />
                                        </div>
                                    </div>

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="transfer_quantity">Cantidad</Label>
                                            <Input
                                                id="transfer_quantity"
                                                type="number"
                                                step="0.001"
                                                min="0.001"
                                                value={transfer.data.quantity}
                                                onChange={(event) => transfer.setData('quantity', event.target.value)}
                                                disabled={transfer.processing}
                                                required
                                            />
                                            <InputError message={transfer.errors.quantity} />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="transfer_notes">Nota</Label>
                                            <Input
                                                id="transfer_notes"
                                                value={transfer.data.notes}
                                                onChange={(event) => transfer.setData('notes', event.target.value)}
                                                disabled={transfer.processing}
                                                maxLength={500}
                                                placeholder="Opcional"
                                            />
                                            <InputError message={transfer.errors.notes} />
                                        </div>
                                    </div>

                                    <Button type="submit" disabled={transfer.processing}>
                                        <ArrowLeftRight className="size-4" />
                                        Transferir
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                    )}
                </div>
            </div>
        </TenantLayout>
    );
}
