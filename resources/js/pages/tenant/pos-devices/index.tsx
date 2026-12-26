import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, Plus, Tablet, XCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

interface PosDeviceRow {
    id: number;
    uuid: string;
    name: string;
    status: string;
    status_label: string;
    branch: { id: number; name: string } | null;
    warehouse: { id: number; name: string } | null;
    pairing_expires_at: string | null;
    paired_at: string | null;
    last_seen_at: string | null;
}

interface BranchOption {
    id: number;
    name: string;
}

interface WarehouseOption {
    id: number;
    name: string;
    branch_id: number | null;
}

interface PosDevicesIndexProps {
    devices: PosDeviceRow[];
    branches: BranchOption[];
    warehouses: WarehouseOption[];
    pairingCode: string | null;
    pairingDeviceId: number | null;
    pairingCodeTtlMinutes: number;
}

interface PosDeviceForm {
    [key: string]: string;
    name: string;
    branch_id: string;
    warehouse_id: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Terminales POS',
        href: '/app/pos-devices',
    },
];

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

function statusVariant(status: string): 'default' | 'secondary' | 'outline' | 'destructive' {
    switch (status) {
        case 'paired':
            return 'default';
        case 'revoked':
            return 'destructive';
        default:
            return 'secondary';
    }
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(iso));
}

