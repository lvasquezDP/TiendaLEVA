import { expect, test, type Page } from '@playwright/test';
import { authFile, loginAs, logout } from '../support/auth';
import { loadState } from '../support/state';

const state = loadState();

const tenantHeaders = { 'X-Tenant': state.tenantSlug };

function sidebar(page: Page) {
    return page.locator('[data-sidebar="sidebar"]');
}

function main(page: Page) {
    return page.getByRole('main');
}

async function openWorkspace(page: Page) {
    await page.goto('/app');
    await expect(page.getByRole('heading', { name: `Panel de ${state.tenantName}` })).toBeVisible();
}

const quickLinks: Array<{ title: string; path: string }> = [
    { title: 'Productos', path: '/app/products' },
    { title: 'Inventario', path: '/app/inventory' },
    { title: 'Proveedores', path: '/app/suppliers' },
    { title: 'Compras', path: '/app/purchases' },
];

test.describe('workspace como dueño', () => {
    test.use({ storageState: authFile('owner'), extraHTTPHeaders: tenantHeaders });

    test('muestra dashboard, datos de la tienda, stock bajo y accesos completos', async ({ page }) => {
        await openWorkspace(page);

        const content = main(page);

        await expect(content.getByText('En prueba').first()).toBeVisible();
        await expect(content.getByText('Plan Básico').first()).toBeVisible();
        await expect(content.getByText('MXN · America/Mexico_City')).toBeVisible();
        await expect(content.getByText('Sucursal principal').first()).toBeVisible();
        await expect(content.getByText('Almacén principal').first()).toBeVisible();
        await expect(content.getByText('Sucursal E2E 2').first()).toBeVisible();
        await expect(content.getByText('Almacén E2E 2').first()).toBeVisible();

        await expect(content.getByText(/Hay \d+ productos? con stock bajo\./)).toBeVisible();
        await expect(content.getByRole('link', { name: 'Revisar inventario' })).toHaveAttribute(
            'href',
            /\/app\/inventory\?low_stock=1$/,
        );

        for (const { title, path } of quickLinks) {
            const link = content.getByRole('link', { name: new RegExp(`^${title}\\b`) });
            await expect(link).toBeVisible();
            await expect(link).toHaveAttribute('href', new RegExp(`${path}$`));
        }

        await expect(content.getByRole('link', { name: 'Gestionar sucursales y almacenes' })).toHaveAttribute(
            'href',
            /\/app\/locations$/,
        );
        await expect(content.getByRole('link', { name: 'Configurar tienda' })).toHaveAttribute(
            'href',
            new RegExp(`/stores/${state.tenantId}/settings$`),
        );

        for (const linkName of [
            'Panel',
            'Equipo',
            'Productos',
            'Categorías',
            'Impuestos',
            'Ventas',
            'Devoluciones',
            'Cajas',
            'Sucursales',
            'Inventario',
            'Movimientos',
            'Proveedores',
            'Compras',
            'Facturas',
            'Terminales POS',
        ]) {
            await expect(sidebar(page).getByRole('link', { name: linkName, exact: true })).toBeVisible();
        }
    });
});

test.describe('workspace como administrador', () => {
    test.use({ storageState: authFile('admin'), extraHTTPHeaders: tenantHeaders });

    test('conserva los accesos completos de administración', async ({ page }) => {
        await openWorkspace(page);

        const content = main(page);

        for (const { title } of quickLinks) {
            await expect(content.getByRole('link', { name: new RegExp(`^${title}\\b`) })).toBeVisible();
        }

        await expect(content.getByRole('link', { name: 'Configurar tienda' })).toBeVisible();
        await expect(sidebar(page).getByRole('link', { name: 'Equipo', exact: true })).toBeVisible();
        await expect(sidebar(page).getByRole('link', { name: 'Terminales POS', exact: true })).toBeVisible();
        await expect(sidebar(page).getByRole('link', { name: 'Sucursales', exact: true })).toBeVisible();
    });
});

