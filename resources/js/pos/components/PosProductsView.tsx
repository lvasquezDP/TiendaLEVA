import { PackagePlus, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { formatMoney, formatQuantity, productInitials } from '../pricing';
import type { PosCategory, PosProduct } from '../types';

export interface PosStockInfo {
    quantity: string;
    min_quantity: string;
}

interface PosProductsViewProps {
    currency: string;
    products: PosProduct[];
    categories: PosCategory[];
    stockByProduct: Record<string, PosStockInfo>;
    loading: boolean;
    onAddProduct: (product: PosProduct) => void;
}

function stockBadge(product: PosProduct, stock: PosStockInfo | undefined): { label: string; className: string } {
    if (!product.track_stock) {
        return { label: 'Sin control de stock', className: 'bg-neutral-800 text-neutral-400' };
    }

    const quantity = Number(stock?.quantity ?? 0);
    const minQuantity = Number(stock?.min_quantity ?? 0);

    if (quantity <= 0) {
        return { label: 'Agotado', className: 'bg-red-500/15 text-red-300' };
    }

    if (minQuantity > 0 && quantity <= minQuantity) {
        return { label: `Stock bajo · ${formatQuantity(quantity)}`, className: 'bg-amber-500/20 text-amber-200' };
    }

    return { label: `Stock ${formatQuantity(quantity)}`, className: 'bg-emerald-500/15 text-emerald-300' };
}

export default function PosProductsView({ currency, products, categories, stockByProduct, loading, onAddProduct }: PosProductsViewProps) {
    const [search, setSearch] = useState('');
    const [categoryUuid, setCategoryUuid] = useState('');

    const categoryNames = useMemo(() => new Map(categories.map((category) => [category.uuid, category.name])), [categories]);

    const filtered = useMemo(() => {
        const term = search.trim().toLowerCase();

        return products.filter((product) => {
            if (!product.is_active) {
                return false;
            }

            if (categoryUuid !== '') {
                if (categoryUuid === '__none__') {
                    if (product.category_uuid !== null) {
                        return false;
                    }
                } else if (product.category_uuid !== categoryUuid) {
                    return false;
                }
            }

            if (term === '') {
                return true;
            }

            return (
                product.name.toLowerCase().includes(term) ||
                product.sku.toLowerCase().includes(term) ||
                (product.barcode ?? '').toLowerCase().includes(term)
            );
        });
    }, [products, search, categoryUuid]);

    return (
        <div data-testid="pos-products-view" className="h-full overflow-y-auto bg-neutral-950 p-4 sm:p-5">
            <div className="mx-auto flex max-w-7xl flex-col gap-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p className="text-[11px] font-semibold tracking-[0.2em] text-emerald-400 uppercase">Catálogo local</p>
                        <h1 className="text-2xl font-bold tracking-tight">Productos</h1>
                        <p className="text-sm text-neutral-400">
                            {filtered.length} de {products.filter((product) => product.is_active).length} productos activos · solo lectura, edita en{' '}
                            <span className="font-medium text-neutral-200">/app</span>
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-neutral-800 bg-neutral-900 p-3">
                    <div className="relative min-w-56 flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-neutral-500" />
                        <input
                            type="search"
                            data-testid="pos-products-search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Buscar por nombre, SKU o código de barras"
                            className="h-11 w-full rounded-xl border border-neutral-800 bg-neutral-950 pr-4 pl-10 text-sm text-neutral-100 placeholder:text-neutral-500 focus:border-emerald-500 focus:outline-none"
                        />
                    </div>
                    <label className="flex items-center gap-2 text-xs text-neutral-400">
                        Categoría
                        <select
                            data-testid="pos-products-category"
                            value={categoryUuid}
                            onChange={(event) => setCategoryUuid(event.target.value)}
                            className="h-11 rounded-xl border border-neutral-800 bg-neutral-950 px-3 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none"
                        >
                            <option value="">Todas las categorías</option>
                            {categories.map((category) => (
                                <option key={category.uuid} value={category.uuid}>
                                    {category.name}
                                </option>
                            ))}
                            <option value="__none__">Sin categoría</option>
                        </select>
                    </label>
                </div>

                {loading ? (
                    <p className="rounded-2xl border border-neutral-800 bg-neutral-900 p-8 text-center text-sm text-neutral-400">
                        Cargando catálogo local…
                    </p>
                ) : filtered.length === 0 ? (
                    <div className="rounded-2xl border border-dashed border-neutral-800 p-10 text-center text-sm text-neutral-400">
                        {products.length === 0
                            ? 'El catálogo local está vacío. Conéctate y pulsa Sincronizar para descargarlo.'
                            : 'No hay productos que coincidan con la búsqueda o categoría.'}
                    </div>
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                        {filtered.map((product) => {
                            const stock = stockByProduct[product.uuid];
                            const badge = stockBadge(product, stock);

                            return (
                                <button
                                    key={product.uuid}
                                    type="button"
                                    data-testid={`pos-product-${product.sku}`}
                                    onClick={() => onAddProduct(product)}
                                    className="group flex flex-col justify-between gap-3 rounded-2xl border border-neutral-800 bg-neutral-900 p-4 text-left transition-colors hover:border-emerald-500/70 focus:border-emerald-500 focus:outline-none"
                                >
                                    <div className="flex items-start gap-3">
                                        <div className="flex size-14 shrink-0 items-center justify-center rounded-xl bg-neutral-800 text-lg font-bold text-emerald-300">
                                            {productInitials(product.name)}
                                        </div>
                                        <div className="min-w-0">
                                            <h2 className="line-clamp-2 font-semibold text-neutral-100">{product.name}</h2>
                                            <p className="mt-1 font-mono text-[11px] text-neutral-500">
                                                {product.sku}
                                                {product.barcode ? ` · ${product.barcode}` : ''}
                                            </p>
                                            <p className="mt-1 text-xs text-neutral-400">
                                                {product.category_uuid ? (categoryNames.get(product.category_uuid) ?? 'Categoría') : 'Sin categoría'}{' '}
                                                · {product.unit}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex items-end justify-between gap-2">
                                        <div>
                                            <p className="text-lg font-bold text-emerald-300">{formatMoney(Number(product.price), currency)}</p>
                                            <span className={`mt-1 inline-block rounded-full px-2 py-0.5 text-[11px] font-medium ${badge.className}`}>
                                                {badge.label}
                                            </span>
                                        </div>
                                        <span className="inline-flex items-center gap-1 rounded-lg border border-neutral-700 px-2.5 py-1.5 text-xs font-medium text-neutral-200 transition-colors group-hover:border-emerald-500/70 group-hover:text-emerald-300">
                                            <PackagePlus className="size-3.5" />
                                            Agregar
                                        </span>
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                )}
            </div>
        </div>
    );
}
