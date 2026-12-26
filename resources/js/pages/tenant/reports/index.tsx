import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { cashSessionStatusVariant } from '@/lib/sales';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { BarChart3, CalendarClock, Download, Search } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface ReportSummary {
    sales_count: number;
    sales_needs_review_count: number;
    subtotal: string;
    discount_total: string;
    tax_total: string;
    gross_sales: string;
    tip_total: string;
    adjustment_total: string;
    returns_count: number;
    returns_subtotal: string;
    returns_tax_total: string;
    returns_total: string;
    returns_adjustment_total: string;
    net_subtotal: string;
    net_adjustment: string;
    net_sales: string;
    cost_total: string;
    returns_cost_total: string;
    net_cost: string;
    gross_profit: string;
    margin_percent: string;
    average_ticket: string;
}

interface DailySaleRow {
    date: string;
    sales_count: number;
    gross_sales: string;
    returns_total: string;
    net_sales: string;
}

interface PaymentMethodRow {
    method: string;
    label: string;
    collected: string;
    refunded: string;
    net: string;
}

interface ProductReportRow {
    product_uuid: string;
    product_name: string;
    sku: string | null;
    quantity_sold: string;
    quantity_returned: string;
    net_quantity: string;
    net_revenue: string;
    net_cost: string;
    profit: string;
}

interface CashierReportRow {
    cashier_uuid: string | null;
    cashier_name: string;
    sales_count: number;
    subtotal: string;
    discount_total: string;
    gross_sales: string;
    tip_total: string;
    adjustment_total: string;
    returns_count: number;
    returns_total: string;
    net_sales: string;
    average_ticket: string;
}

interface CashSessionSummary {
    sessions_count: number;
    open_count: number;
    closed_count: number;
    difference_count: number;
    opening_total: string;
    expected_total: string;
    counted_total: string;
    difference_total: string;
}

interface CashSessionRow {
    id: number;
    status: string;
    status_label: string;
    device: string | null;
    branch: string | null;
    opened_by: string | null;
    closed_by: string | null;
    opened_at: string | null;
    closed_at: string | null;
    opening_amount: string;
    expected_amount: string;
    counted_amount: string | null;
    difference: string | null;
}

interface InventorySummary {
    products_count: number;
    total_units: string;
    total_value: string;
    low_stock_count: number;
    cogs_net: string;
    rotation: string;
}

interface InventoryRow {
    product_uuid: string;
    product_name: string;
    sku: string | null;
    quantity: string;
    unit_cost: string;
    value: string;
    warehouses_count: number;
    low_stock_count: number;
}

interface InventoryReport {
    summary: InventorySummary;
    rows: InventoryRow[];
}

interface PurchaseSummary {
    purchases_count: number;
    received_count: number;
    draft_count: number;
    canceled_count: number;
    suppliers_count: number;
    received_subtotal: string;
    received_tax_total: string;
    received_total: string;
    received_paid_total: string;
    received_balance_total: string;
    draft_total: string;
    canceled_total: string;
    accounts_payable_total: string;
    payments_period_count: number;
    payments_period_total: string;
}

interface SupplierPurchaseRow {
    supplier_id: number;
    supplier_name: string;
    purchases_count: number;
    received_count: number;
    draft_count: number;
    canceled_count: number;
    received_subtotal: string;
    received_tax_total: string;
    received_total: string;
    received_paid_total: string;
    received_balance_total: string;
    draft_total: string;
    canceled_total: string;
    last_purchase_at: string;
}

interface PurchaseReportRow {
    id: number;
    document_number: string | null;
    purchased_at: string;
    received_at: string | null;
    supplier: string;
    warehouse: string;
    status: string;
    status_label: string;
    subtotal: string;
    tax_total: string;
    total: string;
    paid_total: string;
    balance_total: string;
    payment_status: string;
    payment_status_label: string;
}

interface PurchasePaymentReportRow {
    id: number;
    purchase_id: number;
    document_number: string | null;
    supplier: string;
    warehouse: string;
    paid_at: string;
    amount: string;
    method: string;
    method_label: string;
    reference: string | null;
    notes: string | null;
    created_by: string | null;
}

interface PurchasesReport {
    summary: PurchaseSummary;
    suppliers: SupplierPurchaseRow[];
    rows: PurchaseReportRow[];
    payments: PurchasePaymentReportRow[];
}

