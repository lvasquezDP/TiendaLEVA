import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Check, ImageOff, Search, Upload } from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';

interface SeedCategory {
    name: string;
    total: number;
}

interface SeedItemRow {
    id: number;
    barcode: string;
    name: string;
    brand: string | null;
    presentation: string | null;
    category: string | null;
    unit: string;
    unit_label: string;
    has_image: boolean;
    image_url: string | null;
    source: string | null;
    source_url: string | null;
}

interface TaxOption {
    id: number;
    name: string;
    rate: string;
    is_included: boolean;
}

interface InitialCatalogProps {
    categories: SeedCategory[];
    items: Paginated<SeedItemRow>;
    matchingBarcodes: string[];
    existingBarcodes: string[];
    filters: {
        category: string;
        search: string;
    };
    totalSeedItems: number;
    totalSeedWithImage: number;
    taxes: TaxOption[];
    productCount: number;
    productLimit: number | null;
}

interface SharedErrors {
    [key: string]: unknown;
    errors?: Record<string, string>;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Panel', href: '/app' },
    { title: 'Productos', href: '/app/products' },
    { title: 'Catálogo inicial', href: '/app/products/catalog' },
];

function initialFromName(name: string): string {
    const words = name.trim().split(/\s+/).filter(Boolean);
    if (words.length === 0) {
        return '?';
    }
    return (words.length > 1 ? `${words[0][0]}${words[1][0]}` : words[0].slice(0, 2)).toUpperCase();
}

function SeedThumb({ item }: { item: SeedItemRow }) {
    const [failed, setFailed] = useState(false);

    if (!item.image_url || failed) {
        return (
            <div
                className="bg-muted text-muted-foreground flex size-12 shrink-0 items-center justify-center rounded-lg text-xs font-semibold"
                aria-label={item.has_image ? 'Imagen no disponible' : 'Sin imagen'}
            >
                {item.has_image ? <ImageOff className="size-4" /> : initialFromName(item.name)}
            </div>
        );
    }

    return (
        <img
            src={item.image_url}
            alt={item.name}
            loading="lazy"
            onError={() => setFailed(true)}
            className="size-12 shrink-0 rounded-lg border bg-white object-contain p-0.5"
        />
    );
}

