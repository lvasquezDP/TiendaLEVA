import PurchaseForm, {
    type EditablePurchase,
    type ProductOption,
    type SupplierOption,
    type WarehouseOption,
} from '@/components/tenant/purchase-form';
import { type BreadcrumbItem } from '@/types';

interface EditPurchaseProps {
    purchase: EditablePurchase;
    suppliers: SupplierOption[];
    warehouses: WarehouseOption[];
    products: ProductOption[];
    defaultWarehouseId: number | null;
    today: string;
}

export default function EditPurchase({ purchase, ...props }: EditPurchaseProps) {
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
            title: `Compra #${purchase.id}`,
            href: `/app/purchases/${purchase.id}`,
        },
        {
            title: 'Editar',
            href: `/app/purchases/${purchase.id}/edit`,
        },
    ];

    return <PurchaseForm {...props} purchase={purchase} breadcrumbs={breadcrumbs} />;
}
