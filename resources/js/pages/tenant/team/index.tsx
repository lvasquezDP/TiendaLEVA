import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { KeyRound, Save, Trash2, UserPlus } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface RoleDefinition {
    value: string;
    label: string;
    description: string;
    can_operate_pos: boolean;
}

interface TeamMemberRow {
    id: number;
    user_id: number;
    name: string | null;
    email: string | null;
    role: string;
    role_label: string;
    is_owner: boolean;
    is_self: boolean;
    can_operate_pos: boolean;
    has_pos_pin: boolean;
    pos_pin_set_at: string | null;
    joined_at: string | null;
}

interface TeamIndexProps {
    members: TeamMemberRow[];
    roles: RoleDefinition[];
    canManageOwners: boolean;
    currentMembershipId: number | null;
}

interface TeamForm {
    [key: string]: string;
    name: string;
    email: string;
    password: string;
    role: string;
}

interface RoleForm {
    [key: string]: string;
    role: string;
}

interface PinForm {
    [key: string]: string;
    pin: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Equipo',
        href: '/app/team',
    },
];

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'medium' }).format(new Date(iso));
}

function MemberRow({ member, roles, canManageOwners }: { member: TeamMemberRow; roles: RoleDefinition[]; canManageOwners: boolean }) {
    const { data, setData, put, processing, errors } = useForm<RoleForm>({ role: member.role });
    const pinForm = useForm<PinForm>({ pin: '' });
    const [pinOpen, setPinOpen] = useState(false);
    const availableRoles = roles.filter((role) => canManageOwners || role.value !== 'owner');
    const locked = member.is_self || (member.is_owner && !canManageOwners);
    const canDelete = !member.is_self && !(member.is_owner && !canManageOwners);
    const canManagePin = member.can_operate_pos && !(member.is_owner && !canManageOwners);

    const submitRole: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('tenant.team.update', member.id), { preserveScroll: true });
    };

    const submitPin: FormEventHandler = (event) => {
        event.preventDefault();
        pinForm.put(route('tenant.team.pos-pin.update', member.id), {
            preserveScroll: true,
            onSuccess: () => {
                pinForm.reset();
                setPinOpen(false);
            },
        });
    };

    const removeMember = () => {
        if (!window.confirm(`¿Eliminar a ${member.name ?? member.email ?? 'este miembro'} del equipo?`)) {
            return;
        }

        router.delete(route('tenant.team.destroy', member.id), { preserveScroll: true });
    };

    return (
        <tr className="border-b last:border-0">
            <td className="px-3 py-3">
                <div className="flex flex-wrap items-center gap-2">
                    <p className="font-medium">{member.name ?? 'Sin nombre'}</p>
                    {member.is_self && <Badge variant="outline">Tú</Badge>}
                    {member.is_owner && <Badge>Dueño</Badge>}
                </div>
                <p className="text-muted-foreground text-xs">{member.email ?? '—'}</p>
            </td>
            <td className="px-3 py-3">{formatDate(member.joined_at)}</td>
            <td className="px-3 py-3">
                <form onSubmit={submitRole} className="flex flex-wrap items-center gap-2">
                    <select
                        value={data.role}
                        onChange={(event) => setData('role', event.target.value)}
                        disabled={processing || locked}
                        className={`${selectClassName} w-44`}
                        aria-label={`Rol de ${member.name ?? member.email ?? 'miembro'}`}
                    >
                        {availableRoles.some((role) => role.value === member.role) ? null : <option value={member.role}>{member.role_label}</option>}
                        {availableRoles.map((role) => (
                            <option key={role.value} value={role.value}>
                                {role.label}
                            </option>
                        ))}
                    </select>
                    {data.role !== member.role && !locked && (
                        <Button type="submit" size="sm" disabled={processing}>
                            <Save className="size-4" />
                            Guardar
                        </Button>
                    )}
                </form>
                <InputError message={errors.role} />
                {member.can_operate_pos && (
                    <div className="mt-2 space-y-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant={member.has_pos_pin ? 'default' : 'outline'}>{member.has_pos_pin ? 'PIN POS listo' : 'Sin PIN POS'}</Badge>
                            {canManagePin && (
                                <Button type="button" variant="ghost" size="sm" onClick={() => setPinOpen((open) => !open)}>
                                    <KeyRound className="size-4" />
                                    {member.has_pos_pin ? 'Cambiar PIN' : 'Configurar PIN'}
                                </Button>
                            )}
                        </div>
                        {pinOpen && canManagePin && (
                            <form onSubmit={submitPin} className="flex flex-wrap items-start gap-2">
                                <div>
                                    <Input
                                        type="password"
                                        inputMode="numeric"
                                        autoComplete="off"
                                        maxLength={4}
                                        value={pinForm.data.pin}
                                        onChange={(event) => pinForm.setData('pin', event.target.value.replace(/\D/g, '').slice(0, 4))}
                                        placeholder="4 dígitos"
                                        disabled={pinForm.processing}
                                        aria-label={`PIN POS de ${member.name ?? member.email ?? 'miembro'}`}
                                        className="w-28"
                                    />
                                    <InputError message={pinForm.errors.pin} />
                                </div>
                                <Button type="submit" size="sm" disabled={pinForm.processing || pinForm.data.pin.length !== 4}>
                                    <Save className="size-4" />
                                    Guardar PIN
                                </Button>
                            </form>
                        )}
                    </div>
                )}
            </td>
            <td className="px-3 py-3">
                <div className="flex justify-end">
                    {canDelete && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="text-destructive hover:text-destructive"
                            onClick={removeMember}
                            aria-label={`Eliminar a ${member.name ?? member.email ?? 'miembro'}`}
                        >
                            <Trash2 className="size-4" />
                        </Button>
                    )}
                </div>
            </td>
        </tr>
    );
}

