export interface PosDeviceInfo {
    uuid: string;
    name: string;
    paired_at: string | null;
    last_seen_at: string | null;
    branch: { uuid: string | null; name: string | null };
    warehouse: { uuid: string | null; name: string | null };
    tenant: { slug: string | null; name: string | null; currency: string | null; timezone: string | null };
}

export interface PosNumberingInfo {
    default_series: string;
    default_range_size: number;
    max_range_size: number;
    claim_endpoint: string;
    ranges: Array<{ series: string; start: number; end: number }>;
}

export interface PosCashSessionPayload {
    uuid: string;
    status: 'open' | 'closed';
    status_label: string;
    branch_uuid: string | null;
    warehouse_uuid: string | null;
    device_uuid: string | null;
    opening_amount: string;
    expected_amount: string;
    counted_amount: string | null;
    difference: string | null;
    opened_at: string | null;
    closed_at: string | null;
    opened_by: { uuid: string; name: string | null } | null;
    closed_by: { uuid: string; name: string | null } | null;
    notes: string | null;
}

export type PosCashSessionEventType = 'opened' | 'closed';

export interface PosCashSessionEventPayload {
    uuid: string;
    type: PosCashSessionEventType;
    opened_at?: string | null;
    closed_at?: string | null;
    opening_amount?: string;
    counted_amount?: string;
    cashier_uuid?: string | null;
    notes?: string | null;
}

export interface PosCashSessionEventResult {
    uuid: string;
    type: string;
    status: 'accepted' | 'duplicate' | 'rejected';
    session: PosCashSessionPayload | null;
    errors: string[];
}

export interface PushCashSessionsResponse {
    api_version: string;
    server_time: string;
    results: PosCashSessionEventResult[];
}

export interface PosCashSessionLocal {
    uuid: string;
    status: 'open' | 'closed';
    opening_amount: string;
    opened_at: string;
    expected_amount?: string | null;
    counted_amount?: string | null;
    closed_at?: string | null;
    notes?: string | null;
    difference?: string | null;
    opened_by_name?: string | null;
    closed_by_name?: string | null;
    sync_status: 'pending' | 'synced' | 'rejected';
    sync_error?: string | null;
}

export type PosCashMovementType = 'withdrawal' | 'deposit' | 'adjustment';

export interface PosCashMovementPayload {
    uuid: string;
    cash_session_uuid: string;
    type: PosCashMovementType;
    amount: string;
    reason: string;
    occurred_at: string;
    cashier_uuid: string;
}

export interface PosCashMovementResult {
    uuid: string;
    cash_session_uuid: string | null;
    type: PosCashMovementType;
    type_label: string;
    amount: string;
    effect_amount: string;
    reason: string;
    cashier_uuid: string | null;
    cashier_name: string | null;
    occurred_at: string | null;
    synced_at: string | null;
}

export interface PosCashMovementPushResult {
    uuid: string;
    type: string;
    status: 'accepted' | 'duplicate' | 'rejected';
    movement: PosCashMovementResult | null;
    session: PosCashSessionPayload | null;
    errors: string[];
}

export interface PushCashMovementsResponse {
    api_version: string;
    server_time: string;
    results: PosCashMovementPushResult[];
}

export interface PosCashier {
    uuid: string;
    name: string;
    role: string;
    role_label: string;
    can_operate_pos: boolean;
    pin_salt: string | null;
    pin_hash: string | null;
    updated_at: string;
}

export interface PosDiscountsInfo {
    cashier_limit_percent: string;
}

export interface PairResponse {
    api_version: string;
    token_type: string;
    token: string;
    device: PosDeviceInfo;
    numbering: PosNumberingInfo;
    cash_session: PosCashSessionPayload | null;
    discounts: PosDiscountsInfo;
    server_time: string;
}

export interface MeResponse {
    api_version: string;
    device: PosDeviceInfo;
    numbering: PosNumberingInfo;
    cash_session: PosCashSessionPayload | null;
    discounts: PosDiscountsInfo;
    server_time: string;
}

export interface PosProduct {
    uuid: string;
    category_uuid: string | null;
    tax_uuid: string | null;
    name: string;
    brand?: string | null;
    presentation?: string | null;
    sku: string;
    barcode: string | null;
    description: string | null;
    unit: string;
    price: string;
    cost: string;
    track_stock: boolean;
    is_active: boolean;
    image_thumb_url?: string | null;
    image_version?: string | null;
    updated_at: string;
}

export interface PosCategory {
    uuid: string;
    name: string;
    description: string | null;
    is_active: boolean;
    updated_at: string;
}

export interface PosTax {
    uuid: string;
    name: string;
    rate: string;
    is_included: boolean;
    is_active: boolean;
    updated_at: string;
}

export interface PosBranch {
    uuid: string;
    name: string;
    address: string | null;
    phone: string | null;
    is_active: boolean;
    updated_at: string;
}

export interface PosWarehouse {
    uuid: string;
    branch_uuid: string | null;
    name: string;
    code: string | null;
    is_default: boolean;
    updated_at: string;
}

export interface PosStock {
    uuid: string;
    product_uuid: string;
    warehouse_uuid: string;
    quantity: string;
    min_quantity: string;
    updated_at: string;
}

export interface NumberingState {
    series: string;
    nextNumber: number;
    rangeEnd: number;
}

export interface ClaimRangeResponse {
    api_version: string;
    device_uuid: string;
    series: string;
    start: number;
    end: number;
    size: number;
    server_time: string;
}

export interface PosSaleItemPayload {
    product_uuid: string;
    quantity: string;
    unit_price: string;
    discount_type?: 'percent' | 'amount' | null;
    discount_value?: string | null;
    discount_reason?: string | null;
    tax_rate: string;
    tax_included: boolean;
}

