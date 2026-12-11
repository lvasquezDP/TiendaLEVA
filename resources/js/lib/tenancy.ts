export function tenantUrl(slug: string, centralDomain: string): string {
    if (typeof window === 'undefined') {
        return `http://${slug}.${centralDomain}`;
    }

    const hostname = window.location.hostname;
    const isLocal = hostname === 'localhost' || hostname === '127.0.0.1' || hostname.endsWith('.localhost');
    const port = window.location.port ? `:${window.location.port}` : '';
    const base = isLocal ? `${centralDomain}${port}` : centralDomain;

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
