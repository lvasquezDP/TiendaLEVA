import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, FileText, QrCode, Upload } from 'lucide-react';
import { FormEventHandler, useEffect } from 'react';

interface UploadForm {
    [key: string]: File | string | null;
    file: File | null;
    qr_payload: string;
}

interface QrForm {
    [key: string]: File | null;
    qr_file: File | null;
}

interface QrData {
    payload: string;
    url: string | null;
    uuid: string | null;
    supplier_document: string | null;
    recipient_document: string | null;
    total: number | null;
    currency: string | null;
    supplier_id: number | null;
    supplier_name: string | null;
}

interface CreateSupplierDocumentProps {
    maxFileSizeKb: number;
    ocrEnabled: boolean;
    qrEnabled: boolean;
    qrData: QrData | null;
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
        title: 'Importar documento',
        href: '/app/supplier-documents/create',
    },
];

const selectClassNames = 'border-input bg-background flex h-10 w-full cursor-pointer rounded-md border px-3 py-1.5 text-sm';

export default function CreateSupplierDocument({ maxFileSizeKb, ocrEnabled, qrEnabled, qrData }: CreateSupplierDocumentProps) {
    const { data, setData, post, processing, errors } = useForm<UploadForm>({
        file: null,
        qr_payload: qrData?.payload ?? '',
    });

    const {
        data: qrFormData,
        setData: setQrFormData,
        post: postQr,
        processing: qrProcessing,
        errors: qrErrors,
        reset: resetQrForm,
    } = useForm<QrForm>({
        qr_file: null,
    });

    useEffect(() => {
        if (qrData?.payload) {
            setData('qr_payload', qrData.payload);
        }
    }, [qrData]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('tenant.supplier-documents.store'), {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    const submitQr: FormEventHandler = (event) => {
        event.preventDefault();
        postQr(route('tenant.supplier-documents.qr'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => resetQrForm(),
        });
    };

    const maxMb = Math.round((maxFileSizeKb / 1024) * 10) / 10;
    const showQrData = qrData !== null && data.qr_payload !== '';
    const acceptedTypes = ocrEnabled ? '.xml,.pdf,.jpg,.jpeg,.png,.webp,application/xml,text/xml,application/pdf,image/jpeg,image/png,image/webp' : '.xml,application/xml,text/xml';
    const fileLabel = ocrEnabled ? 'Foto o PDF del ticket (o XML CFDI)' : 'XML CFDI';

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Importar ticket o factura" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <Button asChild variant="ghost" size="sm" className="mb-2 -ml-2">
                        <Link href={route('tenant.purchases.index')}>
                            <ArrowLeft className="size-4" />
                            Volver a compras
                        </Link>
                    </Button>
                    <h1 className="text-2xl font-semibold tracking-tight">Importar ticket o factura de proveedor</h1>
                    <p className="text-muted-foreground text-sm">
                        Sube una foto o PDF del ticket de tu proveedor (preventa, nota de remisión u orden de venta) o un XML CFDI.
                        Después revisarás y corregirás las líneas antes de crear la compra.
                    </p>
                </div>

                <Card className="max-w-2xl">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <FileText className="size-5" />
                            Archivo del ticket o factura
                        </CardTitle>
                        <CardDescription>
                            {ocrEnabled
                                ? 'La foto del ticket (JPG, PNG o WebP) o el PDF se leen con OCR local (Tesseract). El XML CFDI 4.0/3.3 también se puede importar cuando el proveedor lo envía. Mientras más nítida y derecha esté la foto, mejores serán las líneas detectadas.'
                                : 'La lectura de PDF y fotos está deshabilitada en este entorno (PURCHASING_TESSERACT_ENABLED=false). Solo se aceptan archivos XML CFDI.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="grid gap-4">
                            <div className="grid gap-2">
                                <Label htmlFor="file">{fileLabel}</Label>
                                <input
                                    id="file"
                                    type="file"
                                    accept={acceptedTypes}
                                    onChange={(event) => setData('file', event.target.files?.[0] ?? null)}
                                    disabled={processing}
                                    className="border-input bg-background file:bg-muted file:text-foreground flex h-10 w-full cursor-pointer rounded-md border px-3 py-1.5 text-sm file:mr-3 file:rounded file:border-0 file:px-3 file:py-1 file:text-xs file:font-medium"
                                />
                                <p className="text-muted-foreground text-xs">
                                    Tamaño máximo: {Number.isFinite(maxMb) ? maxMb : 10} MB.
                                </p>
                                <InputError message={errors.file} />
                                <InputError message={errors.qr_payload} />
                            </div>

                            <div className="rounded-lg border border-dashed p-4 text-sm">
                                <p className="font-medium">¿Qué pasa después?</p>
                                <ol className="text-muted-foreground mt-2 list-inside list-decimal space-y-1 text-xs">
                                    <li>Se leen proveedor, fecha, folio (si viene), productos, cantidades, precios y totales.</li>
                                    {ocrEnabled ? (
                                        <li>En PDF y fotos se aplica OCR local (Tesseract) y se normaliza la imagen antes de leerla.</li>
                                    ) : (
                                        <li>La lectura de PDF y fotos está deshabilitada; solo se procesan XML CFDI.</li>
                                    )}
                                    <li>Se intentan relacionar las líneas con tus productos por código o descripción.</li>
                                    <li>Puedes corregir cantidades, costos e impuestos, o crear productos nuevos desde la revisión.</li>
                                    <li>Guardas la compra en borrador o la confirmas y recibes para sumar stock.</li>
                                </ol>
                            </div>

                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={processing || data.file === null}>
                                    <Upload className="size-4" />
                                    {processing ? 'Subiendo...' : 'Subir y procesar'}
                                </Button>
                                <Button asChild variant="outline">
                                    <Link href={route('tenant.purchases.index')}>Cancelar</Link>
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {qrEnabled && (
                    <details className="max-w-2xl" open={showQrData || undefined}>
                        <summary className="text-muted-foreground hover:text-foreground cursor-pointer text-sm font-medium">
                            ¿Es una factura CFDI con QR? Leer QR (opcional)
                        </summary>
                        <Card className="mt-3">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <QrCode className="size-5" />
                                    Leer QR del ticket (opcional)
                                </CardTitle>
                                <CardDescription>
                                    Toma una foto o elige una imagen del QR del ticket. El QR de una factura mexicana identifica el CFDI
                                    (UUID, RFC del emisor y total), pero no trae los conceptos: después sube el XML o una foto/PDF del ticket
                                    para cargar las líneas. Si el OCR no detecta RFC, folio o total, se usarán los datos del QR.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4">
                                <form onSubmit={submitQr} className="flex flex-wrap items-end gap-3">
                                    <div className="grid min-w-[240px] flex-1 gap-2">
                                        <Label htmlFor="qr_file">Foto del QR (cámara o galería)</Label>
                                        <input
                                            id="qr_file"
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            capture="environment"
                                            onChange={(event) => setQrFormData('qr_file', event.target.files?.[0] ?? null)}
                                            disabled={qrProcessing}
                                            className={selectClassNames}
                                        />
                                        <InputError message={qrErrors.qr_file} />
                                    </div>
                                    <Button type="submit" variant="secondary" disabled={qrProcessing || qrFormData.qr_file === null}>
                                        <QrCode className="size-4" />
                                        {qrProcessing ? 'Leyendo...' : 'Leer QR'}
                                    </Button>
                                </form>

                                {showQrData && qrData && (
                                    <div className="grid gap-3 rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-4 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p className="font-medium">QR detectado para la próxima factura</p>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => setData('qr_payload', '')}
                                            >
                                                Quitar QR
                                            </Button>
                                        </div>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <div>
                                                <p className="text-muted-foreground text-xs">UUID / Folio fiscal</p>
                                                <p className="font-mono text-xs">{qrData.uuid ?? '—'}</p>
                                            </div>
                                            <div>
                                                <p className="text-muted-foreground text-xs">RFC emisor</p>
                                                <p className="font-mono text-xs">{qrData.supplier_document ?? '—'}</p>
                                            </div>
                                            <div>
                                                <p className="text-muted-foreground text-xs">Total</p>
                                                <p className="font-medium">
                                                    {qrData.total !== null
                                                        ? `${qrData.currency ?? 'MXN'} ${qrData.total.toFixed(2)}`
                                                        : '—'}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-muted-foreground text-xs">Proveedor relacionado</p>
                                                <p className="font-medium">
                                                    {qrData.supplier_name ?? 'Sin coincidencia; selecciónalo en la revisión'}
                                                </p>
                                            </div>
                                        </div>
                                        <p className="text-muted-foreground text-xs">
                                            El QR quedó asociado a la próxima factura que subas. Para cargar las líneas necesitas subir el XML
                                            CFDI o una foto/PDF del ticket.
                                        </p>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </details>
                )}
            </div>
        </TenantLayout>
    );
}
