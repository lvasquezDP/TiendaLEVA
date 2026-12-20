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

export interface PairResponse {
    api_version: string;
    token_type: string;
    token: string;
    device: PosDeviceInfo;
    numbering: PosNumberingInfo;
    server_time: string;
}

export interface MeResponse {
    api_version: string;
    device: PosDeviceInfo;
    numbering: PosNumberingInfo;
    server_time: string;
}

export interface PosProduct {
    uuid: string;
    category_uuid: string | null;
    tax_uuid: string | null;
    name: string;
    sku: string;
    barcode: string | null;
    description: string | null;
    unit: string;
    price: string;
    cost: string;
    track_stock: boolean;
    is_active: boolean;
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
    };
    deleted: PosTombstone[];
}
