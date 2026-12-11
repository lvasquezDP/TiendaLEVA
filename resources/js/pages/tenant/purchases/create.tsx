import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { FormEventHandler } from 'react';

interface SupplierOption {
    id: number;
    name: string;
}

interface WarehouseOption {
    id: number;
    name: string;
}

interface ProductOption {
    id: number;
    name: string;
    sku: string;
    cost: string;
    tax_rate: string;
    tax_included: boolean;
}

interface PurchaseItemForm {
    [key: string]: string;
    product_id: string;
    quantity: string;
    unit_cost: string;
}

interface PurchaseForm {
    [key: string]: string | PurchaseItemForm[];
    supplier_id: string;
    warehouse_id: string;
    document_number: string;
    purchased_at: string;
    notes: string;
    items: PurchaseItemForm[];
}

interface CreatePurchaseProps {
    suppliers: SupplierOption[];
    warehouses: WarehouseOption[];
    products: ProductOption[];
    defaultWarehouseId: number | null;
    today: string;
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
    {
        title: 'Nueva',
        href: '/app/purchases/create',
    },
];

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

export default function CreatePurchase({ suppliers, warehouses, products, defaultWarehouseId, today }: CreatePurchaseProps) {
    const { tenant } = usePage<TenantSharedData>().props;

    const { data, setData, post, processing, errors } = useForm<PurchaseForm>({
        supplier_id: suppliers[0] ? String(suppliers[0].id) : '',
        warehouse_id: defaultWarehouseId ? String(defaultWarehouseId) : '',
        document_number: '',
        purchased_at: today,
        notes: '',
        items: [{ product_id: '', quantity: '1', unit_cost: '' }],
    });

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'USD',
        minimumFractionDigits: 2,
    });

    const updateItem = (index: number, key: 'product_id' | 'quantity' | 'unit_cost', value: string) => {
        const items = data.items.map((item, itemIndex) => {
            if (itemIndex !== index) {
                return item;
            }

            const next = { ...item, [key]: value };

            if (key === 'product_id') {
                const product = products.find((candidate) => String(candidate.id) === value);

                if (product) {
                    next.unit_cost = product.cost;
                }
            }

            return next;
        });

        setData('items', items);
    };

    const addItem = () => {
        setData('items', [...data.items, { product_id: '', quantity: '1', unit_cost: '' }]);
    };

    const removeItem = (index: number) => {
        if (data.items.length === 1) {
            return;
        }

        setData(
            'items',
            data.items.filter((_, itemIndex) => itemIndex !== index),
        );
    };

    const estimatedTotal = data.items.reduce((total, item) => total + Number(item.quantity || 0) * Number(item.unit_cost || 0), 0);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('tenant.purchases.store'));
    };

    const missingData = suppliers.length === 0 || warehouses.length === 0 || products.length === 0;

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Nueva compra" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Nueva compra</h1>
                    <p className="text-muted-foreground text-sm">
                        La compra se guarda en borrador. El stock se actualiza al recibirla.
                    </p>
                </div>

                {missingData && (
                    <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-700 dark:text-amber-300">
                        Necesitas al menos un proveedor, un almacén y un producto.
                        {suppliers.length === 0 && (
                            <>
                                {' '}
                                <Link href={route('tenant.suppliers.index')} className="underline">
                                    Crear proveedor
                                </Link>
                            </>
                        )}
                        {warehouses.length === 0 && (
                            <>
                                {' '}
                                <Link href={route('tenant.locations.index')} className="underline">
                                    Crear almacén
                                </Link>
                            </>
                        )}
                        {products.length === 0 && (
                            <>
                                {' '}
                                <Link href={route('tenant.products.create')} className="underline">
                                    Crear producto
                                </Link>
                            </>
                        )}
                    </div>
                )}

                <form onSubmit={submit} className="grid gap-4">
                    <Card>
                        <CardHeader>
                            <CardTitle>Datos de la compra</CardTitle>
                            <CardDescription>Proveedor, almacén de destino y documento.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="supplier_id">Proveedor</Label>
                                <select
                                    id="supplier_id"
                                    value={data.supplier_id}
                                    onChange={(event) => setData('supplier_id', event.target.value)}
                                    disabled={processing}
                                    className={selectClassName}
                                    required
                                >
                                    <option value="">Selecciona un proveedor</option>
                                    {suppliers.map((supplier) => (
                                        <option key={supplier.id} value={String(supplier.id)}>
                                            {supplier.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.supplier_id} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="warehouse_id">Almacén de destino</Label>
                                <select
                                    id="warehouse_id"
                                    value={data.warehouse_id}
                                    onChange={(event) => setData('warehouse_id', event.target.value)}
                                    disabled={processing}
                                    className={selectClassName}
                                    required
                                >
                                    <option value="">Selecciona un almacén</option>
                                    {warehouses.map((warehouse) => (
                                        <option key={warehouse.id} value={String(warehouse.id)}>
                                            {warehouse.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.warehouse_id} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="purchased_at">Fecha de compra</Label>
                                <Input
                                    id="purchased_at"
                                    type="date"
                                    value={data.purchased_at}
                                    onChange={(event) => setData('purchased_at', event.target.value)}
                                    disabled={processing}
                                    required
                                />
                                <InputError message={errors.purchased_at} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="document_number">Documento del proveedor</Label>
                                <Input
                                    id="document_number"
                                    value={data.document_number}
                                    onChange={(event) => setData('document_number', event.target.value)}
                                    disabled={processing}
                                    maxLength={80}
                                    placeholder="Factura o ticket (opcional)"
                                />
                                <InputError message={errors.document_number} />
                            </div>

                            <div className="grid gap-2 sm:col-span-2">
                                <Label htmlFor="notes">Notas</Label>
                                <textarea
                                    id="notes"
                                    value={data.notes}
                                    onChange={(event) => setData('notes', event.target.value)}
                                    disabled={processing}
                                    maxLength={1000}
                                    rows={2}
                                    className="border-input bg-background ring-offset-background focus-visible:ring-ring flex min-h-16 w-full rounded-md border px-3 py-2 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                    placeholder="Opcional"
                                />
                                <InputError message={errors.notes} />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <CardTitle>Productos</CardTitle>
                                    <CardDescription>Agrega las líneas de la compra.</CardDescription>
                                </div>
                                <Button type="button" variant="outline" size="sm" onClick={addItem}>
                                    <Plus className="size-4" />
                                    Agregar línea
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-3">
                                {data.items.map((item, index) => {
                                    const lineTotal = Number(item.quantity || 0) * Number(item.unit_cost || 0);

                                    return (
                                        <div key={index} className="grid gap-3 rounded-lg border p-3 md:grid-cols-[1fr_120px_130px_120px_40px] md:items-end">
                                            <div className="grid gap-2">
                                                <Label htmlFor={`product_${index}`}>Producto</Label>
                                                <select
                                                    id={`product_${index}`}
                                                    value={item.product_id}
                                                    onChange={(event) => updateItem(index, 'product_id', event.target.value)}
                                                    disabled={processing}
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
                                                <InputError message={errors[`items.${index}.product_id`]} />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor={`quantity_${index}`}>Cantidad</Label>
                                                <Input
                                                    id={`quantity_${index}`}
                                                    type="number"
                                                    step="0.001"
                                                    min="0.001"
                                                    value={item.quantity}
                                                    onChange={(event) => updateItem(index, 'quantity', event.target.value)}
                                                    disabled={processing}
                                                    required
                                                />
                                                <InputError message={errors[`items.${index}.quantity`]} />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor={`unit_cost_${index}`}>Costo unitario</Label>
                                                <Input
                                                    id={`unit_cost_${index}`}
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    value={item.unit_cost}
                                                    onChange={(event) => updateItem(index, 'unit_cost', event.target.value)}
                                                    disabled={processing}
                                                    required
                                                />
                                                <InputError message={errors[`items.${index}.unit_cost`]} />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label>Total línea</Label>
                                                <div className="flex h-9 items-center justify-end rounded-md border px-3 text-sm font-medium">
                                                    {money.format(lineTotal)}
                                                </div>
                                            </div>

                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive hover:text-destructive"
                                                onClick={() => removeItem(index)}
                                                disabled={data.items.length === 1}
                                            >
                                                <Trash2 className="size-4" />
                                                <span className="sr-only">Quitar</span>
                                            </Button>
                                        </div>
                                    );
                                })}
                            </div>

                            <InputError message={errors.items} />

                            <div className="mt-4 flex justify-end border-t pt-4">
                                <div className="text-right">
                                    <p className="text-muted-foreground text-xs">Total estimado (sin impuestos)</p>
                                    <p className="text-xl font-semibold">{money.format(estimatedTotal)}</p>
                                    <p className="text-muted-foreground mt-1 text-xs">
                                        Los impuestos se calculan al guardar según el impuesto de cada producto.
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={processing || missingData}>
                            Guardar compra en borrador
                        </Button>
                        <Button asChild variant="ghost">
                            <Link href={route('tenant.purchases.index')}>Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </TenantLayout>
    );
}
