import { expect, test, type Locator, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { escapeRegExp, uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const catalogHeaders = { 'X-Tenant': state.catalogTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

function taxForm(page: Page) {
    return page.locator('main form').filter({ has: page.locator('#rate') });
}

function taxRow(page: Page, name: string) {
    return page.locator('main div.rounded-lg.border.p-3').filter({
        has: page.locator('p.font-medium').filter({ hasText: new RegExp(`^${escapeRegExp(name)}$`) }),
    });
}

async function createTax(page: Page, name: string, rate = '16'): Promise<Locator> {
    const form = taxForm(page);

    await form.locator('#name').fill(name);
    await form.locator('#rate').fill(rate);
    await form.getByRole('button', { name: 'Crear impuesto' }).click();

    await expect(page.getByText('Impuesto creado.')).toBeVisible();
    const row = taxRow(page, name);
    await expect(row).toBeVisible();

    return row;
}

async function deleteTax(page: Page, row: Locator, accept = true): Promise<void> {
    page.once('dialog', (dialog) => (accept ? dialog.accept() : dialog.dismiss()));
    await row.getByRole('button', { name: 'Eliminar' }).click();

    if (accept) {
        await expect(page.getByText('Impuesto eliminado.')).toBeVisible();
    } else {
        await expect(row).toBeVisible();
    }
}

test.describe('impuestos como dueño', () => {
    test.use({ storageState: authFile('catalog'), extraHTTPHeaders: catalogHeaders });

    test('muestra el estado vacío y crea un impuesto', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `IVA E2E ${suffix}`;

        await page.goto('/app/taxes');
        await expect(page.getByRole('heading', { name: 'Impuestos' })).toBeVisible();
        await expect(page.getByText('Todavía no hay impuestos.')).toBeVisible();

        const row = await createTax(page, name);
        await expect(row).toContainText(name);
        await expect(row).toContainText('16%');
        await expect(row).toContainText('Se suma al precio');
        await expect(row).toContainText('Activo');
        await expect(row).toContainText('0 productos');

        await deleteTax(page, row);
        await expect(taxRow(page, name)).toHaveCount(0);
        await expect(page.getByText('Todavía no hay impuestos.')).toBeVisible();
    });

    test('rechaza impuestos duplicados y tasas fuera de rango', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Impuesto duplicado ${suffix}`;
        const invalidName = `Impuesto inválido ${suffix}`;

        await page.goto('/app/taxes');
        const row = await createTax(page, name, '16');

        const form = taxForm(page);
        await form.locator('#name').fill(name);
        await form.locator('#rate').fill('8');
        await form.getByRole('button', { name: 'Crear impuesto' }).click();
        await expect(page.getByText('Ese impuesto ya existe en esta tienda.')).toBeVisible();
        await expect(taxRow(page, name)).toHaveCount(1);

        await form.locator('#name').fill(invalidName);
        await form.locator('#rate').fill('150');
        await form.locator('#rate').evaluate((input) => input.removeAttribute('max'));
        await form.getByRole('button', { name: 'Crear impuesto' }).click();
        await expect(page.getByText('La tasa debe estar entre 0 y 100.')).toBeVisible();
        await expect(taxRow(page, invalidName)).toHaveCount(0);

        await deleteTax(page, row);
    });

    test('edita un impuesto, cancela la edición y cambia tasa, incluido y estado', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Impuesto ${suffix}`;
        const editedName = `Impuesto editado ${suffix}`;

        await page.goto('/app/taxes');
        const row = await createTax(page, name, '16');

        await row.getByRole('button', { name: 'Editar' }).click();
        await expect(page.getByText('Editar impuesto', { exact: true })).toBeVisible();

        const form = taxForm(page);
        await expect(form.locator('#name')).toHaveValue(name);
        expect(Number(await form.locator('#rate').inputValue())).toBe(16);
        await expect(form.getByLabel('El precio del producto ya incluye este impuesto')).not.toBeChecked();
        await expect(form.getByLabel('Impuesto activo')).toBeChecked();

        await form.locator('#name').fill('Nombre cancelado');
        await form.getByRole('button', { name: 'Cancelar' }).click();
        await expect(page.getByText('Nuevo impuesto', { exact: true })).toBeVisible();
        await expect(form.locator('#name')).toHaveValue('');
        await expect(taxRow(page, name)).toBeVisible();

        await taxRow(page, name).getByRole('button', { name: 'Editar' }).click();
        await form.locator('#name').fill(editedName);
        await form.locator('#rate').fill('8');
        await form.getByLabel('El precio del producto ya incluye este impuesto').check();
        await form.getByLabel('Impuesto activo').uncheck();
        await form.getByRole('button', { name: 'Guardar cambios' }).click();

        await expect(page.getByText('Impuesto actualizado.')).toBeVisible();
        await expect(page.getByText('Nuevo impuesto', { exact: true })).toBeVisible();

        const editedRow = taxRow(page, editedName);
        await expect(editedRow).toBeVisible();
        await expect(editedRow).toContainText('8%');
        await expect(editedRow).toContainText('Incluido en precio');
        await expect(editedRow).toContainText('Inactivo');
        await expect(taxRow(page, name)).toHaveCount(0);

        await deleteTax(page, editedRow);
    });

    test('pide confirmación antes de eliminar un impuesto', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Impuesto eliminar ${suffix}`;

        await page.goto('/app/taxes');
        const row = await createTax(page, name);

        await deleteTax(page, row, false);
        await expect(page.getByText('Impuesto eliminado.')).toHaveCount(0);

        await deleteTax(page, row, true);
        await expect(taxRow(page, name)).toHaveCount(0);
        await expect(page.getByText('Todavía no hay impuestos.')).toBeVisible();
    });
});

test.describe('impuestos en la tienda principal', () => {
    test.describe('dueño', () => {
        test.use({ storageState: authFile('owner'), extraHTTPHeaders: mainHeaders });

        test('muestra tasa y contador de productos de un impuesto con productos', async ({ page }) => {
            await page.goto('/app/taxes');

            const row = taxRow(page, state.taxName);
            await expect(row).toBeVisible();
            await expect(row).toContainText('16%');
            await expect(row.getByText(/[1-9]\d* productos?/)).toBeVisible();
        });
    });

    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

        test('solo puede consultar impuestos, sin formulario ni acciones', async ({ page }) => {
            await page.goto('/app/taxes');

            await expect(page.getByRole('heading', { name: 'Impuestos' })).toBeVisible();
            await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Impuestos', exact: true })).toBeVisible();
            await expect(page.getByText('Nuevo impuesto', { exact: true })).toHaveCount(0);
            await expect(page.locator('main form')).toHaveCount(0);

            const row = taxRow(page, state.taxName);
            await expect(row).toBeVisible();
            await expect(row.getByRole('button', { name: 'Editar' })).toHaveCount(0);
            await expect(row.getByRole('button', { name: 'Eliminar' })).toHaveCount(0);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

        test('puede gestionar impuestos', async ({ page }) => {
            await page.goto('/app/taxes');

            await expect(page.getByText('Nuevo impuesto', { exact: true })).toBeVisible();
            await expect(taxForm(page)).toBeVisible();

            const row = taxRow(page, state.taxName);
            await expect(row).toBeVisible();
            await expect(row.getByRole('button', { name: 'Editar' })).toBeVisible();
            await expect(row.getByRole('button', { name: 'Eliminar' })).toBeVisible();
        });
    });
});
