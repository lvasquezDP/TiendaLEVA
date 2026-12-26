import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, CheckCircle2, Download, FileText, Loader2, Plus, Save, Upload } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface DocumentLine {
    id: number;
    line_number: number;
    code: string | null;
    description: string | null;
    quantity: number;
    unit_cost: string;
    tax_rate: number;
    tax_included: boolean;
    product_id: number | null;
    product_name: string | null;
    product_sku: string | null;
    match_type: string | null;
    match_confidence: number | null;
    ignored: boolean;
}

interface ExtractedData {
    supplier_name: string | null;
    supplier_document: string | null;
    document_number: string | null;
    purchased_at: string | null;
    currency: string | null;
    subtotal: number | null;
    tax_total: number | null;
    total: number | null;
    uuid: string | null;
    version: string | null;
    extractor: string | null;
    document_type: string | null;
    ticket_layout: string | null;
}

interface SupplierDocumentData {
    id: number;
    status: string;
    status_label: string;
    source: string;
    source_label: string;
    original_name: string;
    previewable: boolean;
    document_number: string | null;
    purchased_at: string | null;
    currency: string | null;
    error_message: string | null;
    supplier_id: number | null;
    supplier_name: string | null;
    supplier_document: string | null;
    warehouse_id: number | null;
    purchase_id: number | null;
    extracted: ExtractedData | null;
    lines: DocumentLine[];
}

interface SupplierOption {
    id: number;
    name: string;
}

interface WarehouseOption {
    id: number;
    name: string;
}

interface ProductOption {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    cost: string;
    tax_rate: string;
    tax_included: boolean;
}

interface CategoryOption {
    id: number;
    name: string;
}

interface TaxOption {
    id: number;
    name: string;
    rate: string;
    is_included: boolean;
}

interface ShowSupplierDocumentProps {
    document: SupplierDocumentData;
    suppliers: SupplierOption[];
    warehouses: WarehouseOption[];
    products: ProductOption[];
    defaultWarehouseId: number | null;
    categories: CategoryOption[];
    taxes: TaxOption[];
    units: Record<string, string>;
    today: string;
}

interface LineForm {
    [key: string]: string | boolean;
    id: string;
    product_id: string;
    quantity: string;
    unit_cost: string;
    tax_rate: string;
    tax_included: boolean;
    ignored: boolean;
}

interface ConfirmForm {
    [key: string]: string | boolean | LineForm[];
    supplier_id: string;
    warehouse_id: string;
    document_number: string;
    purchased_at: string;
    notes: string;
    receive: boolean;
    items: LineForm[];
}

interface CreateProductForm {
    [key: string]: string | boolean;
    line_id: string;
    name: string;
    sku: string;
    barcode: string;
    category_id: string;
    tax_id: string;
    unit: string;
    price: string;
    cost: string;
    track_stock: boolean;
    is_active: boolean;
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        currency: string;
    } | null;
}

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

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
        title: 'Revisar documento',
        href: '/app/supplier-documents',
    },
];

function statusVariant(status: string): 'default' | 'secondary' | 'outline' | 'destructive' {
    switch (status) {
        case 'confirmed':
            return 'default';
        case 'review':
            return 'secondary';
        case 'failed':
            return 'destructive';
        default:
            return 'outline';
    }
}

function matchLabel(line: DocumentLine, selectedProductId: string): { label: string; variant: 'default' | 'secondary' | 'outline' | 'destructive' } {
    const originalProductId = line.product_id ? String(line.product_id) : '';

    if (selectedProductId !== originalProductId && selectedProductId !== '') {
        return { label: 'Manual', variant: 'secondary' };
    }

    switch (line.match_type) {
        case 'mapping':
            return { label: 'Mapeado', variant: 'default' };
        case 'barcode':
            return { label: `Código ${line.match_confidence ? `(${line.match_confidence}%)` : ''}`.trim(), variant: 'outline' };
        case 'sku':
            return { label: `SKU ${line.match_confidence ? `(${line.match_confidence}%)` : ''}`.trim(), variant: 'outline' };
        case 'name':
            return { label: `Nombre ${line.match_confidence ? `(${line.match_confidence}%)` : ''}`.trim(), variant: 'outline' };
        case 'manual':
            return { label: 'Manual', variant: 'secondary' };
        default:
            return { label: 'Sin relacionar', variant: 'destructive' };
    }
}