interface ReportData {
    summary: ReportSummary;
    daily_sales: DailySaleRow[];
    payment_methods: PaymentMethodRow[];
    products: {
        total_count: number;
        rows: ProductReportRow[];
    };
    cashiers: CashierReportRow[];
    cash_sessions: {
        summary: CashSessionSummary;
        rows: CashSessionRow[];
    };
    inventory: InventoryReport;
    purchases: PurchasesReport;
}

interface BranchOption {
    id: number;
    name: string;
}

interface ReportsIndexProps {
    report: ReportData;
    advancedEnabled: boolean;
    branches: BranchOption[];
    filters: {
        from: string;
        to: string;
        branch_id: number | null;
    };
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
        title: 'Reportes',
        href: '/app/reports',
    },
];

const exportSections = [
    { key: 'summary', label: 'Resumen' },
    { key: 'daily_sales', label: 'Ventas por día' },
    { key: 'payment_methods', label: 'Métodos de pago' },
    { key: 'products', label: 'Top productos' },
    { key: 'cashiers', label: 'Cajeros' },
    { key: 'cash_sessions', label: 'Cajas' },
    { key: 'inventory', label: 'Inventario' },
    { key: 'purchases', label: 'Compras' },
    { key: 'suppliers', label: 'Proveedores' },
    { key: 'purchase_payments', label: 'Pagos a proveedores' },
] as const;

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

function formatDay(value: string): string {
    const parts = value.split('-').map(Number);

    if (parts.length !== 3 || parts.some((part) => !Number.isFinite(part))) {
        return value;
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'medium' }).format(new Date(parts[0], parts[1] - 1, parts[2]));
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
}

function formatQuantity(value: string | number): string {
    return Number(value).toLocaleString('es', { maximumFractionDigits: 3 });
}

