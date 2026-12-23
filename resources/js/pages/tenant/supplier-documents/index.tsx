import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Eye, Upload } from 'lucide-react';

interface DocumentRow {
    id: number;
    status: string;
    status_label: string;
    source: string;
    source_label: string;
    document_number: string | null;
    purchased_at: string | null;
    supplier: string | null;
    original_name: string;
    total: number | null;
    created_at: string | null;
}

interface SupplierDocumentsIndexProps {
    documents: Paginated<DocumentRow>;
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
        title: 'Compras',
        href: '/app/purchases',
    },
    {
        title: 'Tickets y facturas importadas',
        href: '/app/supplier-documents',
    },
];

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { day: '2-digit', month: 'short', year: 'numeric' }).format(
        new Date(iso.length === 10 ? `${iso}T12:00:00` : iso),
    );
}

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

export default function SupplierDocumentsIndex({ documents }: SupplierDocumentsIndexProps) {
    const { tenant } = usePage<TenantSharedData>().props;

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'MXN',
        minimumFractionDigits: 2,
    });

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Tickets y facturas importadas" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Tickets y facturas importadas</h1>
                        <p className="text-muted-foreground text-sm">
                            Documentos de proveedor leídos y convertidos en compras.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={route('tenant.supplier-documents.create')}>
                            <Upload className="size-4" />
                            Importar ticket
                        </Link>
                    </Button>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Documentos</CardTitle>
                        <CardDescription>{documents.total} documentos registrados.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[900px] text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="px-3 py-2 font-medium">Documento</th>
                                        <th className="px-3 py-2 font-medium">Archivo</th>
                                        <th className="px-3 py-2 font-medium">Proveedor</th>
                                        <th className="px-3 py-2 font-medium">Fecha</th>
                                        <th className="px-3 py-2 text-right font-medium">Total</th>
                                        <th className="px-3 py-2 font-medium">Estado</th>
                                        <th className="px-3 py-2 text-right font-medium">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {documents.data.map((document) => (
                                        <tr key={document.id} className="hover:bg-muted/40 border-b last:border-0">
                                            <td className="px-3 py-3">
                                                <p className="font-medium">#{document.id}</p>
                                                {document.document_number && (
                                                    <p className="text-muted-foreground text-xs">{document.document_number}</p>
                                                )}
                                            </td>
                                            <td className="px-3 py-3">
                                                <p className="text-xs">{document.original_name}</p>
                                                <p className="text-muted-foreground text-xs">{document.source_label}</p>
                                            </td>
                                            <td className="px-3 py-3">{document.supplier ?? '—'}</td>
                                            <td className="px-3 py-3">{formatDate(document.purchased_at ?? document.created_at)}</td>
                                            <td className="px-3 py-3 text-right">
                                                {document.total !== null ? money.format(Number(document.total)) : '—'}
                                            </td>
                                            <td className="px-3 py-3">
                                                <Badge variant={statusVariant(document.status)}>{document.status_label}</Badge>
                                            </td>
                                            <td className="px-3 py-3">
                                                <div className="flex justify-end">
                                                    <Button asChild variant="ghost" size="sm">
                                                        <Link href={route('tenant.supplier-documents.show', document.id)}>
                                                            <Eye className="size-4" />
                                                            <span className="sr-only">Ver</span>
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {documents.data.length === 0 && (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                Todavía no has importado tickets o facturas de proveedor.
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