function extractorLabel(extractor: string | null): string {
    switch (extractor) {
        case 'tesseract':
            return 'Lectura OCR local';
        case 'cloud_ocr':
            return 'Lectura OCR en la nube';
        case 'ai_vision':
            return 'Lectura con IA multimodal';
        default:
            return 'CFDI o ticket';
    }
}

export default function ShowSupplierDocument({
    document,
    suppliers,
    warehouses,
    products,
    defaultWarehouseId,
    categories,
    taxes,
    units,
    today,
}: ShowSupplierDocumentProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    const showWarehousePicker = showLocations && warehouses.length > 1;
    const isProcessing = document.status === 'uploaded' || document.status === 'processing';
    const isReview = document.status === 'review';
    const [creatingLine, setCreatingLine] = useState<DocumentLine | null>(null);

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? document.currency ?? 'MXN',
        minimumFractionDigits: 2,
    });

    const buildConfirmForm = (): ConfirmForm => ({
        supplier_id: document.supplier_id ? String(document.supplier_id) : '',
        warehouse_id: defaultWarehouseId ? String(defaultWarehouseId) : '',
        document_number: document.document_number ?? '',
        purchased_at: document.purchased_at ?? today,
        notes: '',
        receive: false,
        items: document.lines.map((line) => ({
            id: String(line.id),
            product_id: line.product_id ? String(line.product_id) : '',
            quantity: String(line.quantity),
            unit_cost: line.unit_cost,
            tax_rate: String(line.tax_rate ?? 0),
            tax_included: line.tax_included,
            ignored: line.ignored,
        })),
    });

    const { data, setData, post, processing, errors, transform } = useForm<ConfirmForm>(buildConfirmForm());

    useEffect(() => {
        if (!isProcessing) {
            return;
        }

        const interval = window.setInterval(() => {
            router.reload({ only: ['document'] });
        }, 2000);

        return () => window.clearInterval(interval);
    }, [isProcessing]);

    // El job de extracción puede terminar después del primer render y, al crear un producto
    // desde una línea, la página vuelve a montarse con las líneas actualizadas. En ambos casos
    // hay que reinicializar el formulario con los datos del documento.
    useEffect(() => {
        if (document.status !== 'review') {
            return;
        }

        setData(buildConfirmForm());
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [document.id, document.status, document.supplier_id, document.lines]);

    const updateLine = (index: number, key: keyof LineForm, value: string | boolean) => {
        setData(
            'items',
            data.items.map((item, itemIndex) => (itemIndex === index ? { ...item, [key]: value } : item)),
        );
    };

    const activeLines = data.items.filter((item) => !item.ignored);
    const calculated = activeLines.reduce(
        (accumulator, item) => {
            const quantity = Number(item.quantity || 0);
            const unitCost = Number(item.unit_cost || 0);
            const rate = Number(item.tax_rate || 0);
            const base = quantity * unitCost;

            if (item.tax_included) {
                const subtotal = base / (1 + rate / 100);
                const tax = base - subtotal;

                return {
                    subtotal: accumulator.subtotal + subtotal,
                    taxTotal: accumulator.taxTotal + tax,
                    total: accumulator.total + base,
                };
            }

            const tax = base * (rate / 100);

            return {
                subtotal: accumulator.subtotal + base,
                taxTotal: accumulator.taxTotal + tax,
                total: accumulator.total + base + tax,
            };
        },
        { subtotal: 0, taxTotal: 0, total: 0 },
    );

    const totals = calculated;

    const extractedTotal = document.extracted?.total !== null && document.extracted?.total !== undefined ? Number(document.extracted.total) : null;
    const extractedSubtotal =
        document.extracted?.subtotal !== null && document.extracted?.subtotal !== undefined ? Number(document.extracted.subtotal) : null;
    const totalTolerance = document.extracted?.document_type === 'ticket' ? 0.05 : 0.01;
    const totalsMismatch =
        document.extracted !== null &&
        ((extractedTotal !== null && Math.abs(totals.total - extractedTotal) > totalTolerance) ||
            (extractedSubtotal !== null && Math.abs(totals.subtotal - extractedSubtotal) > totalTolerance));

    const submit = (receive: boolean) => {
        if (document.status !== 'review') {
            return;
        }

        if (receive && !window.confirm(showLocations ? '¿Confirmar el documento y recibir la compra? Se sumará el stock al almacén seleccionado.' : '¿Confirmar el documento y recibir la compra? Se sumará el stock al inventario.')) {
            return;
        }

        transform((formData) => ({ ...formData, receive }));
        post(route('tenant.supplier-documents.confirm', document.id), {
            preserveScroll: true,
        });
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Revisar documento" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <Button asChild variant="ghost" size="sm" className="mb-2 -ml-2">
                            <Link href={route('tenant.supplier-documents.index')}>
                                <ArrowLeft className="size-4" />
                                Documentos importados
                            </Link>
                        </Button>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold tracking-tight">Documento #{document.id}</h1>
                            <Badge variant={statusVariant(document.status)}>{document.status_label}</Badge>
                        </div>
                        <p className="text-muted-foreground text-sm">
                            {document.original_name} · {document.source_label}
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <a href={route('tenant.supplier-documents.file', document.id)}>
                            <Download className="size-4" />
                            Descargar archivo
                        </a>
                    </Button>
                </div>

                {isProcessing && (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                            <Loader2 className="text-muted-foreground size-8 animate-spin" />
                            <p className="font-medium">Procesando el documento...</p>
                            <p className="text-muted-foreground text-sm">
                                Estamos leyendo el documento y relacionando las líneas con tus productos. Esta página se actualizará
                                automáticamente.
                            </p>
                        </CardContent>
                    </Card>
                )}

                {document.status === 'failed' && (
                    <Card className="border-destructive/40">
                        <CardContent className="flex flex-col gap-3 py-8">
                            <div className="flex items-center gap-2 text-destructive">
                                <AlertTriangle className="size-5" />
                                <p className="font-medium">No se pudo leer el documento.</p>
                            </div>
                            <p className="text-muted-foreground text-sm">
                                {document.error_message ?? 'Ocurrió un error al procesar el archivo.'}
                            </p>
                            <div>
                                <Button asChild>
                                    <Link href={route('tenant.supplier-documents.create')}>
                                        <Upload className="size-4" />
                                        Subir otro documento
                                    </Link>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {document.status === 'confirmed' && (
                    <Card>
                        <CardContent className="flex flex-col items-start gap-3 py-8">
                            <div className="flex items-center gap-2">
                                <CheckCircle2 className="size-5" />
                                <p className="font-medium">Este documento ya fue confirmado.</p>
                            </div>
                            {document.purchase_id && (
                                <Button asChild>
                                    <Link href={route('tenant.purchases.show', document.purchase_id)}>
                                        <FileText className="size-4" />
                                        Ver compra #{document.purchase_id}
                                    </Link>
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                )}

                {document.previewable && !isProcessing && (
                    <Card>
                        <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
                            <div>
                                <CardTitle>Archivo original</CardTitle>
                                <CardDescription>Compara la vista previa con las líneas detectadas por OCR.</CardDescription>
                            </div>
                            <Button asChild variant="outline" size="sm">
                                <a
                                    href={route('tenant.supplier-documents.preview', document.id)}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    Abrir en nueva pestaña
                                </a>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {document.source === 'pdf' ? (
                                <iframe
                                    src={route('tenant.supplier-documents.preview', document.id)}
                                    title={`Vista previa de ${document.original_name}`}
                                    className="h-[600px] w-full rounded-md border"
                                />
                            ) : (
                                <img
                                    src={route('tenant.supplier-documents.preview', document.id)}
                                    alt={`Vista previa de ${document.original_name}`}
                                    className="max-h-[600px] w-full rounded-md border object-contain"
                                />
                            )}
                        </CardContent>
                    </Card>
                )}

                {isReview && (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            submit(false);
                        }}
                        className="grid gap-4"
                    >
                        {document.extracted && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Datos extraídos del documento</CardTitle>
                                    <CardDescription>
                                        {document.extracted.version
                                            ? `CFDI ${document.extracted.version}`
                                            : extractorLabel(document.extracted.extractor)}
                                        {document.extracted.document_type === 'ticket' ? ' · Ticket de proveedor' : ''}
                                        {document.extracted.uuid ? ` · UUID ${document.extracted.uuid}` : ''}
                                        {document.extracted.extractor !== null && document.extracted.extractor !== 'cfdi'
                                            ? ' · Verifica cantidades, costos e impuestos con el archivo original.'
                                            : ''}
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                                    <div>
                                        <p className="text-muted-foreground text-xs">Emisor</p>
                                        <p className="font-medium">{document.extracted.supplier_name ?? '—'}</p>
                                        <p className="text-muted-foreground text-xs">{document.extracted.supplier_document ?? 'Sin RFC'}</p>
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground text-xs">Folio / documento</p>
                                        <p className="font-medium">{document.extracted.document_number ?? '—'}</p>
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground text-xs">Fecha</p>
                                        <p className="font-medium">{document.extracted.purchased_at ?? '—'}</p>
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground text-xs">Total del documento</p>
                                        <p className="font-medium">
                                            {document.extracted.total !== null ? money.format(Number(document.extracted.total)) : '—'}
                                        </p>
                                        <p className="text-muted-foreground text-xs">
                                            Moneda: {document.extracted.currency ?? '—'}
                                        </p>
                                    </div>
                                    {document.supplier_id === null && (
                                        <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-700 md:col-span-2 lg:col-span-4 dark:text-amber-300">
                                            {document.extracted.supplier_document
                                                ? `No encontramos un proveedor con el RFC ${document.extracted.supplier_document}.`
                                                : 'No relacionamos automáticamente un proveedor para este documento.'}{' '}
                                            Selecciona el proveedor correcto o créalo en{' '}
                                            <Link href={route('tenant.suppliers.index')} className="underline">
                                                Proveedores
                                            </Link>{' '}
                                            antes de confirmar.
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle>Datos de la compra</CardTitle>
                                <CardDescription>
                                    {showLocations
                                        ? 'Revisa la cabecera y el almacén donde se sumará el stock si decides recibirla.'
                                        : 'Revisa la cabecera antes de crear la compra si decides recibirla.'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="supplier_id">Proveedor</Label>
                                    <select
                                        id="supplier_id"
                                        value={data.supplier_id}
                                        onChange={(event) => setData('supplier_id', event.target.value)}
                                        disabled={processing}
                                        className={selectClassName}
                                    >
                                        <option value="">Selecciona un proveedor</option>
                                        {suppliers.map((supplier) => (
                                            <option key={supplier.id} value={String(supplier.id)}>
                                                {supplier.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.supplier_id} />
                                </div>

                                {showWarehousePicker && (
                                    <div className="grid gap-2">
                                        <Label htmlFor="warehouse_id">Almacén</Label>
                                        <select
                                            id="warehouse_id"
                                            value={data.warehouse_id}
                                            onChange={(event) => setData('warehouse_id', event.target.value)}
                                            disabled={processing}
                                            className={selectClassName}
                                        >
                                            <option value="">Selecciona un almacén</option>
                                            {warehouses.map((warehouse) => (
                                                <option key={warehouse.id} value={String(warehouse.id)}>
                                                    {warehouse.name}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.warehouse_id} />
                                    </div>
                                )}

                                <div className="grid gap-2">
                                    <Label htmlFor="document_number">Folio / número de documento</Label>
                                    <Input
                                        id="document_number"
                                        value={data.document_number}
                                        onChange={(event) => setData('document_number', event.target.value)}
                                        disabled={processing}
                                        maxLength={80}
                                    />
                                    <InputError message={errors.document_number} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="purchased_at">Fecha de compra</Label>
                                    <Input
                                        id="purchased_at"
                                        type="date"
                                        value={data.purchased_at}
                                        onChange={(event) => setData('purchased_at', event.target.value)}
                                        disabled={processing}
                                    />
                                    <InputError message={errors.purchased_at} />
                                </div>

                                <div className="grid gap-2 md:col-span-2 lg:col-span-4">
                                    <Label htmlFor="notes">Notas</Label>
                                    <textarea
                                        id="notes"
                                        value={data.notes}
                                        onChange={(event) => setData('notes', event.target.value)}
                                        disabled={processing}
                                        rows={2}
                                        maxLength={1000}
                                        className="border-input bg-background ring-offset-background focus-visible:ring-ring flex min-h-16 w-full rounded-md border px-3 py-2 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                    />
                                    <InputError message={errors.notes} />
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Líneas del documento</CardTitle>
                                <CardDescription>
                                    Relaciona cada línea con un producto. Puedes corregir cantidad y costo, o marcar líneas como ignoradas
                                    para que no entren a la compra.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                <InputError message={errors.items as string | undefined} />
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[1100px] text-sm">
                                        <thead>
                                            <tr className="text-muted-foreground border-b text-left">
                                                <th className="px-2 py-2 font-medium">#</th>
                                                <th className="px-2 py-2 font-medium">Datos del documento</th>
                                                <th className="px-2 py-2 font-medium">Producto</th>
                                                <th className="px-2 py-2 text-right font-medium">Cantidad</th>
                                                <th className="px-2 py-2 text-right font-medium">Costo unitario</th>
                                                <th className="px-2 py-2 text-right font-medium">Impuesto %</th>
                                                <th className="px-2 py-2 font-medium">Ignorar</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {data.items.map((item, index) => {
                                                const original = document.lines[index];
                                                const match = original ? matchLabel(original, item.product_id) : { label: '—', variant: 'outline' as const };
                                                const productError = (errors as Record<string, string | undefined>)[`items.${index}.product_id`];

                                                return (
                                                    <tr
                                                        key={item.id}
                                                        className={`border-b align-top last:border-0 ${item.ignored ? 'opacity-50' : ''}`}
                                                    >
                                                        <td className="px-2 py-3 text-muted-foreground">{original?.line_number ?? index + 1}</td>
                                                        <td className="max-w-xs px-2 py-3">
                                                            <p className="font-medium">{original?.description ?? 'Sin descripción'}</p>
                                                            <p className="text-muted-foreground text-xs">
                                                                {original?.code ? `Código: ${original.code}` : 'Sin código'}
                                                            </p>
                                                            <div className="mt-1">
                                                                <Badge variant={match.variant}>{match.label}</Badge>
                                                            </div>
                                                        </td>
                                                        <td className="min-w-[240px] px-2 py-3">
                                                            <select
                                                                value={item.product_id}
                                                                onChange={(event) => updateLine(index, 'product_id', event.target.value)}
                                                                disabled={processing || item.ignored}
                                                                className={selectClassName}
                                                            >
                                                                <option value="">Selecciona un producto</option>
                                                                {products.map((product) => (
                                                                    <option key={product.id} value={String(product.id)}>
                                                                        {product.name} · {product.sku}
                                                                    </option>
                                                                ))}
                                                            </select>
                                                            {productError && <p className="text-destructive mt-1 text-xs">{productError}</p>}
                                                            <Button
                                                                type="button"
                                                                variant="link"
                                                                size="sm"
                                                                className="mt-1 h-auto px-0 text-xs"
                                                                disabled={processing || item.ignored || !original}
                                                                onClick={() => original && setCreatingLine(original)}
                                                            >
                                                                <Plus className="size-3" />
                                                                Crear producto nuevo
                                                            </Button>
                                                        </td>
                                                        <td className="w-28 px-2 py-3">
                                                            <Input
                                                                type="number"
                                                                step="0.001"
                                                                min="0"
                                                                value={item.quantity}
                                                                onChange={(event) => updateLine(index, 'quantity', event.target.value)}
                                                                disabled={processing || item.ignored}
                                                                className="text-right"
                                                            />
                                                            <InputError message={(errors as Record<string, string | undefined>)[`items.${index}.quantity`]} />
                                                        </td>
                                                        <td className="w-32 px-2 py-3">
                                                            <Input
                                                                type="number"
                                                                step="0.01"
                                                                min="0"
                                                                value={item.unit_cost}
                                                                onChange={(event) => updateLine(index, 'unit_cost', event.target.value)}
                                                                disabled={processing || item.ignored}
                                                                className="text-right"
                                                            />
                                                            <InputError message={(errors as Record<string, string | undefined>)[`items.${index}.unit_cost`]} />
                                                        </td>
                                                        <td className="w-28 px-2 py-3">
                                                            <Input
                                                                type="number"
                                                                step="0.01"
                                                                min="0"
                                                                max="100"
                                                                value={item.tax_rate}
                                                                onChange={(event) => updateLine(index, 'tax_rate', event.target.value)}
                                                                disabled={processing || item.ignored}
                                                                className="text-right"
                                                            />
                                                        </td>
                                                        <td className="px-2 py-3">
                                                            <label className="flex items-center gap-2 text-xs">
                                                                <input
                                                                    type="checkbox"
                                                                    checked={item.ignored}
                                                                    onChange={(event) => updateLine(index, 'ignored', event.target.checked)}
                                                                    disabled={processing}
                                                                />
                                                                No incluir
                                                            </label>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>

                                {document.lines.length === 0 && (
                                    <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                        Este documento no tiene líneas.
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {totalsMismatch && (
                            <div className="flex items-start gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-700 dark:text-amber-300">
                                <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                <p>
                                    Los totales calculados ({money.format(totals.total)}) no coinciden con los del documento
                                    {document.extracted?.total !== null && document.extracted?.total !== undefined
                                        ? ` (${money.format(Number(document.extracted.total))})`
                                        : ''}
                                    . Revisa cantidades, costos o impuestos antes de confirmar.
                                </p>
                            </div>
                        )}

                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="grid gap-1 text-sm">
                                <p className="text-muted-foreground">
                                    Subtotal calculado: <span className="text-foreground font-medium">{money.format(totals.subtotal)}</span>
                                </p>
                                <p className="text-muted-foreground">
                                    Impuestos calculados: <span className="text-foreground font-medium">{money.format(totals.taxTotal)}</span>
                                </p>
                                <p className="text-base">
                                    Total calculado: <span className="font-semibold">{money.format(totals.total)}</span>
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" variant="outline" disabled={processing}>
                                    <Save className="size-4" />
                                    Guardar borrador
                                </Button>
                                <Button
                                    type="button"
                                    disabled={processing}
                                    onClick={() => submit(true)}
                                >
                                    <CheckCircle2 className="size-4" />
                                    Confirmar y recibir
                                </Button>
                            </div>
                        </div>
                    </form>
                )}

                {creatingLine && (
                    <CreateProductDialog
                        documentId={document.id}
                        line={creatingLine}
                        products={products}
                        categories={categories}
                        taxes={taxes}
                        units={units}
                        onClose={() => setCreatingLine(null)}
                    />
                )}
            </div>
        </TenantLayout>
    );
}

interface CreateProductDialogProps {
    documentId: number;
    line: DocumentLine;
    products: ProductOption[];
    categories: CategoryOption[];
    taxes: TaxOption[];
    units: Record<string, string>;
    onClose: () => void;
}

function CreateProductDialog({ documentId, line, products, categories, taxes, units, onClose }: CreateProductDialogProps) {
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    const code = line.code?.trim() ?? '';
    const looksLikeBarcode = /^\d{8,14}$/.test(code);
    const codeAlreadyUsedAsSku = code !== '' && products.some((product) => product.sku.toLowerCase() === code.toLowerCase());
    const matchingTax = taxes.find(
        (tax) => Math.abs(Number(tax.rate) - Number(line.tax_rate ?? 0)) < 0.01 && Boolean(tax.is_included) === Boolean(line.tax_included),
    );
    const unitKeys = Object.keys(units ?? {});
    const defaultUnit = unitKeys.includes('unit') ? 'unit' : (unitKeys[0] ?? 'unit');

    const { data, setData, post, processing, errors } = useForm<CreateProductForm>({
        line_id: String(line.id),
        name: line.description ?? '',
        sku: !looksLikeBarcode && !codeAlreadyUsedAsSku ? code : '',
        barcode: looksLikeBarcode ? code : '',
        category_id: '',
        tax_id: matchingTax ? String(matchingTax.id) : '',
        unit: defaultUnit,
        price: line.unit_cost ?? '0',
        cost: line.unit_cost ?? '0',
        track_stock: true,
        is_active: true,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('tenant.supplier-documents.products.store', documentId), {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Crear producto para la línea #{line.line_number}</DialogTitle>
                    <DialogDescription>
                        Se creará en tu catálogo sin stock inicial; al recibir la compra se sumará {showLocations ? 'al almacén seleccionado' : 'al inventario'}.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4">
                    <InputError message={errors.line_id} />
                    <InputError message={errors.document} />

                    <div className="grid gap-2">
                        <Label htmlFor="new_product_name">Nombre</Label>
                        <Input
                            id="new_product_name"
                            value={data.name}
                            onChange={(event) => setData('name', event.target.value)}
                            disabled={processing}
                            maxLength={255}
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="new_product_sku">SKU</Label>
                            <Input
                                id="new_product_sku"
                                value={data.sku}
                                onChange={(event) => setData('sku', event.target.value)}
                                disabled={processing}
                                maxLength={80}
                            />
                            <InputError message={errors.sku} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="new_product_barcode">Código de barras</Label>
                            <Input
                                id="new_product_barcode"
                                value={data.barcode}
                                onChange={(event) => setData('barcode', event.target.value)}
                                disabled={processing}
                                maxLength={80}
                            />
                            <InputError message={errors.barcode} />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="new_product_category">Categoría</Label>
                            <select
                                id="new_product_category"
                                value={data.category_id}
                                onChange={(event) => setData('category_id', event.target.value)}
                                disabled={processing}
                                className={selectClassName}
                            >
                                <option value="">Sin categoría</option>
                                {categories.map((category) => (
                                    <option key={category.id} value={String(category.id)}>
                                        {category.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.category_id} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="new_product_tax">Impuesto</Label>
                            <select
                                id="new_product_tax"
                                value={data.tax_id}
                                onChange={(event) => setData('tax_id', event.target.value)}
                                disabled={processing}
                                className={selectClassName}
                            >
                                <option value="">Sin impuesto</option>
                                {taxes.map((tax) => (
                                    <option key={tax.id} value={String(tax.id)}>
                                        {tax.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.tax_id} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="new_product_unit">Unidad</Label>
                            <select
                                id="new_product_unit"
                                value={data.unit}
                                onChange={(event) => setData('unit', event.target.value)}
                                disabled={processing}
                                className={selectClassName}
                            >
                                {Object.entries(units ?? {}).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.unit} />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="new_product_price">Precio de venta</Label>
                            <Input
                                id="new_product_price"
                                type="number"
                                step="0.01"
                                min="0"
                                value={data.price}
                                onChange={(event) => setData('price', event.target.value)}
                                disabled={processing}
                            />
                            <InputError message={errors.price} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="new_product_cost">Costo</Label>
                            <Input
                                id="new_product_cost"
                                type="number"
                                step="0.01"
                                min="0"
                                value={data.cost}
                                onChange={(event) => setData('cost', event.target.value)}
                                disabled={processing}
                            />
                            <InputError message={errors.cost} />
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-4">
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={data.track_stock}
                                onChange={(event) => setData('track_stock', event.target.checked)}
                                disabled={processing}
                            />
                            Controlar stock
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={data.is_active}
                                onChange={(event) => setData('is_active', event.target.checked)}
                                disabled={processing}
                            />
                            Producto activo
                        </label>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={processing}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Creando...' : 'Crear y relacionar'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
