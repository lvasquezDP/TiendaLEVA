import PurchaseForm, { type ProductOption, type SupplierOption, type WarehouseOption } from '@/components/tenant/purchase-form';
import { type BreadcrumbItem } from '@/types';

interface CreatePurchaseProps {
    suppliers: SupplierOption[];
    warehouses: WarehouseOption[];
    products: ProductOption[];
    defaultWarehouseId: number | null;
    today: string;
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

export default function CreatePurchase(props: CreatePurchaseProps) {
    return <PurchaseForm {...props} breadcrumbs={breadcrumbs} />;
}
