import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, useForm } from '@inertiajs/react';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { FormEventHandler, useEffect, useState } from 'react';

export interface CategoryOption {
    id: number;
    name: string;
}

export interface TaxOption extends CategoryOption {
    rate: string;
    is_included: boolean;
}

export interface WarehouseOption {
    id: number;
    name: string;
    is_default: boolean;
}

export interface ProductData {
    id: number;
    name: string;
    brand?: string | null;
    presentation?: string | null;
    sku: string;
    barcode: string | null;
    category_id: number | null;
    tax_id: number | null;
    description: string | null;
    unit: string;
    price: string;
    cost: string;
    track_stock: boolean;
    is_active: boolean;
    image_url?: string | null;
    image_source?: string | null;
    image_source_url?: string | null;
}

interface ProductFormProps {
    mode: 'create' | 'edit';
    product?: ProductData;
    categories: CategoryOption[];
    taxes: TaxOption[];
    warehouses: WarehouseOption[];
    defaultWarehouseId: number | null;
    units: Record<string, string>;
    imageMaxKb: number;
}

interface ProductFormData {
    [key: string]: string | boolean | File | null;
    name: string;
    brand: string;
    presentation: string;
    sku: string;
    barcode: string;
    category_id: string;
    tax_id: string;
    description: string;
    unit: string;
    price: string;
    cost: string;
    track_stock: boolean;
    is_active: boolean;
    warehouse_id: string;
    initial_stock: string;
    min_stock: string;
    image: File | null;
    remove_image: boolean;
}

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

