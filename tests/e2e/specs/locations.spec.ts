import { expect, test, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { escapeRegExp, uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const locationsHeaders = { 'X-Tenant': state.locationsTenantSlug };
const mainTenantHeaders = { 'X-Tenant': state.tenantSlug };

function branchForm(page: Page) {
    return page.locator('form').filter({ has: page.locator('#branch_name') });
}

function warehouseForm(page: Page) {
    return page.locator('form').filter({ has: page.locator('#warehouse_name') });
}

function rowByName(page: Page, name: string) {
    return page.locator('main div.rounded-lg.border.p-3').filter({
        has: page.locator('p.font-medium').filter({ hasText: new RegExp(`^${escapeRegExp(name)}$`) }),
    });
}

async function createBranch(page: Page, name: string, address = '', phone = ''): Promise<void> {
    const form = branchForm(page);

    await form.locator('#branch_name').fill(name);
    await form.locator('#branch_address').fill(address);
    await form.locator('#branch_phone').fill(phone);
    await form.getByRole('button', { name: 'Crear sucursal' }).click();

    await expect(page.getByText('Sucursal creada.')).toBeVisible();
    await expect(rowByName(page, name)).toBeVisible();
}

test.describe('sucursales y almacenes como dueño', () => {
    test.use({ storageState: authFile('locations'), extraHTTPHeaders: locationsHeaders });

    test('crea, valida duplicados, edita y desactiva una sucursal', async ({ page }) => {
        const suffix = uniqueSuffix();
        const branchName = `Sucursal ${suffix}`;
        const editedName = `Sucursal editada ${suffix}`;

        await page.goto('/app/locations');
        await expect(page.getByRole('heading', { name: 'Sucursales y almacenes' })).toBeVisible();

        const form = branchForm(page);

        await expect(rowByName(page, state.locationsBranchName)).toBeVisible();

        await form.locator('#branch_name').fill(state.locationsBranchName);
        await form.getByRole('button', { name: 'Crear sucursal' }).click();
        await expect(page.getByText('Esa sucursal ya existe en esta tienda.')).toBeVisible();

        await form.locator('#branch_name').fill(branchName);
        await form.locator('#branch_address').fill('Av. Reforma 123');
        await form.locator('#branch_phone').fill('555-0100');
        await form.getByRole('button', { name: 'Crear sucursal' }).click();

        await expect(page.getByText('Sucursal creada.')).toBeVisible();
        const row = rowByName(page, branchName);
        await expect(row).toBeVisible();
        await expect(row).toContainText('Activa');
        await expect(row).toContainText('Av. Reforma 123');
        await expect(row).toContainText('555-0100');
        await expect(row).toContainText('0 almacenes');

        await row.getByRole('button', { name: 'Editar' }).click();
        await expect(page.getByText('Editar sucursal', { exact: true })).toBeVisible();
        await expect(form.locator('#branch_name')).toHaveValue(branchName);

        await form.locator('#branch_name').fill('Nombre cancelado');
        await form.getByRole('button', { name: 'Cancelar' }).click();
        await expect(page.getByText('Nueva sucursal', { exact: true })).toBeVisible();
        await expect(form.locator('#branch_name')).toHaveValue('');
        await expect(rowByName(page, branchName)).toBeVisible();

        await rowByName(page, branchName).getByRole('button', { name: 'Editar' }).click();
        await form.locator('#branch_name').fill(editedName);
        await form.locator('#branch_address').fill('Calle Nueva 456');
        await form.locator('#branch_phone').fill('555-0200');
        await form.getByLabel('Sucursal activa').uncheck();
        await form.getByRole('button', { name: 'Guardar cambios' }).click();

        await expect(page.getByText('Sucursal actualizada.')).toBeVisible();
        await expect(page.getByText('Nueva sucursal', { exact: true })).toBeVisible();

        const editedRow = rowByName(page, editedName);
        await expect(editedRow).toBeVisible();
        await expect(editedRow).toContainText('Inactiva');
        await expect(editedRow).toContainText('Calle Nueva 456');
        await expect(editedRow).toContainText('555-0200');
        await expect(rowByName(page, branchName)).toHaveCount(0);
    });

    test('crea y edita un almacén, valida duplicados y cambia de sucursal', async ({ page }) => {
        const suffix = uniqueSuffix();
        const branchName = `Sucursal almacén ${suffix}`;
        const warehouseName = `Almacén ${suffix}`;
        const warehouseCode = `ALM-${suffix}`;
        const editedName = `Almacén editado ${suffix}`;
        const editedCode = `EDIT-${suffix}`;

        await page.goto('/app/locations');
        await createBranch(page, branchName);

        const form = warehouseForm(page);
        await form.locator('#warehouse_branch').selectOption({ label: branchName });
        await form.locator('#warehouse_name').fill(warehouseName);
        await form.locator('#warehouse_code').fill(warehouseCode);
        await form.getByRole('button', { name: 'Crear almacén' }).click();

        await expect(page.getByText('Almacén creado.')).toBeVisible();
        const row = rowByName(page, warehouseName);
        await expect(row).toBeVisible();
        await expect(row).toContainText(branchName);
        await expect(row).toContainText(warehouseCode);
        await expect(row.getByText('Principal', { exact: true })).toHaveCount(0);

        await form.locator('#warehouse_branch').selectOption({ label: branchName });
        await form.locator('#warehouse_name').fill(warehouseName);
        await form.locator('#warehouse_code').fill('OTRO-CODE');
        await form.getByRole('button', { name: 'Crear almacén' }).click();
        await expect(page.getByText('Ese almacén ya existe en la sucursal.')).toBeVisible();

        await form.locator('#warehouse_name').fill(`Almacén duplicado ${suffix}`);
        await form.locator('#warehouse_code').fill(warehouseCode);
        await form.getByRole('button', { name: 'Crear almacén' }).click();
        await expect(page.getByText('Ese código de almacén ya existe en esta tienda.')).toBeVisible();

        await rowByName(page, warehouseName).getByRole('button', { name: 'Editar' }).click();
        await expect(page.getByText('Editar almacén', { exact: true })).toBeVisible();
        await expect(form.locator('#warehouse_name')).toHaveValue(warehouseName);
        await expect(form.locator('#warehouse_code')).toHaveValue(warehouseCode);

        await form.locator('#warehouse_branch').selectOption({ label: state.locationsBranchName });
        await form.locator('#warehouse_name').fill(editedName);
        await form.locator('#warehouse_code').fill(editedCode);
        await form.getByRole('button', { name: 'Guardar cambios' }).click();

        await expect(page.getByText('Almacén actualizado.')).toBeVisible();
        await expect(page.getByText('Nuevo almacén', { exact: true })).toBeVisible();

        const editedRow = rowByName(page, editedName);
        await expect(editedRow).toBeVisible();
        await expect(editedRow).toContainText(state.locationsBranchName);
        await expect(editedRow).toContainText(editedCode);
        await expect(rowByName(page, warehouseName)).toHaveCount(0);
    });

    test('mantiene un solo almacén principal al crear y editar', async ({ page }) => {
        const suffix = uniqueSuffix();
        const newWarehouse = `Almacén principal nuevo ${suffix}`;

        await page.goto('/app/locations');

        const baselineRow = rowByName(page, state.locationsWarehouseName);
        await expect(baselineRow.getByText('Principal', { exact: true })).toBeVisible();
        await expect(page.getByText('Principal', { exact: true })).toHaveCount(1);

        const form = warehouseForm(page);
        await form.locator('#warehouse_branch').selectOption({ label: state.locationsBranchName });
        await form.locator('#warehouse_name').fill(newWarehouse);
        await form.locator('#warehouse_code').fill(`PRI-${suffix}`);
        await form.getByLabel('Almacén principal de la tienda').check();
        await form.getByRole('button', { name: 'Crear almacén' }).click();

        await expect(page.getByText('Almacén creado.')).toBeVisible();
        const newRow = rowByName(page, newWarehouse);
        await expect(newRow.getByText('Principal', { exact: true })).toBeVisible();
        await expect(rowByName(page, state.locationsWarehouseName).getByText('Principal', { exact: true })).toHaveCount(0);
        await expect(page.getByText('Principal', { exact: true })).toHaveCount(1);

        await rowByName(page, state.locationsWarehouseName).getByRole('button', { name: 'Editar' }).click();
        await expect(page.getByText('Editar almacén', { exact: true })).toBeVisible();
        await form.getByLabel('Almacén principal de la tienda').check();
        await form.getByRole('button', { name: 'Guardar cambios' }).click();

        await expect(page.getByText('Almacén actualizado.')).toBeVisible();
        await expect(rowByName(page, state.locationsWarehouseName).getByText('Principal', { exact: true })).toBeVisible();
        await expect(rowByName(page, newWarehouse).getByText('Principal', { exact: true })).toHaveCount(0);
        await expect(page.getByText('Principal', { exact: true })).toHaveCount(1);
    });
});

test.describe('permisos de sucursales y almacenes', () => {
    test.describe('administrador', () => {
        test.use({ storageState: authFile('admin'), extraHTTPHeaders: mainTenantHeaders });

        test('puede abrir el módulo de ubicaciones', async ({ page }) => {
            const response = await page.goto('/app/locations');

            expect(response?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Sucursales y almacenes' })).toBeVisible();
            await expect(page.getByText('Nueva sucursal', { exact: true })).toBeVisible();
        });
    });

    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainTenantHeaders });

        test('no ve el módulo en el sidebar y recibe 403 en la ruta', async ({ page }) => {
            await page.goto('/app');
            await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Sucursales', exact: true })).toHaveCount(0);

            const response = await page.goto('/app/locations');
            expect(response?.status()).toBe(403);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainTenantHeaders });

        test('no ve el módulo en el sidebar y recibe 403 en la ruta', async ({ page }) => {
            await page.goto('/app');
            await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Sucursales', exact: true })).toHaveCount(0);

            const response = await page.goto('/app/locations');
            expect(response?.status()).toBe(403);
        });
    });
});
