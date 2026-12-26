import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useTenantFeatures, useTenantPermissions } from '@/lib/tenant-permissions';
import { type NavItem, type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { echo } from '@laravel/echo-react';
import {
    BarChart3,
    Boxes,
    Building2,
    CreditCard,
    FileText,
    History,
    LayoutGrid,
    MessageCircle,
    Package,
    Percent,
    ReceiptText,
    RotateCcw,
    ShoppingCart,
    Store,
    Tablet,
    Tags,
    Truck,
    Users,
    Wallet,
} from 'lucide-react';
import { useEffect, useState } from 'react';

interface TenantSharedData extends SharedData {
    tenant?: {
        id: number;
        name: string;
        slug: string;
    } | null;
    supportUnreadCount?: number;
}

export function TenantSidebar() {
    const { tenant, supportUnreadCount } = usePage<TenantSharedData>().props;
    const { can, role } = useTenantPermissions();
    const { hasFeature } = useTenantFeatures();
    const canSupport = can('support.view') && hasFeature('support_chat');
    const [supportUnread, setSupportUnread] = useState(supportUnreadCount ?? 0);

    useEffect(() => {
        setSupportUnread(supportUnreadCount ?? 0);
    }, [supportUnreadCount]);

    useEffect(() => {
        const handleUnread = (event: Event) => {
            const detail = (event as CustomEvent<number>).detail;

            if (typeof detail === 'number') {
                setSupportUnread(detail);
            }
        };

        window.addEventListener('support-unread-count', handleUnread);

        return () => window.removeEventListener('support-unread-count', handleUnread);
    }, []);

    useEffect(() => {
        if (!canSupport || !tenant?.id) {
            return;
        }

        const channel = echo().private(`support.tenant.${tenant.id}`);
        const handler = (payload: { conversation?: { last_message_sender_type?: string | null } }) => {
            if (payload?.conversation?.last_message_sender_type === 'tenant') {
                return;
            }

            router.reload({
                only: ['supportUnreadCount'],
            });
        };

        channel.listen('.support.conversation.updated', handler);

        return () => {
            channel.stopListening('.support.conversation.updated', handler);
        };
    }, [canSupport, tenant?.id]);

    const workspaceNavItems: NavItem[] = [
        {
            title: 'Panel',
            url: '/app',
            icon: LayoutGrid,
        },
    ];

    if (canSupport) {
        workspaceNavItems.push({
            title: 'Soporte',
            url: '/app/support',
            icon: MessageCircle,
            badge: supportUnread,
        });
    }

    if (can('team.manage')) {
        workspaceNavItems.push({
            title: 'Equipo',
            url: '/app/team',
            icon: Users,
        });
    }

    if (role === 'owner') {
        workspaceNavItems.push({
            title: 'Suscripción',
            url: '/app/suscripcion',
            icon: CreditCard,
        });
    }

    const catalogNavItems: NavItem[] = can('catalog.view')
        ? [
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
          ]
        : [];

    type OperationNavItem = NavItem & { permission?: string; feature?: string };

    const operationNavItems: NavItem[] = (
        [
            {
                title: 'Ventas',
                url: '/app/sales',
                icon: ReceiptText,
                permission: 'sales.view',
            },
            {
                title: 'Devoluciones',
                url: '/app/credit-notes',
                icon: RotateCcw,
                permission: 'returns.view',
            },
            {
                title: 'Cajas',
                url: '/app/cash-sessions',
                icon: Wallet,
                permission: 'cash-sessions.view',
            },
            {
                title: 'Reportes',
                url: '/app/reports',
                icon: BarChart3,
                permission: 'reports.view',
            },
            {
                title: 'Sucursales',
                url: '/app/locations',
                icon: Building2,
                permission: 'locations.manage',
                feature: 'locations',
            },
            {
                title: 'Inventario',
                url: '/app/inventory',
                icon: Boxes,
                permission: 'inventory.view',
            },
            {
                title: 'Movimientos',
                url: '/app/inventory/movements',
                icon: History,
                permission: 'inventory.view',
            },
            {
                title: 'Proveedores',
                url: '/app/suppliers',
                icon: Truck,
                permission: 'purchasing.view',
            },
            {
                title: 'Compras',
                url: '/app/purchases',
                icon: ShoppingCart,
                permission: 'purchasing.view',
            },
            {
                title: 'Tickets',
                url: '/app/supplier-documents',
                icon: FileText,
                permission: 'purchasing.view',
                feature: 'supplier_documents',
            },
            {
                title: 'Terminales POS',
                url: '/app/pos-devices',
                icon: Tablet,
                permission: 'pos-devices.manage',
            },
        ] satisfies OperationNavItem[]
    )
        .filter((item) => (item.permission === undefined || can(item.permission)) && (item.feature === undefined || hasFeature(item.feature)))
        .map(({ permission: _permission, feature: _feature, ...item }) => item);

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
                {catalogNavItems.length > 0 && <NavMain items={catalogNavItems} label="Catálogo" />}
                {operationNavItems.length > 0 && <NavMain items={operationNavItems} label="Operación" />}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
