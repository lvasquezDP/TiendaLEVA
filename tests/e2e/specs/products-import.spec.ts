import { expect, test, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const importHeaders = { 'X-Tenant': state.importTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

const CSV_HEADER =
    'nombre,sku,codigo_barras,categoria,impuesto,unidad,precio,costo,descripcion,controlar_stock,activo,stock_inicial,stock_minimo';

function productRow(page: Page, sku: string) {
    return page.locator('main table tbody tr').filter({ hasText: sku });
}

function previewRow(page: Page, sku: string) {
    return page.locator('main table tbody tr').filter({ hasText: sku });
}

function summaryValue(page: Page, label: string) {
    return page.getByText(label, { exact: true }).locator('xpath=following-sibling::div[1]');
}

async function uploadCsv(page: Page, name: string, contents: string): Promise<void> {
    const submit = page.getByRole('button', { name: 'Revisar archivo' });

    await page.locator('#file').setInputFiles({
        name,
        mimeType: 'text/csv',
        buffer: Buffer.from(contents, 'utf8'),
    });
    await expect(submit).toBeEnabled();
    await submit.click();
}

async function createExistingProduct(page: Page, name: string, sku: string, initialStock: string): Promise<void> {
    await page.goto('/app/products/create');

    const form = page.locator('main form');
    await form.locator('#name').fill(name);
    await form.locator('#sku').fill(sku);
    await form.locator('#category_id').selectOption(String(state.importCategoryId));
    await form.locator('#tax_id').selectOption(String(state.importTaxId));
    await form.locator('#price').fill('100');
    await form.locator('#cost').fill('60');
    await form.locator('#warehouse_id').selectOption(String(state.importWarehouseId));
    await form.locator('#initial_stock').fill(initialStock);
    await form.locator('#min_stock').fill('2');
    await form.getByRole('button', { name: 'Crear producto' }).click();

    await expect(page).toHaveURL(/\/app\/products$/);
    await expect(page.getByText('Producto creado.')).toBeVisible();
}

test.describe('importación CSV como dueño', () => {
    test.use({ storageState: authFile('import'), extraHTTPHeaders: importHeaders });

    test('descarga la plantilla y rechaza un CSV mal formado', async ({ page }) => {
        await page.goto('/app/products/import');
        await expect(page.getByRole('heading', { name: 'Importar productos' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Revisar archivo' })).toBeDisabled();

        const templateLink = page.getByRole('link', { name: /Descargar plantilla CSV/ });
        await expect(templateLink).toHaveAttribute('href', /\/app\/products\/import\/template$/);
        await expect(templateLink).toHaveAttribute('download', '');

        const templateResponse = await page.request.get((await templateLink.getAttribute('href'))!);
        expect(templateResponse.status()).toBe(200);
        expect(templateResponse.headers()['content-type']).toContain('text/csv');
        expect(templateResponse.headers()['content-disposition']).toContain('plantilla-productos.csv');

        const template = await templateResponse.text();
        expect(template).toContain('nombre,sku,codigo_barras,categoria,impuesto');
        expect(template).toContain('Producto de ejemplo,SKU-001');

        await uploadCsv(page, 'invalido.csv', 'nombre,precio\nProducto,10\n');

        await expect(page).toHaveURL(/\/app\/products\/import$/);
        await expect(page.getByText('Faltan columnas obligatorias: sku.')).toBeVisible();
    });

    test('muestra vista previa mixta, importa nuevos y actualiza existentes sin tocar stock', async ({ page }) => {
        const suffix = uniqueSuffix();
        const existingSku = `CSV-EXIST-${suffix}`;
        const existingEditedName = `Existente editado ${suffix}`;
        const newSku = `CSV-NEW-${suffix}`;
        const newName = `Nuevo CSV ${suffix}`;
        const badSku = `CSV-BAD-${suffix}`;
        const badCategory = `Desconocida-${suffix}`;
        const csv = [
            CSV_HEADER,
            `${newName},${newSku},7501111111111,${state.importCategoryName},${state.importTaxName},kg,150,90,Descripcion nueva,1,1,10,2`,
            `${existingEditedName},${existingSku},,${state.importCategoryName},${state.importTaxName},unit,120,50,,1,0,999,5`,
            `Sin categoria ${suffix},${badSku},,${badCategory},${state.importTaxName},unit,10,0,,1,1,0,0`,
        ].join('\n');

        await createExistingProduct(page, `Existente ${suffix}`, existingSku, '7');

        await page.goto('/app/products/import');
        await uploadCsv(page, 'mixto.csv', csv);

        await expect(page.getByText('Vista previa', { exact: true })).toBeVisible();
        await expect(summaryValue(page, 'Filas del archivo')).toHaveText('3');
        await expect(summaryValue(page, 'Productos nuevos')).toHaveText('1');
        await expect(summaryValue(page, 'A actualizar (mismo SKU)')).toHaveText('1');
        await expect(summaryValue(page, 'Filas con errores')).toHaveText('1');

        const previewCreate = previewRow(page, newSku);
        await expect(previewCreate).toContainText(newName);
        await expect(previewCreate).toContainText('Crear');
        await expect(previewCreate).toContainText(state.importCategoryName);
        await expect(previewCreate.locator('td').nth(5)).toHaveText('10');

        const previewUpdate = previewRow(page, existingSku);
        await expect(previewUpdate).toContainText(existingEditedName);
        await expect(previewUpdate).toContainText('Actualizar');

        const previewError = previewRow(page, badSku);
        await expect(previewError).toContainText('Error');
        await expect(previewError).toContainText(`Categoría no encontrada: ${badCategory}.`);

        await page.locator('#warehouse_id').selectOption(String(state.importWarehouseId));
        await page.getByRole('button', { name: /Importar 2 productos/ }).click();

        await expect(page).toHaveURL(/\/app\/products$/);
        await expect(
            page.getByText('Importación completada: 1 creados, 1 actualizados, 1 filas con errores omitidas.'),
        ).toBeVisible();

        const search = page.getByPlaceholder('Buscar por nombre, SKU o código de barras');

        await search.fill(newSku);
        await page.getByRole('button', { name: 'Buscar' }).click();
        const newRow = productRow(page, newSku);
        await expect(newRow).toBeVisible();
        await expect(newRow).toContainText(newName);
        await expect(newRow).toContainText(state.importCategoryName);
        await expect(newRow).toContainText(`${state.importTaxName} (16%)`);
        await expect(newRow.locator('td').nth(4)).toHaveText('10');

        await search.fill(existingSku);
        await page.getByRole('button', { name: 'Buscar' }).click();
        const existingRow = productRow(page, existingSku);
        await expect(existingRow).toBeVisible();
        await expect(existingRow).toContainText(existingEditedName);
        await expect(existingRow).toContainText('Inactivo');
        await expect(existingRow).toContainText(/120[.,]00/);
        await expect(existingRow.locator('td').nth(4)).toHaveText('7');

        await search.fill(badSku);
        await page.getByRole('button', { name: 'Buscar' }).click();
        await expect(page.getByText('No hay productos que coincidan con la búsqueda.')).toBeVisible();
        await expect(productRow(page, badSku)).toHaveCount(0);
    });

    test('deshabilita confirmar cuando todas las filas tienen errores y permite subir otro archivo', async ({ page }) => {
        const suffix = uniqueSuffix();
        const sku = `CSV-SIN-NOMBRE-${suffix}`;
        const csv = [
            CSV_HEADER,
            `,${sku},,${state.importCategoryName},${state.importTaxName},unit,10,0,,1,1,0,0`,
        ].join('\n');

        await page.goto('/app/products/import');
        await uploadCsv(page, 'solo-errores.csv', csv);

        await expect(page.getByText('Vista previa', { exact: true })).toBeVisible();
        await expect(summaryValue(page, 'Filas del archivo')).toHaveText('1');
        await expect(summaryValue(page, 'Productos nuevos')).toHaveText('0');
        await expect(summaryValue(page, 'A actualizar (mismo SKU)')).toHaveText('0');
        await expect(summaryValue(page, 'Filas con errores')).toHaveText('1');

        const previewError = previewRow(page, sku);
        await expect(previewError).toContainText('Error');
        await expect(previewError).toContainText('El nombre es obligatorio.');
        await expect(page.getByRole('button', { name: 'Importar 0 productos' })).toBeDisabled();

        await page.getByRole('link', { name: 'Subir otro archivo' }).click();
        await expect(page).toHaveURL(/\/app\/products\/import$/);
        await expect(page.getByRole('heading', { name: 'Importar productos' })).toBeVisible();
        await expect(page.locator('#file')).toBeVisible();
    });
});

test.describe('permisos de importación CSV', () => {
    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

        test('no ve importar CSV y recibe 403 en la ruta', async ({ page }) => {
            await page.goto('/app/products');
            await expect(page.getByRole('link', { name: 'Importar CSV' })).toHaveCount(0);

            const response = await page.goto('/app/products/import');
            expect(response?.status()).toBe(403);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

        test('puede abrir la importación CSV', async ({ page }) => {
            const response = await page.goto('/app/products/import');
            expect(response?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Importar productos' })).toBeVisible();
            await expect(page.locator('#file')).toBeVisible();
        });
    });
});
