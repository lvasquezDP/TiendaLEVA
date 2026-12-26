import ProductForm, { type CategoryOption, type ProductData, type TaxOption, type WarehouseOption } from '@/components/tenant/product-form';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { Warehouse } from 'lucide-react';

interface StockRow {
    id: number;
    warehouse: string | null;
    quantity: number;
    min_quantity: number;
}

interface EditProductProps {
    product: ProductData;
    stocks: StockRow[];
    categories: CategoryOption[];
    taxes: TaxOption[];
    warehouses: WarehouseOption[];
    defaultWarehouseId: number | null;
    units: Record<string, string>;
    imageMaxKb: number;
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
    {
        title: 'Editar',
        href: '/app/products',
    },
];

export default function EditProduct({ product, stocks, categories, taxes, warehouses, defaultWarehouseId, units, imageMaxKb }: EditProductProps) {
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title={`Editar ${product.name}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Editar producto</h1>
                    <p className="text-muted-foreground text-sm">{product.name}</p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>{product.sku}</CardTitle>
                        <CardDescription>Actualiza los datos del producto. El stock no se modifica desde aquí.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ProductForm
                            mode="edit"
                            product={product}
                            categories={categories}
                            taxes={taxes}
                            warehouses={warehouses}
                            defaultWarehouseId={defaultWarehouseId}
                            units={units}
                            imageMaxKb={imageMaxKb}
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Warehouse className="size-4" />
                            Stock actual
                        </CardTitle>
                        <CardDescription>{showLocations ? 'Distribución por almacén.' : 'Existencias disponibles.'}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {!product.track_stock ? (
                            <p className="text-muted-foreground text-sm">Este producto no controla stock.</p>
                        ) : stocks.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Todavía no hay stock registrado para este producto.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[420px] text-sm">
                                    <thead>
                                        <tr className="text-muted-foreground border-b text-left">
                                            {showLocations && <th className="px-3 py-2 font-medium">Almacén</th>}
                                            <th className="px-3 py-2 text-right font-medium">Cantidad</th>
                                            <th className="px-3 py-2 text-right font-medium">Mínimo</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {stocks.map((stock) => (
                                            <tr key={stock.id} className="border-b last:border-0">
                                                {showLocations && <td className="px-3 py-2">{stock.warehouse ?? 'Sin almacén'}</td>}
                                                <td className="px-3 py-2 text-right">
                                                    {stock.quantity.toLocaleString('es', { maximumFractionDigits: 3 })}
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    {stock.min_quantity.toLocaleString('es', { maximumFractionDigits: 3 })}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        <div className="mt-4">
                            <Badge variant="outline">
                                {showLocations
                                    ? 'Los ajustes y transferencias se gestionan desde Inventario.'
                                    : 'Los ajustes de inventario se gestionan desde Inventario.'}
                            </Badge>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
