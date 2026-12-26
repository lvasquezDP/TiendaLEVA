import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Download, Upload } from 'lucide-react';
import { FormEventHandler } from 'react';

interface ColumnInfo {
    key: string;
    label: string;
    required: boolean;
    hint: string;
}

interface PreviewRow {
    row_number: number;
    name: string;
    sku: string;
    barcode: string | null;
    category: string | null;
    tax: string | null;
    unit: string;
    price: string;
    cost: string;
    description: string | null;
    track_stock: boolean;
    is_active: boolean;
    initial_stock: string;
    min_stock: string;
    status: 'create' | 'update' | 'error';
    errors: string[];
}

interface PreviewData {
    rows: PreviewRow[];
    summary: {
        total: number;
        create: number;
        update: number;
        error: number;
    };
    truncated: boolean;
}

interface WarehouseOption {
    id: number;
    name: string;
}

interface ImportPageProps {
    columns: ColumnInfo[];
    templateUrl: string;
    maxRows: number;
    file: string | null;
    preview: PreviewData | null;
    warehouses: WarehouseOption[];
    defaultWarehouseId: number | null;
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        currency: string;
    } | null;
}

interface UploadFormData {
    [key: string]: File | null | string;
    file: File | null;
}

interface ConfirmFormData {
    [key: string]: string;
    warehouse_id: string;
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
        title: 'Importar CSV',
        href: '/app/products/import',
    },
];

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

function statusBadge(status: PreviewRow['status']): { label: string; variant: 'default' | 'secondary' | 'destructive' } {
    switch (status) {
        case 'create':
            return { label: 'Crear', variant: 'default' };
        case 'update':
            return { label: 'Actualizar', variant: 'secondary' };
        default:
            return { label: 'Error', variant: 'destructive' };
    }
}

