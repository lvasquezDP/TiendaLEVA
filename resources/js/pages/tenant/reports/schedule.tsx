import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CalendarClock, Pencil, Plus, Send, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface RunRow {
    id: number;
    kind: string;
    schedule_name: string | null;
    period_from: string | null;
    period_to: string | null;
    recipients_count: number;
    formats: string[];
    status: string;
    status_label: string;
    error: string | null;
    created_at: string | null;
}

interface ScheduleRow {
    id: number;
    name: string;
    enabled: boolean;
    frequency: string;
    frequency_label: string;
    weekday: number | null;
    weekday_label: string | null;
    day_of_month: number | null;
    send_time: string;
    branch_id: number | null;
    branch_name: string | null;
    include_owners: boolean;
    recipients: string[];
    content_mode: string;
    sections: string[];
    formats: string[];
    last_run: RunRow | null;
}

interface BranchOption {
    id: number;
    name: string;
}

interface Options {
    frequencies: Record<string, string>;
    weekdays: Record<string, string>;
    sections: Record<string, string>;
    formats: Record<string, string>;
}

interface OwnerInfo {
    name: string | null;
    email: string;
}

interface SchedulePageProps {
    schedules: ScheduleRow[];
    branches: BranchOption[];
    options: Options;
    owners: OwnerInfo[];
    recentRuns: RunRow[];
    timezone: string | null;
}

interface ScheduleForm {
    [key: string]: string | boolean | string[];
    name: string;
    enabled: boolean;
    frequency: string;
    weekday: string;
    day_of_month: string;
    send_time: string;
    branch_id: string;
    include_owners: boolean;
    recipients: string[];
    content_mode: string;
    sections: string[];
    formats: string[];
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        timezone: string;
    } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Reportes',
        href: '/app/reports',
    },
    {
        title: 'Reportes programados',
        href: '/app/reports/schedule',
    },
];

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

function blankForm(): ScheduleForm {
    return {
        name: '',
        enabled: true,
        frequency: 'monthly',
        weekday: '1',
        day_of_month: '1',
        send_time: '08:00',
        branch_id: '',
        include_owners: true,
        recipients: [],
        content_mode: 'all',
        sections: [],
        formats: ['csv', 'xls'],
    };
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
}

function formatDay(value: string | null): string {
    if (!value) {
        return '—';
    }

    const parts = value.split('-').map(Number);

    if (parts.length !== 3 || parts.some((part) => !Number.isFinite(part))) {
        return value;
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'medium' }).format(new Date(parts[0], parts[1] - 1, parts[2]));
}

function isValidEmail(email: string): boolean {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
}

