import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, ImageOff, Save, Search } from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';

interface PendingProduct {
    id: number;
    name: string;
    brand: string | null;
    presentation: string | null;
    barcode: string | null;
    sku: string;
    category: string | null;
    unit: string;
    unit_label: string;
    tax_id: number | null;
    price: string;
    cost: string;
    track_stock: boolean;
    has_stock: boolean;
    image_url: string | null;
}

interface TaxOption {
    id: number;
    name: string;
    rate: string;
    is_included: boolean;
}

interface WarehouseOption {
    id: number;
    name: string;
    is_default: boolean;
}

interface PriceCaptureProps {
    products: Paginated<PendingProduct>;
    filters: {
        search: string;
    };
    pendingCount: number;
    taxes: TaxOption[];
    warehouses: WarehouseOption[];
    defaultWarehouseId: number | null;
}

interface RowValue {
    price: string;
    cost: string;
    tax_id: string;
    initial_stock: string;
}

interface SharedErrors {
    [key: string]: unknown;
    errors?: Record<string, string | string[]>;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Panel', href: '/app' },
    { title: 'Productos', href: '/app/products' },
    { title: 'Captura de precios', href: '/app/products/catalog/price-capture' },
];

const inputClass =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-2 py-1 text-sm shadow-xs focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

function ProductThumb({ product }: { product: PendingProduct }) {
    const [failed, setFailed] = useState(false);
    const initials = product.name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0])
        .join('')
        .toUpperCase();

    if (!product.image_url || failed) {
        return (
            <div className="bg-muted text-muted-foreground flex size-12 shrink-0 items-center justify-center rounded-lg text-xs font-semibold">
                {product.image_url ? <ImageOff className="size-4" /> : initials || '?'}
            </div>
        );
    }

    return (
        <img
            src={product.image_url}
            alt={product.name}
            loading="lazy"
            onError={() => setFailed(true)}
            className="size-12 shrink-0 rounded-lg border bg-white object-contain p-0.5"
        />
    );
}