export default function ImportProducts({ columns, templateUrl, maxRows, file, preview, warehouses, defaultWarehouseId }: ImportPageProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { hasFeature } = useTenantFeatures();
    const showWarehousePicker = hasFeature('locations') && warehouses.length > 1;

    const uploadForm = useForm<UploadFormData>({ file: null });
    const confirmForm = useForm<ConfirmFormData>({
        warehouse_id: defaultWarehouseId ? String(defaultWarehouseId) : '',
    });

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'MXN',
        minimumFractionDigits: 2,
    });

    const submitUpload: FormEventHandler = (event) => {
        event.preventDefault();
        uploadForm.post(route('tenant.products.import.store'), {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    const submitConfirm: FormEventHandler = (event) => {
        event.preventDefault();

        if (!file) {
            return;
        }

        confirmForm.post(route('tenant.products.import.confirm', file), {
            preserveScroll: true,
        });
    };

    const isPreview = preview !== null && file !== null;
    const validCount = preview ? preview.summary.create + preview.summary.update : 0;

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Importar productos" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Importar productos</h1>
                        <p className="text-muted-foreground text-sm">
                            Sube un CSV para revisar y cargar tu catálogo. Los SKU existentes se actualizan.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('tenant.products.index')}>
                            <ArrowLeft className="size-4" />
                            Volver a productos
                        </Link>
                    </Button>
                </div>

                {!isPreview ? (
                    <>
                        <Card>
                            <CardHeader>
                                <CardTitle>1. Prepara tu archivo</CardTitle>
                                <CardDescription>CSV UTF-8 separado por comas o punto y coma (máximo {maxRows} filas y 2 MB).</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[560px] text-sm">
                                        <thead>
                                            <tr className="text-muted-foreground border-b text-left">
                                                <th className="px-3 py-2 font-medium">Columna</th>
                                                <th className="px-3 py-2 font-medium">Obligatoria</th>
                                                <th className="px-3 py-2 font-medium">Notas</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {columns.map((column) => (
                                                <tr key={column.key} className="border-b last:border-0">
                                                    <td className="px-3 py-2 font-mono text-xs">{column.label}</td>
                                                    <td className="px-3 py-2">
                                                        {column.required ? (
                                                            <Badge variant="default">Sí</Badge>
                                                        ) : (
                                                            <span className="text-muted-foreground">Opcional</span>
                                                        )}
                                                    </td>
                                                    <td className="text-muted-foreground px-3 py-2">{column.hint}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                <Button asChild variant="outline">
                                    <a href={templateUrl} download>
                                        <Download className="size-4" />
                                        Descargar plantilla CSV
                                    </a>
                                </Button>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>2. Sube el archivo</CardTitle>
                                <CardDescription>Después verás una vista previa antes de confirmar.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submitUpload} className="grid gap-4">
                                    <div className="grid max-w-md gap-2">
                                        <Label htmlFor="file">Archivo CSV</Label>
                                        <Input
                                            id="file"
                                            type="file"
                                            accept=".csv,text/csv"
                                            onChange={(event) => uploadForm.setData('file', event.target.files?.[0] ?? null)}
                                            disabled={uploadForm.processing}
                                        />
                                        <InputError message={uploadForm.errors.file} />
                                    </div>
                                    <div>
                                        <Button type="submit" disabled={uploadForm.processing || !uploadForm.data.file}>
                                            <Upload className="size-4" />
                                            {uploadForm.processing ? 'Subiendo…' : 'Revisar archivo'}
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    </>
                ) : (
                    <>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardDescription>Filas del archivo</CardDescription>
                                    <CardTitle className="text-2xl">{preview.summary.total}</CardTitle>
                                </CardHeader>
                            </Card>
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardDescription>Productos nuevos</CardDescription>
                                    <CardTitle className="text-2xl">{preview.summary.create}</CardTitle>
                                </CardHeader>
                            </Card>
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardDescription>A actualizar (mismo SKU)</CardDescription>
                                    <CardTitle className="text-2xl">{preview.summary.update}</CardTitle>
                                </CardHeader>
                            </Card>
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardDescription>Filas con errores</CardDescription>
                                    <CardTitle className={`text-2xl ${preview.summary.error > 0 ? 'text-destructive' : ''}`}>
                                        {preview.summary.error}
                                    </CardTitle>
                                </CardHeader>
                            </Card>
                        </div>

                        {preview.truncated && (
                            <p className="text-muted-foreground text-xs">
                                La vista previa muestra las primeras {preview.rows.length} filas; la importación procesa todas.
                            </p>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle>Vista previa</CardTitle>
                                <CardDescription>Revisa los errores antes de confirmar. Las filas con error no se importan.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[900px] text-sm">
                                        <thead>
                                            <tr className="text-muted-foreground border-b text-left">
                                                <th className="px-3 py-2 font-medium">Fila</th>
                                                <th className="px-3 py-2 font-medium">SKU</th>
                                                <th className="px-3 py-2 font-medium">Nombre</th>
                                                <th className="px-3 py-2 font-medium">Categoría / Impuesto</th>
                                                <th className="px-3 py-2 text-right font-medium">Precio</th>
                                                <th className="px-3 py-2 text-right font-medium">Stock inicial</th>
                                                <th className="px-3 py-2 font-medium">Acción</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {preview.rows.map((row) => {
                                                const badge = statusBadge(row.status);

                                                return (
                                                    <tr key={row.row_number} className="border-b align-top last:border-0">
                                                        <td className="text-muted-foreground px-3 py-3 text-xs">{row.row_number}</td>
                                                        <td className="px-3 py-3 font-mono text-xs">
                                                            {row.sku || '—'}
                                                            {row.barcode && <p className="text-muted-foreground mt-1">{row.barcode}</p>}
                                                        </td>
                                                        <td className="px-3 py-3">
                                                            <p className="font-medium">{row.name || '—'}</p>
                                                        </td>
                                                        <td className="px-3 py-3 text-xs">
                                                            <p>{row.category ?? 'Sin categoría'}</p>
                                                            <p className="text-muted-foreground">{row.tax ?? 'Sin impuesto'}</p>
                                                        </td>
                                                        <td className="px-3 py-3 text-right">{money.format(Number(row.price || 0))}</td>
                                                        <td className="px-3 py-3 text-right">
                                                            {row.track_stock ? Number(row.initial_stock).toLocaleString('es') : 'Sin control'}
                                                        </td>
                                                        <td className="px-3 py-3">
                                                            <Badge variant={badge.variant}>{badge.label}</Badge>
                                                            {row.errors.length > 0 && (
                                                                <ul className="text-destructive mt-2 list-inside list-disc space-y-1 text-xs">
                                                                    {row.errors.map((error, index) => (
                                                                        <li key={index}>{error}</li>
                                                                    ))}
                                                                </ul>
                                                            )}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Confirmar importación</CardTitle>
                                <CardDescription>
                                    Se importarán las {validCount} filas válidas. Los productos existentes conservan su stock; el stock inicial solo
                                    se registra para productos nuevos.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submitConfirm} className="grid gap-4">
                                    {showWarehousePicker && (
                                        <div className="grid max-w-md gap-2">
                                            <Label htmlFor="warehouse_id">Almacén para stock inicial</Label>
                                            <select
                                                id="warehouse_id"
                                                value={confirmForm.data.warehouse_id}
                                                onChange={(event) => confirmForm.setData('warehouse_id', event.target.value)}
                                                disabled={confirmForm.processing}
                                                className={selectClassName}
                                            >
                                                <option value="">Sin stock inicial</option>
                                                {warehouses.map((warehouse) => (
                                                    <option key={warehouse.id} value={String(warehouse.id)}>
                                                        {warehouse.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError message={confirmForm.errors.warehouse_id} />
                                        </div>
                                    )}

                                    <div className="flex flex-wrap gap-2">
                                        <Button type="submit" disabled={confirmForm.processing || validCount === 0}>
                                            {confirmForm.processing ? 'Importando…' : `Importar ${validCount} productos`}
                                        </Button>
                                        <Button asChild variant="ghost">
                                            <Link href={route('tenant.products.import.index')}>Subir otro archivo</Link>
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </TenantLayout>
    );
}
