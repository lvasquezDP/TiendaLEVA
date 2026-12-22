import { expect, test, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { escapeRegExp, uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const posDevicesHeaders = { 'X-Tenant': state.posDevicesTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

function deviceRow(page: Page, name: string) {
    return page.locator('main table tbody tr').filter({
        has: page.locator('p.font-medium').filter({ hasText: new RegExp(`^${escapeRegExp(name)}$`) }),
    });
}

function displayedPairingCode(page: Page) {
    return page.locator('p.font-mono.text-3xl');
}

async function createDevice(page: Page, name: string, branchId: number, warehouseId: number): Promise<string> {
    await page.locator('#device_name').fill(name);
    await page.locator('#device_branch').selectOption(String(branchId));
    await page.locator('#device_warehouse').selectOption(String(warehouseId));
    await page.getByRole('button', { name: 'Crear terminal' }).click();

    await expect(page.getByText('Terminal POS creada. Comparte el código de emparejamiento con el dispositivo.')).toBeVisible();
    await expect(displayedPairingCode(page)).toHaveText(/^[A-Z0-9]{8}$/);
    await expect(deviceRow(page, name)).toBeVisible();

    return (await displayedPairingCode(page).innerText()).trim();
}

test.describe('terminales POS como dueño', () => {
    test.use({ storageState: authFile('posDevices'), extraHTTPHeaders: posDevicesHeaders });

    test('crea una terminal, muestra el código una sola vez y filtra almacenes por sucursal', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Caja Norte ${suffix}`;

        await page.goto('/app/pos-devices');
        await expect(page.getByRole('heading', { name: 'Terminales POS' })).toBeVisible();
        await expect(page.getByText('Todavía no hay terminales POS registradas.')).toBeVisible();

        const branchSelect = page.locator('#device_branch');
        const warehouseSelect = page.locator('#device_warehouse');

        await expect(branchSelect).toHaveValue(String(state.posDevicesBranch1Id));
        await expect(warehouseSelect).toHaveValue(String(state.posDevicesWarehouse1Id));
        await expect(warehouseSelect.locator('option')).toHaveCount(2);
        await expect(warehouseSelect.locator('option')).toContainText(['Selecciona un almacén', state.posDevicesWarehouse1Name]);

        await branchSelect.selectOption(String(state.posDevicesBranch2Id));
        await expect(warehouseSelect).toHaveValue(String(state.posDevicesWarehouse2Id));
        await expect(warehouseSelect.locator('option')).toHaveCount(2);
        await expect(warehouseSelect.locator('option')).toContainText(['Selecciona un almacén', state.posDevicesWarehouse2Name]);

        await branchSelect.selectOption(String(state.posDevicesBranch1Id));
        await expect(warehouseSelect).toHaveValue(String(state.posDevicesWarehouse1Id));

        await branchSelect.selectOption(String(state.posDevicesBranch2Id));
        const code = await createDevice(page, name, state.posDevicesBranch2Id, state.posDevicesWarehouse2Id);

        expect(code).toMatch(/^[A-Z0-9]{8}$/);
        await expect(page.getByText(`Código de emparejamiento para "${name}"`)).toBeVisible();
        await expect(page.getByText('Válido por 15 minutos y de un solo uso.')).toBeVisible();
        await expect(page.getByText('Este código no se volverá a mostrar.')).toBeVisible();

        const row = deviceRow(page, name);
        await expect(row).toContainText(state.posDevicesBranch2Name);
        await expect(row).toContainText(state.posDevicesWarehouse2Name);
        await expect(row).toContainText('Pendiente');
        await expect(row).toContainText('Código vence');
        await expect(row.locator('p.font-mono.text-xs')).toHaveText(/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i);

        await page.reload();
        await expect(page.getByRole('heading', { name: 'Terminales POS' })).toBeVisible();
        await expect(page.getByText(`Código de emparejamiento para "${name}"`)).toHaveCount(0);
        await expect(displayedPairingCode(page)).toHaveCount(0);
        await expect(deviceRow(page, name)).toContainText('Pendiente');
    });

    test('regenera el código, empareja la terminal en el POS y refleja el estado emparejada', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Caja Sync ${suffix}`;

        await page.goto('/app/pos-devices');
        await expect(page.getByRole('heading', { name: 'Terminales POS' })).toBeVisible();

        const firstCode = await createDevice(page, name, state.posDevicesBranch1Id, state.posDevicesWarehouse1Id);

        page.once('dialog', (dialog) => dialog.accept());
        await deviceRow(page, name).getByRole('button', { name: 'Generar código' }).click();
        await expect(page.getByText('Código de emparejamiento generado. El token anterior de esta terminal quedó invalidado.')).toBeVisible();
        const secondCode = (await displayedPairingCode(page).innerText()).trim();
        expect(secondCode).toMatch(/^[A-Z0-9]{8}$/);
        expect(secondCode).not.toBe(firstCode);

        await page.goto('/pos');
        await expect(page.getByTestId('pos-pairing-input')).toBeVisible();

        await page.getByTestId('pos-pairing-input').fill(firstCode);
        await page.getByTestId('pos-pair-submit').click();
        await expect(page.getByText('El código de emparejamiento es inválido o expiró.')).toBeVisible();

        await page.getByTestId('pos-pairing-input').fill(secondCode);
        await page.getByTestId('pos-pair-submit').click();
        await expect(page.getByRole('heading', { name: new RegExp(escapeRegExp(name)) })).toBeVisible();

        await page.goto('/app/pos-devices');
        await expect(page.getByRole('heading', { name: 'Terminales POS' })).toBeVisible();
        const row = deviceRow(page, name);
        await expect(row).toContainText('Emparejada');
        await expect(row).not.toContainText('Código vence');
        await expect(row.locator('td').nth(3)).not.toHaveText('—');
    });

    test('regenera y revoca una terminal solo tras confirmar el diálogo', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Caja Revocar ${suffix}`;

        await page.goto('/app/pos-devices');
        await expect(page.getByRole('heading', { name: 'Terminales POS' })).toBeVisible();

        const originalCode = await createDevice(page, name, state.posDevicesBranch1Id, state.posDevicesWarehouse1Id);
        const row = deviceRow(page, name);

        page.once('dialog', (dialog) => dialog.dismiss());
        await row.getByRole('button', { name: 'Generar código' }).click();
        await expect(page.getByText('Código de emparejamiento generado. El token anterior de esta terminal quedó invalidado.')).toHaveCount(0);
        await expect(displayedPairingCode(page)).toHaveText(originalCode);

        page.once('dialog', (dialog) => dialog.accept());
        await row.getByRole('button', { name: 'Generar código' }).click();
        await expect(page.getByText('Código de emparejamiento generado. El token anterior de esta terminal quedó invalidado.')).toBeVisible();
        const regeneratedCode = (await displayedPairingCode(page).innerText()).trim();
        expect(regeneratedCode).not.toBe(originalCode);

        page.once('dialog', (dialog) => dialog.dismiss());
        await row.getByRole('button', { name: 'Revocar' }).click();
        await expect(row).toContainText('Pendiente');
        await expect(row.getByRole('button', { name: 'Revocar' })).toBeVisible();
        await expect(page.getByText('Terminal POS revocada. Deberá emparejarse de nuevo para usarse.')).toHaveCount(0);

        page.once('dialog', (dialog) => dialog.accept());
        await row.getByRole('button', { name: 'Revocar' }).click();
        await expect(page.getByText('Terminal POS revocada. Deberá emparejarse de nuevo para usarse.')).toBeVisible();
        await expect(row).toContainText('Revocada');
        await expect(row.getByRole('button', { name: 'Revocar' })).toHaveCount(0);
        await expect(row.getByRole('button', { name: 'Generar código' })).toBeVisible();
        await expect(displayedPairingCode(page)).toHaveCount(0);

        page.once('dialog', (dialog) => dialog.accept());
        await row.getByRole('button', { name: 'Generar código' }).click();
        await expect(page.getByText('Código de emparejamiento generado. El token anterior de esta terminal quedó invalidado.')).toBeVisible();
        await expect(row).toContainText('Pendiente');
        await expect(row.getByRole('button', { name: 'Revocar' })).toBeVisible();
        await expect(displayedPairingCode(page)).toHaveText(/^[A-Z0-9]{8}$/);
    });

    test('valida nombre obligatorio y rechaza terminales con nombre duplicado', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Caja Duplicada ${suffix}`;

        await page.goto('/app/pos-devices');
        await expect(page.getByRole('heading', { name: 'Terminales POS' })).toBeVisible();

        await page.getByRole('button', { name: 'Crear terminal' }).click();
        await expect(page.getByText('El nombre de la terminal es obligatorio.')).toBeVisible();

        await page.locator('#device_name').fill(name);
        await page.getByRole('button', { name: 'Crear terminal' }).click();
        await expect(page.getByText('Terminal POS creada. Comparte el código de emparejamiento con el dispositivo.')).toBeVisible();
        await expect(deviceRow(page, name)).toHaveCount(1);

        await page.locator('#device_name').fill(name);
        await page.getByRole('button', { name: 'Crear terminal' }).click();
        await expect(page.getByText('Ya existe una terminal con ese nombre en esta tienda.')).toBeVisible();
        await expect(deviceRow(page, name)).toHaveCount(1);
    });
});

test.describe('permisos de terminales POS', () => {
    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

        test('no ve terminales en el sidebar y recibe 403', async ({ page }) => {
            await page.goto('/app');
            await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Terminales POS' })).toHaveCount(0);

            const response = await page.goto('/app/pos-devices');
            expect(response?.status()).toBe(403);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

        test('no ve terminales en el sidebar y recibe 403', async ({ page }) => {
            await page.goto('/app');
            await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Terminales POS' })).toHaveCount(0);

            const response = await page.goto('/app/pos-devices');
            expect(response?.status()).toBe(403);
        });
    });

    test.describe('administrador', () => {
        test.use({ storageState: authFile('admin'), extraHTTPHeaders: mainHeaders });

        test('abre la gestión de terminales y ve el formulario de creación', async ({ page }) => {
            await page.goto('/app');
            await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Terminales POS' })).toBeVisible();

            const response = await page.goto('/app/pos-devices');
            expect(response?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Terminales POS' })).toBeVisible();
            await expect(page.locator('#device_name')).toBeVisible();
            await expect(page.getByRole('button', { name: 'Crear terminal' })).toBeVisible();
        });
    });
});
