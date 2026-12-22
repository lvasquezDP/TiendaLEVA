import { expect, test, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { loadState } from '../support/state';

const state = loadState();

const cashSessionsHeaders = { 'X-Tenant': state.cashSessionsTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

function sessionRow(page: Page, id: number) {
    return page.locator('main table tbody tr').filter({ hasText: `Caja #${id}` });
}

async function submitFilters(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Filtrar' }).click();
}

test.describe('cajas como dueño de tienda', () => {
    test.use({ storageState: authFile('cashSessions'), extraHTTPHeaders: cashSessionsHeaders });

    test('muestra sesiones abiertas y cerradas con importes, cajeros y filtros', async ({ page }) => {
        await page.goto('/app/cash-sessions');
        await expect(page.getByRole('heading', { name: 'Cajas', exact: true })).toBeVisible();
        await expect(page.getByText('2 sesiones registradas.')).toBeVisible();

        const closedRow = sessionRow(page, state.cashSessionsClosedId);
        const openRow = sessionRow(page, state.cashSessionsOpenId);

        await expect(closedRow).toBeVisible();
        await expect(closedRow).toContainText('1 venta');
        await expect(closedRow).toContainText('4 movimientos');
        await expect(closedRow).toContainText(state.cashSessionsClosedDeviceName);
        await expect(closedRow).toContainText(state.cashSessionsBranchName);
        await expect(closedRow).toContainText(state.cashSessionsWarehouseName);
        await expect(closedRow).toContainText(state.cashSessionsCashierName);
        await expect(closedRow).toContainText(state.cashSessionsOwnerName);
        await expect(closedRow).toContainText('Cerrada');
        await expect(closedRow).toContainText(/500[.,]00/);
        await expect(closedRow).toContainText(/655[.,]00/);
        await expect(closedRow).toContainText(/650[.,]00/);
        await expect(closedRow).toContainText(/-[^0-9]*5[.,]00/);

        await expect(openRow).toBeVisible();
        await expect(openRow).toContainText('1 venta');
        await expect(openRow).toContainText('1 movimiento');
        await expect(openRow).toContainText(state.cashSessionsOpenDeviceName);
        await expect(openRow).toContainText(state.cashSessionsCashierName);
        await expect(openRow).toContainText('Abierta');
        await expect(openRow).toContainText(/300[.,]00/);
        await expect(openRow).toContainText(/450[.,]00/);

        await page.locator('#filter_session_status').selectOption('closed');
        await submitFilters(page);
        await expect(page).toHaveURL(/status=closed/);
        await expect(closedRow).toBeVisible();
        await expect(openRow).toHaveCount(0);
        await expect(page.getByRole('link', { name: 'Limpiar' })).toBeVisible();

        await page.getByRole('link', { name: 'Limpiar' }).click();
        await expect(page).toHaveURL(/\/app\/cash-sessions$/);
        await expect(closedRow).toBeVisible();
        await expect(openRow).toBeVisible();

        await page.goto('/app/cash-sessions');
        await page.locator('#filter_session_device').selectOption(String(state.cashSessionsOpenDeviceId));
        await submitFilters(page);
        await expect(page).toHaveURL(new RegExp(`device_id=${state.cashSessionsOpenDeviceId}`));
        await expect(openRow).toBeVisible();
        await expect(closedRow).toHaveCount(0);

        await page.goto('/app/cash-sessions');
        await page.locator('#filter_session_from').fill(state.cashSessionsRecentDate);
        await submitFilters(page);
        await expect(page).toHaveURL(new RegExp(`from=${state.cashSessionsRecentDate}`));
        await expect(openRow).toBeVisible();
        await expect(closedRow).toHaveCount(0);

        await page.goto('/app/cash-sessions');
        await page.locator('#filter_session_to').fill(state.cashSessionsOldDate);
        await submitFilters(page);
        await expect(page).toHaveURL(new RegExp(`to=${state.cashSessionsOldDate}`));
        await expect(closedRow).toBeVisible();
        await expect(openRow).toHaveCount(0);
    });

    test('muestra el detalle de una caja cerrada con arqueo, diferencia, movimientos y ventas', async ({ page }) => {
        await page.goto(`/app/cash-sessions/${state.cashSessionsClosedId}`);
        await expect(page.getByRole('heading', { name: `Caja #${state.cashSessionsClosedId}` })).toBeVisible();
        await expect(page.getByText('Cerrada').first()).toBeVisible();
        await expect(page.getByText(state.cashSessionsClosedDeviceName).first()).toBeVisible();
        await expect(page.getByText(state.cashSessionsBranchName).first()).toBeVisible();
        await expect(page.getByText(state.cashSessionsWarehouseName).first()).toBeVisible();
        await expect(page.getByText(`Abrió: ${state.cashSessionsCashierName}`).first()).toBeVisible();
        await expect(page.getByText(`Cerró: ${state.cashSessionsOwnerName}`).first()).toBeVisible();

        await expect(page.getByText('Apertura', { exact: true })).toBeVisible();
        await expect(page.getByText('Ventas en efectivo', { exact: true })).toBeVisible();
        await expect(page.getByText('Movimientos de efectivo', { exact: true })).toBeVisible();
        await expect(page.getByText('Esperado en caja', { exact: true })).toBeVisible();
        await expect(page.getByText('Contado / diferencia', { exact: true })).toBeVisible();
        await expect(page.getByText('1 venta en la sesión')).toBeVisible();
        await expect(page.getByText('4 movimientos manuales')).toBeVisible();
        await expect(page.getByText(/500[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/100[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/55[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/655[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/650[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/Diferencia:/)).toContainText(/5[.,]00/);
        await expect(page.getByText(/Cierre:/)).toBeVisible();

        await expect(page.getByText('Notas de cierre', { exact: true })).toBeVisible();
        await expect(page.getByText('Faltó cambio de $5')).toBeVisible();

        const depositRow = page.locator('main table tbody tr').filter({ hasText: 'Cambio adicional' });
        await expect(depositRow).toContainText('Depósito');
        await expect(depositRow).toContainText(state.cashSessionsCashierName);
        await expect(depositRow).toContainText(/\+/);
        await expect(depositRow).toContainText(/100[.,]00/);

        const withdrawalRow = page.locator('main table tbody tr').filter({ hasText: 'Retiro a bóveda' });
        await expect(withdrawalRow).toContainText('Retiro');
        await expect(withdrawalRow).toContainText(state.cashSessionsCashierName);
        await expect(withdrawalRow).toContainText(/-/);
        await expect(withdrawalRow).toContainText(/40[.,]00/);

        const negativeAdjustmentRow = page.locator('main table tbody tr').filter({ hasText: 'Faltante de conteo' });
        await expect(negativeAdjustmentRow).toContainText('Ajuste');
        await expect(negativeAdjustmentRow).toContainText(/-/);
        await expect(negativeAdjustmentRow).toContainText(/10[.,]00/);

        const positiveAdjustmentRow = page.locator('main table tbody tr').filter({ hasText: 'Sobrante de conteo' });
        await expect(positiveAdjustmentRow).toContainText('Ajuste');
        await expect(positiveAdjustmentRow).toContainText(/\+/);
        await expect(positiveAdjustmentRow).toContainText(/5[.,]00/);

        const saleRow = page.locator('main table tbody tr').filter({ hasText: state.cashSessionsClosedSaleFolio });
        await expect(saleRow).toBeVisible();
        await expect(saleRow).toContainText(/100[.,]00/);
        await expect(saleRow).toContainText('Aceptada');
        await saleRow.getByRole('link', { name: state.cashSessionsClosedSaleFolio }).click();
        await expect(page.getByRole('heading', { name: `Venta ${state.cashSessionsClosedSaleFolio}` })).toBeVisible();
    });

    test('muestra el detalle de una caja abierta con esperado en vivo y sin cierre', async ({ page }) => {
        await page.goto(`/app/cash-sessions/${state.cashSessionsOpenId}`);
        await expect(page.getByRole('heading', { name: `Caja #${state.cashSessionsOpenId}` })).toBeVisible();
        await expect(page.getByText('Abierta').first()).toBeVisible();
        await expect(page.getByText(state.cashSessionsOpenDeviceName).first()).toBeVisible();
        await expect(page.getByText(`Abrió: ${state.cashSessionsCashierName}`).first()).toBeVisible();
        await expect(page.getByText(/Cerró:/)).toHaveCount(0);

        await expect(page.getByText('1 venta en la sesión')).toBeVisible();
        await expect(page.getByText('1 movimiento manual')).toBeVisible();
        await expect(page.getByText(/300[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/100[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/50[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/450[.,]00/).first()).toBeVisible();
        await expect(page.getByText('La caja sigue abierta.')).toBeVisible();
        await expect(page.getByText(/Cierre:/)).toHaveCount(0);
        await expect(page.getByText('Notas de cierre', { exact: true })).toHaveCount(0);

        const movementRow = page.locator('main table tbody tr').filter({ hasText: 'Cambio extra' });
        await expect(movementRow).toContainText('Depósito');
        await expect(movementRow).toContainText(/\+/);
        await expect(movementRow).toContainText(/50[.,]00/);
        await expect(movementRow).toContainText(state.cashSessionsCashierName);

        const saleRow = page.locator('main table tbody tr').filter({ hasText: state.cashSessionsOpenSaleFolio });
        await expect(saleRow).toBeVisible();
        await expect(saleRow).toContainText('Aceptada');
    });
});

test.describe('cajas como cajero', () => {
    test.use({ storageState: authFile('cashSessionsCashier'), extraHTTPHeaders: cashSessionsHeaders });

    test('puede consultar el listado y el detalle de cajas', async ({ page }) => {
        await page.goto('/app');
        await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Cajas', exact: true })).toBeVisible();

        const response = await page.goto('/app/cash-sessions');
        expect(response?.status()).toBe(200);
        await expect(page.getByRole('heading', { name: 'Cajas', exact: true })).toBeVisible();
        await expect(sessionRow(page, state.cashSessionsClosedId)).toBeVisible();
        await expect(sessionRow(page, state.cashSessionsOpenId)).toBeVisible();

        const detailResponse = await page.goto(`/app/cash-sessions/${state.cashSessionsOpenId}`);
        expect(detailResponse?.status()).toBe(200);
        await expect(page.getByRole('heading', { name: `Caja #${state.cashSessionsOpenId}` })).toBeVisible();
        await expect(page.getByText('La caja sigue abierta.')).toBeVisible();
    });
});

test.describe('cajas como almacén', () => {
    test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

    test('no ve cajas en el sidebar y recibe 403', async ({ page }) => {
        await page.goto('/app');
        await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Cajas', exact: true })).toHaveCount(0);

        const response = await page.goto('/app/cash-sessions');
        expect(response?.status()).toBe(403);
    });
});