test.describe('workspace como cajero', () => {
    test.use({ storageState: authFile('cashier'), extraHTTPHeaders: tenantHeaders });

    test('muestra solo sus accesos y oculta los módulos sin permiso', async ({ page }) => {
        await openWorkspace(page);

        const content = main(page);
        const nav = sidebar(page);

        await expect(content.getByRole('link', { name: /^Productos\b/ })).toBeVisible();
        await expect(content.getByRole('link', { name: /^Inventario\b/ })).toHaveCount(0);
        await expect(content.getByRole('link', { name: /^Proveedores\b/ })).toHaveCount(0);
        await expect(content.getByRole('link', { name: /^Compras\b/ })).toHaveCount(0);
        await expect(content.getByText(/Hay \d+ productos? con stock bajo\./)).toHaveCount(0);
        await expect(content.getByRole('link', { name: 'Configurar tienda' })).toHaveCount(0);
        await expect(content.getByRole('link', { name: 'Gestionar sucursales y almacenes' })).toHaveCount(0);

        for (const linkName of ['Panel', 'Productos', 'Categorías', 'Impuestos', 'Ventas', 'Devoluciones', 'Cajas']) {
            await expect(nav.getByRole('link', { name: linkName, exact: true })).toBeVisible();
        }

        for (const linkName of [
            'Equipo',
            'Sucursales',
            'Inventario',
            'Movimientos',
            'Proveedores',
            'Compras',
            'Facturas',
            'Terminales POS',
        ]) {
            await expect(nav.getByRole('link', { name: linkName, exact: true })).toHaveCount(0);
        }
    });

    test('recibe 403 en rutas de módulos sin permiso', async ({ page }) => {
        for (const path of [
            '/app/team',
            '/app/locations',
            '/app/inventory',
            '/app/suppliers',
            '/app/purchases',
            '/app/products/import',
            '/app/supplier-documents',
            '/app/pos-devices',
        ]) {
            const response = await page.goto(path);
            expect(response?.status(), path).toBe(403);
        }
    });
});

test.describe('workspace como almacén', () => {
    test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: tenantHeaders });

    test('muestra catálogo, inventario y compras, sin módulos de ventas ni administración', async ({ page }) => {
        await openWorkspace(page);

        const content = main(page);
        const nav = sidebar(page);

        for (const { title } of quickLinks) {
            await expect(content.getByRole('link', { name: new RegExp(`^${title}\\b`) })).toBeVisible();
        }

        await expect(content.getByText(/Hay \d+ productos? con stock bajo\./)).toBeVisible();
        await expect(content.getByRole('link', { name: 'Configurar tienda' })).toHaveCount(0);
        await expect(content.getByRole('link', { name: 'Gestionar sucursales y almacenes' })).toHaveCount(0);

        for (const linkName of [
            'Panel',
            'Productos',
            'Categorías',
            'Impuestos',
            'Inventario',
            'Movimientos',
            'Proveedores',
            'Compras',
            'Facturas',
        ]) {
            await expect(nav.getByRole('link', { name: linkName, exact: true })).toBeVisible();
        }

        for (const linkName of ['Equipo', 'Sucursales', 'Ventas', 'Devoluciones', 'Cajas', 'Terminales POS']) {
            await expect(nav.getByRole('link', { name: linkName, exact: true })).toHaveCount(0);
        }
    });

    test('recibe 403 en rutas de ventas, cajas y administración', async ({ page }) => {
        for (const path of [
            '/app/sales',
            '/app/credit-notes',
            '/app/cash-sessions',
            '/app/team',
            '/app/locations',
            '/app/pos-devices',
        ]) {
            const response = await page.goto(path);
            expect(response?.status(), path).toBe(403);
        }
    });
});

test.describe('cierre de sesión desde el workspace', () => {
    test.use({ storageState: { cookies: [], origins: [] }, extraHTTPHeaders: tenantHeaders });

    test('el menú de usuario permite cerrar sesión', async ({ page }) => {
        await loginAs(page, state.users.warehouse.email, state.password);
        await page.goto('/app');
        await expect(page.getByRole('heading', { name: `Panel de ${state.tenantName}` })).toBeVisible();

        await logout(page, state.users.warehouse.name);

        await expect(page.getByRole('link', { name: 'Log in' })).toBeVisible();
    });
});
