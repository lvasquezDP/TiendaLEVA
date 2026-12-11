import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Mail, Pencil, Phone, Plus, Trash2, X } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface SupplierRow {
    id: number;
    name: string;
    document: string | null;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    notes: string | null;
    is_active: boolean;
    purchases_count: number;
}

interface SuppliersProps {
    suppliers: SupplierRow[];
}

interface SupplierForm {
    [key: string]: string | boolean;
    name: string;
    document: string;
    contact_name: string;
    email: string;
    phone: string;
    address: string;
    notes: string;
    is_active: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Proveedores',
        href: '/app/suppliers',
    },
];

export default function SuppliersIndex({ suppliers }: SuppliersProps) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const { data, setData, post, put, processing, errors, reset } = useForm<SupplierForm>({
        name: '',
        document: '',
        contact_name: '',
        email: '',
        phone: '',
        address: '',
        notes: '',
        is_active: true,
    });

    const startEdit = (supplier: SupplierRow) => {
        setEditingId(supplier.id);
        setData({
            name: supplier.name,
            document: supplier.document ?? '',
            contact_name: supplier.contact_name ?? '',
            email: supplier.email ?? '',
            phone: supplier.phone ?? '',
            address: supplier.address ?? '',
            notes: supplier.notes ?? '',
            is_active: supplier.is_active,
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
            put(route('tenant.suppliers.update', editingId), options);
            return;
        }

        post(route('tenant.suppliers.store'), options);
    };

    const destroy = (supplier: SupplierRow) => {
        if (!window.confirm(`¿Eliminar el proveedor "${supplier.name}"?`)) {
            return;
        }

        router.delete(route('tenant.suppliers.destroy', supplier.id), { preserveScroll: true });
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Proveedores" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Proveedores</h1>
                    <p className="text-muted-foreground text-sm">Directorio de proveedores para tus compras.</p>
                </div>

                <div className="grid gap-4 lg:grid-cols-[400px_1fr]">
                    <Card>
                        <CardHeader>
                            <CardTitle>{editingId ? 'Editar proveedor' : 'Nuevo proveedor'}</CardTitle>
                            <CardDescription>El nombre y el documento deben ser únicos en tu tienda.</CardDescription>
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
                                        maxLength={160}
                                        placeholder="Distribuidora XYZ"
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="document">Documento / NIT</Label>
                                        <Input
                                            id="document"
                                            value={data.document}
                                            onChange={(event) => setData('document', event.target.value)}
                                            disabled={processing}
                                            maxLength={80}
                                            placeholder="Opcional"
                                        />
                                        <InputError message={errors.document} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="contact_name">Contacto</Label>
                                        <Input
                                            id="contact_name"
                                            value={data.contact_name}
                                            onChange={(event) => setData('contact_name', event.target.value)}
                                            disabled={processing}
                                            maxLength={160}
                                            placeholder="Opcional"
                                        />
                                        <InputError message={errors.contact_name} />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="email">Correo</Label>
                                        <Input
                                            id="email"
                                            type="email"
                                            value={data.email}
                                            onChange={(event) => setData('email', event.target.value)}
                                            disabled={processing}
                                            maxLength={160}
                                            placeholder="Opcional"
                                        />
                                        <InputError message={errors.email} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="phone">Teléfono</Label>
                                        <Input
                                            id="phone"
                                            value={data.phone}
                                            onChange={(event) => setData('phone', event.target.value)}
                                            disabled={processing}
                                            maxLength={40}
                                            placeholder="Opcional"
                                        />
                                        <InputError message={errors.phone} />
                                    </div>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="address">Dirección</Label>
                                    <Input
                                        id="address"
                                        value={data.address}
                                        onChange={(event) => setData('address', event.target.value)}
                                        disabled={processing}
                                        maxLength={255}
                                        placeholder="Opcional"
                                    />
                                    <InputError message={errors.address} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="notes">Notas</Label>
                                    <textarea
                                        id="notes"
                                        value={data.notes}
                                        onChange={(event) => setData('notes', event.target.value)}
                                        disabled={processing}
                                        maxLength={1000}
                                        rows={3}
                                        className="border-input bg-background ring-offset-background focus-visible:ring-ring flex min-h-20 w-full rounded-md border px-3 py-2 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                        placeholder="Opcional"
                                    />
                                    <InputError message={errors.notes} />
                                </div>

                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={data.is_active}
                                        onChange={(event) => setData('is_active', event.target.checked)}
                                        disabled={processing}
                                        className="border-input size-4 rounded"
                                    />
                                    Proveedor activo
                                </label>

                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" disabled={processing}>
                                        {editingId ? (
                                            'Guardar cambios'
                                        ) : (
                                            <>
                                                <Plus className="size-4" />
                                                Crear proveedor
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

                    <Card>
                        <CardHeader>
                            <CardTitle>Directorio</CardTitle>
                            <CardDescription>{suppliers.length} proveedores.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {suppliers.length === 0 ? (
                                <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                    Todavía no hay proveedores.
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    {suppliers.map((supplier) => (
                                        <div
                                            key={supplier.id}
                                            className="flex flex-col gap-2 rounded-lg border p-3 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <p className="font-medium">{supplier.name}</p>
                                                    {supplier.document && (
                                                        <Badge variant="outline" className="font-mono">
                                                            {supplier.document}
                                                        </Badge>
                                                    )}
                                                    <Badge variant={supplier.is_active ? 'default' : 'secondary'}>
                                                        {supplier.is_active ? 'Activo' : 'Inactivo'}
                                                    </Badge>
                                                    <Badge variant="outline">
                                                        {supplier.purchases_count}{' '}
                                                        {supplier.purchases_count === 1 ? 'compra' : 'compras'}
                                                    </Badge>
                                                </div>
                                                <div className="text-muted-foreground mt-1 flex flex-wrap gap-3 text-xs">
                                                    {supplier.contact_name && <span>{supplier.contact_name}</span>}
                                                    {supplier.email && (
                                                        <span className="flex items-center gap-1">
                                                            <Mail className="size-3" />
                                                            {supplier.email}
                                                        </span>
                                                    )}
                                                    {supplier.phone && (
                                                        <span className="flex items-center gap-1">
                                                            <Phone className="size-3" />
                                                            {supplier.phone}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="flex gap-1">
                                                <Button variant="ghost" size="sm" onClick={() => startEdit(supplier)}>
                                                    <Pencil className="size-4" />
                                                    <span className="sr-only">Editar</span>
                                                </Button>
                                                {supplier.purchases_count === 0 && (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="text-destructive hover:text-destructive"
                                                        onClick={() => destroy(supplier)}
                                                    >
                                                        <Trash2 className="size-4" />
                                                        <span className="sr-only">Eliminar</span>
                                                    </Button>
                                                )}
                                            </div>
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
