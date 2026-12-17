import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, FileText, Upload } from 'lucide-react';
import { FormEventHandler } from 'react';

interface UploadForm {
    [key: string]: File | null;
    file: File | null;
}

interface CreateSupplierDocumentProps {
    maxFileSizeKb: number;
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
        title: 'Importar factura',
        href: '/app/supplier-documents/create',
    },
];

export default function CreateSupplierDocument({ maxFileSizeKb }: CreateSupplierDocumentProps) {
    const { data, setData, post, processing, errors } = useForm<UploadForm>({
        file: null,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('tenant.supplier-documents.store'), {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    const maxMb = Math.round((maxFileSizeKb / 1024) * 10) / 10;

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Importar factura" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <Button asChild variant="ghost" size="sm" className="mb-2 -ml-2">
                        <Link href={route('tenant.purchases.index')}>
                            <ArrowLeft className="size-4" />
                            Volver a compras
                        </Link>
                    </Button>
                    <h1 className="text-2xl font-semibold tracking-tight">Importar factura de proveedor</h1>
                    <p className="text-muted-foreground text-sm">
                        Sube el XML CFDI, un PDF o una foto del ticket de tu proveedor. Después revisarás y corregirás las líneas antes
                        de crear la compra.
                    </p>
                </div>

                <Card className="max-w-2xl">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <FileText className="size-5" />
                            Archivo de la factura
                        </CardTitle>
                        <CardDescription>
                            El XML CFDI 4.0/3.3 es la opción más fiable. Los PDF y fotos (JPG, PNG o WebP) se leen con OCR local
                            (Tesseract); mientras más nítida sea la imagen, mejores serán las líneas detectadas.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="grid gap-4">
                            <div className="grid gap-2">
                                <Label htmlFor="file">XML CFDI, PDF o foto del ticket</Label>
                                <input
                                    id="file"
                                    type="file"
                                    accept=".xml,.pdf,.jpg,.jpeg,.png,.webp,application/xml,text/xml,application/pdf,image/jpeg,image/png,image/webp"
                                    onChange={(event) => setData('file', event.target.files?.[0] ?? null)}
                                    disabled={processing}
                                    className="border-input bg-background file:bg-muted file:text-foreground flex h-10 w-full cursor-pointer rounded-md border px-3 py-1.5 text-sm file:mr-3 file:rounded file:border-0 file:px-3 file:py-1 file:text-xs file:font-medium"
                                />
                                <p className="text-muted-foreground text-xs">
                                    Tamaño máximo: {Number.isFinite(maxMb) ? maxMb : 10} MB.
                                </p>
                                <InputError message={errors.file} />
                            </div>

                            <div className="rounded-lg border border-dashed p-4 text-sm">
                                <p className="font-medium">¿Qué pasa después?</p>
                                <ol className="text-muted-foreground mt-2 list-inside list-decimal space-y-1 text-xs">
                                    <li>Se extraen proveedor (RFC), folio, fecha, conceptos e impuestos.</li>
                                    <li>En PDF y fotos se aplica OCR local (Tesseract) para detectar el texto y las líneas.</li>
                                    <li>Se intentan relacionar las líneas con tus productos por código o descripción.</li>
                                    <li>Revisas cantidades, costos y productos antes de guardar la compra.</li>
                                    <li>Puedes guardar la compra en borrador o confirmarla y recibirla para sumar stock.</li>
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
            </div>
        </TenantLayout>
    );
}
