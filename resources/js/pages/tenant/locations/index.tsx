import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { Building2, Pencil, Plus, Warehouse, X } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface BranchRow {
    id: number;
    name: string;
    address: string | null;
    phone: string | null;
    is_active: boolean;
    warehouses_count: number;
}

interface WarehouseRow {
    id: number;
    name: string;
    code: string | null;
    is_default: boolean;
    branch: {
        id: number;
        name: string;
    } | null;
}

interface LocationsProps {
    branches: BranchRow[];
    warehouses: WarehouseRow[];
}

interface BranchForm {
    [key: string]: string | boolean;
    name: string;
    address: string;
    phone: string;
    is_active: boolean;
}

interface WarehouseForm {
    [key: string]: string | boolean;
    branch_id: string;
    name: string;
    code: string;
    is_default: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Sucursales y almacenes',
        href: '/app/locations',
    },
];

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

export default function LocationsIndex({ branches, warehouses }: LocationsProps) {
    const [editingBranchId, setEditingBranchId] = useState<number | null>(null);
    const [editingWarehouseId, setEditingWarehouseId] = useState<number | null>(null);

    const branchForm = useForm<BranchForm>({
        name: '',
        address: '',
        phone: '',
        is_active: true,
    });

    const warehouseForm = useForm<WarehouseForm>({
        branch_id: branches[0] ? String(branches[0].id) : '',
        name: '',
        code: '',
        is_default: false,
    });

    const startEditBranch = (branch: BranchRow) => {
        setEditingBranchId(branch.id);
        branchForm.setData({
            name: branch.name,
            address: branch.address ?? '',
            phone: branch.phone ?? '',
            is_active: branch.is_active,
        });
    };

    const cancelEditBranch = () => {
        setEditingBranchId(null);
        branchForm.reset();
    };

    const startEditWarehouse = (warehouse: WarehouseRow) => {
        setEditingWarehouseId(warehouse.id);
        warehouseForm.setData({
            branch_id: warehouse.branch ? String(warehouse.branch.id) : '',
            name: warehouse.name,
            code: warehouse.code ?? '',
            is_default: warehouse.is_default,
        });
    };

    const cancelEditWarehouse = () => {
        setEditingWarehouseId(null);
        warehouseForm.reset();
    };

    const submitBranch: FormEventHandler = (event) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setEditingBranchId(null);
                branchForm.reset();
            },
        };

        if (editingBranchId) {
            branchForm.put(route('tenant.branches.update', editingBranchId), options);
            return;
        }

        branchForm.post(route('tenant.branches.store'), options);
    };

    const submitWarehouse: FormEventHandler = (event) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setEditingWarehouseId(null);
                warehouseForm.reset();
            },
        };

        if (editingWarehouseId) {
            warehouseForm.put(route('tenant.warehouses.update', editingWarehouseId), options);
            return;
        }

        warehouseForm.post(route('tenant.warehouses.store'), options);
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Sucursales y almacenes" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Sucursales y almacenes</h1>
                    <p className="text-muted-foreground text-sm">
                        Organiza dónde opera la tienda y dónde vive el stock. Los almacenes se usan en Inventario y en las
                        transferencias.
                    </p>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Building2 className="size-4" />
                                {editingBranchId ? 'Editar sucursal' : 'Nueva sucursal'}
                            </CardTitle>
                            <CardDescription>Un punto de operación del negocio.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitBranch} className="grid gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="branch_name">Nombre</Label>
                                    <Input
                                        id="branch_name"
                                        value={branchForm.data.name}
                                        onChange={(event) => branchForm.setData('name', event.target.value)}
                                        disabled={branchForm.processing}
                                        required
                                        maxLength={120}
                                        placeholder="Sucursal Centro"
                                    />
                                    <InputError message={branchForm.errors.name} />
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="branch_address">Dirección</Label>
                                        <Input
                                            id="branch_address"
                                            value={branchForm.data.address}
                                            onChange={(event) => branchForm.setData('address', event.target.value)}
                                            disabled={branchForm.processing}
                                            maxLength={255}
                                            placeholder="Opcional"
                                        />
                                        <InputError message={branchForm.errors.address} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="branch_phone">Teléfono</Label>
                                        <Input
                                            id="branch_phone"
                                            value={branchForm.data.phone}
                                            onChange={(event) => branchForm.setData('phone', event.target.value)}
                                            disabled={branchForm.processing}
                                            maxLength={40}
                                            placeholder="Opcional"
                                        />
                                        <InputError message={branchForm.errors.phone} />
                                    </div>
                                </div>

                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={branchForm.data.is_active}
                                        onChange={(event) => branchForm.setData('is_active', event.target.checked)}
                                        disabled={branchForm.processing}
                                        className="border-input size-4 rounded"
                                    />
                                    Sucursal activa
                                </label>

                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" disabled={branchForm.processing}>
                                        {editingBranchId ? (
                                            'Guardar cambios'
                                        ) : (
                                            <>
                                                <Plus className="size-4" />
                                                Crear sucursal
                                            </>
                                        )}
                                    </Button>
                                    {editingBranchId && (
                                        <Button type="button" variant="ghost" onClick={cancelEditBranch}>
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
                            <CardTitle className="flex items-center gap-2">
                                <Warehouse className="size-4" />
                                {editingWarehouseId ? 'Editar almacén' : 'Nuevo almacén'}
                            </CardTitle>
                            <CardDescription>Cada sucursal puede tener uno o más almacenes.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {branches.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Primero crea una sucursal.</p>
                            ) : (
                                <form onSubmit={submitWarehouse} className="grid gap-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="warehouse_branch">Sucursal</Label>
                                        <select
                                            id="warehouse_branch"
                                            value={warehouseForm.data.branch_id}
                                            onChange={(event) => warehouseForm.setData('branch_id', event.target.value)}
                                            disabled={warehouseForm.processing}
                                            className={selectClassName}
                                            required
                                        >
                                            {branches.map((branch) => (
                                                <option key={branch.id} value={String(branch.id)}>
                                                    {branch.name}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={warehouseForm.errors.branch_id} />
                                    </div>

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="warehouse_name">Nombre</Label>
                                            <Input
                                                id="warehouse_name"
                                                value={warehouseForm.data.name}
                                                onChange={(event) => warehouseForm.setData('name', event.target.value)}
                                                disabled={warehouseForm.processing}
                                                required
                                                maxLength={120}
                                                placeholder="Almacén principal"
                                            />
                                            <InputError message={warehouseForm.errors.name} />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="warehouse_code">Código</Label>
                                            <Input
                                                id="warehouse_code"
                                                value={warehouseForm.data.code}
                                                onChange={(event) => warehouseForm.setData('code', event.target.value)}
                                                disabled={warehouseForm.processing}
                                                maxLength={40}
                                                placeholder="Opcional"
                                            />
                                            <InputError message={warehouseForm.errors.code} />
                                        </div>
                                    </div>

                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={warehouseForm.data.is_default}
                                            onChange={(event) => warehouseForm.setData('is_default', event.target.checked)}
                                            disabled={warehouseForm.processing}
                                            className="border-input size-4 rounded"
                                        />
                                        Almacén principal de la tienda
                                    </label>

                                    <div className="flex flex-wrap gap-2">
                                        <Button type="submit" disabled={warehouseForm.processing}>
                                            {editingWarehouseId ? (
                                                'Guardar cambios'
                                            ) : (
                                                <>
                                                    <Plus className="size-4" />
                                                    Crear almacén
                                                </>
                                            )}
                                        </Button>
                                        {editingWarehouseId && (
                                            <Button type="button" variant="ghost" onClick={cancelEditWarehouse}>
                                                <X className="size-4" />
                                                Cancelar
                                            </Button>
                                        )}
                                    </div>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Sucursales</CardTitle>
                            <CardDescription>{branches.length} sucursales.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {branches.length === 0 ? (
                                <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                    Todavía no hay sucursales.
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    {branches.map((branch) => (
                                        <div
                                            key={branch.id}
                                            className="flex flex-col gap-2 rounded-lg border p-3 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <p className="font-medium">{branch.name}</p>
                                                    <Badge variant={branch.is_active ? 'default' : 'secondary'}>
                                                        {branch.is_active ? 'Activa' : 'Inactiva'}
                                                    </Badge>
                                                    <Badge variant="outline">
                                                        {branch.warehouses_count}{' '}
                                                        {branch.warehouses_count === 1 ? 'almacén' : 'almacenes'}
                                                    </Badge>
                                                </div>
                                                {(branch.address || branch.phone) && (
                                                    <p className="text-muted-foreground mt-1 text-xs">
                                                        {[branch.address, branch.phone].filter(Boolean).join(' · ')}
                                                    </p>
                                                )}
                                            </div>
                                            <Button variant="ghost" size="sm" onClick={() => startEditBranch(branch)}>
                                                <Pencil className="size-4" />
                                                <span className="sr-only">Editar</span>
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Almacenes</CardTitle>
                            <CardDescription>{warehouses.length} almacenes.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {warehouses.length === 0 ? (
                                <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                    Todavía no hay almacenes.
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    {warehouses.map((warehouse) => (
                                        <div
                                            key={warehouse.id}
                                            className="flex flex-col gap-2 rounded-lg border p-3 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="font-medium">{warehouse.name}</p>
                                                <Badge variant="outline">{warehouse.branch?.name ?? 'Sin sucursal'}</Badge>
                                                {warehouse.is_default && <Badge>Principal</Badge>}
                                                {warehouse.code && (
                                                    <Badge variant="secondary" className="font-mono">
                                                        {warehouse.code}
                                                    </Badge>
                                                )}
                                            </div>
                                            <Button variant="ghost" size="sm" onClick={() => startEditWarehouse(warehouse)}>
                                                <Pencil className="size-4" />
                                                <span className="sr-only">Editar</span>
                                            </Button>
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
