import { expect, test, type Locator, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const productsHeaders = { 'X-Tenant': state.productsTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

interface ProductInput {
    name: string;
    sku: string;
    barcode?: string;
    description?: string;
    unit?: string;
    price?: string;
    cost?: string;
    trackStock?: boolean;
    isActive?: boolean;
    initialStock?: string;
    minStock?: string;
}

function productRow(page: Page, sku: string) {
    return page.locator('main table tbody tr').filter({ hasText: sku });
}

function productForm(page: Page) {
    return page.locator('main form');
}

async function fillProductForm(page: Page, data: ProductInput): Promise<void> {
    const form = productForm(page);

    await form.locator('#name').fill(data.name);
    await form.locator('#sku').fill(data.sku);
    await form.locator('#barcode').fill(data.barcode ?? '');
    await form.locator('#category_id').selectOption(String(state.productsCategoryId));
    await form.locator('#tax_id').selectOption(String(state.productsTaxId));
    await form.locator('#unit').selectOption(data.unit ?? 'unit');
    await form.locator('#price').fill(data.price ?? '10');
    await form.locator('#cost').fill(data.cost ?? '0');
    await form.locator('#description').fill(data.description ?? '');

    if (data.trackStock === false) {
        await form.getByLabel('Controlar stock').uncheck();
    } else {
        await form.locator('#warehouse_id').selectOption(String(state.productsWarehouseId));
        await form.locator('#initial_stock').fill(data.initialStock ?? '0');
        await form.locator('#min_stock').fill(data.minStock ?? '0');
    }

    if (data.isActive === false) {
        await form.getByLabel('Producto activo').uncheck();
    }
}

async function createProduct(page: Page, data: ProductInput): Promise<Locator> {
    await page.goto('/app/products/create');
    await expect(page.getByRole('heading', { name: 'Nuevo producto' })).toBeVisible();

    await fillProductForm(page, data);
    await productForm(page).getByRole('button', { name: 'Crear producto' }).click();

    await expect(page).toHaveURL(/\/app\/products$/);
    await expect(page.getByText('Producto creado.')).toBeVisible();

    const row = productRow(page, data.sku);
    await expect(row).toBeVisible();

    return row;
}

async function deleteProduct(page: Page, row: Locator, accept = true): Promise<void> {
    page.once('dialog', (dialog) => (accept ? dialog.accept() : dialog.dismiss()));
    await row.getByRole('button', { name: 'Eliminar' }).click();

    if (accept) {
        await expect(page.getByText('Producto eliminado.')).toBeVisible();
    } else {
        await expect(row).toBeVisible();
    }
}

test.describe('productos como dueño', () => {
    test.use({ storageState: authFile('products'), extraHTTPHeaders: productsHeaders });

    test('muestra el estado vacío y crea un producto con stock inicial', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Producto E2E ${suffix}`;
        const sku = `SKU-${suffix}`;
        const barcode = `7500000${Date.now().toString().slice(-7)}`;

        await page.goto('/app/products');
        await expect(page.getByRole('heading', { name: 'Productos' })).toBeVisible();
        await expect(page.getByText('Todavía no hay productos.')).toBeVisible();

        await page.getByRole('link', { name: 'Nuevo producto' }).click();
        await expect(page).toHaveURL(/\/app\/products\/create$/);
        await expect(page.getByRole('heading', { name: 'Nuevo producto' })).toBeVisible();

        await fillProductForm(page, {
            name,
            sku,
            barcode,
            description: 'Producto de prueba E2E',
            unit: 'kg',
            price: '25.50',
            cost: '10.25',
            initialStock: '12',
            minStock: '3',
        });
        await productForm(page).getByRole('button', { name: 'Crear producto' }).click();

        await expect(page).toHaveURL(/\/app\/products$/);
        await expect(page.getByText('Producto creado.')).toBeVisible();

        const row = productRow(page, sku);
        await expect(row).toBeVisible();
        await expect(row).toContainText(name);
        await expect(row).toContainText(barcode);
        await expect(row).toContainText(state.productsCategoryName);
        await expect(row).toContainText(`${state.productsTaxName} (16%)`);
        await expect(row).toContainText(/25[.,]50/);
        await expect(row.locator('td').nth(4)).toHaveText('12');
        await expect(row).toContainText('Activo');
    });

    test('busca por nombre, SKU y código de barras y limpia el filtro', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Buscable ${suffix}`;
        const sku = `BUS-${suffix}`;
        const barcode = `7700000${Date.now().toString().slice(-7)}`;

        await createProduct(page, {
            name,
            sku,
            barcode,
            trackStock: false,
        });

        const search = page.getByPlaceholder('Buscar por nombre, SKU o código de barras');

        await search.fill(name);
        await page.getByRole('button', { name: 'Buscar' }).click();
        await expect(productRow(page, sku)).toBeVisible();
        await expect(page.locator('main table tbody tr')).toHaveCount(1);

        await search.fill(sku);
        await page.getByRole('button', { name: 'Buscar' }).click();
        await expect(productRow(page, sku)).toBeVisible();
        await expect(page.locator('main table tbody tr')).toHaveCount(1);

        await search.fill(barcode);
        await page.getByRole('button', { name: 'Buscar' }).click();
        await expect(productRow(page, sku)).toBeVisible();
        await expect(page.locator('main table tbody tr')).toHaveCount(1);

        await search.fill(`SIN-RESULTADO-${suffix}`);
        await page.getByRole('button', { name: 'Buscar' }).click();
        await expect(page.getByText('No hay productos que coincidan con la búsqueda.')).toBeVisible();
        await expect(page.locator('main table tbody tr')).toHaveCount(0);

        await page.getByRole('link', { name: 'Limpiar' }).click();
        await expect(page).toHaveURL(/\/app\/products$/);
        await expect(search).toHaveValue('');

        const row = productRow(page, sku);
        await expect(row).toBeVisible();
        await deleteProduct(page, row);
    });

    test('rechaza SKU y código de barras duplicados', async ({ page }) => {
        const suffix = uniqueSuffix();
        const sku = `DUP-${suffix}`;
        const barcode = `7800000${Date.now().toString().slice(-7)}`;

        await createProduct(page, {
            name: `Original ${suffix}`,
            sku,
            barcode,
            trackStock: false,
        });

        await page.goto('/app/products/create');
        await fillProductForm(page, {
            name: `Duplicado ${suffix}`,
            sku,
            barcode,
            trackStock: false,
        });
        await productForm(page).getByRole('button', { name: 'Crear producto' }).click();

        await expect(page.getByText('Ese SKU ya existe en esta tienda.')).toBeVisible();
        await expect(page.getByText('Ese código de barras ya existe en esta tienda.')).toBeVisible();
        await expect(page).toHaveURL(/\/app\/products\/create$/);

        await page.goto('/app/products');
        await deleteProduct(page, productRow(page, sku));
    });

    test('valida los campos obligatorios del producto en el servidor', async ({ page }) => {
        await page.goto('/app/products/create');

        const form = productForm(page);
        await form.locator('#name').evaluate((input) => input.removeAttribute('required'));
        await form.locator('#sku').evaluate((input) => input.removeAttribute('required'));
        await form.getByRole('button', { name: 'Crear producto' }).click();

        await expect(page.getByText('El nombre del producto es obligatorio.')).toBeVisible();
        await expect(page.getByText('El SKU es obligatorio.')).toBeVisible();
        await expect(page).toHaveURL(/\/app\/products\/create$/);
    });

    test('edita un producto sin modificar su stock', async ({ page }) => {
        const suffix = uniqueSuffix();
        const sku = `EDIT-${suffix}`;
        const editedName = `Producto editado ${suffix}`;

        await createProduct(page, {
            name: `Editable ${suffix}`,
            sku,
            barcode: `7900000${Date.now().toString().slice(-7)}`,
            unit: 'kg',
            price: '25.50',
            cost: '10.25',
            initialStock: '12',
            minStock: '3',
        });

        await productRow(page, sku).getByRole('link', { name: 'Editar' }).click();
        await expect(page).toHaveURL(/\/app\/products\/\d+\/edit$/);
        await expect(page.getByRole('heading', { name: 'Editar producto' })).toBeVisible();
        await expect(page.locator('#initial_stock')).toHaveCount(0);
        await expect(page.locator('#min_stock')).toHaveCount(0);
        await expect(page.locator('#warehouse_id')).toHaveCount(0);

        const stockRow = page.locator('main table tbody tr').filter({ hasText: state.productsWarehouseName });
        await expect(stockRow).toContainText(state.productsWarehouseName);
        await expect(stockRow.locator('td').nth(1)).toHaveText('12');
        await expect(stockRow.locator('td').nth(2)).toHaveText('3');

        const form = productForm(page);
        await form.locator('#name').fill(editedName);
        await form.locator('#price').fill('99.90');
        await form.locator('#cost').fill('40');
        await form.locator('#unit').selectOption('box');
        await form.getByLabel('Producto activo').uncheck();
        await form.getByRole('button', { name: 'Guardar cambios' }).click();

        await expect(page).toHaveURL(/\/app\/products$/);
        await expect(page.getByText('Producto actualizado.')).toBeVisible();

        const row = productRow(page, sku);
        await expect(row).toBeVisible();
        await expect(row).toContainText(editedName);
        await expect(row).toContainText(/99[.,]90/);
        await expect(row.locator('td').nth(4)).toHaveText('12');
        await expect(row).toContainText('Inactivo');

        await row.getByRole('link', { name: 'Editar' }).click();
        await expect(form.locator('#name')).toHaveValue(editedName);
        expect(Number(await form.locator('#price').inputValue())).toBe(99.9);
        await expect(form.locator('#unit')).toHaveValue('box');
        await expect(form.getByLabel('Producto activo')).not.toBeChecked();
        await expect(page.locator('main table tbody tr').filter({ hasText: state.productsWarehouseName }).locator('td').nth(1)).toHaveText('12');
    });

    test('bloquea el borrado con movimientos y permite borrar productos sin historial', async ({ page }) => {
        const suffix = uniqueSuffix();
        const withStockSku = `CON-STOCK-${suffix}`;
        const untrackedSku = `SIN-STOCK-${suffix}`;

        await createProduct(page, {
            name: `Con stock ${suffix}`,
            sku: withStockSku,
            initialStock: '5',
            minStock: '1',
        });

        page.once('dialog', (dialog) => dialog.accept());
        await productRow(page, withStockSku).getByRole('button', { name: 'Eliminar' }).click();
        await expect(page.getByText('Este producto tiene movimientos de inventario. Desactívalo en lugar de eliminarlo.')).toBeVisible();
        await expect(productRow(page, withStockSku)).toBeVisible();

        const untrackedRow = await createProduct(page, {
            name: `Sin control ${suffix}`,
            sku: untrackedSku,
            trackStock: false,
        });
        await expect(untrackedRow.locator('td').nth(4)).toHaveText('—');

        await deleteProduct(page, untrackedRow, false);
        await expect(page.getByText('Producto eliminado.')).toHaveCount(0);

        await deleteProduct(page, untrackedRow, true);
        await expect(productRow(page, untrackedSku)).toHaveCount(0);
    });
});

test.describe('productos en la tienda principal', () => {
    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

        test('solo puede consultar productos y no accede a crear o editar', async ({ page }) => {
            await page.goto('/app/products');

            await expect(page.getByRole('heading', { name: 'Productos' })).toBeVisible();
            await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Productos', exact: true })).toBeVisible();
            await expect(page.getByRole('link', { name: 'Nuevo producto' })).toHaveCount(0);
            await expect(page.getByRole('link', { name: 'Importar CSV' })).toHaveCount(0);

            const row = productRow(page, state.productSku);
            await expect(row).toBeVisible();
            await expect(row.getByRole('link', { name: 'Editar' })).toHaveCount(0);
            await expect(row.getByRole('button', { name: 'Eliminar' })).toHaveCount(0);

            const createResponse = await page.goto('/app/products/create');
            expect(createResponse?.status()).toBe(403);

            const editResponse = await page.goto(`/app/products/${state.productId}/edit`);
            expect(editResponse?.status()).toBe(403);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

        test('puede gestionar productos desde el listado', async ({ page }) => {
            await page.goto('/app/products');

            await expect(page.getByRole('link', { name: 'Nuevo producto' })).toBeVisible();
            await expect(page.getByRole('link', { name: 'Importar CSV' })).toBeVisible();

            const row = productRow(page, state.productSku);
            await expect(row).toBeVisible();
            await expect(row.getByRole('link', { name: 'Editar' })).toBeVisible();
            await expect(row.getByRole('button', { name: 'Eliminar' })).toBeVisible();

            const createResponse = await page.goto('/app/products/create');
            expect(createResponse?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Nuevo producto' })).toBeVisible();
        });
    });
});