export default function ReportScheduleIndex({ schedules, branches, options, owners, recentRuns, timezone }: SchedulePageProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const [formOpen, setFormOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [newRecipient, setNewRecipient] = useState('');
    const [recipientError, setRecipientError] = useState<string | null>(null);

    const form = useForm<ScheduleForm>(blankForm());

    const closeForm = () => {
        setFormOpen(false);
        setEditingId(null);
        setNewRecipient('');
        setRecipientError(null);
        form.clearErrors();
    };

    const openCreate = () => {
        setEditingId(null);
        setNewRecipient('');
        setRecipientError(null);
        form.setData(blankForm());
        form.clearErrors();
        setFormOpen(true);
    };

    const openEdit = (schedule: ScheduleRow) => {
        setEditingId(schedule.id);
        setNewRecipient('');
        setRecipientError(null);
        form.setData({
            name: schedule.name,
            enabled: schedule.enabled,
            frequency: schedule.frequency,
            weekday: schedule.weekday ? String(schedule.weekday) : '1',
            day_of_month: schedule.day_of_month ? String(schedule.day_of_month) : '1',
            send_time: schedule.send_time,
            branch_id: schedule.branch_id ? String(schedule.branch_id) : '',
            include_owners: schedule.include_owners,
            recipients: [...schedule.recipients],
            content_mode: schedule.content_mode,
            sections: [...schedule.sections],
            formats: [...schedule.formats],
        });
        form.clearErrors();
        setFormOpen(true);
    };

    const addRecipient = () => {
        const email = newRecipient.trim().toLowerCase();

        if (email === '') {
            return;
        }

        if (!isValidEmail(email)) {
            setRecipientError('Escribe un correo válido.');
            return;
        }

        if (form.data.recipients.includes(email)) {
            setRecipientError('Ese correo ya está en la lista.');
            return;
        }

        if (form.data.recipients.length >= 20) {
            setRecipientError('Puedes agregar como máximo 20 correos adicionales.');
            return;
        }

        form.setData('recipients', [...form.data.recipients, email]);
        setNewRecipient('');
        setRecipientError(null);
    };

    const removeRecipient = (email: string) => {
        form.setData(
            'recipients',
            form.data.recipients.filter((candidate) => candidate !== email),
        );
    };

    const toggleSection = (section: string) => {
        const exists = form.data.sections.includes(section);

        form.setData('sections', exists ? form.data.sections.filter((candidate) => candidate !== section) : [...form.data.sections, section]);
    };

    const toggleFormat = (format: string) => {
        const exists = form.data.formats.includes(format);

        if (exists && form.data.formats.length === 1) {
            return;
        }

        form.setData('formats', exists ? form.data.formats.filter((candidate) => candidate !== format) : [...form.data.formats, format]);
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            name: data.name.trim(),
            weekday: data.frequency === 'weekly' ? data.weekday : null,
            day_of_month: data.frequency === 'monthly' ? data.day_of_month : null,
            branch_id: data.branch_id || null,
            sections: data.content_mode === 'custom' ? data.sections : [],
        }));

        const onSuccess = () => {
            closeForm();
            form.reset();
        };

        if (editingId !== null) {
            form.put(route('tenant.reports.schedule.update', editingId), { preserveScroll: true, onSuccess });
        } else {
            form.post(route('tenant.reports.schedule.store'), { preserveScroll: true, onSuccess });
        }
    };

    const sendTest = (schedule: ScheduleRow) => {
        if (!window.confirm(`¿Enviar ahora un reporte de prueba de "${schedule.name}"? Se usará la configuración guardada.`)) {
            return;
        }

        router.post(route('tenant.reports.schedule.test', schedule.id), {}, { preserveScroll: true });
    };

    const removeSchedule = (schedule: ScheduleRow) => {
        if (!window.confirm(`¿Eliminar el reporte programado "${schedule.name}" y su historial de envíos?`)) {
            return;
        }

        router.delete(route('tenant.reports.schedule.destroy', schedule.id), { preserveScroll: true });
    };

    const describeFrequency = (schedule: ScheduleRow): string => {
        if (schedule.frequency === 'daily') {
            return `Diario a las ${schedule.send_time}`;
        }

        if (schedule.frequency === 'weekly') {
            return `${schedule.weekday_label ?? 'Semanal'} a las ${schedule.send_time}`;
        }

        return `Día ${schedule.day_of_month ?? 1} de cada mes a las ${schedule.send_time}`;
    };

    const activeTimezone = timezone ?? tenant?.timezone ?? 'UTC';
    const ownerEmails = owners.map((owner) => owner.email).filter(Boolean);
    const recipientFieldError =
        Object.entries(form.errors).find(([key]) => key.startsWith('recipients.'))?.[1] ?? undefined;

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Reportes programados" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <Button asChild variant="ghost" size="sm" className="mb-2 -ml-2">
                            <Link href={route('tenant.reports.index')}>
                                <ArrowLeft className="size-4" />
                                Reportes
                            </Link>
                        </Button>
                        <h1 className="flex items-center gap-2 text-2xl font-semibold tracking-tight">
                            <CalendarClock className="size-6 text-emerald-500" />
                            Reportes programados
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            Envía reportes automáticamente por correo. Puedes crear varios programas por tienda; los horarios se interpretan
                            en la zona horaria <span className="font-medium">{activeTimezone}</span>.
                        </p>
                    </div>
                    <Button data-testid="schedule-new" onClick={openCreate}>
                        <Plus className="size-4" />
                        Nuevo reporte
                    </Button>
                </div>

                {formOpen && (
                    <Card data-testid="schedule-form">
                        <CardHeader>
                            <CardTitle>{editingId === null ? 'Nuevo reporte programado' : 'Editar reporte programado'}</CardTitle>
                            <CardDescription>
                                Diario envía el día anterior; semanal envía la semana anterior de lunes a domingo; mensual envía el mes
                                anterior.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="space-y-5">
                                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                                    <div className="grid gap-2 md:col-span-2">
                                        <Label htmlFor="schedule_name">Nombre</Label>
                                        <Input
                                            id="schedule_name"
                                            data-testid="schedule-name"
                                            value={form.data.name}
                                            onChange={(event) => form.setData('name', event.target.value)}
                                            maxLength={100}
                                            placeholder="Ej. Mensual dueño"
                                            disabled={form.processing}
                                        />
                                        <InputError message={form.errors.name} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="schedule_frequency">Frecuencia</Label>
                                        <select
                                            id="schedule_frequency"
                                            data-testid="schedule-frequency"
                                            value={form.data.frequency}
                                            onChange={(event) => form.setData('frequency', event.target.value)}
                                            className={selectClassName}
                                            disabled={form.processing}
                                        >
                                            {Object.entries(options.frequencies).map(([value, label]) => (
                                                <option key={value} value={value}>
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={form.errors.frequency} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="schedule_send_time">Hora de envío</Label>
                                        <Input
                                            id="schedule_send_time"
                                            data-testid="schedule-send-time"
                                            type="time"
                                            value={form.data.send_time}
                                            onChange={(event) => form.setData('send_time', event.target.value)}
                                            disabled={form.processing}
                                        />
                                        <InputError message={form.errors.send_time} />
                                    </div>

                                    {form.data.frequency === 'weekly' && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="schedule_weekday">Día de la semana</Label>
                                            <select
                                                id="schedule_weekday"
                                                data-testid="schedule-weekday"
                                                value={form.data.weekday}
                                                onChange={(event) => form.setData('weekday', event.target.value)}
                                                className={selectClassName}
                                                disabled={form.processing}
                                            >
                                                {Object.entries(options.weekdays).map(([value, label]) => (
                                                    <option key={value} value={value}>
                                                        {label}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError message={form.errors.weekday} />
                                        </div>
                                    )}

                                    {form.data.frequency === 'monthly' && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="schedule_day_of_month">Día del mes</Label>
                                            <Input
                                                id="schedule_day_of_month"
                                                data-testid="schedule-day-of-month"
                                                type="number"
                                                min={1}
                                                max={28}
                                                value={form.data.day_of_month}
                                                onChange={(event) => form.setData('day_of_month', event.target.value)}
                                                disabled={form.processing}
                                            />
                                            <InputError message={form.errors.day_of_month} />
                                        </div>
                                    )}

                                    <div className="grid gap-2">
                                        <Label htmlFor="schedule_branch">Sucursal</Label>
                                        <select
                                            id="schedule_branch"
                                            data-testid="schedule-branch"
                                            value={form.data.branch_id}
                                            onChange={(event) => form.setData('branch_id', event.target.value)}
                                            className={selectClassName}
                                            disabled={form.processing}
                                        >
                                            <option value="">Todas las sucursales</option>
                                            {branches.map((branch) => (
                                                <option key={branch.id} value={String(branch.id)}>
                                                    {branch.name}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={form.errors.branch_id} />
                                    </div>

                                    <div className="flex items-end">
                                        <label className="flex h-9 items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                data-testid="schedule-enabled"
                                                checked={form.data.enabled}
                                                onChange={(event) => form.setData('enabled', event.target.checked)}
                                                disabled={form.processing}
                                                className="border-input size-4 rounded"
                                            />
                                            Activo
                                        </label>
                                    </div>
                                </div>

                                <div className="space-y-3 rounded-xl border p-4">
                                    <div>
                                        <h3 className="font-medium">Destinatarios</h3>
                                        <p className="text-muted-foreground text-xs">
                                            Puedes enviar a los dueños actuales y/o agregar correos adicionales.
                                        </p>
                                    </div>

                                    <label className="flex items-start gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            data-testid="schedule-include-owners"
                                            checked={form.data.include_owners}
                                            onChange={(event) => form.setData('include_owners', event.target.checked)}
                                            disabled={form.processing}
                                            className="border-input mt-0.5 size-4 rounded"
                                        />
                                        <span>
                                            Enviar a dueños de la tienda
                                            <span className="text-muted-foreground block text-xs">
                                                {ownerEmails.length > 0
                                                    ? `Dueños actuales: ${ownerEmails.join(', ')}`
                                                    : 'La tienda no tiene dueños con correo registrado.'}
                                            </span>
                                        </span>
                                    </label>

                                    <div className="grid gap-2">
                                        <Label htmlFor="schedule_new_recipient">Correos adicionales</Label>
                                        <div className="flex flex-wrap gap-2">
                                            <Input
                                                id="schedule_new_recipient"
                                                data-testid="schedule-recipient-input"
                                                type="email"
                                                value={newRecipient}
                                                onChange={(event) => {
                                                    setNewRecipient(event.target.value);
                                                    setRecipientError(null);
                                                }}
                                                onKeyDown={(event) => {
                                                    if (event.key === 'Enter') {
                                                        event.preventDefault();
                                                        addRecipient();
                                                    }
                                                }}
                                                placeholder="contador@ejemplo.com"
                                                disabled={form.processing}
                                                className="min-w-56 flex-1"
                                            />
                                            <Button type="button" variant="outline" onClick={addRecipient} disabled={form.processing}>
                                                <Plus className="size-4" />
                                                Agregar
                                            </Button>
                                        </div>
                                        {recipientError && <p className="text-destructive text-xs">{recipientError}</p>}
                                        <InputError message={form.errors.recipients ?? recipientFieldError} />
                                        {form.data.recipients.length > 0 && (
                                            <div className="flex flex-wrap gap-2">
                                                {form.data.recipients.map((email) => (
                                                    <span
                                                        key={email}
                                                        className="bg-muted inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs"
                                                    >
                                                        {email}
                                                        <button
                                                            type="button"
                                                            onClick={() => removeRecipient(email)}
                                                            className="text-muted-foreground hover:text-destructive"
                                                            aria-label={`Quitar ${email}`}
                                                        >
                                                            ×
                                                        </button>
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                </div>

                                <div className="grid gap-4 lg:grid-cols-2">
                                    <div className="space-y-3 rounded-xl border p-4">
                                        <div>
                                            <h3 className="font-medium">Contenido</h3>
                                            <p className="text-muted-foreground text-xs">
                                                Elige todas las secciones o un reporte personalizado que se repetirá en cada envío.
                                            </p>
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="schedule_content_mode">Tipo de contenido</Label>
                                            <select
                                                id="schedule_content_mode"
                                                data-testid="schedule-content-mode"
                                                value={form.data.content_mode}
                                                onChange={(event) => form.setData('content_mode', event.target.value)}
                                                className={selectClassName}
                                                disabled={form.processing}
                                            >
                                                <option value="all">Reporte completo (todas las secciones)</option>
                                                <option value="custom">Personalizado (elegir secciones)</option>
                                            </select>
                                        </div>

                                        {form.data.content_mode === 'custom' && (
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {Object.entries(options.sections).map(([value, label]) => (
                                                    <label key={value} className="flex items-center gap-2 text-sm">
                                                        <input
                                                            type="checkbox"
                                                            data-testid={`schedule-section-${value}`}
                                                            checked={form.data.sections.includes(value)}
                                                            onChange={() => toggleSection(value)}
                                                            disabled={form.processing}
                                                            className="border-input size-4 rounded"
                                                        />
                                                        {label}
                                                    </label>
                                                ))}
                                            </div>
                                        )}
                                        <InputError message={form.errors.sections} />
                                    </div>

                                    <div className="space-y-3 rounded-xl border p-4">
                                        <div>
                                            <h3 className="font-medium">Formatos</h3>
                                            <p className="text-muted-foreground text-xs">
                                                Excel genera un libro con una hoja por sección; CSV genera un archivo por sección.
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-4">
                                            {Object.entries(options.formats).map(([value, label]) => (
                                                <label key={value} className="flex items-center gap-2 text-sm">
                                                    <input
                                                        type="checkbox"
                                                        data-testid={`schedule-format-${value}`}
                                                        checked={form.data.formats.includes(value)}
                                                        onChange={() => toggleFormat(value)}
                                                        disabled={form.processing || (form.data.formats.length === 1 && form.data.formats.includes(value))}
                                                        className="border-input size-4 rounded disabled:opacity-60"
                                                    />
                                                    {label}
                                                </label>
                                            ))}
                                        </div>
                                        <InputError message={form.errors.formats} />
                                    </div>
                                </div>

                                <div className="flex flex-wrap justify-end gap-2">
                                    <Button type="button" variant="outline" onClick={closeForm} disabled={form.processing}>
                                        Cancelar
                                    </Button>
                                    <Button type="submit" data-testid="schedule-save" disabled={form.processing}>
                                        {form.processing ? 'Guardando…' : editingId === null ? 'Crear reporte' : 'Guardar cambios'}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                {schedules.length === 0 ? (
                    <Card>
                        <CardContent className="text-muted-foreground p-8 text-center text-sm">
                            Aún no hay reportes programados. Crea uno para enviar ventas, caja, inventario o compras por correo.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4">
                        {schedules.map((schedule) => (
                            <Card key={schedule.id} data-testid={`schedule-card-${schedule.id}`}>
                                <CardHeader>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <CardTitle className="text-lg">{schedule.name}</CardTitle>
                                                <Badge variant={schedule.enabled ? 'default' : 'secondary'}>
                                                    {schedule.enabled ? 'Activo' : 'Inactivo'}
                                                </Badge>
                                            </div>
                                            <CardDescription>
                                                {describeFrequency(schedule)}
                                                {schedule.branch_name ? ` · ${schedule.branch_name}` : ' · Todas las sucursales'}
                                            </CardDescription>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <Button variant="outline" size="sm" onClick={() => sendTest(schedule)}>
                                                <Send className="size-4" />
                                                Enviar prueba
                                            </Button>
                                            <Button variant="outline" size="sm" onClick={() => openEdit(schedule)}>
                                                <Pencil className="size-4" />
                                                Editar
                                            </Button>
                                            <Button variant="outline" size="sm" onClick={() => removeSchedule(schedule)}>
                                                <Trash2 className="size-4" />
                                                Eliminar
                                            </Button>
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent className="grid gap-4 text-sm lg:grid-cols-3">
                                    <div>
                                        <p className="text-muted-foreground text-xs uppercase">Destinatarios</p>
                                        <p className="mt-1">
                                            {schedule.include_owners ? 'Dueños actuales' : 'Dueños no incluidos'}
                                        </p>
                                        {schedule.recipients.length > 0 ? (
                                            <p className="text-muted-foreground mt-1 text-xs break-all">{schedule.recipients.join(', ')}</p>
                                        ) : (
                                            !schedule.include_owners && <p className="text-muted-foreground mt-1 text-xs">Sin correos adicionales</p>
                                        )}
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground text-xs uppercase">Contenido y formato</p>
                                        <p className="mt-1">
                                            {schedule.content_mode === 'all'
                                                ? 'Reporte completo'
                                                : schedule.sections.map((section) => options.sections[section] ?? section).join(', ') || 'Personalizado'}
                                        </p>
                                        <p className="text-muted-foreground mt-1 text-xs">
                                            {schedule.formats.map((format) => options.formats[format] ?? format).join(' · ')}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground text-xs uppercase">Último envío</p>
                                        {schedule.last_run ? (
                                            <div className="mt-1 space-y-1">
                                                <Badge variant={schedule.last_run.status === 'failed' ? 'destructive' : 'secondary'}>
                                                    {schedule.last_run.status_label}
                                                </Badge>
                                                <p className="text-muted-foreground text-xs">
                                                    {formatDay(schedule.last_run.period_from)} a {formatDay(schedule.last_run.period_to)} ·{' '}
                                                    {schedule.last_run.recipients_count}{' '}
                                                    {schedule.last_run.recipients_count === 1 ? 'destinatario' : 'destinatarios'}
                                                </p>
                                                {schedule.last_run.error && (
                                                    <p className="text-destructive text-xs">{schedule.last_run.error}</p>
                                                )}
                                            </div>
                                        ) : (
                                            <p className="text-muted-foreground mt-1 text-xs">Aún sin envíos</p>
                                        )}
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>Últimos envíos</CardTitle>
                        <CardDescription>Historial reciente de reportes programados y envíos de prueba de esta tienda.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {recentRuns.length === 0 ? (
                            <p className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                                Todavía no hay envíos registrados.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[760px] text-sm">
                                    <thead>
                                        <tr className="text-muted-foreground border-b text-left">
                                            <th className="px-3 py-2 font-medium">Reporte</th>
                                            <th className="px-3 py-2 font-medium">Tipo</th>
                                            <th className="px-3 py-2 font-medium">Periodo</th>
                                            <th className="px-3 py-2 text-right font-medium">Destinatarios</th>
                                            <th className="px-3 py-2 font-medium">Estado</th>
                                            <th className="px-3 py-2 font-medium">Registrado</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {recentRuns.map((run) => (
                                            <tr key={run.id} className="border-b last:border-0">
                                                <td className="px-3 py-2 font-medium">{run.schedule_name ?? '—'}</td>
                                                <td className="px-3 py-2">{run.kind === 'test' ? 'Prueba' : 'Programado'}</td>
                                                <td className="px-3 py-2">
                                                    {formatDay(run.period_from)} a {formatDay(run.period_to)}
                                                </td>
                                                <td className="px-3 py-2 text-right">{run.recipients_count}</td>
                                                <td className="px-3 py-2">
                                                    <Badge variant={run.status === 'failed' ? 'destructive' : 'secondary'}>
                                                        {run.status_label}
                                                    </Badge>
                                                </td>
                                                <td className="px-3 py-2">{formatDateTime(run.created_at)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
