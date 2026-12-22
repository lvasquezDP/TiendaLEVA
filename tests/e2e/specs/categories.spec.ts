import { expect, test, type Locator, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { escapeRegExp, uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const catalogHeaders = { 'X-Tenant': state.catalogTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

function categoryForm(page: Page) {
    return page.locator('main form').filter({ has: page.locator('#name') });
}

function categoryRow(page: Page, name: string) {
    return page.locator('main div.rounded-lg.border.p-3').filter({
        has: page.locator('p.font-medium').filter({ hasText: new RegExp(`^${escapeRegExp(name)}$`) }),
    });
}

async function createCategory(page: Page, name: string, description = ''): Promise<Locator> {
    const form = categoryForm(page);

    await form.locator('#name').fill(name);
    await form.locator('#description').fill(description);
    await form.getByRole('button', { name: 'Crear categoría' }).click();

    await expect(page.getByText('Categoría creada.')).toBeVisible();
    const row = categoryRow(page, name);
    await expect(row).toBeVisible();

    return row;
}

async function deleteCategory(page: Page, row: Locator, accept = true): Promise<void> {
    page.once('dialog', (dialog) => (accept ? dialog.accept() : dialog.dismiss()));
    await row.getByRole('button', { name: 'Eliminar' }).click();

    if (accept) {
        await expect(page.getByText('Categoría eliminada.')).toBeVisible();
    } else {
        await expect(row).toBeVisible();
    }
}

test.describe('categorías como dueño', () => {
    test.use({ storageState: authFile('catalog'), extraHTTPHeaders: catalogHeaders });

    test('muestra el estado vacío y crea una categoría con su contador de productos', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Categoría ${suffix}`;
        const description = `Descripción ${suffix}`;

        await page.goto('/app/categories');
        await expect(page.getByRole('heading', { name: 'Categorías' })).toBeVisible();
        await expect(page.getByText('Todavía no hay categorías.')).toBeVisible();

        const row = await createCategory(page, name, description);
        await expect(row).toContainText('Activa');
        await expect(row).toContainText(description);
        await expect(row).toContainText('0 productos');

        await deleteCategory(page, row);
        await expect(categoryRow(page, name)).toHaveCount(0);
        await expect(page.getByText('Todavía no hay categorías.')).toBeVisible();
    });

    test('rechaza una categoría duplicada', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Categoría duplicada ${suffix}`;

        await page.goto('/app/categories');
        const row = await createCategory(page, name, 'Original');

        const form = categoryForm(page);
        await form.locator('#name').fill(name);
        await form.locator('#description').fill('Duplicada');
        await form.getByRole('button', { name: 'Crear categoría' }).click();

        await expect(page.getByText('Esa categoría ya existe en esta tienda.')).toBeVisible();
        await expect(categoryRow(page, name)).toHaveCount(1);

        await deleteCategory(page, row);
    });

    test('edita una categoría, cancela la edición y permite desactivarla', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Categoría ${suffix}`;
        const editedName = `Categoría editada ${suffix}`;

        await page.goto('/app/categories');
        const row = await createCategory(page, name, 'Descripción original');

        await row.getByRole('button', { name: 'Editar' }).click();
        await expect(page.getByText('Editar categoría', { exact: true })).toBeVisible();

        const form = categoryForm(page);
        await expect(form.locator('#name')).toHaveValue(name);
        await expect(form.locator('#description')).toHaveValue('Descripción original');

        await form.locator('#name').fill('Nombre cancelado');
        await form.getByRole('button', { name: 'Cancelar' }).click();
        await expect(page.getByText('Nueva categoría', { exact: true })).toBeVisible();
        await expect(form.locator('#name')).toHaveValue('');
        await expect(categoryRow(page, name)).toBeVisible();

        await categoryRow(page, name).getByRole('button', { name: 'Editar' }).click();
        await form.locator('#name').fill(editedName);
        await form.locator('#description').fill('Descripción actualizada');
        await form.getByLabel('Categoría activa').uncheck();
        await form.getByRole('button', { name: 'Guardar cambios' }).click();

        await expect(page.getByText('Categoría actualizada.')).toBeVisible();
        await expect(page.getByText('Nueva categoría', { exact: true })).toBeVisible();

        const editedRow = categoryRow(page, editedName);
        await expect(editedRow).toBeVisible();
        await expect(editedRow).toContainText('Inactiva');
        await expect(editedRow).toContainText('Descripción actualizada');
        await expect(categoryRow(page, name)).toHaveCount(0);

        await deleteCategory(page, editedRow);
    });

    test('pide confirmación antes de eliminar una categoría', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Categoría eliminar ${suffix}`;

        await page.goto('/app/categories');
        const row = await createCategory(page, name);

        await deleteCategory(page, row, false);
        await expect(page.getByText('Categoría eliminada.')).toHaveCount(0);

        await deleteCategory(page, row, true);
        await expect(categoryRow(page, name)).toHaveCount(0);
        await expect(page.getByText('Todavía no hay categorías.')).toBeVisible();
    });
});

test.describe('categorías en la tienda principal', () => {
    test.describe('dueño', () => {
        test.use({ storageState: authFile('owner'), extraHTTPHeaders: mainHeaders });

        test('muestra el contador de productos de una categoría con productos', async ({ page }) => {
            await page.goto('/app/categories');

            const row = categoryRow(page, state.categoryName);
            await expect(row).toBeVisible();
            await expect(row.getByText(/[1-9]\d* productos?/)).toBeVisible();
        });
    });

    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

        test('solo puede consultar categorías, sin formulario ni acciones', async ({ page }) => {
            await page.goto('/app/categories');

            await expect(page.getByRole('heading', { name: 'Categorías' })).toBeVisible();
            await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Categorías', exact: true })).toBeVisible();
            await expect(page.getByText('Nueva categoría', { exact: true })).toHaveCount(0);
            await expect(page.locator('main form')).toHaveCount(0);

            const row = categoryRow(page, state.categoryName);
            await expect(row).toBeVisible();
            await expect(row.getByRole('button', { name: 'Editar' })).toHaveCount(0);
            await expect(row.getByRole('button', { name: 'Eliminar' })).toHaveCount(0);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

        test('puede gestionar categorías', async ({ page }) => {
            await page.goto('/app/categories');

            await expect(page.getByText('Nueva categoría', { exact: true })).toBeVisible();
            await expect(categoryForm(page)).toBeVisible();

            const row = categoryRow(page, state.categoryName);
            await expect(row).toBeVisible();
            await expect(row.getByRole('button', { name: 'Editar' })).toBeVisible();
            await expect(row.getByRole('button', { name: 'Eliminar' })).toBeVisible();
        });
    });
});
