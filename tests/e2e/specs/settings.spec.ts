import { expect, test, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { loadState } from '../support/state';

const state = loadState();

const updatedSettings = {
    name: 'Tienda Ajustes Actualizada',
    currency: 'COP',
    timezone: 'America/Bogota',
    receiptFooter: 'Gracias por comprar en E2E',
};

async function fillTenantSettings(page: Page) {
    await page.getByLabel('Nombre de la tienda').fill(updatedSettings.name);
    await page.getByLabel('Moneda').selectOption(updatedSettings.currency);
    await page.getByLabel('Zona horaria').selectOption(updatedSettings.timezone);
    await page.getByLabel('Pie del ticket').fill(updatedSettings.receiptFooter);
}

test.describe('configuración de tienda como dueño', () => {
    test.use({ storageState: authFile('settings') });

    test('actualiza nombre, moneda, zona horaria y pie de ticket desde el dashboard central', async ({ page }) => {
        await page.goto('/dashboard');

        const configureLink = page.getByRole('link', { name: 'Configurar' });
        await expect(configureLink).toBeVisible();
        await configureLink.click();

        await expect(page).toHaveURL(new RegExp(`/stores/${state.settingsTenantId}/settings$`));
        await expect(page.getByRole('heading', { name: 'Configuración de la tienda' })).toBeVisible();

        await fillTenantSettings(page);
        await page.getByRole('button', { name: 'Guardar configuración' }).click();

        await expect(page).toHaveURL(/\/dashboard$/);
        await expect(page.getByText(updatedSettings.name)).toBeVisible();
        await expect(page.getByText('COP', { exact: true }).first()).toBeVisible();
        await expect(page.getByText('Configuración de la tienda actualizada.')).toBeVisible();

        await page.getByRole('link', { name: 'Configurar' }).click();
        await expect(page.getByLabel('Nombre de la tienda')).toHaveValue(updatedSettings.name);
        await expect(page.getByLabel('Moneda')).toHaveValue(updatedSettings.currency);
        await expect(page.getByLabel('Zona horaria')).toHaveValue(updatedSettings.timezone);
        await expect(page.getByLabel('Pie del ticket')).toHaveValue(updatedSettings.receiptFooter);
    });
});

test.describe('configuración de tienda desde el workspace', () => {
    test.use({
        storageState: authFile('settings'),
        extraHTTPHeaders: { 'X-Tenant': state.settingsTenantSlug },
    });

    test('usa el layout de tienda y muestra el flash al guardar', async ({ page }) => {
        await page.goto(`/stores/${state.settingsTenantId}/settings`);

        await expect(page.getByRole('heading', { name: 'Configuración de la tienda' })).toBeVisible();
        await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Panel' })).toBeVisible();

        await fillTenantSettings(page);
        await page.getByRole('button', { name: 'Guardar configuración' }).click();

        await expect(page).toHaveURL(/\/app$/);
        await expect(page.getByText('Configuración de la tienda actualizada.')).toBeVisible();
        await expect(page.getByRole('heading', { name: `Panel de ${updatedSettings.name}` })).toBeVisible();
    });
});

test.describe('permisos de configuración de tienda', () => {
    test.describe('administrador', () => {
        test.use({ storageState: authFile('admin') });

        test('puede abrir la configuración de la tienda', async ({ page }) => {
            const response = await page.goto(`/stores/${state.tenantId}/settings`);

            expect(response?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Configuración de la tienda' })).toBeVisible();
            await expect(page.getByLabel('Nombre de la tienda')).toHaveValue(state.tenantName);
        });
    });

    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier') });

        test('recibe 403 al intentar abrir la configuración', async ({ page }) => {
            const response = await page.goto(`/stores/${state.tenantId}/settings`);

            expect(response?.status()).toBe(403);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse') });

        test('recibe 403 al intentar abrir la configuración', async ({ page }) => {
            const response = await page.goto(`/stores/${state.tenantId}/settings`);

            expect(response?.status()).toBe(403);
        });
    });
});
