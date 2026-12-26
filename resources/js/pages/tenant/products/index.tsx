import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantPermissions } from '@/lib/tenant-permissions';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ImageOff, PackagePlus, Pencil, Plus, Search, Trash2, Upload } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface ProductRow {
    id: number;
    name: string;
    brand: string | null;
    presentation: string | null;
    sku: string;
    barcode: string | null;
    category: string | null;
    price_pending: boolean;
    image_url: string | null;
    tax: {
        name: string;
        rate: string;
    } | null;
    price: string;
    cost: string;
    unit: string;
    track_stock: boolean;
    is_active: boolean;
    stock_quantity: number;
}

interface ProductsIndexProps {
    products: Paginated<ProductRow>;
    filters: {
        search: string;
    };
    pendingPriceCount: number;
}

function ProductRowThumb({ product }: { product: ProductRow }) {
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
            <div className="bg-muted text-muted-foreground flex size-11 shrink-0 items-center justify-center rounded-lg text-xs font-semibold">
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
            className="size-11 shrink-0 rounded-lg border bg-white object-contain p-0.5"
        />
    );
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
        title: 'Productos',
        href: '/app/products',
    },
];

export default function ProductsIndex({ products, filters, pendingPriceCount }: ProductsIndexProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { can } = useTenantPermissions();
    const canManage = can('catalog.manage');
    const [search, setSearch] = useState(filters.search ?? '');

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'USD',
        minimumFractionDigits: 2,
    });

    const submitSearch: FormEventHandler = (event) => {
        event.preventDefault();
        router.get(route('tenant.products.index'), { search }, { preserveState: true, replace: true });
    };

    const deleteProduct = (product: ProductRow) => {
        if (!window.confirm(`¿Eliminar el producto "${product.name}"? También se borrará su stock y sus movimientos.`)) {
            return;
        }

        router.delete(route('tenant.products.destroy', product.id), { preserveScroll: true });
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Productos" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Productos</h1>
                        <p className="text-muted-foreground text-sm">Catálogo, precios, impuestos y stock inicial.</p>
                    </div>
                    {canManage && (
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={route('tenant.products.import.index')}>
                                    <Upload className="size-4" />
                                    Importar CSV
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={route('tenant.products.catalog.index')} data-testid="products-initial-catalog-link">
                                    <PackagePlus className="size-4" />
                                    Cargar catálogo inicial
                                </Link>
                            </Button>
                            {pendingPriceCount > 0 && (
                                <Button asChild variant="secondary">
                                    <Link href={route('tenant.products.catalog.price-capture')} data-testid="products-price-capture-link">
                                        Capturar precios ({pendingPriceCount.toLocaleString('es')})
                                    </Link>
                                </Button>
                            )}
                            <Button asChild>
                                <Link href={route('tenant.products.create')}>
                                    <Plus className="size-4" />
                                    Nuevo producto
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Catálogo</CardTitle>
                        <CardDescription>{products.total} productos registrados.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submitSearch} className="mb-4 flex flex-wrap gap-2">
                            <div className="relative min-w-64 flex-1">
                                <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                                <Input
                                    value={search}
                                    onChange={(event) => setSearch(event.target.value)}
                                    placeholder="Buscar por nombre, SKU o código de barras"
                                    className="pl-9"
                                />
                            </div>
                            <Button type="submit" variant="secondary">
                                Buscar
                            </Button>
                            {filters.search && (
                                <Button asChild variant="ghost">
                                    <Link href={route('tenant.products.index')}>Limpiar</Link>
                                </Button>
                            )}
                        </form>

                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[840px] text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="px-3 py-2 font-medium">Producto</th>
                                        <th className="px-3 py-2 font-medium">Categoría</th>
                                        <th className="px-3 py-2 text-right font-medium">Precio</th>
                                        <th className="px-3 py-2 font-medium">Impuesto</th>
                                        <th className="px-3 py-2 text-right font-medium">Stock</th>
                                        <th className="px-3 py-2 font-medium">Estado</th>
                                        <th className="px-3 py-2 text-right font-medium">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {products.data.map((product) => (
                                        <tr key={product.id} className="hover:bg-muted/40 border-b last:border-0">
                                            <td className="px-3 py-3">
                                                <div className="flex items-start gap-3">
                                                    <ProductRowThumb product={product} />
                                                    <div className="min-w-0">
                                                        <p className="font-medium">{product.name}</p>
                                                        <p className="text-muted-foreground text-xs">
                                                            {product.sku}
                                                            {product.barcode ? ` · ${product.barcode}` : ''}
                                                        </p>
                                                        {(product.brand || product.presentation) && (
                                                            <p className="text-muted-foreground text-xs">
                                                                {[product.brand, product.presentation].filter(Boolean).join(' · ')}
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="px-3 py-3">{product.category ?? '—'}</td>
                                            <td className="px-3 py-3 text-right">{money.format(Number(product.price))}</td>
                                            <td className="px-3 py-3">{product.tax ? `${product.tax.name} (${Number(product.tax.rate)}%)` : '—'}</td>
                                            <td className="px-3 py-3 text-right">
                                                {product.track_stock
                                                    ? product.stock_quantity.toLocaleString('es', { maximumFractionDigits: 3 })
                                                    : '—'}
                                            </td>
                                            <td className="px-3 py-3">
                                                {product.price_pending ? (
                                                    <Badge variant="outline" className="border-amber-500/50 text-amber-600 dark:text-amber-300">
                                                        Sin precio
                                                    </Badge>
                                                ) : (
                                                    <Badge variant={product.is_active ? 'default' : 'secondary'}>
                                                        {product.is_active ? 'Activo' : 'Inactivo'}
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-3 py-3">
                                                {canManage && (
                                                    <div className="flex justify-end gap-1">
                                                        <Button asChild variant="ghost" size="sm">
                                                            <Link href={route('tenant.products.edit', product.id)}>
                                                                <Pencil className="size-4" />
                                                                <span className="sr-only">Editar</span>
                                                            </Link>
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            className="text-destructive hover:text-destructive"
                                                            onClick={() => deleteProduct(product)}
                                                        >
                                                            <Trash2 className="size-4" />
                                                            <span className="sr-only">Eliminar</span>
                                                        </Button>
                                                    </div>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {products.data.length === 0 && (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                {filters.search ? 'No hay productos que coincidan con la búsqueda.' : 'Todavía no hay productos.'}
                                {!filters.search && canManage && (
                                    <div className="mt-3">
                                        <Button asChild size="sm">
                                            <Link href={route('tenant.products.create')}>Crear el primero</Link>
                                        </Button>
                                    </div>
                                )}
                            </div>
                        )}

                        <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                            <p className="text-muted-foreground text-xs">
                                Página {products.current_page} de {products.last_page}
                            </p>
                            <div className="flex gap-2">
                                {products.prev_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={products.prev_page_url}>Anterior</Link>
                                    </Button>
                                ) : (
                                    <Button variant="outline" size="sm" disabled>
                                        Anterior
                                    </Button>
                                )}
                                {products.next_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={products.next_page_url}>Siguiente</Link>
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