export default function ProductForm({ mode, product, categories, taxes, warehouses, defaultWarehouseId, units, imageMaxKb }: ProductFormProps) {
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    const showWarehousePicker = showLocations && warehouses.length > 1;
    const { data, setData, post, put, processing, errors } = useForm<ProductFormData>({
        name: product?.name ?? '',
        brand: product?.brand ?? '',
        presentation: product?.presentation ?? '',
        sku: product?.sku ?? '',
        barcode: product?.barcode ?? '',
        category_id: product?.category_id ? String(product.category_id) : '',
        tax_id: product?.tax_id ? String(product.tax_id) : '',
        description: product?.description ?? '',
        unit: product?.unit ?? 'unit',
        price: product?.price ?? '0',
        cost: product?.cost ?? '0',
        track_stock: product?.track_stock ?? true,
        is_active: product?.is_active ?? true,
        warehouse_id: defaultWarehouseId ? String(defaultWarehouseId) : '',
        initial_stock: '0',
        min_stock: '0',
        image: null,
        remove_image: false,
    });
    const [imagePreview, setImagePreview] = useState<string | null>(product?.image_url ?? null);

    useEffect(() => {
        if (!data.image) {
            return;
        }

        const objectUrl = URL.createObjectURL(data.image);
        setImagePreview(objectUrl);

        return () => URL.revokeObjectURL(objectUrl);
    }, [data.image]);

    useEffect(() => {
        if (data.image) {
            return;
        }

        setImagePreview(data.remove_image ? null : (product?.image_url ?? null));
    }, [data.remove_image, data.image, product?.image_url]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (mode === 'edit' && product) {
            put(route('tenant.products.update', product.id), { forceFormData: true });
            return;
        }

        post(route('tenant.products.store'), { forceFormData: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <div className="grid gap-2">
                <Label htmlFor="name">Nombre del producto</Label>
                <Input
                    id="name"
                    value={data.name}
                    onChange={(event) => setData('name', event.target.value)}
                    disabled={processing}
                    required
                    maxLength={255}
                    placeholder="Ej. Coca-Cola 600 ml"
                />
                <InputError message={errors.name} />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="brand">Marca</Label>
                    <Input
                        id="brand"
                        value={data.brand}
                        onChange={(event) => setData('brand', event.target.value)}
                        disabled={processing}
                        maxLength={255}
                        placeholder="Ej. Coca-Cola"
                    />
                    <InputError message={errors.brand} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="presentation">Presentación</Label>
                    <Input
                        id="presentation"
                        value={data.presentation}
                        onChange={(event) => setData('presentation', event.target.value)}
                        disabled={processing}
                        maxLength={255}
                        placeholder="Ej. 600 ml"
                    />
                    <InputError message={errors.presentation} />
                </div>
            </div>

            <div className="grid gap-2">
                <Label>Imagen del producto</Label>
                <div className="flex flex-wrap items-start gap-4 rounded-lg border p-4">
                    <div className="bg-muted flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-lg border">
                        {imagePreview ? (
                            <img src={imagePreview} alt="Vista previa del producto" className="h-full w-full bg-white object-contain" />
                        ) : (
                            <span className="text-muted-foreground text-xs">Sin imagen</span>
                        )}
                    </div>
                    <div className="grid min-w-0 flex-1 gap-2">
                        <input
                            id="image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            data-testid="product-image-input"
                            onChange={(event) => {
                                const file = event.target.files?.[0] ?? null;
                                setData((current) => ({ ...current, image: file, remove_image: false }));
                            }}
                            disabled={processing}
                            className="file:bg-background text-sm file:mr-3 file:rounded-md file:border file:px-3 file:py-1.5 file:text-sm"
                        />
                        <p className="text-muted-foreground text-xs">
                            JPG, PNG o WebP hasta {Math.ceil(imageMaxKb / 1024)} MB. Se guarda en el sistema y se genera una miniatura.
                            {imagePreview && ' Si eliges otra, reemplaza la actual.'}
                        </p>
                        {mode === 'edit' && product?.image_url && !data.image && (
                            <label className="flex items-center gap-2 text-xs">
                                <input
                                    type="checkbox"
                                    data-testid="product-image-remove"
                                    checked={data.remove_image}
                                    onChange={(event) => setData('remove_image', event.target.checked)}
                                    disabled={processing}
                                    className="size-4 rounded"
                                />
                                Quitar imagen actual
                            </label>
                        )}
                        {mode === 'edit' && product?.image_source === 'seed_catalog' && product.image_source_url && (
                            <p className="text-muted-foreground text-xs">
                                Imagen del catálogo semilla ·{' '}
                                <a href={product.image_source_url} target="_blank" rel="noreferrer" className="underline">
                                    atribución de origen
                                </a>
                            </p>
                        )}
                        <InputError message={errors.image} />
                        <InputError message={errors.remove_image} />
                    </div>
                </div>
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="sku">SKU</Label>
                    <Input
                        id="sku"
                        value={data.sku}
                        onChange={(event) => setData('sku', event.target.value)}
                        disabled={processing}
                        required
                        maxLength={80}
                        placeholder="COCA-600"
                    />
                    <InputError message={errors.sku} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="barcode">Código de barras</Label>
                    <Input
                        id="barcode"
                        value={data.barcode}
                        onChange={(event) => setData('barcode', event.target.value)}
                        disabled={processing}
                        maxLength={80}
                        placeholder="7701234567890"
                    />
                    <InputError message={errors.barcode} />
                </div>
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="category_id">Categoría</Label>
                    <select
                        id="category_id"
                        value={data.category_id}
                        onChange={(event) => setData('category_id', event.target.value)}
                        disabled={processing}
                        className={selectClassName}
                    >
                        <option value="">Sin categoría</option>
                        {categories.map((category) => (
                            <option key={category.id} value={String(category.id)}>
                                {category.name}
                            </option>
                        ))}
                    </select>
                    {categories.length === 0 && (
                        <p className="text-muted-foreground text-xs">
                            No hay categorías.{' '}
                            <Link href={route('tenant.categories.index')} className="underline">
                                Crear una
                            </Link>
                        </p>
                    )}
                    <InputError message={errors.category_id} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="tax_id">Impuesto</Label>
                    <select
                        id="tax_id"
                        value={data.tax_id}
                        onChange={(event) => setData('tax_id', event.target.value)}
                        disabled={processing}
                        className={selectClassName}
                    >
                        <option value="">Sin impuesto</option>
                        {taxes.map((tax) => (
                            <option key={tax.id} value={String(tax.id)}>
                                {tax.name} ({Number(tax.rate)}%){tax.is_included ? ' · incluido' : ''}
                            </option>
                        ))}
                    </select>
                    {taxes.length === 0 && (
                        <p className="text-muted-foreground text-xs">
                            No hay impuestos.{' '}
                            <Link href={route('tenant.taxes.index')} className="underline">
                                Crear uno
                            </Link>
                        </p>
                    )}
                    <InputError message={errors.tax_id} />
                </div>
            </div>

            <div className="grid gap-4 sm:grid-cols-3">
                <div className="grid gap-2">
                    <Label htmlFor="unit">Unidad</Label>
                    <select
                        id="unit"
                        value={data.unit}
                        onChange={(event) => setData('unit', event.target.value)}
                        disabled={processing}
                        className={selectClassName}
                    >
                        {Object.entries(units).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.unit} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="price">Precio de venta</Label>
                    <Input
                        id="price"
                        type="number"
                        step="0.01"
                        min="0"
                        value={data.price}
                        onChange={(event) => setData('price', event.target.value)}
                        disabled={processing}
                        required
                    />
                    <InputError message={errors.price} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="cost">Costo</Label>
                    <Input
                        id="cost"
                        type="number"
                        step="0.01"
                        min="0"
                        value={data.cost}
                        onChange={(event) => setData('cost', event.target.value)}
                        disabled={processing}
                    />
                    <InputError message={errors.cost} />
                </div>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="description">Descripción</Label>
                <textarea
                    id="description"
                    value={data.description}
                    onChange={(event) => setData('description', event.target.value)}
                    disabled={processing}
                    maxLength={2000}
                    rows={3}
                    className="border-input bg-background ring-offset-background focus-visible:ring-ring flex min-h-24 w-full rounded-md border px-3 py-2 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                    placeholder="Detalles opcionales del producto"
                />
                <InputError message={errors.description} />
            </div>

            <div className="flex flex-wrap gap-6">
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={data.track_stock}
                        onChange={(event) => setData('track_stock', event.target.checked)}
                        disabled={processing}
                        className="border-input size-4 rounded"
                    />
                    Controlar stock
                </label>

                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={data.is_active}
                        onChange={(event) => setData('is_active', event.target.checked)}
                        disabled={processing}
                        className="border-input size-4 rounded"
                    />
                    Producto activo
                </label>
            </div>

            {mode === 'create' && data.track_stock && (
                <div className="rounded-lg border p-4">
                    <p className="text-sm font-medium">Stock inicial</p>
                    <p className="text-muted-foreground mt-1 text-xs">
                        Se registrará como movimiento inicial{showWarehousePicker ? ' en el almacén seleccionado' : ''}.
                    </p>

                    <div className={`mt-4 grid gap-4 ${showWarehousePicker ? 'sm:grid-cols-3' : 'sm:grid-cols-2'}`}>
                        {showWarehousePicker && (
                            <div className="grid gap-2">
                                <Label htmlFor="warehouse_id">Almacén</Label>
                                <select
                                    id="warehouse_id"
                                    value={data.warehouse_id}
                                    onChange={(event) => setData('warehouse_id', event.target.value)}
                                    disabled={processing || warehouses.length === 0}
                                    className={selectClassName}
                                >
                                    {warehouses.length === 0 && <option value="">Sin almacenes</option>}
                                    {warehouses.map((warehouse) => (
                                        <option key={warehouse.id} value={String(warehouse.id)}>
                                            {warehouse.name}
                                            {warehouse.is_default ? ' · principal' : ''}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.warehouse_id} />
                            </div>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="initial_stock">Cantidad inicial</Label>
                            <Input
                                id="initial_stock"
                                type="number"
                                step="0.001"
                                min="0"
                                value={data.initial_stock}
                                onChange={(event) => setData('initial_stock', event.target.value)}
                                disabled={processing}
                            />
                            <InputError message={errors.initial_stock} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="min_stock">Stock mínimo</Label>
                            <Input
                                id="min_stock"
                                type="number"
                                step="0.001"
                                min="0"
                                value={data.min_stock}
                                onChange={(event) => setData('min_stock', event.target.value)}
                                disabled={processing}
                            />
                            <InputError message={errors.min_stock} />
                        </div>
                    </div>
                </div>
            )}

            {mode === 'edit' && data.track_stock && (
                <p className="text-muted-foreground text-xs">
                    El stock actual se muestra arriba. Los ajustes se harán desde Inventario.
                </p>
            )}

            <div className="flex flex-wrap items-center gap-2">
                <Button type="submit" disabled={processing}>
                    {mode === 'edit' ? 'Guardar cambios' : 'Crear producto'}
                </Button>
                <Button asChild variant="ghost">
                    <Link href={route('tenant.products.index')}>Cancelar</Link>
                </Button>
            </div>
        </form>
    );
}
