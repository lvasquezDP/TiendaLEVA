import { expect, test } from '@playwright/test';
import { authFile } from '../support/auth';
import { loadState } from '../support/state';

const state = loadState();

test.describe('dashboard central como dueño de tienda', () => {
    test.use({ storageState: authFile('owner') });

    test('muestra la tienda, su suscripción y los enlaces de administración', async ({ page }) => {
        await page.goto('/dashboard');

        await expect(page.getByRole('heading', { name: 'Bienvenido a TiendaLEVA' })).toBeVisible();
        await expect(page.getByText(state.tenantName)).toBeVisible();
        await expect(page.getByText(`${state.tenantSlug}.${state.centralDomain}`)).toBeVisible();
        await expect(page.getByText('Activa').first()).toBeVisible();
        await expect(page.getByText('En prueba').first()).toBeVisible();
        await expect(page.getByText('Plan Básico').first()).toBeVisible();
        await expect(page.getByText(`Prueba: 14 días`).first()).toBeVisible();

        const configureLink = page.getByRole('link', { name: 'Configurar' });
        await expect(configureLink).toHaveAttribute('href', new RegExp(`^https?://[^/]+/stores/${state.tenantId}/settings$`));

        const openStoreLink = page.getByRole('link', { name: /Abrir tienda/i });
        await expect(openStoreLink).toHaveAttribute(
            'href',
            new RegExp(`^https?://${state.tenantSlug}\\.${state.centralDomain}(:\\d+)?/app$`),
        );

        await expect(page.getByText('Panel de plataforma', { exact: true })).toHaveCount(0);
        await expect(page.getByRole('link', { name: /Abrir \/admin/i })).toHaveCount(0);
    });
});

test.describe('dashboard central como administrador de plataforma', () => {
    test.use({ storageState: authFile('platformAdmin') });

    test('muestra el acceso directo al panel de plataforma', async ({ page }) => {
        await page.goto('/dashboard');

        await expect(page.getByRole('heading', { name: 'Bienvenido a TiendaLEVA' })).toBeVisible();
        await expect(page.getByText('Panel de plataforma', { exact: true })).toBeVisible();

        const adminLink = page.getByRole('link', { name: /Abrir \/admin/i });
        await expect(adminLink).toHaveAttribute('href', '/admin');
    });
});
