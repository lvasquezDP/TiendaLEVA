import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import TenantLayout from '@/layouts/tenant-layout';
import { paymentMethodLabel } from '@/lib/sales';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Eye } from 'lucide-react';

interface CreditNoteRow {
    id: number;
    uuid: string;
    folio: string;
    returned_at: string | null;
    sale_id: number;
    sale_folio: string | null;
    refund_method: string;
    refund_amount: string;
    total: string;
    source: string;
    cashier: string | null;
    created_by: string | null;
    items_count: number;
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        currency: string;
    } | null;
}

interface CreditNotesIndexProps {
    creditNotes: Paginated<CreditNoteRow>;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Devoluciones',
        href: '/app/credit-notes',
    },
];

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
}

function sourceLabel(source: string): string {
    return source === 'pos' ? 'POS' : 'Backoffice';
}

export default function CreditNotesIndex({ creditNotes }: CreditNotesIndexProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'MXN',
        minimumFractionDigits: 2,
    });

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Devoluciones" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Devoluciones y notas de crédito</h1>
                    <p className="text-muted-foreground text-sm">
                        Notas de crédito emitidas por devoluciones totales o parciales de ventas, con reembolso y reposición de stock.
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Notas de crédito</CardTitle>
                        <CardDescription>{creditNotes.total} notas registradas.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[960px] text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="px-3 py-2 font-medium">Folio</th>
                                        <th className="px-3 py-2 font-medium">Venta original</th>
                                        <th className="px-3 py-2 font-medium">Fecha</th>
                                        <th className="px-3 py-2 font-medium">Cajero</th>
                                        <th className="px-3 py-2 font-medium">Método</th>
                                        <th className="px-3 py-2 text-right font-medium">Artículos</th>
                                        <th className="px-3 py-2 text-right font-medium">Total devuelto</th>
                                        <th className="px-3 py-2 font-medium">Origen</th>
                                        <th className="px-3 py-2 text-right font-medium">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {creditNotes.data.map((note) => (
                                        <tr key={note.id} className="hover:bg-muted/40 border-b last:border-0">
                                            <td className="px-3 py-3 font-medium">{note.folio}</td>
                                            <td className="px-3 py-3">
                                                {note.sale_folio ? (
                                                    <Link
                                                        href={route('tenant.sales.show', note.sale_id)}
                                                        className="font-medium underline-offset-4 hover:underline"
                                                    >
                                                        {note.sale_folio}
                                                    </Link>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td className="px-3 py-3">{formatDateTime(note.returned_at)}</td>
                                            <td className="px-3 py-3">{note.cashier ?? note.created_by ?? '—'}</td>
                                            <td className="px-3 py-3">{paymentMethodLabel(note.refund_method)}</td>
                                            <td className="px-3 py-3 text-right">{note.items_count}</td>
                                            <td className="px-3 py-3 text-right font-medium">{money.format(Number(note.refund_amount))}</td>
                                            <td className="px-3 py-3">
                                                <Badge variant="outline">{sourceLabel(note.source)}</Badge>
                                            </td>
                                            <td className="px-3 py-3">
                                                <div className="flex justify-end">
                                                    <Button asChild variant="ghost" size="sm">
                                                        <Link href={route('tenant.credit-notes.show', note.id)}>
                                                            <Eye className="size-4" />
                                                            <span className="sr-only">Ver nota</span>
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {creditNotes.data.length === 0 && (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                Todavía no hay devoluciones registradas.
                            </div>
                        )}

                        <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                            <p className="text-muted-foreground text-xs">
                                Página {creditNotes.current_page} de {creditNotes.last_page}
                            </p>
                            <div className="flex gap-2">
                                {creditNotes.prev_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={creditNotes.prev_page_url}>Anterior</Link>
                                    </Button>
                                ) : (
                                    <Button variant="outline" size="sm" disabled>
                                        Anterior
                                    </Button>
                                )}
                                {creditNotes.next_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={creditNotes.next_page_url}>Siguiente</Link>
                                    </Button>
                                ) : (
                                    <Button variant="outline" size="sm" disabled>
                                        Siguiente
                                    </Button>
                                )}
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
