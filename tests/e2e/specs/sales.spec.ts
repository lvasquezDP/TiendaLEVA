import { expect, test, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { loadState } from '../support/state';

const state = loadState();

const salesHeaders = { 'X-Tenant': state.salesTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

function saleRow(page: Page, folio: string) {
    return page.locator('main table tbody tr').filter({ hasText: folio });
}

async function submitFilters(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Filtrar' }).click();
}

test.describe('ventas como dueño de tienda', () => {
    test.use({ storageState: authFile('sales'), extraHTTPHeaders: salesHeaders });

    test('muestra el historial, el aviso de revisión y filtra por estado, terminal y fechas', async ({ page }) => {
        await page.goto('/app/sales');
        await expect(page.getByRole('heading', { name: 'Ventas', exact: true })).toBeVisible();

        const reviewBanner = page.getByRole('link', { name: /1 venta requiere revisión/ });
        await expect(reviewBanner).toBeVisible();
        await expect(reviewBanner).toHaveAttribute('href', /\/app\/sales\?status=needs_review$/);

        const acceptedRow = saleRow(page, state.salesAcceptedFolio);
        const reviewRow = saleRow(page, state.salesNeedsReviewFolio);
        await expect(acceptedRow).toBeVisible();
        await expect(acceptedRow).toContainText(state.salesCashierName);
        await expect(acceptedRow).toContainText(state.salesDeviceName);
        await expect(acceptedRow).toContainText('Aceptada');
        await expect(acceptedRow).toContainText(/278[.,]40/);
        await expect(reviewRow).toBeVisible();
        await expect(reviewRow).toContainText('Requiere revisión');
        await expect(reviewRow).toContainText(/348[.,]00/);

        await page.locator('#filter_status').selectOption('needs_review');
        await submitFilters(page);
        await expect(page).toHaveURL(/status=needs_review/);
        await expect(reviewRow).toBeVisible();
        await expect(acceptedRow).toHaveCount(0);
        await expect(page.getByRole('link', { name: 'Limpiar' })).toBeVisible();

        await page.getByRole('link', { name: 'Limpiar' }).click();
        await expect(page).toHaveURL(/\/app\/sales$/);
        await expect(acceptedRow).toBeVisible();
        await expect(reviewRow).toBeVisible();

        await page.goto('/app/sales');
        await page.locator('#filter_device').selectOption(String(state.salesSecondDeviceId));
        await submitFilters(page);
        await expect(page).toHaveURL(new RegExp(`device_id=${state.salesSecondDeviceId}`));
        await expect(saleRow(page, state.salesAcceptedFolio)).toHaveCount(0);
        await expect(saleRow(page, state.salesNeedsReviewFolio)).toHaveCount(0);
        await expect(page.getByText('No hay ventas con esos filtros.')).toBeVisible();

        await page.goto('/app/sales');
        await page.locator('#filter_from').fill(state.salesRecentDate);
        await submitFilters(page);
        await expect(page).toHaveURL(new RegExp(`from=${state.salesRecentDate}`));
        await expect(saleRow(page, state.salesAcceptedFolio)).toBeVisible();
        await expect(saleRow(page, state.salesNeedsReviewFolio)).toHaveCount(0);

        await page.goto('/app/sales');
        await page.locator('#filter_to').fill(state.salesOldDate);
        await submitFilters(page);
        await expect(page).toHaveURL(new RegExp(`to=${state.salesOldDate}`));
        await expect(saleRow(page, state.salesNeedsReviewFolio)).toBeVisible();
        await expect(saleRow(page, state.salesAcceptedFolio)).toHaveCount(0);
    });

    test('muestra el detalle de una venta aceptada con descuento, propina, pagos y devoluciones', async ({ page }) => {
        await page.goto(`/app/sales/${state.salesAcceptedId}`);
        await expect(page.getByRole('heading', { name: `Venta ${state.salesAcceptedFolio}` })).toBeVisible();
        await expect(page.getByText('Aceptada').first()).toBeVisible();
        await expect(page.getByText(new RegExp(`Cajero: ${state.salesCashierName}`))).toBeVisible();
        await expect(page.getByText(state.salesDeviceName).first()).toBeVisible();

        const product1Row = page.locator('main table tbody tr').filter({ hasText: state.salesProduct1Name });
        await expect(product1Row).toBeVisible();
        await expect(product1Row).toContainText(state.salesProduct1Sku);
        await expect(product1Row).toContainText(/100[.,]00/);
        await expect(product1Row).toContainText(/10[.,]00/);
        await expect(product1Row).toContainText('Promoción mostrador');
        await expect(product1Row).toContainText('16%');
        await expect(product1Row).toContainText('adic.');
        await expect(product1Row).toContainText(/190[.,]00/);
        await expect(product1Row).toContainText(/220[.,]40/);

        const product2Row = page.locator('main table tbody tr').filter({ hasText: state.salesProduct2Name });
        await expect(product2Row).toBeVisible();
        await expect(product2Row).toContainText(state.salesProduct2Sku);
        await expect(product2Row).toContainText(/50[.,]00/);
        await expect(product2Row).toContainText(/58[.,]00/);

        const cashRow = page.locator('main table tbody tr').filter({ hasText: 'Efectivo' });
        await expect(cashRow).toContainText(/200[.,]00/);
        const cardRow = page.locator('main table tbody tr').filter({ hasText: 'Tarjeta' });
        await expect(cardRow).toContainText(/93[.,]40/);
        await expect(cardRow).toContainText('AUTH-VENTA-1');

        await expect(page.getByText('Resumen', { exact: true })).toBeVisible();
        await expect(page.locator('main span').filter({ hasText: /^Descuento$/ })).toBeVisible();
        await expect(page.getByText('Propina', { exact: true })).toBeVisible();
        await expect(page.getByText('Total cobrado', { exact: true })).toBeVisible();
        await expect(page.getByText(/240[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/38[.,]40/).first()).toBeVisible();
        await expect(page.getByText(/278[.,]40/).first()).toBeVisible();
        await expect(page.getByText(/15[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/293[.,]40/).first()).toBeVisible();

        await expect(page.getByText('Notas', { exact: true })).toBeVisible();
        await expect(page.getByText('Venta de mostrador con propina')).toBeVisible();
        await expect(page.getByText('UUID', { exact: true })).toBeVisible();
        await expect(page.getByText(state.salesBranchName).first()).toBeVisible();
        await expect(page.getByText(state.salesWarehouseName).first()).toBeVisible();

        await expect(page.getByText('Devoluciones y notas de crédito')).toBeVisible();
        await expect(page.getByLabel(`Cantidad a devolver de ${state.salesProduct1Name}`)).toBeVisible();
        await expect(page.getByLabel(`Cantidad a devolver de ${state.salesProduct2Name}`)).toBeVisible();
        await expect(page.getByText(/Disponible para devolver:\s*2/)).toBeVisible();
        await expect(page.getByText(/Disponible para devolver:\s*1/)).toBeVisible();
        await expect(page.locator('#return_refund_method option')).toHaveCount(3);
        await expect(page.getByRole('button', { name: 'Registrar devolución' })).toBeVisible();

        await page.getByRole('link', { name: 'Volver a ventas' }).click();
        await expect(page.getByRole('heading', { name: 'Ventas', exact: true })).toBeVisible();
    });
});

test.describe('ventas como cajero', () => {
    test.use({ storageState: authFile('salesCashier'), extraHTTPHeaders: salesHeaders });

    test('consulta ventas y el detalle con los métodos de reembolso permitidos', async ({ page }) => {
        await page.goto('/app/sales');
        await expect(page.getByRole('heading', { name: 'Ventas', exact: true })).toBeVisible();
        await expect(page.getByRole('link', { name: /1 venta requiere revisión/ })).toBeVisible();
        await expect(saleRow(page, state.salesAcceptedFolio)).toBeVisible();
        await expect(saleRow(page, state.salesNeedsReviewFolio)).toBeVisible();

        await page.goto(`/app/sales/${state.salesAcceptedId}`);
        await expect(page.getByRole('heading', { name: `Venta ${state.salesAcceptedFolio}` })).toBeVisible();
        await expect(page.getByText('Aceptada').first()).toBeVisible();
        await expect(page.getByText(new RegExp(`Cajero: ${state.salesCashierName}`))).toBeVisible();
        await expect(page.getByRole('button', { name: 'Marcar como revisada' })).toHaveCount(0);

        await expect(page.getByLabel(`Cantidad a devolver de ${state.salesProduct1Name}`)).toBeVisible();
        await expect(page.locator('#return_refund_method option')).toHaveCount(2);
        await expect(page.locator('#return_refund_method')).toHaveValue('cash');
        await expect(page.getByRole('button', { name: 'Registrar devolución' })).toBeVisible();
    });
});

test.describe('ventas como almacén', () => {
    test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

    test('no ve ventas en el sidebar y recibe 403', async ({ page }) => {
        await page.goto('/app');
        await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Ventas' })).toHaveCount(0);

        const response = await page.goto('/app/sales');
        expect(response?.status()).toBe(403);
    });
});

test.describe('revisión de ventas como dueño', () => {
    test.use({ storageState: authFile('sales'), extraHTTPHeaders: salesHeaders });

    test('muestra los motivos, pide confirmación y marca la venta como revisada', async ({ page }) => {
        await page.goto(`/app/sales/${state.salesNeedsReviewId}`);
        await expect(page.getByText('Esta venta fue marcada para revisión')).toBeVisible();
        await expect(page.getByRole('heading', { name: `Venta ${state.salesNeedsReviewFolio}` })).toBeVisible();
        await expect(page.getByText('Requiere revisión').first()).toBeVisible();
        await expect(page.getByText('Los totales enviados por el cliente no coinciden con el recálculo del servidor.')).toHaveCount(2);
        await expect(page.getByText('Los pagos no coinciden con el total de la venta.')).toBeVisible();
        await expect(page.getByRole('row').filter({ hasText: 'AUTH-REVISAR' })).toContainText(/100[.,]00/);

        const reviewButton = page.getByRole('button', { name: 'Marcar como revisada' });
        await expect(reviewButton).toBeVisible();

        page.once('dialog', (dialog) => dialog.dismiss());
        await reviewButton.click();
        await expect(page.getByText('Requiere revisión').first()).toBeVisible();
        await expect(reviewButton).toBeVisible();

        page.once('dialog', (dialog) => dialog.accept());
        await reviewButton.click();
        await expect(page.getByText('Venta marcada como revisada.')).toBeVisible();
        await expect(page.getByText('Aceptada').first()).toBeVisible();
        await expect(page.getByText('Requiere revisión')).toHaveCount(0);
        await expect(reviewButton).toHaveCount(0);
        await expect(page.getByText('Esta venta fue marcada para revisión')).toBeVisible();
        await expect(page.getByText(/Revisada el/)).toBeVisible();
        await expect(page.getByText(new RegExp(`por ${state.salesUser.name}`)).first()).toBeVisible();

        await page.goto('/app/sales');
        await expect(page.getByRole('heading', { name: 'Ventas', exact: true })).toBeVisible();
        await expect(page.getByRole('link', { name: /requiere revisión/ })).toHaveCount(0);
        const reviewedRow = saleRow(page, state.salesNeedsReviewFolio);
        await expect(reviewedRow).toContainText('Aceptada');
        await expect(reviewedRow).not.toContainText('Requiere revisión');
    });
});
