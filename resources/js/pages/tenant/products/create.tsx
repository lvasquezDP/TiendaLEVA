import ProductForm, { type CategoryOption, type TaxOption, type WarehouseOption } from '@/components/tenant/product-form';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

interface CreateProductProps {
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
        title: 'Nuevo',
        href: '/app/products/create',
    },
];

export default function CreateProduct({ categories, taxes, warehouses, defaultWarehouseId, units, imageMaxKb }: CreateProductProps) {
    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Nuevo producto" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Nuevo producto</h1>
                    <p className="text-muted-foreground text-sm">Agrega un producto al catálogo de tu tienda.</p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Datos del producto</CardTitle>
                        <CardDescription>El SKU es obligatorio y debe ser único dentro de tu tienda.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ProductForm
                            mode="create"
                            categories={categories}
                            taxes={taxes}
                            warehouses={warehouses}
                            defaultWarehouseId={defaultWarehouseId}
                            units={units}
                            imageMaxKb={imageMaxKb}
                        />
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
