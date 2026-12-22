import { expect, test, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { escapeRegExp, uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const returnsHeaders = { 'X-Tenant': state.returnsTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

function creditNoteRow(page: Page, folio: string) {
    return page.locator('main table tbody tr').filter({ hasText: folio });
}

async function getStockQuantity(page: Page): Promise<number> {
    await page.goto('/app/inventory');
    await expect(page.getByRole('heading', { name: 'Inventario', exact: true })).toBeVisible();

    const row = page.locator('main table tbody tr').filter({ hasText: state.returnsProductName });
    await expect(row).toBeVisible();

    const text = await row.locator('td').nth(2).innerText();
    const match = text.match(/-?\d+(?:[.,]\d+)?/);
    expect(match).not.toBeNull();

    return Number(match![0].replace(',', '.'));
}

test.describe('devoluciones y notas de crédito como dueño', () => {
    test.use({ storageState: authFile('returns'), extraHTTPHeaders: returnsHeaders });

    test('valida la cantidad máxima en el navegador y muestra el listado vacío', async ({ page }) => {
        await page.goto(`/app/sales/${state.returnsValidationSaleId}`);
        await expect(page.getByRole('heading', { name: `Venta ${state.returnsValidationSaleFolio}` })).toBeVisible();
        await expect(page.getByText(/Disponible para devolver:\s*1/)).toBeVisible();

        const returnForm = page.locator('form').filter({ has: page.locator('#return_refund_method') });
        const quantityInput = page.getByLabel(`Cantidad a devolver de ${state.returnsProductName}`);

        await quantityInput.fill('2');
        await expect(quantityInput).toHaveJSProperty('validity.rangeOverflow', true);
        await page.locator('#return_notes').fill('Intento de sobredevolución');
        await returnForm.getByRole('button', { name: 'Registrar devolución' }).click();

        await expect(page).toHaveURL(new RegExp(`/app/sales/${state.returnsValidationSaleId}$`));
        await expect(page.getByRole('link', { name: 'Ver nota' })).toHaveCount(0);
        await expect(page.getByText(/Disponible para devolver:\s*1/)).toBeVisible();
        await expect(page.getByText(/supera lo disponible/)).toHaveCount(0);

        await page.goto('/app/credit-notes');
        await expect(page.getByRole('heading', { name: 'Devoluciones y notas de crédito', exact: true })).toBeVisible();
        await expect(page.getByText('Todavía no hay devoluciones registradas.')).toBeVisible();
    });

    test('registra una devolución parcial con método distinto al original, muestra la nota y repone stock', async ({ page }) => {
        const suffix = uniqueSuffix();
        const notes = `Producto dañado en mostrador ${suffix}`;

        const stockBefore = await getStockQuantity(page);

        await page.goto(`/app/sales/${state.returnsOwnerSaleId}`);
        await expect(page.getByRole('heading', { name: `Venta ${state.returnsOwnerSaleFolio}` })).toBeVisible();
        await expect(page.getByText('Aceptada').first()).toBeVisible();

        const returnForm = page.locator('form').filter({ has: page.locator('#return_refund_method') });
        const quantityInput = page.getByLabel(`Cantidad a devolver de ${state.returnsProductName}`);
        await expect(quantityInput).toBeVisible();
        await expect(page.getByText(/Disponible para devolver:\s*3/)).toBeVisible();

        const methodSelect = page.locator('#return_refund_method');
        await expect(methodSelect.locator('option')).toHaveCount(3);
        await expect(methodSelect.locator('option')).toContainText(['Efectivo', 'Tarjeta', 'Transferencia']);

        await returnForm.getByRole('button', { name: 'Registrar devolución' }).click();
        await expect(page.getByText('Indica al menos una cantidad a devolver.')).toBeVisible();

        await quantityInput.fill('1');
        await methodSelect.selectOption('cash');
        await page.locator('#return_notes').fill(notes);
        await returnForm.getByRole('button', { name: 'Registrar devolución' }).click();

        await expect(page).toHaveURL(/\/app\/credit-notes\/\d+$/);
        await expect(page.getByText(/Nota de crédito NC-\d+ registrada\./)).toBeVisible();

        const heading = page.getByRole('heading', { name: /^Nota de crédito NC-\d+$/ });
        await expect(heading).toBeVisible();
        const headingText = await heading.innerText();
        const folio = headingText.replace('Nota de crédito ', '').trim();
        const creditNoteUrl = page.url();

        await expect(page.getByText('Backoffice', { exact: true })).toBeVisible();
        await expect(page.getByText(new RegExp(`Venta ${escapeRegExp(state.returnsOwnerSaleFolio)}`))).toBeVisible();
        await expect(page.getByText(new RegExp(`Cajero: ${escapeRegExp(state.returnsOwnerName)}`)).first()).toBeVisible();
        await expect(page.getByText('Total devuelto', { exact: true })).toBeVisible();
        await expect(page.getByText('Cajero / responsable', { exact: true })).toBeVisible();
        await expect(page.getByText(state.returnsOwnerName).first()).toBeVisible();
        await expect(page.getByText('Registro de devolución')).toBeVisible();
        await expect(page.getByText('Reposición de stock', { exact: true })).toBeVisible();
        await expect(page.getByText(state.returnsWarehouseName).first()).toBeVisible();
        await expect(page.getByText(state.returnsBranchName).first()).toBeVisible();
        await expect(page.getByText(/116[.,]00/).first()).toBeVisible();

        const itemRow = page.locator('main table tbody tr').filter({ hasText: state.returnsProductName });
        await expect(itemRow).toBeVisible();
        await expect(itemRow).toContainText(state.returnsProductSku);
        await expect(itemRow).toContainText('16%');
        await expect(itemRow).toContainText('adic.');
        await expect(itemRow).toContainText(/100[.,]00/);
        await expect(itemRow).toContainText(/116[.,]00/);

        await expect(page.getByText('Total reembolsado', { exact: true })).toBeVisible();
        await expect(page.getByText('Notas', { exact: true })).toBeVisible();
        await expect(page.getByText(notes)).toBeVisible();

        await page.getByRole('link', { name: 'Ver venta original' }).click();
        await expect(page.getByRole('heading', { name: `Venta ${state.returnsOwnerSaleFolio}` })).toBeVisible();
        const saleItemRow = page.locator('main table tbody tr').filter({ hasText: state.returnsProductName });
        await expect(saleItemRow.locator('td').nth(2)).toContainText('1');
        await expect(page.getByText(/Disponible para devolver:\s*2/)).toBeVisible();
        await expect(page.getByText(folio).first()).toBeVisible();
        await expect(page.getByRole('link', { name: 'Ver nota' })).toBeVisible();

        const stockAfter = await getStockQuantity(page);
        expect(stockAfter).toBe(stockBefore + 1);

        await page.goto('/app/credit-notes');
        await expect(page.getByRole('heading', { name: 'Devoluciones y notas de crédito', exact: true })).toBeVisible();
        const row = creditNoteRow(page, folio);
        await expect(row).toBeVisible();
        await expect(row).toContainText(state.returnsOwnerSaleFolio);
        await expect(row).toContainText('Efectivo');
        await expect(row).toContainText(/116[.,]00/);
        await expect(row).toContainText('Backoffice');
        await expect(row).toContainText(state.returnsOwnerName);

        await row.getByRole('link', { name: 'Ver nota' }).click();
        await expect(page).toHaveURL(creditNoteUrl);
        await expect(page.getByRole('heading', { name: `Nota de crédito ${folio}` })).toBeVisible();
    });
});

test.describe('devoluciones como cajero', () => {
    test.use({ storageState: authFile('returnsCashier'), extraHTTPHeaders: returnsHeaders });

    test('solo ofrece el método de reembolso original en el formulario de devolución', async ({ page }) => {
        await page.goto('/app');
        await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Devoluciones', exact: true })).toBeVisible();

        await page.goto(`/app/sales/${state.returnsCashierSaleId}`);
        await expect(page.getByRole('heading', { name: `Venta ${state.returnsCashierSaleFolio}` })).toBeVisible();

        const methodSelect = page.locator('#return_refund_method');
        await expect(methodSelect.locator('option')).toHaveCount(1);
        await expect(methodSelect).toHaveValue('cash');
        await expect(methodSelect.locator('option')).toHaveText('Efectivo');
        await expect(page.getByText(/Disponible para devolver:\s*2/)).toBeVisible();
        await expect(page.getByRole('button', { name: 'Registrar devolución' })).toBeVisible();
    });
});

test.describe('devoluciones como almacén', () => {
    test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

    test('no ve devoluciones en el sidebar y recibe 403', async ({ page }) => {
        await page.goto('/app');
        await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Devoluciones', exact: true })).toHaveCount(0);

        const response = await page.goto('/app/credit-notes');
        expect(response?.status()).toBe(403);
    });
});
