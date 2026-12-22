import { expect, test, type Locator, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { escapeRegExp, uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const suppliersHeaders = { 'X-Tenant': state.suppliersTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

interface SupplierInput {
    name: string;
    document?: string;
    contactName?: string;
    email?: string;
    phone?: string;
    address?: string;
    notes?: string;
    isActive?: boolean;
}

function supplierForm(page: Page) {
    return page.locator('main form').filter({ has: page.locator('#name') });
}

function supplierRow(page: Page, name: string) {
    return page.locator('main div.rounded-lg.border.p-3').filter({
        has: page.locator('p.font-medium').filter({ hasText: new RegExp(`^${escapeRegExp(name)}$`) }),
    });
}

async function fillSupplierForm(page: Page, data: SupplierInput): Promise<void> {
    const form = supplierForm(page);

    await form.locator('#name').fill(data.name);
    await form.locator('#document').fill(data.document ?? '');
    await form.locator('#contact_name').fill(data.contactName ?? '');
    await form.locator('#email').fill(data.email ?? '');
    await form.locator('#phone').fill(data.phone ?? '');
    await form.locator('#address').fill(data.address ?? '');
    await form.locator('#notes').fill(data.notes ?? '');

    if (data.isActive === false) {
        await form.getByLabel('Proveedor activo').uncheck();
    }
}

async function createSupplier(page: Page, data: SupplierInput): Promise<Locator> {
    await fillSupplierForm(page, data);
    await supplierForm(page).getByRole('button', { name: 'Crear proveedor' }).click();

    await expect(page.getByText('Proveedor creado.')).toBeVisible();
    const row = supplierRow(page, data.name);
    await expect(row).toBeVisible();

    return row;
}

async function deleteSupplier(page: Page, row: Locator, accept = true): Promise<void> {
    page.once('dialog', (dialog) => (accept ? dialog.accept() : dialog.dismiss()));
    await row.getByRole('button', { name: 'Eliminar' }).click();

    if (accept) {
        await expect(page.getByText('Proveedor eliminado.')).toBeVisible();
    } else {
        await expect(row).toBeVisible();
    }
}

test.describe('proveedores como dueño', () => {
    test.use({ storageState: authFile('suppliers'), extraHTTPHeaders: suppliersHeaders });

    test('crea un proveedor con todos sus datos, edita, cancela y desactiva', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Proveedor ${suffix}`;
        const editedName = `Proveedor editado ${suffix}`;
        const document = `RFC-${suffix}`;

        await page.goto('/app/suppliers');
        await expect(page.getByRole('heading', { name: 'Proveedores' })).toBeVisible();
        await expect(page.getByText('Nuevo proveedor', { exact: true })).toBeVisible();

        const row = await createSupplier(page, {
            name,
            document,
            contactName: `Contacto ${suffix}`,
            email: `proveedor-${suffix}@tiendaleva.test`,
            phone: '555-1234',
            address: 'Av. Proveedor 123',
            notes: 'Notas del proveedor',
        });

        await expect(row).toContainText(document);
        await expect(row).toContainText('Activo');
        await expect(row).toContainText('0 compras');
        await expect(row).toContainText(`Contacto ${suffix}`);
        await expect(row).toContainText(`proveedor-${suffix}@tiendaleva.test`);
        await expect(row).toContainText('555-1234');
        await expect(supplierForm(page).locator('#name')).toHaveValue('');

        await row.getByRole('button', { name: 'Editar' }).click();
        await expect(page.getByText('Editar proveedor', { exact: true })).toBeVisible();

        const form = supplierForm(page);
        await expect(form.locator('#name')).toHaveValue(name);
        await expect(form.locator('#document')).toHaveValue(document);
        await expect(form.locator('#contact_name')).toHaveValue(`Contacto ${suffix}`);
        await expect(form.locator('#email')).toHaveValue(`proveedor-${suffix}@tiendaleva.test`);
        await expect(form.locator('#phone')).toHaveValue('555-1234');
        await expect(form.locator('#address')).toHaveValue('Av. Proveedor 123');
        await expect(form.locator('#notes')).toHaveValue('Notas del proveedor');

        await form.locator('#name').fill('Nombre cancelado');
        await form.getByRole('button', { name: 'Cancelar' }).click();
        await expect(page.getByText('Nuevo proveedor', { exact: true })).toBeVisible();
        await expect(form.locator('#name')).toHaveValue('');
        await expect(supplierRow(page, name)).toBeVisible();

        await supplierRow(page, name).getByRole('button', { name: 'Editar' }).click();
        await form.locator('#name').fill(editedName);
        await form.locator('#contact_name').fill(`Contacto editado ${suffix}`);
        await form.locator('#email').fill(`editado-${suffix}@tiendaleva.test`);
        await form.locator('#phone').fill('555-9999');
        await form.locator('#address').fill('Calle Editada 456');
        await form.locator('#notes').fill('Notas editadas');
        await form.getByLabel('Proveedor activo').uncheck();
        await form.getByRole('button', { name: 'Guardar cambios' }).click();

        await expect(page.getByText('Proveedor actualizado.')).toBeVisible();
        await expect(page.getByText('Nuevo proveedor', { exact: true })).toBeVisible();

        const editedRow = supplierRow(page, editedName);
        await expect(editedRow).toBeVisible();
        await expect(editedRow).toContainText('Inactivo');
        await expect(editedRow).toContainText(`Contacto editado ${suffix}`);
        await expect(editedRow).toContainText(`editado-${suffix}@tiendaleva.test`);
        await expect(editedRow).toContainText('555-9999');
        await expect(supplierRow(page, name)).toHaveCount(0);

        await editedRow.getByRole('button', { name: 'Editar' }).click();
        await expect(form.locator('#name')).toHaveValue(editedName);
        await expect(form.locator('#address')).toHaveValue('Calle Editada 456');
        await expect(form.locator('#notes')).toHaveValue('Notas editadas');
        await form.getByRole('button', { name: 'Cancelar' }).click();

        await deleteSupplier(page, supplierRow(page, editedName));
        await expect(supplierRow(page, editedName)).toHaveCount(0);
    });

    test('rechaza nombre duplicado, documento duplicado y nombre vacío', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Proveedor duplicado ${suffix}`;
        const document = `DOC-DUP-${suffix}`;
        const otherName = `Proveedor otro ${suffix}`;
        const otherDocument = `DOC-OTRO-${suffix}`;

        await page.goto('/app/suppliers');
        const row = await createSupplier(page, {
            name,
            document,
            email: `duplicado-${suffix}@tiendaleva.test`,
        });

        const form = supplierForm(page);

        await fillSupplierForm(page, {
            name,
            document: otherDocument,
        });
        await form.getByRole('button', { name: 'Crear proveedor' }).click();
        await expect(page.getByText('Ese proveedor ya existe en esta tienda.')).toBeVisible();
        await expect(supplierRow(page, name)).toHaveCount(1);

        await fillSupplierForm(page, {
            name: otherName,
            document,
        });
        await form.getByRole('button', { name: 'Crear proveedor' }).click();
        await expect(page.getByText('Ese documento ya está registrado en esta tienda.')).toBeVisible();
        await expect(supplierRow(page, otherName)).toHaveCount(0);

        await fillSupplierForm(page, {
            name: '',
            document: otherDocument,
        });
        await form.locator('#name').evaluate((input) => input.removeAttribute('required'));
        await form.getByRole('button', { name: 'Crear proveedor' }).click();
        await expect(page.getByText('El nombre del proveedor es obligatorio.')).toBeVisible();
        await expect(supplierRow(page, otherName)).toHaveCount(0);

        await deleteSupplier(page, row);
    });

    test('pide confirmación antes de eliminar un proveedor sin compras', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Proveedor eliminar ${suffix}`;

        await page.goto('/app/suppliers');
        const row = await createSupplier(page, {
            name,
            document: `DEL-${suffix}`,
        });

        await deleteSupplier(page, row, false);
        await expect(page.getByText('Proveedor eliminado.')).toHaveCount(0);
        await expect(row).toBeVisible();

        await deleteSupplier(page, row, true);
        await expect(supplierRow(page, name)).toHaveCount(0);
    });

    test('oculta eliminar en proveedores con compras registradas', async ({ page }) => {
        await page.goto('/app/suppliers');

        const row = supplierRow(page, state.suppliersWithPurchasesName);
        await expect(row).toBeVisible();
        await expect(row).toContainText(state.suppliersWithPurchasesDocument);
        await expect(row).toContainText('1 compra');
        await expect(row).toContainText('Activo');
        await expect(row.getByRole('button', { name: 'Editar' })).toBeVisible();
        await expect(row.getByRole('button', { name: 'Eliminar' })).toHaveCount(0);
    });
});

test.describe('permisos de proveedores', () => {
    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

        test('no ve proveedores en el sidebar y recibe 403 en la ruta', async ({ page }) => {
            await page.goto('/app');
            await expect(
                page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Proveedores', exact: true }),
            ).toHaveCount(0);

            const response = await page.goto('/app/suppliers');
            expect(response?.status()).toBe(403);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

        test('puede abrir y gestionar proveedores', async ({ page }) => {
            const response = await page.goto('/app/suppliers');
            expect(response?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Proveedores' })).toBeVisible();
            await expect(page.getByText('Nuevo proveedor', { exact: true })).toBeVisible();
            await expect(page.getByRole('button', { name: 'Crear proveedor' })).toBeVisible();
        });
    });
});