export default function InitialCatalog({
    categories,
    items,
    matchingBarcodes,
    existingBarcodes,
    filters,
    totalSeedItems,
    totalSeedWithImage,
    taxes,
    productCount,
    productLimit,
}: InitialCatalogProps) {
    const { errors: pageErrors } = usePage<SharedErrors>().props;
    const [selected, setSelected] = useState<Set<string>>(() => new Set());
    const [category, setCategory] = useState(filters.category ?? '');
    const [search, setSearch] = useState(filters.search ?? '');
    const [taxId, setTaxId] = useState('');
    const [processing, setProcessing] = useState(false);

    const existing = useMemo(() => new Set(existingBarcodes), [existingBarcodes]);
    const selectedList = useMemo(() => Array.from(selected), [selected]);
    const duplicateSelected = useMemo(() => selectedList.filter((barcode) => existing.has(barcode)), [selectedList, existing]);
    const newSelected = useMemo(() => selectedList.filter((barcode) => !existing.has(barcode)), [selectedList, existing]);
    const remaining = productLimit === null ? null : Math.max(0, productLimit - productCount);
    const exceedsLimit = remaining !== null && newSelected.length > remaining;
    const allMatchingSelected = matchingBarcodes.length > 0 && matchingBarcodes.every((barcode) => selected.has(barcode));
    const canImport = newSelected.length > 0 && !exceedsLimit && !processing;

    const navigate = (nextCategory: string, nextSearch: string) => {
        router.get(
            route('tenant.products.catalog.index'),
            { category: nextCategory || undefined, search: nextSearch || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const selectCategory = (name: string) => {
        setCategory(name);
        navigate(name, search);
    };

    const toggleBarcode = (barcode: string) => {
        setSelected((current) => {
            const next = new Set(current);
            if (next.has(barcode)) {
                next.delete(barcode);
            } else {
                next.add(barcode);
            }
            return next;
        });
    };

    const selectAllMatching = () => {
        setSelected((current) => {
            const next = new Set(current);
            matchingBarcodes.forEach((barcode) => next.add(barcode));
            return next;
        });
    };

    const deselectAllMatching = () => {
        setSelected((current) => {
            const next = new Set(current);
            matchingBarcodes.forEach((barcode) => next.delete(barcode));
            return next;
        });
    };

    const clearSelection = () => setSelected(new Set());

    const submitImport: FormEventHandler = (event) => {
        event.preventDefault();

        if (!canImport) {
            return;
        }

        setProcessing(true);
        router.post(
            route('tenant.products.catalog.import'),
            { barcodes: selectedList, tax_id: taxId === '' ? null : Number(taxId) },
            {
                preserveScroll: true,
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Cargar catálogo inicial" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Cargar catálogo inicial</h1>
                        <p className="text-muted-foreground text-sm">
                            Elige productos del catálogo semilla de abarrotes. Se crean sin precio y se activan cuando capturas su precio.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('tenant.products.index')}>
                            <ArrowLeft className="size-4" />
                            Volver a productos
                        </Link>
                    </Button>
                </div>

                {totalSeedItems === 0 ? (
                    <Card>
                        <CardContent className="p-8 text-center text-sm">
                            <p className="font-medium">El catálogo inicial todavía no está disponible.</p>
                            <p className="text-muted-foreground mt-1">
                                Un administrador de la plataforma debe cargar el catálogo semilla desde el panel.
                            </p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 lg:grid-cols-[260px_minmax(0,1fr)]">
                        <Card className="h-fit">
                            <CardHeader>
                                <CardTitle className="text-base">Categorías</CardTitle>
                                <CardDescription>
                                    {totalSeedItems.toLocaleString('es')} productos · {totalSeedWithImage.toLocaleString('es')} con imagen
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="flex max-h-[560px] flex-col gap-1 overflow-y-auto">
                                <button
                                    type="button"
                                    onClick={() => selectCategory('')}
                                    className={`flex items-center justify-between rounded-lg px-2.5 py-2 text-left text-sm transition-colors ${
                                        category === '' ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'
                                    }`}
                                >
                                    <span>Todas</span>
                                    <span className="text-xs opacity-80">{totalSeedItems.toLocaleString('es')}</span>
                                </button>
                                {categories.map((row) => (
                                    <button
                                        key={row.name}
                                        type="button"
                                        data-testid={`seed-category-${row.name}`}
                                        onClick={() => selectCategory(row.name)}
                                        className={`flex items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-sm transition-colors ${
                                            category === row.name ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'
                                        }`}
                                    >
                                        <span className="min-w-0 truncate">{row.name}</span>
                                        <span className="text-xs opacity-80">{row.total.toLocaleString('es')}</span>
                                    </button>
                                ))}
                            </CardContent>
                        </Card>

                        <form onSubmit={submitImport} className="flex min-w-0 flex-col gap-4">
                            <Card>
                                <CardHeader className="gap-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <CardTitle className="text-base">Catálogo semilla</CardTitle>
                                            <CardDescription>
                                                {items.total.toLocaleString('es')} resultados
                                                {category ? ` en ${category}` : ''}
                                                {search ? ` para “${search}”` : ''}
                                            </CardDescription>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="secondary"
                                                data-testid="seed-select-all"
                                                disabled={matchingBarcodes.length === 0 || allMatchingSelected}
                                                onClick={selectAllMatching}
                                            >
                                                <Check className="size-4" />
                                                {allMatchingSelected
                                                    ? 'Resultados seleccionados'
                                                    : `Seleccionar ${category ? 'categoría' : 'todos'} (${matchingBarcodes.length.toLocaleString('es')})`}
                                            </Button>
                                            {allMatchingSelected && (
                                                <Button type="button" size="sm" variant="ghost" onClick={deselectAllMatching}>
                                                    Quitar resultados
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <div className="relative min-w-56 flex-1">
                                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                                            <Input
                                                data-testid="seed-search"
                                                value={search}
                                                onChange={(event) => setSearch(event.target.value)}
                                                onKeyDown={(event) => {
                                                    if (event.key === 'Enter') {
                                                        event.preventDefault();
                                                        navigate(category, search);
                                                    }
                                                }}
                                                placeholder="Buscar por nombre, marca o código de barras"
                                                className="pl-9"
                                            />
                                        </div>
                                        <Button type="button" variant="secondary" onClick={() => navigate(category, search)}>
                                            Buscar
                                        </Button>
                                        {(category || search) && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                onClick={() => {
                                                    setCategory('');
                                                    setSearch('');
                                                    navigate('', '');
                                                }}
                                            >
                                                Limpiar
                                            </Button>
                                        )}
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    {items.data.length === 0 ? (
                                        <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                            No hay productos que coincidan con la búsqueda o categoría.
                                        </div>
                                    ) : (
                                        <div className="overflow-x-auto">
                                            <table className="w-full min-w-[760px] text-sm">
                                                <thead>
                                                    <tr className="text-muted-foreground border-b text-left">
                                                        <th className="w-10 px-2 py-2" />
                                                        <th className="px-2 py-2 font-medium">Producto</th>
                                                        <th className="px-2 py-2 font-medium">Código</th>
                                                        <th className="px-2 py-2 font-medium">Categoría</th>
                                                        <th className="px-2 py-2 font-medium">Unidad</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {items.data.map((item) => {
                                                        const checked = selected.has(item.barcode);
                                                        const already = existing.has(item.barcode);

                                                        return (
                                                            <tr
                                                                key={item.barcode}
                                                                data-testid={`seed-item-${item.barcode}`}
                                                                className={`border-b last:border-0 ${checked ? 'bg-primary/5' : 'hover:bg-muted/40'}`}
                                                            >
                                                                <td className="px-2 py-2 align-top">
                                                                    <input
                                                                        type="checkbox"
                                                                        data-testid={`seed-check-${item.barcode}`}
                                                                        checked={checked}
                                                                        onChange={() => toggleBarcode(item.barcode)}
                                                                        aria-label={`Seleccionar ${item.name}`}
                                                                        className="mt-1 size-4 rounded"
                                                                    />
                                                                </td>
                                                                <td className="px-2 py-2">
                                                                    <div className="flex items-start gap-3">
                                                                        <SeedThumb item={item} />
                                                                        <div className="min-w-0">
                                                                            <p className="font-medium">{item.name}</p>
                                                                            <p className="text-muted-foreground text-xs">
                                                                                {[item.brand, item.presentation].filter(Boolean).join(' · ') ||
                                                                                    'Sin marca o presentación'}
                                                                            </p>
                                                                            <div className="mt-1 flex flex-wrap items-center gap-1">
                                                                                {already && (
                                                                                    <Badge
                                                                                        variant="secondary"
                                                                                        data-testid={`seed-duplicate-${item.barcode}`}
                                                                                    >
                                                                                        Ya está en tu tienda
                                                                                    </Badge>
                                                                                )}
                                                                                {item.source && (
                                                                                    <span className="text-muted-foreground text-[11px]">
                                                                                        Fuente: {item.source}
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </td>
                                                                <td className="px-2 py-2 font-mono text-xs">{item.barcode}</td>
                                                                <td className="px-2 py-2 text-xs">{item.category ?? '—'}</td>
                                                                <td className="px-2 py-2 text-xs">{item.unit_label}</td>
                                                            </tr>
                                                        );
                                                    })}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}

                                    <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                                        <p className="text-muted-foreground text-xs">
                                            Página {items.current_page} de {items.last_page}
                                        </p>
                                        <div className="flex gap-2">
                                            {items.prev_page_url ? (
                                                <Button asChild variant="outline" size="sm">
                                                    <Link href={items.prev_page_url} preserveState preserveScroll>
                                                        Anterior
                                                    </Link>
                                                </Button>
                                            ) : (
                                                <Button variant="outline" size="sm" disabled>
                                                    Anterior
                                                </Button>
                                            )}
                                            {items.next_page_url ? (
                                                <Button asChild variant="outline" size="sm">
                                                    <Link href={items.next_page_url} preserveState preserveScroll>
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
                                </CardContent>
                            </Card>

                            <Card className="border-primary/40">
                                <CardHeader>
                                    <CardTitle className="text-base">Confirmar carga</CardTitle>
                                    <CardDescription>
                                        Los productos se crean inactivos y sin precio. Podrás capturar precio, costo, impuesto y stock inicial en el
                                        siguiente paso.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="flex flex-col gap-4">
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="default_tax">Impuesto por defecto (opcional)</Label>
                                            <select
                                                id="default_tax"
                                                data-testid="seed-default-tax"
                                                value={taxId}
                                                onChange={(event) => setTaxId(event.target.value)}
                                                className="border-input bg-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs focus-visible:ring-1 focus-visible:outline-none"
                                            >
                                                <option value="">Sin impuesto</option>
                                                {taxes.map((tax) => (
                                                    <option key={tax.id} value={String(tax.id)}>
                                                        {tax.name} ({Number(tax.rate)}%){tax.is_included ? ' · incluido' : ''}
                                                    </option>
                                                ))}
                                            </select>
                                            <p className="text-muted-foreground text-xs">Se puede cambiar por producto al capturar precios.</p>
                                        </div>

                                        <div className="rounded-lg border p-3 text-sm">
                                            <p className="font-medium">Selección y límite del paquete</p>
                                            <p className="text-muted-foreground mt-1 text-xs">
                                                Productos en la tienda: {productCount.toLocaleString('es')}
                                                {productLimit === null
                                                    ? ' · sin límite en tu paquete'
                                                    : ` de ${productLimit.toLocaleString('es')} · disponibles ${remaining?.toLocaleString('es')}`}
                                            </p>
                                            <div className="mt-2 flex flex-wrap gap-2 text-xs">
                                                <Badge variant="secondary">{selected.size.toLocaleString('es')} seleccionados</Badge>
                                                <Badge variant="outline">{duplicateSelected.length.toLocaleString('es')} duplicados</Badge>
                                                <Badge variant={exceedsLimit ? 'destructive' : 'default'}>
                                                    {newSelected.length.toLocaleString('es')} nuevos a crear
                                                </Badge>
                                            </div>
                                        </div>
                                    </div>

                                    {duplicateSelected.length > 0 && (
                                        <div className="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-xs">
                                            <p className="font-medium text-amber-700 dark:text-amber-300">
                                                Se omitirán {duplicateSelected.length} productos porque su código de barras ya existe en tu tienda (no
                                                se sobrescribe precio ni stock):
                                            </p>
                                            <p className="text-muted-foreground mt-1 font-mono">
                                                {duplicateSelected.slice(0, 8).join(', ')}
                                                {duplicateSelected.length > 8 ? ` y ${duplicateSelected.length - 8} más` : ''}
                                            </p>
                                        </div>
                                    )}

                                    {exceedsLimit && (
                                        <div
                                            className="flex items-start gap-2 rounded-lg border border-red-500/40 bg-red-500/10 p-3 text-xs text-red-700 dark:text-red-300"
                                            data-testid="seed-limit-warning"
                                        >
                                            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                            <p>
                                                Tu paquete permite hasta {productLimit?.toLocaleString('es')} productos y solo quedan{' '}
                                                {remaining?.toLocaleString('es')} espacios. Quita {newSelected.length - (remaining ?? 0)} productos de
                                                la selección o mejora tu paquete.
                                            </p>
                                        </div>
                                    )}

                                    {pageErrors?.barcodes && <p className="text-destructive text-sm">{pageErrors.barcodes}</p>}
                                    {pageErrors?.tax_id && <p className="text-destructive text-sm">{pageErrors.tax_id}</p>}

                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button type="submit" data-testid="seed-import-submit" disabled={!canImport}>
                                            <Upload className="size-4" />
                                            {processing ? 'Cargando catálogo…' : `Cargar ${newSelected.length.toLocaleString('es')} productos`}
                                        </Button>
                                        {selected.size > 0 && (
                                            <Button type="button" variant="ghost" onClick={clearSelection} disabled={processing}>
                                                Limpiar selección ({selected.size.toLocaleString('es')})
                                            </Button>
                                        )}
                                    </div>
                                </CardContent>
                            </Card>
                        </form>
                    </div>
                )}
            </div>
        </TenantLayout>
    );
}