export default function PosDevicesIndex({
    devices,
    branches,
    warehouses,
    pairingCode,
    pairingDeviceId,
    pairingCodeTtlMinutes,
}: PosDevicesIndexProps) {
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    const showLocationPickers = showLocations && (branches.length > 1 || warehouses.length > 1);
    const firstBranchId = branches[0] ? String(branches[0].id) : '';
    const firstWarehouseId = warehouses.find((warehouse) => String(warehouse.branch_id) === firstBranchId);

    const form = useForm<PosDeviceForm>({
        name: '',
        branch_id: firstBranchId,
        warehouse_id: firstWarehouseId ? String(firstWarehouseId.id) : '',
    });

    const branchWarehouses = warehouses.filter((warehouse) => String(warehouse.branch_id) === form.data.branch_id);

    const changeBranch = (branchId: string) => {
        const nextWarehouse = warehouses.find((warehouse) => String(warehouse.branch_id) === branchId);

        form.setData({
            ...form.data,
            branch_id: branchId,
            warehouse_id: nextWarehouse ? String(nextWarehouse.id) : '',
        });
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        form.post(route('tenant.pos-devices.store'), {
            preserveScroll: true,
            onSuccess: () => form.reset('name'),
        });
    };

    const generatePairingCode = (device: PosDeviceRow) => {
        const message =
            device.status === 'paired'
                ? '¿Generar un nuevo código de emparejamiento? El token actual de esta terminal dejará de funcionar.'
                : '¿Generar un nuevo código de emparejamiento?';

        if (!window.confirm(message)) {
            return;
        }

        router.post(route('tenant.pos-devices.pairing-code', device.id), {}, { preserveScroll: true });
    };

    const revoke = (device: PosDeviceRow) => {
        if (!window.confirm(`¿Revocar la terminal "${device.name}"? El token actual dejará de funcionar.`)) {
            return;
        }

        router.post(route('tenant.pos-devices.revoke', device.id), {}, { preserveScroll: true });
    };

    const pairingDevice = devices.find((device) => device.id === pairingDeviceId);

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Terminales POS" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Terminales POS</h1>
                    <p className="text-muted-foreground text-sm">
                        {showLocations
                            ? 'Empareja cada terminal con un almacén para que la PWA del POS pueda sincronizar catálogo, stock y ventas.'
                            : 'Empareja cada terminal para que la PWA del POS pueda sincronizar catálogo, stock y ventas.'}
                    </p>
                </div>

                {pairingCode && (
                    <Card className="border-emerald-500/40">
                        <CardContent className="flex flex-col gap-2 py-4">
                            <p className="font-medium">
                                Código de emparejamiento{pairingDevice ? ` para "${pairingDevice.name}"` : ''}
                            </p>
                            <p className="font-mono text-3xl font-semibold tracking-[0.25em]">{pairingCode}</p>
                            <p className="text-muted-foreground text-sm">
                                Válido por {pairingCodeTtlMinutes} minutos y de un solo uso. Ingrésalo en la terminal POS para
                                vincularla. Este código no se volverá a mostrar.
                            </p>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-4 lg:grid-cols-3">
                    <Card className="lg:col-span-1">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Plus className="size-4" />
                                Nueva terminal
                            </CardTitle>
                            <CardDescription>Se le asignará un código de emparejamiento al crearla.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="grid gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="device_name">Nombre</Label>
                                    <Input
                                        id="device_name"
                                        value={form.data.name}
                                        onChange={(event) => form.setData('name', event.target.value)}
                                        disabled={form.processing}
                                        maxLength={120}
                                        placeholder="Caja 1"
                                    />
                                    <InputError message={form.errors.name} />
                                </div>

                                {showLocationPickers && (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="device_branch">Sucursal</Label>
                                            <select
                                                id="device_branch"
                                                value={form.data.branch_id}
                                                onChange={(event) => changeBranch(event.target.value)}
                                                disabled={form.processing}
                                                className={selectClassName}
                                            >
                                                <option value="">Selecciona una sucursal</option>
                                                {branches.map((branch) => (
                                                    <option key={branch.id} value={String(branch.id)}>
                                                        {branch.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError message={form.errors.branch_id} />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="device_warehouse">Almacén</Label>
                                            <select
                                                id="device_warehouse"
                                                value={form.data.warehouse_id}
                                                onChange={(event) => form.setData('warehouse_id', event.target.value)}
                                                disabled={form.processing}
                                                className={selectClassName}
                                            >
                                                <option value="">Selecciona un almacén</option>
                                                {branchWarehouses.map((warehouse) => (
                                                    <option key={warehouse.id} value={String(warehouse.id)}>
                                                        {warehouse.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError message={form.errors.warehouse_id} />
                                        </div>
                                    </>
                                )}

                                <Button type="submit" disabled={form.processing}>
                                    <Tablet className="size-4" />
                                    {form.processing ? 'Creando...' : 'Crear terminal'}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle>Terminales registradas</CardTitle>
                            <CardDescription>{devices.length} terminales configuradas en esta tienda.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className={`w-full ${showLocations ? 'min-w-[760px]' : 'min-w-[620px]'} text-sm`}>
                                    <thead>
                                        <tr className="text-muted-foreground border-b text-left">
                                            <th className="px-3 py-2 font-medium">Terminal</th>
                                            {showLocations && <th className="px-3 py-2 font-medium">Sucursal / almacén</th>}
                                            <th className="px-3 py-2 font-medium">Estado</th>
                                            <th className="px-3 py-2 font-medium">Último uso</th>
                                            <th className="px-3 py-2 text-right font-medium">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {devices.map((device) => (
                                            <tr key={device.id} className="hover:bg-muted/40 border-b last:border-0">
                                                <td className="px-3 py-3">
                                                    <p className="font-medium">{device.name}</p>
                                                    <p className="text-muted-foreground font-mono text-xs">{device.uuid}</p>
                                                </td>
                                                {showLocations && (
                                                    <td className="px-3 py-3">
                                                        <p>{device.branch?.name ?? '—'}</p>
                                                        <p className="text-muted-foreground text-xs">{device.warehouse?.name ?? '—'}</p>
                                                    </td>
                                                )}
                                                <td className="px-3 py-3">
                                                    <Badge variant={statusVariant(device.status)}>{device.status_label}</Badge>
                                                    {device.status === 'pending' && device.pairing_expires_at && (
                                                        <p className="text-muted-foreground mt-1 text-xs">
                                                            Código vence {formatDateTime(device.pairing_expires_at)}
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-3 py-3">{formatDateTime(device.last_seen_at)}</td>
                                                <td className="px-3 py-3">
                                                    <div className="flex flex-wrap justify-end gap-2">
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() => generatePairingCode(device)}
                                                        >
                                                            <KeyRound className="size-4" />
                                                            Generar código
                                                        </Button>
                                                        {device.status !== 'revoked' && (
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() => revoke(device)}
                                                            >
                                                                <XCircle className="size-4" />
                                                                Revocar
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {devices.length === 0 && (
                                <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                    Todavía no hay terminales POS registradas.
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </TenantLayout>
    );
}
