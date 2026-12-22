import { expect, test, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const inventoryHeaders = { 'X-Tenant': state.inventoryTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

function stockRow(page: Page, productName: string, warehouseName: string) {
    return page
        .locator('main table tbody tr')
        .filter({ hasText: productName })
        .filter({ hasText: warehouseName });
}

function movementRow(page: Page, note: string) {
    return page.locator('main table tbody tr').filter({ hasText: note });
}

test.describe('inventario y movimientos como dueño', () => {
    test.use({ storageState: authFile('inventory'), extraHTTPHeaders: inventoryHeaders });

    test('muestra stock, filtro de stock bajo, filtro por almacén y botón limpiar', async ({ page }) => {
        await page.goto('/app/inventory');
        await expect(page.getByRole('heading', { name: 'Inventario' })).toBeVisible();
        await expect(page.getByText('Hay 1 producto con stock bajo.')).toBeVisible();
        await expect(page.getByRole('link', { name: 'Mostrar solo esos' })).toHaveAttribute(
            'href',
            /\/app\/inventory\?low_stock=1$/,
        );

        const transferRow = stockRow(page, state.inventoryTransferProductName, state.inventoryWarehouseName);
        const lowRow = stockRow(page, state.inventoryLowProductName, state.inventoryWarehouseName);
        const adjustRow = stockRow(page, state.inventoryAdjustProductName, state.inventoryWarehouseName);

        await expect(page.locator('main table tbody tr')).toHaveCount(3);
        await expect(transferRow).toBeVisible();
        await expect(transferRow).toContainText(state.inventoryTransferProductSku);
        await expect(transferRow).toContainText('Sucursal principal');
        await expect(transferRow.locator('td').nth(2)).toContainText('50 unit');
        await expect(transferRow.locator('td').nth(3)).toHaveText('5');
        await expect(transferRow).toContainText('OK');

        await expect(lowRow).toContainText('2 unit');
        await expect(lowRow).toContainText('Stock bajo');
        await expect(adjustRow).toContainText('10 unit');

        await page.getByRole('link', { name: 'Mostrar solo esos' }).click();
        await expect(page).toHaveURL(/\/app\/inventory\?low_stock=1$/);
        await expect(page.getByLabel('Solo stock bajo')).toBeChecked();
        await expect(lowRow).toBeVisible();
        await expect(page.locator('main table tbody tr')).toHaveCount(1);
        await expect(transferRow).toHaveCount(0);
        await expect(adjustRow).toHaveCount(0);

        await page.getByRole('link', { name: 'Limpiar' }).click();
        await expect(page).toHaveURL(/\/app\/inventory$/);
        await expect(page.getByLabel('Solo stock bajo')).not.toBeChecked();
        await expect(page.locator('main table tbody tr')).toHaveCount(3);

        await page.locator('#filter_warehouse').selectOption(String(state.inventorySecondWarehouseId));
        await page.getByRole('button', { name: 'Filtrar' }).click();
        await expect(page).toHaveURL(new RegExp(`warehouse_id=${state.inventorySecondWarehouseId}`));
        await expect(page.getByText('No hay existencias con esos filtros.')).toBeVisible();

        await page.getByRole('link', { name: 'Limpiar' }).click();
        await expect(page.locator('main table tbody tr')).toHaveCount(3);
    });

    test('registra ajustes manuales y movimientos con cantidad firmada', async ({ page }) => {
        const suffix = uniqueSuffix();
        const downNote = `Conteo bajó ${suffix}`;
        const upNote = `Conteo subió ${suffix}`;

        await page.goto('/app/inventory');

        await page.locator('#adjust_product').selectOption(String(state.inventoryAdjustProductId));
        await page.locator('#adjust_warehouse').selectOption(String(state.inventoryWarehouseId));
        await page.locator('#adjust_quantity').fill('7');
        await page.locator('#adjust_notes').fill(downNote);
        await page.getByRole('button', { name: 'Guardar ajuste' }).click();

        await expect(page.getByText('Stock ajustado.')).toBeVisible();
        let row = stockRow(page, state.inventoryAdjustProductName, state.inventoryWarehouseName);
        await expect(row.locator('td').nth(2)).toContainText('7 unit');

        await page.locator('#adjust_product').selectOption(String(state.inventoryAdjustProductId));
        await page.locator('#adjust_warehouse').selectOption(String(state.inventoryWarehouseId));
        await page.locator('#adjust_quantity').fill('12');
        await page.locator('#adjust_notes').fill(upNote);
        await page.getByRole('button', { name: 'Guardar ajuste' }).click();

        await expect(page.getByText('Stock ajustado.')).toBeVisible();
        row = stockRow(page, state.inventoryAdjustProductName, state.inventoryWarehouseName);
        await expect(row.locator('td').nth(2)).toContainText('12 unit');

        await page.goto('/app/inventory/movements');

        const downRow = movementRow(page, downNote);
        await expect(downRow).toBeVisible();
        await expect(downRow).toContainText(state.inventoryAdjustProductName);
        await expect(downRow).toContainText(state.inventoryWarehouseName);
        await expect(downRow).toContainText('Ajuste');
        await expect(downRow.locator('td').nth(4)).toHaveText('-3');
        await expect(downRow).toContainText(state.inventoryUser.name);
        await expect(downRow).toContainText(downNote);

        const upRow = movementRow(page, upNote);
        await expect(upRow).toBeVisible();
        await expect(upRow).toContainText('Ajuste');
        await expect(upRow.locator('td').nth(4)).toHaveText('+5');
    });

    test('transfiere stock entre almacenes y registra salida y entrada', async ({ page }) => {
        const suffix = uniqueSuffix();
        const note = `Traslado ${suffix}`;

        await page.goto('/app/inventory');

        await page.locator('#transfer_product').selectOption(String(state.inventoryTransferProductId));
        await page.locator('#transfer_from').selectOption(String(state.inventoryWarehouseId));
        await page.locator('#transfer_to').selectOption(String(state.inventorySecondWarehouseId));
        await page.locator('#transfer_quantity').fill('10');
        await page.locator('#transfer_notes').fill(note);
        await page.getByRole('button', { name: 'Transferir' }).click();

        await expect(page.getByText('Transferencia registrada.')).toBeVisible();

        const sourceRow = stockRow(page, state.inventoryTransferProductName, state.inventoryWarehouseName);
        const destinationRow = stockRow(page, state.inventoryTransferProductName, state.inventorySecondWarehouseName);

        await expect(sourceRow.locator('td').nth(2)).toContainText('40 unit');
        await expect(sourceRow).toContainText('OK');
        await expect(destinationRow).toBeVisible();
        await expect(destinationRow).toContainText('Sucursal Inventario 2');
        await expect(destinationRow.locator('td').nth(2)).toContainText('10 unit');
        await expect(destinationRow.locator('td').nth(3)).toHaveText('0');
        await expect(destinationRow).toContainText('OK');

        await page.goto('/app/inventory/movements');

        const movements = movementRow(page, note);
        await expect(movements).toHaveCount(2);

        const outRow = movements.filter({ hasText: 'Transferencia salida' });
        await expect(outRow).toBeVisible();
        await expect(outRow).toContainText(state.inventoryWarehouseName);
        await expect(outRow.locator('td').nth(4)).toHaveText('-10');

        const inRow = movements.filter({ hasText: 'Transferencia entrada' });
        await expect(inRow).toBeVisible();
        await expect(inRow).toContainText(state.inventorySecondWarehouseName);
        await expect(inRow.locator('td').nth(4)).toHaveText('+10');
    });

    test('rechaza transferencias con stock insuficiente o al mismo almacén sin modificar existencias', async ({ page }) => {
        await page.goto('/app/inventory');

        await page.locator('#transfer_product').selectOption(String(state.inventoryLowProductId));
        await page.locator('#transfer_from').selectOption(String(state.inventoryWarehouseId));
        await page.locator('#transfer_to').selectOption(String(state.inventorySecondWarehouseId));
        await page.locator('#transfer_quantity').fill('5');
        await page.locator('#transfer_notes').fill('Sin stock suficiente');
        await page.getByRole('button', { name: 'Transferir' }).click();

        await expect(page.getByText('No hay stock suficiente en el almacén de origen.')).toBeVisible();

        const sourceRow = stockRow(page, state.inventoryLowProductName, state.inventoryWarehouseName);
        await expect(sourceRow.locator('td').nth(2)).toContainText('2 unit');
        await expect(
            stockRow(page, state.inventoryLowProductName, state.inventorySecondWarehouseName),
        ).toHaveCount(0);

        await page.locator('#transfer_product').selectOption(String(state.inventoryLowProductId));
        await page.locator('#transfer_from').selectOption(String(state.inventoryWarehouseId));
        await page.locator('#transfer_to').selectOption(String(state.inventoryWarehouseId));
        await page.locator('#transfer_quantity').fill('1');
        await page.getByRole('button', { name: 'Transferir' }).click();

        await expect(page.getByText('El almacén de destino debe ser distinto al de origen.')).toBeVisible();
        await expect(sourceRow.locator('td').nth(2)).toContainText('2 unit');
        await expect(
            stockRow(page, state.inventoryLowProductName, state.inventorySecondWarehouseName),
        ).toHaveCount(0);
    });

    test('filtra el historial de movimientos por almacén y tipo', async ({ page }) => {
        const suffix = uniqueSuffix();
        const note = `Filtro movimientos ${suffix}`;

        await page.goto('/app/inventory');
        await page.locator('#transfer_product').selectOption(String(state.inventoryTransferProductId));
        await page.locator('#transfer_from').selectOption(String(state.inventoryWarehouseId));
        await page.locator('#transfer_to').selectOption(String(state.inventorySecondWarehouseId));
        await page.locator('#transfer_quantity').fill('1');
        await page.locator('#transfer_notes').fill(note);
        await page.getByRole('button', { name: 'Transferir' }).click();
        await expect(page.getByText('Transferencia registrada.')).toBeVisible();

        await page.goto('/app/inventory/movements');
        await expect(page.getByRole('heading', { name: 'Movimientos de inventario' })).toBeVisible();

        await page.locator('#filter_warehouse').selectOption(String(state.inventorySecondWarehouseId));
        await page.locator('#filter_type').selectOption('transfer_in');
        await page.getByRole('button', { name: 'Filtrar' }).click();

        await expect(page).toHaveURL(/\/app\/inventory\/movements\?/);
        await expect(page).toHaveURL(new RegExp(`warehouse_id=${state.inventorySecondWarehouseId}`));
        await expect(page).toHaveURL(/type=transfer_in/);
        await expect(page.locator('#filter_warehouse')).toHaveValue(String(state.inventorySecondWarehouseId));
        await expect(page.locator('#filter_type')).toHaveValue('transfer_in');

        const filtered = movementRow(page, note);
        await expect(filtered).toHaveCount(1);
        await expect(filtered).toContainText(state.inventorySecondWarehouseName);
        await expect(filtered).toContainText('Transferencia entrada');
        await expect(filtered.locator('td').nth(4)).toHaveText('+1');
        await expect(filtered).toContainText(state.inventoryUser.name);

        await page.getByRole('link', { name: 'Limpiar' }).click();
        await expect(page).toHaveURL(/\/app\/inventory\/movements$/);
        await expect(page.locator('#filter_warehouse')).toHaveValue('');
        await expect(page.locator('#filter_type')).toHaveValue('');
        await expect(movementRow(page, note)).toHaveCount(2);
    });
});

test.describe('permisos de inventario', () => {
    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

        test('no ve inventario ni movimientos en el sidebar y recibe 403', async ({ page }) => {
            await page.goto('/app');

            const nav = page.locator('[data-sidebar="sidebar"]');
            await expect(nav.getByRole('link', { name: 'Inventario', exact: true })).toHaveCount(0);
            await expect(nav.getByRole('link', { name: 'Movimientos', exact: true })).toHaveCount(0);

            const inventoryResponse = await page.goto('/app/inventory');
            expect(inventoryResponse?.status()).toBe(403);

            const movementsResponse = await page.goto('/app/inventory/movements');
            expect(movementsResponse?.status()).toBe(403);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

        test('puede abrir inventario, formularios y movimientos', async ({ page }) => {
            const inventoryResponse = await page.goto('/app/inventory');
            expect(inventoryResponse?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Inventario' })).toBeVisible();
            await expect(page.getByText('Ajuste manual', { exact: true })).toBeVisible();
            await expect(page.getByText('Transferencia', { exact: true })).toBeVisible();
            await expect(page.getByRole('button', { name: 'Guardar ajuste' })).toBeVisible();

            const movementsResponse = await page.goto('/app/inventory/movements');
            expect(movementsResponse?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Movimientos de inventario' })).toBeVisible();
        });
    });
});
