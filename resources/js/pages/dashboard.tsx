import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { BarChart3, Boxes, CheckCircle2, Clock3, MessageSquare, Package, ReceiptText, Truck, Users } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

const modules = [
    {
        title: 'Punto de venta',
        description: 'Ventas, caja, tickets y devoluciones.',
        icon: ReceiptText,
    },
    {
        title: 'Productos',
        description: 'Catálogo, precios, impuestos y códigos de barras.',
        icon: Package,
    },
    {
        title: 'Inventario',
        description: 'Stock por almacén, movimientos y alertas.',
        icon: Boxes,
    },
    {
        title: 'Proveedores',
        description: 'Compras y recepción de facturas.',
        icon: Truck,
    },
    {
        title: 'Empleados',
        description: 'Roles, permisos y ventas por empleado.',
        icon: Users,
    },
    {
        title: 'Reportes',
        description: 'Ventas, utilidad, cierres y exportaciones.',
        icon: BarChart3,
    },
    {
        title: 'Chat',
        description: 'Soporte en tiempo real entre tienda y plataforma.',
        icon: MessageSquare,
    },
];

const foundations = [
    'Laravel 12 + React 19 + Inertia + TypeScript',
    'Autenticación y perfil de usuario',
    'Multi-tenant con contexto y aislamiento',
    'Panel de plataforma en /admin',
    'WebSockets con Laravel Reverb',
];

export default function Dashboard() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-col gap-2">
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold tracking-tight">Bienvenido a TiendaLEVA</h1>
                        <Badge variant="secondary" className="gap-1">
                            <CheckCircle2 className="size-3.5 text-emerald-500" />
                            Fase 0
                        </Badge>
                    </div>
                    <p className="text-muted-foreground text-sm">
                        Fundaciones de la plataforma. Los módulos de negocio se construyen en las siguientes fases.
                    </p>
                </div>

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Tiendas activas</CardDescription>
                            <CardTitle className="text-3xl">1</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">Tienda demo creada por el seeder</CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Estado de la plataforma</CardDescription>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <CheckCircle2 className="size-4 text-emerald-500" />
                                Operativa
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">Base de datos y assets compilados</CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Realtime</CardDescription>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Clock3 className="size-4 text-amber-500" />
                                Configurado
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">Reverb listo para el chat y eventos</CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Panel de plataforma</CardDescription>
                            <CardTitle className="text-lg">/admin</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">Solo administradores de plataforma</CardContent>
                    </Card>
                </div>

                <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
                    <Card>
                        <CardHeader>
                            <CardTitle>Próximos módulos</CardTitle>
                            <CardDescription>Hoja de ruta del producto</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {modules.map((module) => (
                                    <div key={module.title} className="bg-muted/40 flex items-start gap-3 rounded-lg border p-3">
                                        <div className="bg-background rounded-md border p-2">
                                            <module.icon className="size-4" />
                                        </div>
                                        <div>
                                            <p className="text-sm font-medium">{module.title}</p>
                                            <p className="text-muted-foreground text-xs">{module.description}</p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Fundaciones</CardTitle>
                            <CardDescription>Completado en esta fase</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ul className="space-y-2 text-sm">
                                {foundations.map((item) => (
                                    <li key={item} className="flex items-start gap-2">
                                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-500" />
                                        <span>{item}</span>
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