export interface PosSalePaymentPayload {
    method: string;
    amount: string;
    reference: string | null;
}

export interface PosSaleTotals {
    subtotal: string;
    tax_total: string;
    total: string;
}

export interface PosSalePayload {
    uuid: string;
    series: string;
    number: number;
    sold_at: string;
    cash_session_uuid?: string | null;
    cashier_uuid?: string | null;
    tip_amount?: string;
    adjustment_amount?: string;
    adjustment_reason?: string | null;
    notes?: string | null;
    items: PosSaleItemPayload[];
    payments: PosSalePaymentPayload[];
    totals: PosSaleTotals;
}

export interface PosReviewReason {
    type?: string;
    [key: string]: unknown;
}

export interface PosSaleResult {
    uuid: string;
    status: 'accepted' | 'duplicate' | 'needs_review' | 'rejected';
    series: string | null;
    number: number | null;
    folio: string | null;
    sale_status: string | null;
    totals: PosSaleTotals | null;
    adjustment_amount?: string | null;
    adjustment_reason?: string | null;
    review_reasons: PosReviewReason[];
    errors: string[];
}

export interface PushSalesResponse {
    api_version: string;
    server_time: string;
    results: PosSaleResult[];
}

export interface PosReceiptItem {
    product_uuid?: string;
    product_name: string;
    sku: string;
    quantity: number;
    unit_price: string;
    discount_type?: 'percent' | 'amount' | null;
    discount_value?: string;
    discount_amount?: string;
    discount_reason?: string | null;
    tax_rate: string;
    tax_included: boolean;
    line_subtotal: string;
    line_tax: string;
    line_total: string;
}

export interface PosReceiptPayment {
    method: string;
    amount: string;
    reference: string | null;
}

export interface PosReceipt {
    uuid: string;
    folio: string;
    series: string;
    number: number;
    sold_at: string;
    cash_session_uuid?: string | null;
    cashier_uuid?: string | null;
    cashier_name?: string | null;
    status: 'queued' | 'accepted' | 'needs_review' | 'rejected';
    rejection_errors?: string[];
    subtotal: string;
    discount_total?: string;
    tax_total: string;
    total: string;
    tip_amount?: string;
    adjustment_amount?: string;
    adjustment_reason?: string | null;
    items: PosReceiptItem[];
    payments: PosReceiptPayment[];
    review_reasons: PosReviewReason[];
    cash_received: string | null;
    change: string | null;
    warehouse_uuid: string | null;
    tenant_name: string | null;
    device_name: string | null;
    branch_name: string | null;
    warehouse_name: string | null;
    receipt_footer: string | null;
}

export interface PosReturnItemPayload {
    product_uuid: string;
    quantity: string;
}

export interface PosReturnPayload {
    uuid: string;
    sale_uuid: string;
    cash_session_uuid?: string | null;
    cashier_uuid: string;
    refund_method: string;
    returned_at: string;
    notes?: string | null;
    items: PosReturnItemPayload[];
}

export interface PosCreditNoteResultItem {
    product_uuid: string;
    product_name: string;
    sku: string | null;
    quantity: string;
    unit_price: string;
    discount_amount?: string;
    tax_rate: string;
    tax_included: boolean;
    line_subtotal: string;
    line_tax: string;
    line_total: string;
}

export interface PosCreditNoteResult {
    uuid: string;
    series: string;
    number: number;
    folio: string;
    source: string;
    refund_method: string;
    refund_amount: string;
    subtotal: string;
    tax_total: string;
    total: string;
    adjustment_amount?: string;
    returned_at: string | null;
    notes: string | null;
    cashier_uuid: string | null;
    cashier_name: string | null;
    items: PosCreditNoteResultItem[];
}

export interface PosReturnResult {
    uuid: string;
    status: 'accepted' | 'duplicate' | 'rejected';
    credit_note: PosCreditNoteResult | null;
    errors: string[];
}

export interface PushReturnsResponse {
    api_version: string;
    server_time: string;
    results: PosReturnResult[];
}

export interface PosCreditNoteLocalItem {
    product_uuid: string;
    product_name: string;
    sku: string | null;
    quantity: string;
    unit_price: string;
    discount_amount?: string;
    tax_rate: string;
    tax_included: boolean;
    line_subtotal: string;
    line_tax: string;
    line_total: string;
}

export interface PosCreditNoteLocal {
    uuid: string;
    sale_uuid: string;
    sale_folio: string;
    warehouse_uuid: string | null;
    cash_session_uuid: string | null;
    cashier_uuid: string | null;
    cashier_name: string | null;
    refund_method: string;
    returned_at: string;
    notes: string | null;
    status: 'pending' | 'accepted' | 'rejected';
    series: string | null;
    number: number | null;
    folio: string | null;
    subtotal: string;
    tax_total: string;
    total: string;
    refund_amount: string;
    adjustment_amount?: string;
    items: PosCreditNoteLocalItem[];
    error?: string | null;
}

export interface PosSyncStatus {
    status: 'idle' | 'syncing' | 'error';
    message?: string;
    lastSyncAt?: string | null;
    retrying?: boolean;
    nextRetryAt?: number | null;
    retryAttempt?: number;
}

export interface PosTombstone {
    resource: string;
    uuid: string;
    deleted_at: string;
}

export interface SyncPullResponse {
    api_version: string;
    cursor: string;
    has_more: boolean;
    server_time: string;
    changes: {
        products?: PosProduct[];
        categories?: PosCategory[];
        taxes?: PosTax[];
        branches?: PosBranch[];
        warehouses?: PosWarehouse[];
        stocks?: PosStock[];
        cashiers?: PosCashier[];
    };
    deleted: PosTombstone[];
}
