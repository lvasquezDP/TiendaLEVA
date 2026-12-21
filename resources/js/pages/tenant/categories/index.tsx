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

interface CategoryRow {
    id: number;
    name: string;
    description: string | null;
    is_active: boolean;
    products_count: number;
}

interface CategoriesProps {
    categories: CategoryRow[];
}

interface CategoryForm {
    [key: string]: string | boolean;
    name: string;
    description: string;
    is_active: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Categorías',
        href: '/app/categories',
    },
];

export default function CategoriesIndex({ categories }: CategoriesProps) {
    const { can } = useTenantPermissions();
    const canManage = can('catalog.manage');
    const [editingId, setEditingId] = useState<number | null>(null);
    const { data, setData, post, put, processing, errors, reset } = useForm<CategoryForm>({
        name: '',
        description: '',
        is_active: true,
    });

    const startEdit = (category: CategoryRow) => {
        setEditingId(category.id);
        setData({
            name: category.name,
            description: category.description ?? '',
            is_active: category.is_active,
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
            put(route('tenant.categories.update', editingId), options);
            return;
        }

        post(route('tenant.categories.store'), options);
    };

    const destroy = (category: CategoryRow) => {
        if (!window.confirm(`¿Eliminar la categoría "${category.name}"? Los productos quedarán sin categoría.`)) {
            return;
        }

        router.delete(route('tenant.categories.destroy', category.id), { preserveScroll: true });
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Categorías" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Categorías</h1>
                    <p className="text-muted-foreground text-sm">Organiza tu catálogo por grupos de productos.</p>
                </div>

                <div className={canManage ? 'grid gap-4 lg:grid-cols-[360px_1fr]' : 'grid gap-4'}>
                    {canManage && (
                        <Card>
                            <CardHeader>
                                <CardTitle>{editingId ? 'Editar categoría' : 'Nueva categoría'}</CardTitle>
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
                                            placeholder="Bebidas"
                                        />
                                        <InputError message={errors.name} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="description">Descripción</Label>
                                        <textarea
                                            id="description"
                                            value={data.description}
                                            onChange={(event) => setData('description', event.target.value)}
                                            disabled={processing}
                                            maxLength={500}
                                            rows={3}
                                            className="border-input bg-background ring-offset-background focus-visible:ring-ring flex min-h-20 w-full rounded-md border px-3 py-2 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                            placeholder="Opcional"
                                        />
                                        <InputError message={errors.description} />
                                    </div>

                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={data.is_active}
                                            onChange={(event) => setData('is_active', event.target.checked)}
                                            disabled={processing}
                                            className="border-input size-4 rounded"
                                        />
                                        Categoría activa
                                    </label>

                                    <div className="flex flex-wrap gap-2">
                                        <Button type="submit" disabled={processing}>
                                            {editingId ? (
                                                'Guardar cambios'
                                            ) : (
                                                <>
                                                    <Plus className="size-4" /> Crear categoría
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
                            <CardTitle>Categorías registradas</CardTitle>
                            <CardDescription>{categories.length} categorías.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {categories.length === 0 ? (
                                <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                    Todavía no hay categorías.
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    {categories.map((category) => (
                                        <div
                                            key={category.id}
                                            className="flex flex-col gap-2 rounded-lg border p-3 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <p className="font-medium">{category.name}</p>
                                                    <Badge variant={category.is_active ? 'default' : 'secondary'}>
                                                        {category.is_active ? 'Activa' : 'Inactiva'}
                                                    </Badge>
                                                    <Badge variant="outline">
                                                        {category.products_count} {category.products_count === 1 ? 'producto' : 'productos'}
                                                    </Badge>
                                                </div>
                                                {category.description && <p className="text-muted-foreground mt-1 text-xs">{category.description}</p>}
                                            </div>
                                            {canManage && (
                                                <div className="flex gap-1">
                                                    <Button variant="ghost" size="sm" onClick={() => startEdit(category)}>
                                                        <Pencil className="size-4" />
                                                        <span className="sr-only">Editar</span>
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="text-destructive hover:text-destructive"
                                                        onClick={() => destroy(category)}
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
