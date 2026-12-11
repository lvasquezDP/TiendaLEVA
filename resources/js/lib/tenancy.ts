export function tenantUrl(slug: string, centralDomain: string): string {
    if (typeof window === 'undefined') {
        return `http://${slug}.${centralDomain}`;
    }

    const isLocal = window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1';
    const base = isLocal ? window.location.host : centralDomain;

    return `${window.location.protocol}//${slug}.${base}`;
}

export function slugify(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 40);
}
