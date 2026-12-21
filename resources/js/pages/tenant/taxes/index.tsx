import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantPermissions } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2, X } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface TaxRow {
    id: number;
    name: string;
    rate: string;
    is_included: boolean;
    is_active: boolean;
    products_count: number;
}

interface TaxesProps {
    taxes: TaxRow[];
}

interface TaxForm {
    [key: string]: string | boolean;
    name: string;
    rate: string;
    is_included: boolean;
    is_active: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Impuestos',
        href: '/app/taxes',
    },
];

export default function TaxesIndex({ taxes }: TaxesProps) {
    const { can } = useTenantPermissions();
    const canManage = can('catalog.manage');
    const [editingId, setEditingId] = useState<number | null>(null);
    const { data, setData, post, put, processing, errors, reset } = useForm<TaxForm>({
        name: '',
        rate: '0',
        is_included: false,
        is_active: true,
    });

    const startEdit = (tax: TaxRow) => {
        setEditingId(tax.id);
        setData({
            name: tax.name,
            rate: tax.rate,
            is_included: tax.is_included,
            is_active: tax.is_active,
        });
    };

    const cancelEdit = () => {
        setEditingId(null);
        reset();
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setEditingId(null);
                reset();
            },
        };

        if (editingId) {
            put(route('tenant.taxes.update', editingId), options);
            return;
        }

        post(route('tenant.taxes.store'), options);
    };

    const destroy = (tax: TaxRow) => {
        if (!window.confirm(`¿Eliminar el impuesto "${tax.name}"? Los productos quedarán sin impuesto.`)) {
            return;
        }

        router.delete(route('tenant.taxes.destroy', tax.id), { preserveScroll: true });
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Impuestos" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Impuestos</h1>
                    <p className="text-muted-foreground text-sm">Configura las tasas que usarás en tus productos.</p>
                </div>

                <div className={canManage ? 'grid gap-4 lg:grid-cols-[360px_1fr]' : 'grid gap-4'}>
                    {canManage && (
                        <Card>
                            <CardHeader>
                                <CardTitle>{editingId ? 'Editar impuesto' : 'Nuevo impuesto'}</CardTitle>
                                <CardDescription>El nombre debe ser único en tu tienda.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submit} className="grid gap-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Nombre</Label>
                                        <Input
                                            id="name"
                                            value={data.name}
                                            onChange={(event) => setData('name', event.target.value)}
                                            disabled={processing}
                                            required
                                            maxLength={120}
                                            placeholder="IVA 19%"
                                        />
                                        <InputError message={errors.name} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="rate">Tasa (%)</Label>
                                        <Input
                                            id="rate"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            max="100"
                                            value={data.rate}
                                            onChange={(event) => setData('rate', event.target.value)}
                                            disabled={processing}
                                            required
                                        />
                                        <InputError message={errors.rate} />
                                    </div>

                                    <div className="grid gap-3">
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={data.is_included}
                                                onChange={(event) => setData('is_included', event.target.checked)}
                                                disabled={processing}
                                                className="border-input size-4 rounded"
                                            />
                                            El precio del producto ya incluye este impuesto
                                        </label>

                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={data.is_active}
                                                onChange={(event) => setData('is_active', event.target.checked)}
                                                disabled={processing}
                                                className="border-input size-4 rounded"
                                            />
                                            Impuesto activo
                                        </label>
                                    </div>

                                    <div className="flex flex-wrap gap-2">
                                        <Button type="submit" disabled={processing}>
                                            {editingId ? (
                                                'Guardar cambios'
                                            ) : (
                                                <>
                                                    <Plus className="size-4" /> Crear impuesto
                                                </>
                                            )}
                                        </Button>
                                        {editingId && (
                                            <Button type="button" variant="ghost" onClick={cancelEdit}>
                                                <X className="size-4" />
                                                Cancelar
                                            </Button>
                                        )}
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader>
                            <CardTitle>Impuestos registrados</CardTitle>
                            <CardDescription>{taxes.length} impuestos.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {taxes.length === 0 ? (
                                <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                    Todavía no hay impuestos.
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    {taxes.map((tax) => (
                                        <div
                                            key={tax.id}
                                            className="flex flex-col gap-2 rounded-lg border p-3 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="font-medium">{tax.name}</p>
                                                <Badge variant="outline">{Number(tax.rate)}%</Badge>
                                                <Badge variant={tax.is_included ? 'secondary' : 'outline'}>
                                                    {tax.is_included ? 'Incluido en precio' : 'Se suma al precio'}
                                                </Badge>
                                                <Badge variant={tax.is_active ? 'default' : 'secondary'}>
                                                    {tax.is_active ? 'Activo' : 'Inactivo'}
                                                </Badge>
                                                <Badge variant="outline">
                                                    {tax.products_count} {tax.products_count === 1 ? 'producto' : 'productos'}
                                                </Badge>
                                            </div>
                                            {canManage && (
                                                <div className="flex gap-1">
                                                    <Button variant="ghost" size="sm" onClick={() => startEdit(tax)}>
                                                        <Pencil className="size-4" />
                                                        <span className="sr-only">Editar</span>
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="text-destructive hover:text-destructive"
                                                        onClick={() => destroy(tax)}
                                                    >
                                                        <Trash2 className="size-4" />
                                                        <span className="sr-only">Eliminar</span>
                                                    </Button>
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </TenantLayout>
    );
}
