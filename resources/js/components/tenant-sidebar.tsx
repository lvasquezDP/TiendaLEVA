import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    Boxes,
    Building2,
    FileText,
    History,
    LayoutGrid,
    Package,
    Percent,
    ReceiptText,
    ShoppingCart,
    Store,
    Tablet,
    Tags,
    Truck,
    Wallet,
} from 'lucide-react';

interface TenantSharedData extends SharedData {
    tenant?: {
        id: number;
        name: string;
        slug: string;
    } | null;
}

export function TenantSidebar() {
    const { tenant } = usePage<TenantSharedData>().props;

    const workspaceNavItems: NavItem[] = [
        {
            title: 'Panel',
            url: '/app',
            icon: LayoutGrid,
        },
    ];

    const catalogNavItems: NavItem[] = [
        {
            title: 'Productos',
            url: '/app/products',
            icon: Package,
        },
        {
            title: 'Categorías',
            url: '/app/categories',
            icon: Tags,
        },
        {
            title: 'Impuestos',
            url: '/app/taxes',
            icon: Percent,
        },
    ];

    const operationNavItems: NavItem[] = [
        {
            title: 'Ventas',
            url: '/app/sales',
            icon: ReceiptText,
        },
        {
            title: 'Cajas',
            url: '/app/cash-sessions',
            icon: Wallet,
        },
        {
            title: 'Sucursales',
            url: '/app/locations',
            icon: Building2,
        },
        {
            title: 'Inventario',
            url: '/app/inventory',
            icon: Boxes,
        },
        {
            title: 'Movimientos',
            url: '/app/inventory/movements',
            icon: History,
        },
        {
            title: 'Proveedores',
            url: '/app/suppliers',
            icon: Truck,
        },
        {
            title: 'Compras',
            url: '/app/purchases',
            icon: ShoppingCart,
        },
        {
            title: 'Facturas',
            url: '/app/supplier-documents',
            icon: FileText,
        },
        {
            title: 'Terminales POS',
            url: '/app/pos-devices',
            icon: Tablet,
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/app" prefetch>
                                <div className="flex aspect-square size-8 items-center justify-center rounded-md bg-emerald-500 text-white">
                                    <Store className="size-5" />
                                </div>
                                <div className="ml-1 grid flex-1 text-left text-sm">
                                    <span className="mb-0.5 truncate leading-none font-semibold">{tenant?.name ?? 'Tienda'}</span>
                                    <span className="text-muted-foreground truncate text-xs">{tenant?.slug ?? ''}</span>
                                </div>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={workspaceNavItems} label="Tienda" />
                <NavMain items={catalogNavItems} label="Catálogo" />
                <NavMain items={operationNavItems} label="Operación" />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
