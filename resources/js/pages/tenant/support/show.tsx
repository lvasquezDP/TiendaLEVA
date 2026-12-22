import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import {
    formatSupportBytes,
    formatSupportDate,
    markSupportConversationRead,
    supportStatusVariant,
    type SupportConversationSummary,
    type SupportConversationUpdatedPayload,
    type SupportMessagePayload,
    type SupportPresenceMember,
} from '@/lib/support';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { echo } from '@laravel/echo-react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Bot, Headphones, Paperclip, Send, User } from 'lucide-react';
import { FormEventHandler, useEffect, useRef, useState } from 'react';

interface SupportShowProps {
    conversation: SupportConversationSummary;
    messages: SupportMessagePayload[];
    aiEnabled: boolean;
    maxAttachments: number;
    maxFileSizeKb: number;
    currentUserId: number | null;
}

interface SupportSharedData extends SharedData {
    tenant?: {
        id: number;
        name: string;
        slug: string;
    } | null;
}

interface ReplyForm {
    [key: string]: string | File[];
    body: string;
    attachments: File[];
}

export default function SupportShow({ conversation, messages, aiEnabled, maxAttachments, maxFileSizeKb }: SupportShowProps) {
    const { tenant } = usePage<SupportSharedData>().props;
    const [conversationState, setConversationState] = useState(conversation);
    const [threadMessages, setThreadMessages] = useState<SupportMessagePayload[]>(messages);
    const [onlineMembers, setOnlineMembers] = useState<SupportPresenceMember[]>([]);
    const [fileInputKey, setFileInputKey] = useState(0);
    const [clientError, setClientError] = useState<string | null>(null);
    const endRef = useRef<HTMLDivElement | null>(null);

    const form = useForm<ReplyForm>({
        body: '',
        attachments: [],
    });

    useEffect(() => {
        setConversationState(conversation);
    }, [conversation]);

    useEffect(() => {
        setThreadMessages(messages);
    }, [messages]);

    useEffect(() => {
        endRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }, [threadMessages.length]);

    useEffect(() => {
        const markRead = () => {
            void markSupportConversationRead(route('tenant.support.read', conversation.id));
        };

        markRead();

        if (!tenant?.id) {
            return;
        }

        const echoInstance = echo();
        const channelName = `support.conversation.${conversation.id}`;
        const presenceChannel = echoInstance.join(channelName);

        presenceChannel.here((members: SupportPresenceMember[]) => setOnlineMembers(Array.isArray(members) ? members : []));
        presenceChannel.joining((member: SupportPresenceMember) => {
            setOnlineMembers((current) => [...current.filter((candidate) => candidate.id !== member.id), member]);
        });
        presenceChannel.leaving((member: SupportPresenceMember) => {
            setOnlineMembers((current) => current.filter((candidate) => candidate.id !== member.id));
        });

        const messageHandler = (payload: { conversation_id: number; message?: SupportMessagePayload }) => {
            if (payload.conversation_id !== conversation.id || !payload.message) {
                return;
            }

            const incoming = payload.message;

            setThreadMessages((current) => {
                if (current.some((message) => message.id === incoming.id)) {
                    return current;
                }

                return [...current, incoming].sort((a, b) => a.id - b.id);
            });

            if (incoming.sender_type !== 'tenant') {
                markRead();
            }
        };

        presenceChannel.listen('.support.message.sent', messageHandler);

        const tenantChannel = echoInstance.private(`support.tenant.${tenant.id}`);
        const conversationHandler = (payload: SupportConversationUpdatedPayload) => {
            if (payload.conversation_id !== conversation.id) {
                return;
            }

            setConversationState(payload.conversation);
        };

        tenantChannel.listen('.support.conversation.updated', conversationHandler);

        return () => {
            presenceChannel.stopListening('.support.message.sent', messageHandler);
            tenantChannel.stopListening('.support.conversation.updated', conversationHandler);
            echoInstance.leave(channelName);
        };
    }, [conversation.id, tenant?.id]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (form.data.body.trim() === '' && form.data.attachments.length === 0) {
            setClientError('Escribe un mensaje o adjunta un archivo.');

            return;
        }

        setClientError(null);

        form.transform((data) => ({
            ...data,
            body: data.body.trim(),
        }));

        form.post(route('tenant.support.reply', conversation.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setFileInputKey((key) => key + 1);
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

    const supportOnline = onlineMembers.some((member) => member.type === 'platform');
    const onlineNames = onlineMembers.map((member) => member.name).filter(Boolean);
    const maxMb = Math.round((maxFileSizeKb / 1024) * 10) / 10;

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Panel',
            href: '/app',
        },
        {
            title: 'Soporte',
            href: '/app/support',
        },
        {
            title: conversationState.subject,
            href: `/app/support/${conversationState.id}`,
        },
    ];

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title={`Soporte · ${conversationState.subject}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0">
                        <Button asChild variant="ghost" size="sm" className="mb-2 -ml-2">
                            <Link href={route('tenant.support.index')}>
                                <ArrowLeft className="size-4" />
                                Volver a soporte
                            </Link>
                        </Button>
                        <h1 className="text-2xl font-semibold tracking-tight break-words">{conversationState.subject}</h1>
                        <div className="mt-1 flex flex-wrap items-center gap-2 text-sm">
                            <Badge variant={supportStatusVariant(conversationState.status)}>{conversationState.status_label}</Badge>
                            <span className="text-muted-foreground">{conversationState.category_label}</span>
                            {conversationState.assigned_to_name && (
                                <>
                                    <span className="text-muted-foreground">·</span>
                                    <span className="text-muted-foreground">Atendida por {conversationState.assigned_to_name}</span>
                                </>
                            )}
                            {!aiEnabled && (
                                <span className="text-muted-foreground">· Atención por el equipo de soporte</span>
                            )}
                        </div>
                    </div>
                    <div className="text-muted-foreground flex items-center gap-2 text-xs">
                        <span
                            className={`inline-block size-2 rounded-full ${supportOnline ? 'bg-emerald-500' : 'bg-muted-foreground/40'}`}
                            aria-hidden
                        />
                        {supportOnline ? 'Soporte en línea' : 'Soporte sin conexión en este momento'}
                        {onlineNames.length > 0 && <span>· {onlineNames.join(', ')}</span>}
                    </div>
                </div>

                {conversationState.escalation_reason && conversationState.status !== 'ai' && (
                    <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-300">
                        Esta conversación fue canalizada con una persona del equipo de soporte.
                    </div>
                )}

                {conversationState.status === 'closed' && (
                    <div className="border-border bg-muted/40 text-muted-foreground rounded-lg border px-3 py-2 text-xs">
                        Esta conversación está cerrada. Si respondes, se reabrirá para que soporte la revise.
                    </div>
                )}

                <Card className="flex flex-1 flex-col">
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Headphones className="size-4" />
                            Conversación
                        </CardTitle>
                        <CardDescription>
                            {aiEnabled
                                ? 'El Asistente IA responde primero; si no puede resolverlo, una persona del equipo te atenderá.'
                                : 'Un miembro del equipo de soporte te responderá por aquí.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-1 flex-col gap-4">
                        <div className="max-h-[58vh] min-h-64 space-y-4 overflow-y-auto rounded-lg border p-4" data-testid="support-messages">
                            {threadMessages.length === 0 ? (
                                <p className="text-muted-foreground py-8 text-center text-sm">Aún no hay mensajes en esta conversación.</p>
                            ) : (
                                threadMessages.map((message) => {
                                    const fromTenant = message.sender_type === 'tenant';

                                    return (
                                        <div
                                            key={message.id}
                                            data-testid={`support-message-${message.id}`}
                                            className={`flex ${fromTenant ? 'justify-end' : 'justify-start'}`}
                                        >
                                            <div className={`max-w-[88%] space-y-1 sm:max-w-[78%] ${fromTenant ? 'items-end' : ''}`}>
                                                <div
                                                    className={`text-muted-foreground flex flex-wrap items-center gap-1 text-xs ${
                                                        fromTenant ? 'justify-end' : ''
                                                    }`}
                                                >
                                                    {message.sender_type === 'ai' && <Bot className="size-3.5" />}
                                                    {message.sender_type === 'platform' && <Headphones className="size-3.5" />}
                                                    {message.sender_type === 'tenant' && <User className="size-3.5" />}
                                                    <span className="text-foreground font-medium">{message.sender_name}</span>
                                                    {message.sender_role_label && <span>· {message.sender_role_label}</span>}
                                                    <span>· {formatSupportDate(message.created_at)}</span>
                                                </div>
                                                <div
                                                    className={`rounded-2xl border px-4 py-2.5 text-sm ${
                                                        fromTenant
                                                            ? 'border-emerald-500/25 bg-emerald-500/10'
                                                            : message.sender_type === 'ai'
                                                              ? 'bg-muted/60 border-border'
                                                              : 'border-sky-500/25 bg-sky-500/10'
                                                    }`}
                                                >
                                                    {message.body && (
                                                        <p className="break-words whitespace-pre-wrap">{message.body}</p>
                                                    )}
                                                    {message.attachments.length > 0 && (
                                                        <div className="mt-2 space-y-2">
                                                            {message.attachments.map((attachment) => (
                                                                <div key={attachment.id} className="space-y-1">
                                                                    {attachment.is_image && attachment.preview_url && (
                                                                        <a href={attachment.download_url} target="_blank" rel="noopener noreferrer">
                                                                            <img
                                                                                src={attachment.preview_url}
                                                                                alt={attachment.original_name}
                                                                                className="max-h-52 max-w-full rounded-lg border object-contain"
                                                                            />
                                                                        </a>
                                                                    )}
                                                                    <a
                                                                        href={attachment.download_url}
                                                                        target="_blank"
                                                                        rel="noopener noreferrer"
                                                                        className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-xs underline"
                                                                    >
                                                                        <Paperclip className="size-3" />
                                                                        {attachment.original_name} ({formatSupportBytes(attachment.size)})
                                                                    </a>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                            <div ref={endRef} />
                        </div>

                        <form onSubmit={submit} className="space-y-3">
                            <div className="grid gap-2">
                                <Label htmlFor="support_reply_body">Responder</Label>
                                <textarea
                                    id="support_reply_body"
                                    data-testid="support-reply-body"
                                    value={form.data.body}
                                    onChange={(event) => form.setData('body', event.target.value)}
                                    maxLength={4000}
                                    rows={3}
                                    placeholder="Escribe tu mensaje..."
                                    disabled={form.processing}
                                    className="border-input bg-background ring-offset-background focus-visible:ring-ring flex w-full rounded-md border px-3 py-2 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                />
                                <InputError message={clientError ?? form.errors.body} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="support_reply_attachments">Adjuntar archivos (opcional)</Label>
                                <Input
                                    key={fileInputKey}
                                    id="support_reply_attachments"
                                    data-testid="support-reply-attachments"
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

                            <div className="flex justify-end">
                                <Button type="submit" data-testid="support-reply-submit" disabled={form.processing}>
                                    <Send className="size-4" />
                                    {form.processing ? 'Enviando…' : 'Enviar mensaje'}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