export default function ReportsIndex({ report, advancedEnabled, branches, filters }: ReportsIndexProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { hasFeature } = useTenantFeatures();
    const scheduledReportsEnabled = hasFeature('scheduled_reports');
    const showLocations = hasFeature('locations');
    const showBranchFilter = showLocations && branches.length > 1;
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [branchId, setBranchId] = useState(filters.branch_id ? String(filters.branch_id) : '');

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'MXN',
        minimumFractionDigits: 2,
    });

    const applyFilters: FormEventHandler = (event) => {
        event.preventDefault();

        router.get(
            route('tenant.reports.index'),
            {
                from,
                to,
                branch_id: branchId || '',
            },
            { preserveState: true, replace: true },
        );
    };

    const summary = report.summary;
    const cashSummary = report.cash_sessions.summary;
    const differenceTotal = Number(cashSummary.difference_total);
    const inventorySummary = report.inventory.summary;
    const purchaseSummary = report.purchases.summary;

    const exportUrl = (section: string, format: 'csv' | 'xls' = 'csv'): string => {
        const params: Record<string, string> = {
            section,
            from: filters.from,
            to: filters.to,
        };

        if (filters.branch_id) {
            params.branch_id = String(filters.branch_id);
        }

        if (format !== 'csv') {
            params.format = format;
        }

        return route('tenant.reports.export', params);
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Reportes" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-semibold tracking-tight">
                            <BarChart3 className="size-6 text-emerald-500" />
                            Reportes
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            {advancedEnabled
                                ? 'Ventas, utilidad, productos, cajeros, cierres de caja, inventario y compras en el periodo seleccionado.'
                                : 'Ventas, utilidad, productos, cajeros y cierres de caja en el periodo seleccionado.'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {scheduledReportsEnabled && (
                            <Button asChild variant="outline">
                                <Link href={route('tenant.reports.schedule.index')}>
                                    <CalendarClock className="size-4" />
                                    Reportes programados
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Periodo</CardTitle>
                        <CardDescription>
                            {showLocations
                                ? 'Filtra por rango de fechas y sucursal (zona horaria de la tienda).'
                                : 'Filtra por rango de fechas (zona horaria de la tienda).'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={applyFilters} className="flex flex-wrap items-end gap-3">
                            {showBranchFilter && (
                                <div className="grid w-full max-w-xs gap-2">
                                    <Label htmlFor="report_branch">Sucursal</Label>
                                    <select
                                        id="report_branch"
                                        value={branchId}
                                        onChange={(event) => setBranchId(event.target.value)}
                                        className={selectClassName}
                                    >
                                        <option value="">Todas las sucursales</option>
                                        {branches.map((branch) => (
                                            <option key={branch.id} value={String(branch.id)}>
                                                {branch.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}
                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="report_from">Desde</Label>
                                <Input id="report_from" type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
                            </div>
                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="report_to">Hasta</Label>
                                <Input id="report_to" type="date" value={to} onChange={(event) => setTo(event.target.value)} />
                            </div>
                            <Button type="submit" variant="secondary">
                                <Search className="size-4" />
                                Aplicar
                            </Button>
                            {(filters.branch_id || filters.from !== filters.to) && (
                                <Button asChild variant="ghost">
                                    <Link href={route('tenant.reports.index')}>Restablecer</Link>
                                </Button>
                            )}
                        </form>
                    </CardContent>
                </Card>

                {advancedEnabled && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Exportar reportes</CardTitle>
                            <CardDescription>
                                Descarga cada sección en CSV o Excel compatible (.xls) con el rango de fechas y sucursal aplicados.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-4 md:grid-cols-2">
                                {(['csv', 'xls'] as const).map((format) => (
                                    <div key={format}>
                                        <p className="text-muted-foreground mb-2 text-xs font-medium tracking-wide uppercase">
                                            {format === 'csv' ? 'CSV (UTF-8)' : 'Excel (.xls)'}
                                        </p>
                                        <div className="flex flex-wrap gap-2">
                                            {exportSections.map((section) => (
                                                <Button
                                                    key={`${format}-${section.key}`}
                                                    asChild
                                                    variant={format === 'xls' ? 'secondary' : 'outline'}
                                                    size="sm"
                                                >
                                                    <a href={exportUrl(section.key, format)} download>
                                                        <Download className="size-4" />
                                                        {section.label}
                                                    </a>
                                                </Button>
                                            ))}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <Card data-testid="report-kpi-net-sales">
                        <CardHeader className="pb-2">
                            <CardDescription>Ventas netas</CardDescription>
                            <CardTitle className="text-3xl">{money.format(Number(summary.net_sales))}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">
                            {summary.sales_count} {summary.sales_count === 1 ? 'venta' : 'ventas'} · {summary.sales_needs_review_count} por revisar
                        </CardContent>
                    </Card>
                    <Card data-testid="report-kpi-profit">
                        <CardHeader className="pb-2">
                            <CardDescription>Utilidad bruta</CardDescription>
                            <CardTitle className="text-3xl">{money.format(Number(summary.gross_profit))}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">Margen {Number(summary.margin_percent).toFixed(2)}%</CardContent>
                    </Card>
                    <Card data-testid="report-kpi-average">
                        <CardHeader className="pb-2">
                            <CardDescription>Ticket promedio</CardDescription>
                            <CardTitle className="text-3xl">{money.format(Number(summary.average_ticket))}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">Ventas brutas {money.format(Number(summary.gross_sales))}</CardContent>
                    </Card>
                    <Card data-testid="report-kpi-cash">
                        <CardHeader className="pb-2">
                            <CardDescription>Diferencia de caja</CardDescription>
                            <CardTitle
                                className={`text-3xl ${
                                    Math.abs(differenceTotal) < 0.005
                                        ? ''
                                        : differenceTotal > 0
                                          ? 'text-amber-600 dark:text-amber-400'
                                          : 'text-destructive'
                                }`}
                            >
                                {money.format(differenceTotal)}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">
                            {cashSummary.closed_count} cierres · {cashSummary.open_count} abiertas · {cashSummary.difference_count} con diferencia
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Resumen de ventas</CardTitle>
                            <CardDescription>Importes antes de impuestos, devoluciones y utilidad estimada con costo de venta.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2 text-sm">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Subtotal vendido</span>
                                <span>{money.format(Number(summary.subtotal))}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Descuentos</span>
                                <span>-{money.format(Number(summary.discount_total))}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Impuestos</span>
                                <span>{money.format(Number(summary.tax_total))}</span>
                            </div>
                            <div className="flex justify-between" data-testid="report-summary-adjustment">
                                <span className="text-muted-foreground">Ajuste a la cuenta</span>
                                <span>{money.format(Number(summary.adjustment_total))}</span>
                            </div>
                            <div className="flex justify-between border-t pt-2 font-medium">
                                <span>Total vendido</span>
                                <span>{money.format(Number(summary.gross_sales))}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Devoluciones ({summary.returns_count})</span>
                                <span>-{money.format(Number(summary.returns_total))}</span>
                            </div>
                            <div className="flex justify-between border-t pt-2 font-semibold">
                                <span>Ventas netas</span>
                                <span>{money.format(Number(summary.net_sales))}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Costo de ventas neto</span>
                                <span>{money.format(Number(summary.net_cost))}</span>
                            </div>
                            <div className="flex justify-between border-t pt-2 font-semibold">
                                <span>Utilidad bruta</span>
                                <span>{money.format(Number(summary.gross_profit))}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Propinas (no cuentan como venta)</span>
                                <span>{money.format(Number(summary.tip_total))}</span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Cobros y reembolsos por método</CardTitle>
                            <CardDescription>Pagos registrados en las ventas del periodo y reembolsos de notas de crédito.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {report.payment_methods.length === 0 ? (
                                <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                    No hay cobros ni reembolsos en el periodo.
                                </div>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="text-muted-foreground border-b text-left">
                                                <th className="px-2 py-2 font-medium">Método</th>
                                                <th className="px-2 py-2 text-right font-medium">Cobrado</th>
                                                <th className="px-2 py-2 text-right font-medium">Reembolsado</th>
                                                <th className="px-2 py-2 text-right font-medium">Neto</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {report.payment_methods.map((row) => (
                                                <tr key={row.method} className="border-b last:border-0">
                                                    <td className="px-2 py-2 font-medium">{row.label}</td>
                                                    <td className="px-2 py-2 text-right">{money.format(Number(row.collected))}</td>
                                                    <td className="px-2 py-2 text-right">{money.format(Number(row.refunded))}</td>
                                                    <td className="px-2 py-2 text-right font-medium">{money.format(Number(row.net))}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Ventas por día</CardTitle>
                        <CardDescription>Ventas brutas y devoluciones agrupadas por día local de la tienda.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {report.daily_sales.length === 0 ? (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                No hay ventas ni devoluciones en el periodo.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[560px] text-sm">
                                    <thead>
                                        <tr className="text-muted-foreground border-b text-left">
                                            <th className="px-3 py-2 font-medium">Fecha</th>
                                            <th className="px-3 py-2 text-right font-medium">Ventas</th>
                                            <th className="px-3 py-2 text-right font-medium">Bruto</th>
                                            <th className="px-3 py-2 text-right font-medium">Devoluciones</th>
                                            <th className="px-3 py-2 text-right font-medium">Neto</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {report.daily_sales.map((row) => (
                                            <tr key={row.date} className="border-b last:border-0">
                                                <td className="px-3 py-2">{formatDay(row.date)}</td>
                                                <td className="px-3 py-2 text-right">{row.sales_count}</td>
                                                <td className="px-3 py-2 text-right">{money.format(Number(row.gross_sales))}</td>
                                                <td className="px-3 py-2 text-right">{money.format(Number(row.returns_total))}</td>
                                                <td className="px-3 py-2 text-right font-medium">{money.format(Number(row.net_sales))}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Top productos</CardTitle>
                        <CardDescription>
                            {report.products.total_count === 0
                                ? 'Sin productos vendidos en el periodo.'
                                : `Los ${report.products.rows.length} productos con mayores ingresos netos de ${report.products.total_count} con movimiento.`}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {report.products.rows.length === 0 ? (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                No hay productos vendidos en el periodo.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[860px] text-sm">
                                    <thead>
                                        <tr className="text-muted-foreground border-b text-left">
                                            <th className="px-3 py-2 font-medium">Producto</th>
                                            <th className="px-3 py-2 text-right font-medium">Vendido</th>
                                            <th className="px-3 py-2 text-right font-medium">Devuelto</th>
                                            <th className="px-3 py-2 text-right font-medium">Neto</th>
                                            <th className="px-3 py-2 text-right font-medium">Ingresos netos</th>
                                            <th className="px-3 py-2 text-right font-medium">Costo neto</th>
                                            <th className="px-3 py-2 text-right font-medium">Utilidad</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {report.products.rows.map((row) => (
                                            <tr key={row.product_uuid} className="border-b last:border-0">
                                                <td className="px-3 py-2">
                                                    <p className="font-medium">{row.product_name}</p>
                                                    <p className="text-muted-foreground font-mono text-xs">{row.sku ?? '—'}</p>
                                                </td>
                                                <td className="px-3 py-2 text-right">{formatQuantity(row.quantity_sold)}</td>
                                                <td className="px-3 py-2 text-right">{formatQuantity(row.quantity_returned)}</td>
                                                <td className="px-3 py-2 text-right font-medium">{formatQuantity(row.net_quantity)}</td>
                                                <td className="px-3 py-2 text-right">{money.format(Number(row.net_revenue))}</td>
                                                <td className="px-3 py-2 text-right">{money.format(Number(row.net_cost))}</td>
                                                <td className="px-3 py-2 text-right font-medium">{money.format(Number(row.profit))}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Ventas por cajero</CardTitle>
                        <CardDescription>
                            Ventas atribuidas al cajero que atendió la terminal, con devoluciones registradas a su nombre.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {report.cashiers.length === 0 ? (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                No hay ventas de cajeros en el periodo.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[860px] text-sm">
                                    <thead>
                                        <tr className="text-muted-foreground border-b text-left">
                                            <th className="px-3 py-2 font-medium">Cajero</th>
                                            <th className="px-3 py-2 text-right font-medium">Ventas</th>
                                            <th className="px-3 py-2 text-right font-medium">Bruto</th>
                                            <th className="px-3 py-2 text-right font-medium">Ajustes</th>
                                            <th className="px-3 py-2 text-right font-medium">Devoluciones</th>
                                            <th className="px-3 py-2 text-right font-medium">Neto</th>
                                            <th className="px-3 py-2 text-right font-medium">Propinas</th>
                                            <th className="px-3 py-2 text-right font-medium">Ticket promedio</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {report.cashiers.map((row) => (
                                            <tr key={row.cashier_uuid ?? 'none'} className="border-b last:border-0">
                                                <td className="px-3 py-2 font-medium">{row.cashier_name}</td>
                                                <td className="px-3 py-2 text-right">{row.sales_count}</td>
                                                <td className="px-3 py-2 text-right">{money.format(Number(row.gross_sales))}</td>
                                                <td className="px-3 py-2 text-right">{money.format(Number(row.adjustment_total))}</td>
                                                <td className="px-3 py-2 text-right">
                                                    {money.format(Number(row.returns_total))}
                                                    {row.returns_count > 0 && (
                                                        <span className="text-muted-foreground ml-1 text-xs">({row.returns_count})</span>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 text-right font-medium">{money.format(Number(row.net_sales))}</td>
                                                <td className="px-3 py-2 text-right">{money.format(Number(row.tip_total))}</td>
                                                <td className="px-3 py-2 text-right">{money.format(Number(row.average_ticket))}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Cierres de caja</CardTitle>
                        <CardDescription>
                            {cashSummary.sessions_count} {cashSummary.sessions_count === 1 ? 'sesión' : 'sesiones'} · esperado{' '}
                            {money.format(Number(cashSummary.expected_total))} · contado {money.format(Number(cashSummary.counted_total))}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {report.cash_sessions.rows.length === 0 ? (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                No hay sesiones de caja en el periodo.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[1080px] text-sm">
                                    <thead>
                                        <tr className="text-muted-foreground border-b text-left">
                                            <th className="px-3 py-2 font-medium">Sesión</th>
                                            <th className="px-3 py-2 font-medium">Cajero(s)</th>
                                            <th className="px-3 py-2 font-medium">Apertura</th>
                                            <th className="px-3 py-2 font-medium">Cierre</th>
                                            <th className="px-3 py-2 text-right font-medium">Fondo</th>
                                            <th className="px-3 py-2 text-right font-medium">Esperado</th>
                                            <th className="px-3 py-2 text-right font-medium">Contado</th>
                                            <th className="px-3 py-2 text-right font-medium">Diferencia</th>
                                            <th className="px-3 py-2 font-medium">Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {report.cash_sessions.rows.map((session) => {
                                            const difference = session.difference !== null ? Number(session.difference) : null;

                                            return (
                                                <tr key={session.id} className="border-b last:border-0">
                                                    <td className="px-3 py-2">
                                                        <Link
                                                            href={route('tenant.cash-sessions.show', session.id)}
                                                            className="font-medium underline-offset-4 hover:underline"
                                                        >
                                                            Caja #{session.id}
                                                        </Link>
                                                        <p className="text-muted-foreground text-xs">
                                                            {[session.device, showLocations ? session.branch : null].filter(Boolean).join(' · ') || '—'}
                                                        </p>
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        {session.opened_by || session.closed_by
                                                            ? [session.opened_by, session.closed_by].filter(Boolean).join(' → ')
                                                            : '—'}
                                                    </td>
                                                    <td className="px-3 py-2">{formatDateTime(session.opened_at)}</td>
                                                    <td className="px-3 py-2">{formatDateTime(session.closed_at)}</td>
                                                    <td className="px-3 py-2 text-right">{money.format(Number(session.opening_amount))}</td>
                                                    <td className="px-3 py-2 text-right">{money.format(Number(session.expected_amount))}</td>
                                                    <td className="px-3 py-2 text-right">
                                                        {session.counted_amount !== null ? money.format(Number(session.counted_amount)) : '—'}
                                                    </td>
                                                    <td
                                                        className={`px-3 py-2 text-right font-medium ${
                                                            difference === null
                                                                ? ''
                                                                : Math.abs(difference) < 0.005
                                                                  ? 'text-emerald-600 dark:text-emerald-400'
                                                                  : difference > 0
                                                                    ? 'text-amber-600 dark:text-amber-400'
                                                                    : 'text-destructive'
                                                        }`}
                                                    >
                                                        {difference !== null ? money.format(difference) : '—'}
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        <Badge variant={cashSessionStatusVariant(session.status)}>{session.status_label}</Badge>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {advancedEnabled && (
                    <>
                        <Card data-testid="report-inventory">
                            <CardHeader>
                                <CardTitle>Inventario valorizado</CardTitle>
                                <CardDescription>
                                    {inventorySummary.products_count} productos · {formatQuantity(inventorySummary.total_units)} unidades ·{' '}
                                    {inventorySummary.low_stock_count} alertas de stock bajo · Valor{' '}
                                    {money.format(Number(inventorySummary.total_value))} · Rotación estimada{' '}
                                    {Number(inventorySummary.rotation).toFixed(2)}x (costo neto vendido{' '}
                                    {money.format(Number(inventorySummary.cogs_net))} / inventario actual)
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {report.inventory.rows.length === 0 ? (
                                    <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                        No hay stock registrado para los filtros seleccionados.
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full min-w-[920px] text-sm">
                                            <thead>
                                                <tr className="text-muted-foreground border-b text-left">
                                                    <th className="px-3 py-2 font-medium">Producto</th>
                                                    <th className="px-3 py-2 text-right font-medium">Cantidad</th>
                                                    <th className="px-3 py-2 text-right font-medium">Costo unitario</th>
                                                    <th className="px-3 py-2 text-right font-medium">Valor</th>
                                                    <th className="px-3 py-2 text-right font-medium">Almacenes</th>
                                                    <th className="px-3 py-2 text-right font-medium">Stock bajo</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {report.inventory.rows.map((row) => (
                                                    <tr key={row.product_uuid} className="border-b last:border-0">
                                                        <td className="px-3 py-2">
                                                            <p className="font-medium">{row.product_name}</p>
                                                            <p className="text-muted-foreground font-mono text-xs">{row.sku ?? '—'}</p>
                                                        </td>
                                                        <td className="px-3 py-2 text-right">{formatQuantity(row.quantity)}</td>
                                                        <td className="px-3 py-2 text-right">{money.format(Number(row.unit_cost))}</td>
                                                        <td className="px-3 py-2 text-right font-medium">{money.format(Number(row.value))}</td>
                                                        <td className="px-3 py-2 text-right">{row.warehouses_count}</td>
                                                        <td className="px-3 py-2 text-right">
                                                            <Badge variant={row.low_stock_count > 0 ? 'destructive' : 'outline'}>
                                                                {row.low_stock_count}
                                                            </Badge>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card data-testid="report-purchases">
                            <CardHeader>
                                <CardTitle>Compras y cuentas por pagar del periodo</CardTitle>
                                <CardDescription>
                                    {purchaseSummary.purchases_count} compras · {purchaseSummary.received_count} recibidas por{' '}
                                    {money.format(Number(purchaseSummary.received_total))} · pagado{' '}
                                    {money.format(Number(purchaseSummary.received_paid_total))} · saldo pendiente{' '}
                                    {money.format(Number(purchaseSummary.accounts_payable_total))} · {purchaseSummary.draft_count} borradores por{' '}
                                    {money.format(Number(purchaseSummary.draft_total))} · {purchaseSummary.canceled_count} canceladas por{' '}
                                    {money.format(Number(purchaseSummary.canceled_total))}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {report.purchases.rows.length === 0 ? (
                                    <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                        No hay compras registradas en el periodo.
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full min-w-[960px] text-sm">
                                            <thead>
                                                <tr className="text-muted-foreground border-b text-left">
                                                    <th className="px-3 py-2 font-medium">Fecha</th>
                                                    <th className="px-3 py-2 font-medium">Documento</th>
                                                    <th className="px-3 py-2 font-medium">Proveedor</th>
                                                    <th className="px-3 py-2 font-medium">Almacén</th>
                                                    <th className="px-3 py-2 font-medium">Estado</th>
                                                    <th className="px-3 py-2 text-right font-medium">Subtotal</th>
                                                    <th className="px-3 py-2 text-right font-medium">Impuestos</th>
                                                    <th className="px-3 py-2 text-right font-medium">Total</th>
                                                    <th className="px-3 py-2 text-right font-medium">Pagado</th>
                                                    <th className="px-3 py-2 text-right font-medium">Saldo</th>
                                                    <th className="px-3 py-2 font-medium">Pago</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {report.purchases.rows.map((purchase) => (
                                                    <tr key={purchase.id} className="border-b last:border-0">
                                                        <td className="px-3 py-2">{formatDay(purchase.purchased_at)}</td>
                                                        <td className="px-3 py-2">
                                                            <Link
                                                                href={route('tenant.purchases.show', purchase.id)}
                                                                className="font-medium underline-offset-4 hover:underline"
                                                            >
                                                                {purchase.document_number ?? `Compra #${purchase.id}`}
                                                            </Link>
                                                        </td>
                                                        <td className="px-3 py-2">{purchase.supplier}</td>
                                                        <td className="px-3 py-2">{purchase.warehouse}</td>
                                                        <td className="px-3 py-2">
                                                            <Badge
                                                                variant={
                                                                    purchase.status === 'received'
                                                                        ? 'default'
                                                                        : purchase.status === 'canceled'
                                                                          ? 'destructive'
                                                                          : 'secondary'
                                                                }
                                                            >
                                                                {purchase.status_label}
                                                            </Badge>
                                                        </td>
                                                        <td className="px-3 py-2 text-right">{money.format(Number(purchase.subtotal))}</td>
                                                        <td className="px-3 py-2 text-right">{money.format(Number(purchase.tax_total))}</td>
                                                        <td className="px-3 py-2 text-right font-medium">{money.format(Number(purchase.total))}</td>
                                                        <td className="px-3 py-2 text-right">{money.format(Number(purchase.paid_total))}</td>
                                                        <td className="px-3 py-2 text-right font-medium">
                                                            {money.format(Number(purchase.balance_total))}
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            <Badge
                                                                variant={
                                                                    purchase.payment_status === 'paid'
                                                                        ? 'default'
                                                                        : purchase.payment_status === 'partial'
                                                                          ? 'secondary'
                                                                          : purchase.payment_status === 'pending'
                                                                            ? 'destructive'
                                                                            : 'outline'
                                                                }
                                                            >
                                                                {purchase.payment_status_label}
                                                            </Badge>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card data-testid="report-supplier-purchases">
                            <CardHeader>
                                <CardTitle>Compras y saldo por proveedor</CardTitle>
                                <CardDescription>
                                    Agrupado por proveedor en el periodo. El saldo pendiente descuenta los pagos registrados en las compras.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {report.purchases.suppliers.length === 0 ? (
                                    <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                        No hay compras por proveedor en el periodo.
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full min-w-[860px] text-sm">
                                            <thead>
                                                <tr className="text-muted-foreground border-b text-left">
                                                    <th className="px-3 py-2 font-medium">Proveedor</th>
                                                    <th className="px-3 py-2 text-right font-medium">Compras</th>
                                                    <th className="px-3 py-2 text-right font-medium">Recibidas</th>
                                                    <th className="px-3 py-2 text-right font-medium">Total recibido</th>
                                                    <th className="px-3 py-2 text-right font-medium">Pagado</th>
                                                    <th className="px-3 py-2 text-right font-medium">Saldo pendiente</th>
                                                    <th className="px-3 py-2 text-right font-medium">Borradores</th>
                                                    <th className="px-3 py-2 text-right font-medium">Canceladas</th>
                                                    <th className="px-3 py-2 font-medium">Última compra</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {report.purchases.suppliers.map((supplier) => (
                                                    <tr key={supplier.supplier_id} className="border-b last:border-0">
                                                        <td className="px-3 py-2 font-medium">{supplier.supplier_name}</td>
                                                        <td className="px-3 py-2 text-right">{supplier.purchases_count}</td>
                                                        <td className="px-3 py-2 text-right">{supplier.received_count}</td>
                                                        <td className="px-3 py-2 text-right font-medium">
                                                            {money.format(Number(supplier.received_total))}
                                                        </td>
                                                        <td className="px-3 py-2 text-right">{money.format(Number(supplier.received_paid_total))}</td>
                                                        <td className="px-3 py-2 text-right font-medium">
                                                            {money.format(Number(supplier.received_balance_total))}
                                                        </td>
                                                        <td className="px-3 py-2 text-right">{money.format(Number(supplier.draft_total))}</td>
                                                        <td className="px-3 py-2 text-right">{money.format(Number(supplier.canceled_total))}</td>
                                                        <td className="px-3 py-2">{formatDay(supplier.last_purchase_at)}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card data-testid="report-supplier-payments">
                            <CardHeader>
                                <CardTitle>Pagos a proveedores del periodo</CardTitle>
                                <CardDescription>
                                    {purchaseSummary.payments_period_count}{' '}
                                    {purchaseSummary.payments_period_count === 1 ? 'pago registrado' : 'pagos registrados'} por{' '}
                                    {money.format(Number(purchaseSummary.payments_period_total))} según la fecha de pago.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {report.purchases.payments.length === 0 ? (
                                    <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                        No hay pagos a proveedores registrados en el periodo.
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full min-w-[920px] text-sm">
                                            <thead>
                                                <tr className="text-muted-foreground border-b text-left">
                                                    <th className="px-3 py-2 font-medium">Fecha pago</th>
                                                    <th className="px-3 py-2 font-medium">Compra</th>
                                                    <th className="px-3 py-2 font-medium">Proveedor</th>
                                                    <th className="px-3 py-2 font-medium">Almacén</th>
                                                    <th className="px-3 py-2 font-medium">Método</th>
                                                    <th className="px-3 py-2 font-medium">Referencia</th>
                                                    <th className="px-3 py-2 font-medium">Registró</th>
                                                    <th className="px-3 py-2 text-right font-medium">Monto</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {report.purchases.payments.map((payment) => (
                                                    <tr key={payment.id} className="border-b last:border-0">
                                                        <td className="px-3 py-2">{formatDay(payment.paid_at)}</td>
                                                        <td className="px-3 py-2">
                                                            <Link
                                                                href={route('tenant.purchases.show', payment.purchase_id)}
                                                                className="font-medium underline-offset-4 hover:underline"
                                                            >
                                                                {payment.document_number ?? `Compra #${payment.purchase_id}`}
                                                            </Link>
                                                        </td>
                                                        <td className="px-3 py-2">{payment.supplier}</td>
                                                        <td className="px-3 py-2">{payment.warehouse}</td>
                                                        <td className="px-3 py-2">
                                                            <Badge variant="outline">{payment.method_label}</Badge>
                                                        </td>
                                                        <td className="px-3 py-2 font-mono text-xs">{payment.reference ?? '—'}</td>
                                                        <td className="px-3 py-2">{payment.created_by ?? '—'}</td>
                                                        <td className="px-3 py-2 text-right font-medium">{money.format(Number(payment.amount))}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </TenantLayout>
    );
}
