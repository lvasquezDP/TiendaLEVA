export interface SupportAttachmentPayload {
    id: number;
    original_name: string;
    mime_type: string;
    size: number;
    is_image: boolean;
    preview_url: string | null;
    download_url: string;
}

export interface SupportMessagePayload {
    id: number;
    support_conversation_id: number;
    sender_type: 'tenant' | 'ai' | 'platform';
    sender_user_id: number | null;
    sender_name: string;
    sender_role_label: string | null;
    body: string | null;
    attachments: SupportAttachmentPayload[];
    created_at: string | null;
}

export interface SupportConversationSummary {
    id: number;
    tenant_id: number;
    tenant_name: string | null;
    subject: string;
    category: string;
    category_label: string;
    status: 'ai' | 'open' | 'pending' | 'closed';
    status_label: string;
    status_color: string;
    ai_enabled: boolean;
    created_by_user_id?: number | null;
    created_by_name: string;
    assigned_to_user_id: number | null;
    assigned_to_name: string | null;
    escalated_at: string | null;
    escalation_reason: string | null;
    last_message_at: string | null;
    last_message_preview: string;
    last_message_sender_type: 'tenant' | 'ai' | 'platform' | null;
    created_at: string | null;
    closed_at: string | null;
    unread_count: number;
}

export interface SupportPresenceMember {
    id: number;
    name: string;
    type: 'tenant' | 'platform';
    role: string;
}

export interface SupportConversationUpdatedPayload {
    tenant_id: number;
    conversation_id: number;
    reason: string;
    conversation: SupportConversationSummary;
}

export function supportStatusVariant(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'ai':
            return 'default';
        case 'open':
            return 'destructive';
        case 'pending':
            return 'secondary';
        default:
            return 'outline';
    }
}

export function formatSupportDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
}

export function formatSupportRelative(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    const date = new Date(iso);
    const diffSeconds = Math.round((date.getTime() - Date.now()) / 1000);
    const formatter = new Intl.RelativeTimeFormat('es', { numeric: 'auto' });
    const abs = Math.abs(diffSeconds);

    if (abs < 60) {
        return formatter.format(diffSeconds, 'second');
    }

    if (abs < 3600) {
        return formatter.format(Math.round(diffSeconds / 60), 'minute');
    }

    if (abs < 86400) {
        return formatter.format(Math.round(diffSeconds / 3600), 'hour');
    }

    return formatter.format(Math.round(diffSeconds / 86400), 'day');
}

export function formatSupportBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(0)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function dispatchSupportUnreadCount(count: number): void {
    window.dispatchEvent(new CustomEvent('support-unread-count', { detail: count }));
}

export async function markSupportConversationRead(url: string): Promise<number | null> {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    if (!token) {
        return null;
    }

    try {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token,
            },
            body: JSON.stringify({}),
        });

        if (!response.ok) {
            return null;
        }

        const data = (await response.json()) as { unread_count?: number };

        if (typeof data.unread_count === 'number') {
            dispatchSupportUnreadCount(data.unread_count);

            return data.unread_count;
        }
    } catch {
        return null;
    }

    return null;
}
