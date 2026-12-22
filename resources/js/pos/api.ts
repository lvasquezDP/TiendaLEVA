import type {
    ClaimRangeResponse,
    MeResponse,
    PairResponse,
    PosCashMovementPayload,
    PosCashSessionEventPayload,
    PosReturnPayload,
    PosSalePayload,
    PushCashMovementsResponse,
    PushCashSessionsResponse,
    PushReturnsResponse,
    PushSalesResponse,
    SyncPullResponse,
} from './types';

export class PosApiError extends Error {
    status: number;

    fieldErrors: Record<string, string[]>;

    constructor(message: string, status: number, fieldErrors: Record<string, string[]> = {}) {
        super(message);
        this.name = 'PosApiError';
        this.status = status;
        this.fieldErrors = fieldErrors;
    }
}

async function request<T>(path: string, options: RequestInit = {}, token?: string | null): Promise<T> {
    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');

    if (options.body) {
        headers.set('Content-Type', 'application/json');
    }

    if (token) {
        headers.set('Authorization', `Bearer ${token}`);
    }

    let response: Response;

    try {
        response = await fetch(path, { ...options, headers });
    } catch {
        throw new PosApiError('No hay conexión con el servidor.', 0);
    }

    const payload = (await response.json().catch(() => null)) as { message?: string; errors?: Record<string, string[]> } | null;

    if (!response.ok) {
        const fieldErrors = payload?.errors ?? {};
        const firstFieldError = Object.values(fieldErrors)[0]?.[0];

        throw new PosApiError(firstFieldError ?? payload?.message ?? `Error del servidor (${response.status}).`, response.status, fieldErrors);
    }

    return payload as T;
}

export function pairTerminal(code: string): Promise<PairResponse> {
    return request<PairResponse>('/api/pos/pair', {
        method: 'POST',
        body: JSON.stringify({ code }),
    });
}

export function fetchMe(token: string): Promise<MeResponse> {
    return request<MeResponse>('/api/pos/me', {}, token);
}

export function pullChanges(token: string, cursor: string | null): Promise<SyncPullResponse> {
    const params = new URLSearchParams();

    if (cursor) {
        params.set('cursor', cursor);
    }

    const query = params.toString();

    return request<SyncPullResponse>(`/api/pos/sync/pull${query ? `?${query}` : ''}`, {}, token);
}

export function claimNumberRange(token: string, series: string): Promise<ClaimRangeResponse> {
    return request<ClaimRangeResponse>(
        '/api/pos/sync/numbering/claim',
        {
            method: 'POST',
            body: JSON.stringify({ series }),
        },
        token,
    );
}

export function pushSales(token: string, sales: PosSalePayload[]): Promise<PushSalesResponse> {
    return request<PushSalesResponse>(
        '/api/pos/sync/push',
        {
            method: 'POST',
            body: JSON.stringify({ sales }),
        },
        token,
    );
}

export function pushCashSessions(token: string, events: PosCashSessionEventPayload[]): Promise<PushCashSessionsResponse> {
    return request<PushCashSessionsResponse>(
        '/api/pos/sync/cash-sessions',
        {
            method: 'POST',
            body: JSON.stringify({ events }),
        },
        token,
    );
}

export function pushCashMovements(token: string, movements: PosCashMovementPayload[]): Promise<PushCashMovementsResponse> {
    return request<PushCashMovementsResponse>(
        '/api/pos/sync/cash-movements',
        {
            method: 'POST',
            body: JSON.stringify({ movements }),
        },
        token,
    );
}

export function pushReturns(token: string, returns: PosReturnPayload[]): Promise<PushReturnsResponse> {
    return request<PushReturnsResponse>(
        '/api/pos/sync/returns',
        {
            method: 'POST',
            body: JSON.stringify({ returns }),
        },
        token,
    );
}