export default function TeamIndex({ members, roles, canManageOwners }: TeamIndexProps) {
    const { errors: pageErrors } = usePage<SharedData>().props;
    const availableRoles = roles.filter((role) => canManageOwners || role.value !== 'owner');
    const { data, setData, post, processing, errors, reset } = useForm<TeamForm>({
        name: '',
        email: '',
        password: '',
        role: availableRoles[0]?.value ?? 'cashier',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('tenant.team.store'), {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Equipo" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Equipo</h1>
                    <p className="text-muted-foreground text-sm">
                        Administra quién puede entrar a esta tienda, qué módulos puede usar y su PIN POS de 4 dígitos. Los permisos se aplican en el
                        servidor y en la navegación; el PIN se sincroniza (como hash) con las terminales para desbloquear turnos.
                    </p>
                </div>

                {pageErrors?.member && (
                    <div className="border-destructive/40 bg-destructive/10 text-destructive rounded-lg border px-4 py-3 text-sm">
                        {pageErrors.member}
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-[360px_1fr]">
                    <Card>
                        <CardHeader>
                            <CardTitle>Agregar miembro</CardTitle>
                            <CardDescription>
                                Si el correo ya tiene una cuenta, se agregará con su contraseña actual. Si es nuevo, define una contraseña inicial de
                                al menos 8 caracteres.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="grid gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="team_name">Nombre</Label>
                                    <Input
                                        id="team_name"
                                        value={data.name}
                                        onChange={(event) => setData('name', event.target.value)}
                                        disabled={processing}
                                        maxLength={255}
                                        placeholder="María López"
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="team_email">Correo electrónico</Label>
                                    <Input
                                        id="team_email"
                                        type="email"
                                        value={data.email}
                                        onChange={(event) => setData('email', event.target.value)}
                                        disabled={processing}
                                        maxLength={255}
                                        placeholder="maria@tienda.com"
                                    />
                                    <InputError message={errors.email} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="team_password">Contraseña inicial</Label>
                                    <Input
                                        id="team_password"
                                        type="password"
                                        value={data.password}
                                        onChange={(event) => setData('password', event.target.value)}
                                        disabled={processing}
                                        autoComplete="new-password"
                                        placeholder="Opcional si ya tiene cuenta"
                                    />
                                    <InputError message={errors.password} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="team_role">Rol</Label>
                                    <select
                                        id="team_role"
                                        value={data.role}
                                        onChange={(event) => setData('role', event.target.value)}
                                        disabled={processing}
                                        className={selectClassName}
                                    >
                                        {availableRoles.map((role) => (
                                            <option key={role.value} value={role.value}>
                                                {role.label}
                                            </option>
                                        ))}
                                    </select>
                                    <p className="text-muted-foreground text-xs">{roles.find((role) => role.value === data.role)?.description}</p>
                                    <InputError message={errors.role} />
                                </div>

                                <Button type="submit" disabled={processing}>
                                    <UserPlus className="size-4" />
                                    Agregar al equipo
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Miembros</CardTitle>
                            <CardDescription>{members.length} personas con acceso a esta tienda.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[760px] text-sm">
                                    <thead>
                                        <tr className="text-muted-foreground border-b text-left">
                                            <th className="px-3 py-2 font-medium">Miembro</th>
                                            <th className="px-3 py-2 font-medium">Se unió</th>
                                            <th className="px-3 py-2 font-medium">Rol</th>
                                            <th className="px-3 py-2 text-right font-medium">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {members.map((member) => (
                                            <MemberRow key={member.id} member={member} roles={roles} canManageOwners={canManageOwners} />
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <div className="text-muted-foreground mt-4 grid gap-1 text-xs">
                                {roles.map((role) => (
                                    <p key={role.value}>
                                        <span className="text-foreground font-medium">{role.label}:</span> {role.description}
                                    </p>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </TenantLayout>
    );
}
