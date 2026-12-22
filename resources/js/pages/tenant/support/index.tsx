import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { formatSupportBytes, formatSupportRelative, supportStatusVariant, type SupportConversationSummary } from '@/lib/support';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { echo } from '@laravel/echo-react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, MessageCircle, Paperclip, Plus, Send } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface SupportIndexProps {
    conversations: SupportConversationSummary[];
    categories: Record<string, string>;
    aiEnabled: boolean;
    maxAttachments: number;
    maxFileSizeKb: number;
}

interface SupportSharedData extends SharedData {
    tenant?: {
        id: number;
        name: string;
        slug: string;
    } | null;
}

interface ConversationForm {
    [key: string]: string | File[];
    subject: string;
    category: string;
    body: string;
    attachments: File[];
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Soporte',
        href: '/app/support',
    },
];

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

export default function SupportIndex({ conversations, categories, aiEnabled, maxAttachments, maxFileSizeKb }: SupportIndexProps) {
    const { tenant } = usePage<SupportSharedData>().props;
    const [showForm, setShowForm] = useState(conversations.length === 0);
    const [fileInputKey, setFileInputKey] = useState(0);
    const [clientError, setClientError] = useState<string | null>(null);

    const form = useForm<ConversationForm>({
        subject: '',
        category: 'general',
        body: '',
        attachments: [],
    });

    useEffect(() => {
        if (!tenant?.id) {
            return;
        }

        const echoInstance = echo();
        const channel = echoInstance.private(`support.tenant.${tenant.id}`);
        const handler = () => {
            router.reload({
                only: ['conversations', 'supportUnreadCount'],
            });
        };

        channel.listen('.support.conversation.updated', handler);

        return () => {
            channel.stopListening('.support.conversation.updated', handler);
        };
    }, [tenant?.id]);

    const closeForm = () => {
        setShowForm(false);
        setClientError(null);
        form.clearErrors();
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (form.data.body.trim() === '' && form.data.attachments.length === 0) {
            setClientError('Escribe tu consulta o adjunta un archivo.');

            return;
        }

        setClientError(null);

        form.transform((data) => ({
            ...data,
            subject: data.subject.trim(),
            body: data.body.trim(),
        }));

        form.post(route('tenant.support.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setFileInputKey((key) => key + 1);
                setShowForm(false);
            },
        });
    };

    const removeAttachment = (index: number) => {
        form.setData(
            'attachments',
            form.data.attachments.filter((_, candidate) => candidate !== index),
        );
        setFileInputKey((key) => key + 1);
    };

    const attachmentError =
        form.errors.attachments ??
        Object.entries(form.errors as Record<string, string | undefined>).find(([key]) => key.startsWith('attachments.'))?.[1];

    const maxMb = Math.round((maxFileSizeKb / 1024) * 10) / 10;

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Soporte" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-semibold tracking-tight">
                            <MessageCircle className="size-6 text-emerald-500" />
                            Soporte
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            {aiEnabled
                                ? 'El Asistente IA responde primero. Si hace falta, una persona del equipo de TiendaLEVA te atenderá por aquí.'
                                : 'Cuéntanos qué necesitas y nuestro equipo te responderá por aquí.'}
                        </p>
                    </div>
                    <Button data-testid="support-new" onClick={() => setShowForm(true)} disabled={showForm}>
                        <Plus className="size-4" />
                        Nueva consulta
                    </Button>
                </div>

                {showForm && (
                    <Card data-testid="support-form">
                        <CardHeader>
                            <CardTitle>Nueva consulta</CardTitle>
                            <CardDescription>
                                Describe tu duda o problema con el mayor detalle posible. Puedes adjuntar capturas o documentos.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="space-y-4">
                                <div className="grid gap-4 md:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="support_subject">Asunto</Label>
                                        <Input
                                            id="support_subject"
                                            data-testid="support-subject"
                                            value={form.data.subject}
                                            onChange={(event) => form.setData('subject', event.target.value)}
                                            maxLength={150}
                                            placeholder="Ej. No puedo cerrar la caja"
                                            disabled={form.processing}
                                        />
                                        <InputError message={form.errors.subject} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="support_category">Categoría</Label>
                                        <select
                                            id="support_category"
                                            data-testid="support-category"
                                            value={form.data.category}
                                            onChange={(event) => form.setData('category', event.target.value)}
                                            className={selectClassName}
                                            disabled={form.processing}
                                        >
                                            {Object.entries(categories).map(([value, label]) => (
                                                <option key={value} value={value}>
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={form.errors.category} />
                                    </div>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="support_body">Mensaje</Label>
                                    <textarea
                                        id="support_body"
                                        data-testid="support-body"
                                        value={form.data.body}
                                        onChange={(event) => form.setData('body', event.target.value)}
                                        maxLength={4000}
                                        rows={5}
                                        placeholder="Escribe tu consulta..."
                                        disabled={form.processing}
                                        className="border-input bg-background ring-offset-background focus-visible:ring-ring flex w-full rounded-md border px-3 py-2 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                    />
                                    <InputError message={clientError ?? form.errors.body} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="support_attachments">Adjuntos (opcional)</Label>
                                    <Input
                                        key={fileInputKey}
                                        id="support_attachments"
                                        data-testid="support-attachments"
                                        type="file"
                                        multiple
                                        accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                                        onChange={(event) => form.setData('attachments', Array.from(event.target.files ?? []))}
                                        disabled={form.processing}
                                    />
                                    <p className="text-muted-foreground text-xs">
                                        Hasta {maxAttachments} archivos de {maxMb} MB cada uno (JPG, PNG, WebP o PDF).
                                    </p>
                                    {form.data.attachments.length > 0 && (
                                        <div className="flex flex-wrap gap-2">
                                            {form.data.attachments.map((file, index) => (
                                                <span key={`${file.name}-${index}`} className="bg-muted inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs">
                                                    <Paperclip className="size-3" />
                                                    {file.name} ({formatSupportBytes(file.size)})
                                                    <button
                                                        type="button"
                                                        onClick={() => removeAttachment(index)}
                                                        className="text-muted-foreground hover:text-destructive"
                                                        aria-label={`Quitar ${file.name}`}
                                                    >
                                                        ×
                                                    </button>
                                                </span>
                                            ))}
                                        </div>
                                    )}
                                    <InputError message={attachmentError} />
                                </div>

                                <div className="flex flex-wrap justify-end gap-2">
                                    <Button type="button" variant="outline" onClick={closeForm} disabled={form.processing}>
                                        Cancelar
                                    </Button>
                                    <Button type="submit" data-testid="support-submit" disabled={form.processing}>
                                        <Send className="size-4" />
                                        {form.processing ? 'Enviando…' : 'Enviar consulta'}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                {conversations.length === 0 ? (
                    <Card>
                        <CardContent className="text-muted-foreground p-8 text-center text-sm">
                            Aún no tienes consultas de soporte. Abre una nueva para recibir ayuda del asistente o del equipo.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-3">
                        {conversations.map((conversation) => (
                            <Link
                                key={conversation.id}
                                href={route('tenant.support.show', conversation.id)}
                                data-testid={`support-conversation-${conversation.id}`}
                                className="group block"
                            >
                                <Card className="transition-colors hover:border-emerald-500/50">
                                    <CardContent className="flex flex-col gap-3 p-4 sm:flex-row sm:items-start sm:justify-between">
                                        <div className="min-w-0 flex-1 space-y-1.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="font-semibold">{conversation.subject}</p>
                                                <Badge variant={supportStatusVariant(conversation.status)}>{conversation.status_label}</Badge>
                                                {conversation.unread_count > 0 && (
                                                    <Badge variant="destructive">
                                                        {conversation.unread_count} sin leer
                                                    </Badge>
                                                )}
                                            </div>
                                            <p className="text-muted-foreground text-sm">
                                                {conversation.last_message_preview || 'Sin mensajes aún'}
                                            </p>
                                            <p className="text-muted-foreground flex flex-wrap items-center gap-2 text-xs">
                                                <span>{conversation.category_label}</span>
                                                <span>·</span>
                                                <span>{formatSupportRelative(conversation.last_message_at)}</span>
                                                {conversation.assigned_to_name && (
                                                    <>
                                                        <span>·</span>
                                                        <span>Atendida por {conversation.assigned_to_name}</span>
                                                    </>
                                                )}
                                            </p>
                                        </div>
                                        <span className="text-muted-foreground group-hover:text-foreground inline-flex items-center gap-1 text-xs font-medium">
                                            Abrir
                                            <ArrowRight className="size-3.5" />
                                        </span>
                                    </CardContent>
                                </Card>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </TenantLayout>
    );
}