export default function PriceCapture({ products, filters, pendingCount, taxes, warehouses, defaultWarehouseId }: PriceCaptureProps) {
    const { errors: pageErrors } = usePage<SharedErrors>().props;
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    const showWarehousePicker = showLocations && warehouses.length > 1;
    const [search, setSearch] = useState(filters.search ?? '');
    const [values, setValues] = useState<Record<number, RowValue>>({});
    const [warehouseId, setWarehouseId] = useState(defaultWarehouseId ? String(defaultWarehouseId) : '');
    const [processing, setProcessing] = useState(false);
    const [localError, setLocalError] = useState<string | null>(null);

    const filledRows = useMemo(
        () =>
            products.data
                .map((product) => {
                    const row = values[product.id];
                    const price = (row?.price ?? '').trim();
                    if (price === '') {
                        return null;
                    }
                    return {
                        id: product.id,
                        price,
                        cost: (row?.cost ?? '').trim(),
                        tax_id: row?.tax_id ?? (product.tax_id ? String(product.tax_id) : ''),
                        initial_stock: (row?.initial_stock ?? '').trim(),
                    };
                })
                .filter((row): row is NonNullable<typeof row> => row !== null),
        [products.data, values],
    );

    const updateRow = (product: PendingProduct, patch: Partial<RowValue>) => {
        const defaultTaxId = product.tax_id ? String(product.tax_id) : '';

        setValues((current) => ({
            ...current,
            [product.id]: {
                price: current[product.id]?.price ?? '',
                cost: current[product.id]?.cost ?? '',
                tax_id: current[product.id]?.tax_id ?? defaultTaxId,
                initial_stock: current[product.id]?.initial_stock ?? '',
                ...patch,
            },
        }));
    };

    const submitSearch: FormEventHandler = (event) => {
        event.preventDefault();
        router.get(route('tenant.products.catalog.price-capture'), { search }, { preserveState: true, replace: true });
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        setLocalError(null);

        if (filledRows.length === 0) {
            setLocalError('Captura al menos un precio mayor que cero para guardar.');
            return;
        }

        const invalid = filledRows.find((row) => !Number.isFinite(Number(row.price)) || Number(row.price) <= 0);
        if (invalid) {
            setLocalError('Todos los precios capturados deben ser mayores que cero.');
            return;
        }

        setProcessing(true);
        router.post(
            route('tenant.products.catalog.price-capture.save'),
            {
                rows: filledRows.map((row) => ({
                    id: row.id,
                    price: row.price,
                    cost: row.cost === '' ? null : row.cost,
                    tax_id: row.tax_id === '' ? null : Number(row.tax_id),
                    initial_stock: row.initial_stock === '' ? null : row.initial_stock,
                })),
                warehouse_id: warehouseId === '' ? null : Number(warehouseId),
            },
            {
                preserveScroll: true,
                onFinish: () => setProcessing(false),
            },
        );
    };

    const firstError = pageErrors
        ? Object.values(pageErrors)
              .flatMap((value) => (Array.isArray(value) ? value : [value]))
              .find((message): message is string => typeof message === 'string')
        : null;

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Captura de precios" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Captura rápida de precios</h1>
                        <p className="text-muted-foreground text-sm">
                            Asigna precio a los productos del catálogo inicial. Al guardar se activan para vender. Costo, impuesto y stock inicial son
                            opcionales.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={route('tenant.products.catalog.index')}>Cargar más productos</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('tenant.products.index')}>
                                <ArrowLeft className="size-4" />
                                Productos
                            </Link>
                        </Button>
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <CardTitle>Productos sin precio</CardTitle>
                                <CardDescription>
                                    {pendingCount.toLocaleString('es')} productos pendientes de precio · se muestran{' '}
                                    {products.total.toLocaleString('es')} con el filtro actual.
                                </CardDescription>
                            </div>
                            <Badge variant={pendingCount === 0 ? 'default' : 'secondary'}>
                                {pendingCount === 0 ? 'Catálogo listo' : `${pendingCount.toLocaleString('es')} sin precio`}
                            </Badge>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {pendingCount === 0 ? (
                            <div
                                className="flex flex-col items-center gap-2 rounded-lg border border-dashed p-10 text-center text-sm"
                                data-testid="price-capture-empty"
                            >
                                <CheckCircle2 className="size-8 text-emerald-500" />
                                <p className="font-medium">Todos los productos tienen precio.</p>
                                <p className="text-muted-foreground">Ya puedes venderlos desde el POS.</p>
                            </div>
                        ) : (
                            <form onSubmit={submit} className="flex flex-col gap-4">
                                <div className="flex flex-wrap items-end gap-3">
                                    <div className="relative min-w-64 flex-1">
                                        <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                                        <Input
                                            data-testid="price-capture-search"
                                            value={search}
                                            onChange={(event) => setSearch(event.target.value)}
                                            onKeyDown={(event) => {
                                                if (event.key === 'Enter') {
                                                    event.preventDefault();
                                                    router.get(
                                                        route('tenant.products.catalog.price-capture'),
                                                        { search },
                                                        { preserveState: true, replace: true },
                                                    );
                                                }
                                            }}
                                            placeholder="Buscar pendientes por nombre, SKU o código de barras"
                                            className="pl-9"
                                        />
                                    </div>
                                    <Button type="button" variant="secondary" onClick={submitSearch}>
                                        Buscar
                                    </Button>
                                    {filters.search && (
                                        <Button asChild variant="ghost">
                                            <Link href={route('tenant.products.catalog.price-capture')}>Limpiar</Link>
                                        </Button>
                                    )}
                                    {showWarehousePicker && (
                                        <div className="grid gap-1">
                                            <Label htmlFor="warehouse_id" className="text-xs">
                                                Almacén para stock inicial
                                            </Label>
                                            <select
                                                id="warehouse_id"
                                                data-testid="price-capture-warehouse"
                                                value={warehouseId}
                                                onChange={(event) => setWarehouseId(event.target.value)}
                                                className={`${inputClass} min-w-48`}
                                            >
                                                {warehouses.map((warehouse) => (
                                                    <option key={warehouse.id} value={String(warehouse.id)}>
                                                        {warehouse.name}
                                                        {warehouse.is_default ? ' · principal' : ''}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    )}
                                </div>

                                {products.data.length === 0 ? (
                                    <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                        No hay productos pendientes que coincidan con la búsqueda.
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full min-w-[1120px] text-sm">
                                            <thead>
                                                <tr className="text-muted-foreground border-b text-left">
                                                    <th className="px-2 py-2 font-medium">Producto</th>
                                                    <th className="px-2 py-2 font-medium">Precio de venta *</th>
                                                    <th className="px-2 py-2 font-medium">Costo</th>
                                                    <th className="px-2 py-2 font-medium">Impuesto</th>
                                                    <th className="px-2 py-2 font-medium">Stock inicial</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {products.data.map((product) => {
                                                    const row = values[product.id];
                                                    const rowTax = row?.tax_id ?? (product.tax_id ? String(product.tax_id) : '');
                                                    const stockDisabled = product.has_stock || !product.track_stock;

                                                    return (
                                                        <tr key={product.id} className="hover:bg-muted/30 border-b align-top last:border-0">
                                                            <td className="px-2 py-3">
                                                                <div className="flex items-start gap-3">
                                                                    <ProductThumb product={product} />
                                                                    <div className="min-w-0">
                                                                        <p className="font-medium">{product.name}</p>
                                                                        <p className="text-muted-foreground text-xs">
                                                                            {[product.brand, product.presentation].filter(Boolean).join(' · ')}
                                                                        </p>
                                                                        <p className="text-muted-foreground mt-0.5 font-mono text-[11px]">
                                                                            {product.barcode ?? product.sku} · {product.category ?? 'Sin categoría'} ·{' '}
                                                                            {product.unit_label}
                                                                        </p>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                            <td className="w-36 px-2 py-3">
                                                                <Input
                                                                    type="number"
                                                                    min="0.01"
                                                                    step="0.01"
                                                                    inputMode="decimal"
                                                                    data-testid={`price-input-${product.barcode ?? product.id}`}
                                                                    aria-label={`Precio de ${product.name}`}
                                                                    value={row?.price ?? ''}
                                                                    onChange={(event) => updateRow(product, { price: event.target.value })}
                                                                    placeholder="0.00"
                                                                    disabled={processing}
                                                                    required={filledRows.some((filled) => filled.id === product.id)}
                                                                />
                                                            </td>
                                                            <td className="w-32 px-2 py-3">
                                                                <Input
                                                                    type="number"
                                                                    min="0"
                                                                    step="0.01"
                                                                    inputMode="decimal"
                                                                    data-testid={`cost-input-${product.barcode ?? product.id}`}
                                                                    aria-label={`Costo de ${product.name}`}
                                                                    value={row?.cost ?? ''}
                                                                    onChange={(event) => updateRow(product, { cost: event.target.value })}
                                                                    placeholder={product.cost !== '0.00' ? product.cost : '0.00'}
                                                                    disabled={processing}
                                                                />
                                                            </td>
                                                            <td className="w-48 px-2 py-3">
                                                                <select
                                                                    data-testid={`tax-select-${product.barcode ?? product.id}`}
                                                                    aria-label={`Impuesto de ${product.name}`}
                                                                    value={rowTax}
                                                                    onChange={(event) => updateRow(product, { tax_id: event.target.value })}
                                                                    disabled={processing}
                                                                    className={inputClass}
                                                                >
                                                                    <option value="">Sin impuesto</option>
                                                                    {taxes.map((tax) => (
                                                                        <option key={tax.id} value={String(tax.id)}>
                                                                            {tax.name} ({Number(tax.rate)}%){tax.is_included ? ' · incluido' : ''}
                                                                        </option>
                                                                    ))}
                                                                </select>
                                                            </td>
                                                            <td className="w-36 px-2 py-3">
                                                                <Input
                                                                    type="number"
                                                                    min="0"
                                                                    step="0.001"
                                                                    inputMode="decimal"
                                                                    data-testid={`stock-input-${product.barcode ?? product.id}`}
                                                                    aria-label={`Stock inicial de ${product.name}`}
                                                                    value={row?.initial_stock ?? ''}
                                                                    onChange={(event) => updateRow(product, { initial_stock: event.target.value })}
                                                                    placeholder={stockDisabled ? (product.has_stock ? 'Con stock' : '—') : '0'}
                                                                    disabled={processing || stockDisabled}
                                                                />
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                )}

                                {(localError || firstError) && (
                                    <p className="text-destructive text-sm" data-testid="price-capture-error">
                                        {localError ?? firstError}
                                    </p>
                                )}

                                {products.data.length > 0 && (
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <p className="text-muted-foreground text-xs">
                                            Se guardarán y activarán {filledRows.length} producto{filledRows.length === 1 ? '' : 's'} de esta página.
                                        </p>
                                        <Button type="submit" data-testid="price-capture-submit" disabled={processing || filledRows.length === 0}>
                                            <Save className="size-4" />
                                            {processing ? 'Guardando…' : 'Guardar y activar'}
                                        </Button>
                                    </div>
                                )}

                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-muted-foreground text-xs">
                                        Página {products.current_page} de {products.last_page}
                                    </p>
                                    <div className="flex gap-2">
                                        {products.prev_page_url ? (
                                            <Button asChild variant="outline" size="sm">
                                                <Link href={products.prev_page_url} preserveState preserveScroll>
                                                    Anterior
                                                </Link>
                                            </Button>
                                        ) : (
                                            <Button variant="outline" size="sm" disabled>
                                                Anterior
                                            </Button>
                                        )}
                                        {products.next_page_url ? (
                                            <Button asChild variant="outline" size="sm">
                                                <Link href={products.next_page_url} preserveState preserveScroll>
                                                    Siguiente
                                                </Link>
                                            </Button>
                                        ) : (
                                            <Button variant="outline" size="sm" disabled>
                                                Siguiente
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            </form>
                        )}
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
