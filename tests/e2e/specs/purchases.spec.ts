import { expect, test, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const purchasesHeaders = { 'X-Tenant': state.purchasesTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

interface PurchaseLineInput {
    productId: number;
    quantity: string;
    unitCost: string;
}

interface PurchaseInput {
    supplierId?: number;
    documentNumber?: string;
    date?: string;
    notes?: string;
    items: PurchaseLineInput[];
}

function today(): string {
    return new Date().toISOString().slice(0, 10);
}

function purchaseForm(page: Page) {
    return page.locator('main form').filter({ has: page.locator('#supplier_id') });
}

function purchaseRow(page: Page, documentNumber: string) {
    return page.locator('main table tbody tr').filter({ hasText: documentNumber });
}

async function fillLine(form: ReturnType<typeof purchaseForm>, index: number, line: PurchaseLineInput): Promise<void> {
    await form.locator(`#product_${index}`).selectOption(String(line.productId));
    await form.locator(`#quantity_${index}`).fill(line.quantity);
    await form.locator(`#unit_cost_${index}`).fill(line.unitCost);
}

async function fillPurchaseForm(page: Page, data: PurchaseInput): Promise<void> {
    const form = purchaseForm(page);

    await form.locator('#supplier_id').selectOption(String(data.supplierId ?? state.purchasesSupplierAId));
    await form.locator('#warehouse_id').selectOption(String(state.purchasesWarehouseId));
    await form.locator('#purchased_at').fill(data.date ?? today());
    await form.locator('#document_number').fill(data.documentNumber ?? '');
    await form.locator('#notes').fill(data.notes ?? '');

    for (let index = 0; index < data.items.length; index++) {
        if (index > 0) {
            await form.getByRole('button', { name: 'Agregar línea' }).click();
        }

        await fillLine(form, index, data.items[index]);
    }
}

async function createPurchase(page: Page, data: PurchaseInput): Promise<{ id: string; documentNumber: string }> {
    const documentNumber = data.documentNumber ?? `OC-${uniqueSuffix()}`;

    await page.goto('/app/purchases/create');
    await expect(page.getByRole('heading', { name: 'Nueva compra' })).toBeVisible();

    await fillPurchaseForm(page, { ...data, documentNumber });
    await purchaseForm(page).getByRole('button', { name: 'Guardar compra en borrador' }).click();

    await expect(page).toHaveURL(/\/app\/purchases\/\d+$/);
    await expect(page.getByText('Compra creada en borrador.')).toBeVisible();

    const id = page.url().match(/\/app\/purchases\/(\d+)$/)?.[1];
    expect(id).toBeTruthy();

    return { id: id!, documentNumber };
}

test.describe('compras como dueño', () => {
    test.use({ storageState: authFile('purchases'), extraHTTPHeaders: purchasesHeaders });

    test('crea un borrador con varias líneas, calcula totales y muestra el detalle', async ({ page }) => {
        const suffix = uniqueSuffix();
        const documentNumber = `FAC-${suffix}`;
        const notes = `Notas de compra ${suffix}`;
        const date = '2026-12-15';

        await page.goto('/app/purchases');
        await expect(page.getByRole('heading', { name: 'Compras' })).toBeVisible();
        await expect(page.getByText('Todavía no hay compras registradas.')).toBeVisible();

        await page.getByRole('link', { name: 'Nueva compra' }).click();
        await expect(page).toHaveURL(/\/app\/purchases\/create$/);
        await expect(page.getByRole('heading', { name: 'Nueva compra' })).toBeVisible();

        const form = purchaseForm(page);
        await fillPurchaseForm(page, {
            supplierId: state.purchasesSupplierAId,
            documentNumber,
            date,
            notes,
            items: [
                { productId: state.purchasesProduct1Id, quantity: '2', unitCost: String(state.purchasesProduct1Cost) },
                { productId: state.purchasesProduct2Id, quantity: '3', unitCost: String(state.purchasesProduct2Cost) },
            ],
        });

        await form.getByRole('button', { name: 'Agregar línea' }).click();
        await expect(form.getByRole('button', { name: 'Quitar' })).toHaveCount(3);
        await form.getByRole('button', { name: 'Quitar' }).nth(2).click();
        await expect(form.getByRole('button', { name: 'Quitar' })).toHaveCount(2);

        const estimated = page.getByText('Total estimado (sin impuestos)').locator('xpath=following-sibling::p[1]');
        await expect(estimated).toContainText(/350[.,]00/);

        await form.getByRole('button', { name: 'Guardar compra en borrador' }).click();
        await expect(page).toHaveURL(/\/app\/purchases\/\d+$/);
        await expect(page.getByText('Compra creada en borrador.')).toBeVisible();

        await expect(page.getByRole('heading', { name: /Compra #\d+/ })).toBeVisible();
        await expect(page.getByText('Borrador', { exact: true }).first()).toBeVisible();
        await expect(page.getByRole('link', { name: 'Editar' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Cancelar' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Recibir compra' })).toBeVisible();

        const line1 = page.locator('main table tbody tr').filter({ hasText: state.purchasesProduct1Name });
        await expect(line1).toBeVisible();
        await expect(line1).toContainText('2');
        await expect(line1).toContainText(/100[.,]00/);
        await expect(line1).toContainText('16%');
        await expect(line1).toContainText(/232[.,]00/);

        const line2 = page.locator('main table tbody tr').filter({ hasText: state.purchasesProduct2Name });
        await expect(line2).toBeVisible();
        await expect(line2).toContainText('3');
        await expect(line2).toContainText(/50[.,]00/);
        await expect(line2).toContainText(/174[.,]00/);

        await expect(page.getByText(/350[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/56[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/406[.,]00/).first()).toBeVisible();
        await expect(page.getByText(state.purchasesSupplierAName).first()).toBeVisible();
        await expect(page.getByText(state.purchasesWarehouseName).first()).toBeVisible();
        await expect(page.getByText(state.purchasesUser.name).first()).toBeVisible();
        await expect(page.getByText(notes)).toBeVisible();
        await expect(page.getByText(documentNumber).first()).toBeVisible();
    });

    test('rechaza documento duplicado del mismo proveedor y lo permite con otro proveedor', async ({ page }) => {
        const suffix = uniqueSuffix();
        const documentNumber = `DUP-${suffix}`;

        await createPurchase(page, {
            supplierId: state.purchasesSupplierAId,
            documentNumber,
            date: '2026-12-16',
            items: [{ productId: state.purchasesProduct1Id, quantity: '1', unitCost: '100' }],
        });

        await page.goto('/app/purchases/create');
        await fillPurchaseForm(page, {
            supplierId: state.purchasesSupplierAId,
            documentNumber,
            date: '2026-12-16',
            items: [{ productId: state.purchasesProduct1Id, quantity: '1', unitCost: '100' }],
        });
        await purchaseForm(page).getByRole('button', { name: 'Guardar compra en borrador' }).click();

        await expect(page.getByText('Ya hay una compra de este proveedor con ese documento.')).toBeVisible();
        await expect(page).toHaveURL(/\/app\/purchases\/create$/);

        await fillPurchaseForm(page, {
            supplierId: state.purchasesSupplierBId,
            documentNumber,
            date: '2026-12-16',
            items: [{ productId: state.purchasesProduct1Id, quantity: '1', unitCost: '100' }],
        });
        await purchaseForm(page).getByRole('button', { name: 'Guardar compra en borrador' }).click();

        await expect(page).toHaveURL(/\/app\/purchases\/\d+$/);
        await expect(page.getByText('Compra creada en borrador.')).toBeVisible();
        await expect(page.getByText(state.purchasesSupplierBName).first()).toBeVisible();
        await expect(page.getByText(documentNumber).first()).toBeVisible();
    });

    test('edita un borrador, recalcula totales y no modifica stock', async ({ page }) => {
        const suffix = uniqueSuffix();
        const originalDoc = `EDIT-ORIG-${suffix}`;
        const editedDoc = `EDIT-NEW-${suffix}`;
        const editedNotes = `Notas editadas ${suffix}`;

        const { id } = await createPurchase(page, {
            supplierId: state.purchasesSupplierAId,
            documentNumber: originalDoc,
            date: '2026-12-15',
            items: [{ productId: state.purchasesProduct1Id, quantity: '1', unitCost: '100' }],
        });

        await page.getByRole('link', { name: 'Editar' }).click();
        await expect(page).toHaveURL(new RegExp(`/app/purchases/${id}/edit$`));
        await expect(page.getByRole('heading', { name: `Editar compra #${id}` })).toBeVisible();

        const form = purchaseForm(page);
        await expect(form.locator('#supplier_id')).toHaveValue(String(state.purchasesSupplierAId));
        await expect(form.locator('#document_number')).toHaveValue(originalDoc);
        await expect(form.locator('#product_0')).toHaveValue(String(state.purchasesProduct1Id));

        await fillPurchaseForm(page, {
            supplierId: state.purchasesSupplierBId,
            documentNumber: editedDoc,
            date: '2026-12-17',
            notes: editedNotes,
            items: [
                { productId: state.purchasesProduct2Id, quantity: '3', unitCost: '50' },
                { productId: state.purchasesProduct1Id, quantity: '1', unitCost: '100' },
            ],
        });
        await form.getByRole('button', { name: 'Guardar cambios' }).click();

        await expect(page).toHaveURL(new RegExp(`/app/purchases/${id}$`));
        await expect(page.getByText('Compra actualizada.')).toBeVisible();

        await expect(page.getByText(/250[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/40[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/290[.,]00/).first()).toBeVisible();
        await expect(page.getByText(state.purchasesSupplierBName).first()).toBeVisible();
        await expect(page.getByText(editedDoc).first()).toBeVisible();
        await expect(page.getByText(editedNotes)).toBeVisible();

        await page.goto('/app/inventory');
        const stock1 = page
            .locator('main table tbody tr')
            .filter({ hasText: state.purchasesProduct1Name })
            .filter({ hasText: state.purchasesWarehouseName });
        const stock2 = page
            .locator('main table tbody tr')
            .filter({ hasText: state.purchasesProduct2Name })
            .filter({ hasText: state.purchasesWarehouseName });
        await expect(stock1.locator('td').nth(2)).toContainText('10 unit');
        await expect(stock2.locator('td').nth(2)).toContainText('5 unit');
    });

    test('cancela un borrador con confirmación sin modificar stock', async ({ page }) => {
        const documentNumber = `CANCEL-${uniqueSuffix()}`;

        const { id } = await createPurchase(page, {
            supplierId: state.purchasesSupplierAId,
            documentNumber,
            date: '2026-12-15',
            items: [{ productId: state.purchasesProduct1Id, quantity: '2', unitCost: '100' }],
        });

        const cancelButton = page.getByRole('button', { name: 'Cancelar' });

        page.once('dialog', (dialog) => dialog.dismiss());
        await cancelButton.click();
        await expect(page.getByText('Borrador', { exact: true }).first()).toBeVisible();
        await expect(page.getByRole('button', { name: 'Recibir compra' })).toBeVisible();

        page.once('dialog', (dialog) => dialog.accept());
        await cancelButton.click();

        await expect(page.getByText('Compra cancelada.')).toBeVisible();
        await expect(page.getByText('Cancelada', { exact: true }).first()).toBeVisible();
        await expect(page.getByRole('button', { name: 'Recibir compra' })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Cancelar' })).toHaveCount(0);
        await expect(page.getByRole('link', { name: 'Editar' })).toHaveCount(0);

        await page.goto('/app/inventory');
        const stock = page
            .locator('main table tbody tr')
            .filter({ hasText: state.purchasesProduct1Name })
            .filter({ hasText: state.purchasesWarehouseName });
        await expect(stock.locator('td').nth(2)).toContainText('10 unit');
        await expect(page).toHaveURL(new RegExp(`/app/inventory$`));
        expect(id).toBeTruthy();
    });

    test('recibe una compra, suma stock, registra movimiento y bloquea edición posterior', async ({ page }) => {
        const documentNumber = `REC-${uniqueSuffix()}`;
        const { id } = await createPurchase(page, {
            supplierId: state.purchasesSupplierAId,
            documentNumber,
            date: '2026-12-18',
            items: [{ productId: state.purchasesProduct2Id, quantity: '7', unitCost: '50' }],
        });

        const receiveButton = page.getByRole('button', { name: 'Recibir compra' });

        page.once('dialog', (dialog) => dialog.dismiss());
        await receiveButton.click();
        await expect(page.getByText('Borrador', { exact: true }).first()).toBeVisible();

        page.once('dialog', (dialog) => dialog.accept());
        await receiveButton.click();

        await expect(page.getByText('Compra recibida y stock actualizado.')).toBeVisible();
        await expect(page.getByText('Recibida', { exact: true }).first()).toBeVisible();
        await expect(page.getByRole('button', { name: 'Recibir compra' })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Cancelar' })).toHaveCount(0);
        await expect(page.getByRole('link', { name: 'Editar' })).toHaveCount(0);

        await page.goto('/app/inventory');
        const stock = page
            .locator('main table tbody tr')
            .filter({ hasText: state.purchasesProduct2Name })
            .filter({ hasText: state.purchasesWarehouseName });
        await expect(stock.locator('td').nth(2)).toContainText('12 unit');

        await page.goto('/app/inventory/movements');
        const movement = page
            .locator('main table tbody tr')
            .filter({ hasText: `Compra #${id}` });
        await expect(movement).toHaveCount(1);
        await expect(movement).toContainText(state.purchasesProduct2Name);
        await expect(movement).toContainText(state.purchasesWarehouseName);
        await expect(movement).toContainText('Compra');
        await expect(movement.locator('td').nth(4)).toHaveText('+7');
        await expect(movement).toContainText(state.purchasesUser.name);

        await page.goto(`/app/purchases/${id}/edit`);
        await expect(page).toHaveURL(new RegExp(`/app/purchases/${id}$`));
        await expect(page.getByText('Solo se pueden editar compras en borrador.')).toBeVisible();
    });

    test('filtra compras por proveedor, estado y rango de fechas', async ({ page }) => {
        const suffix = uniqueSuffix();
        const docA = `FIL-A-${suffix}`;
        const docB = `FIL-B-${suffix}`;

        await createPurchase(page, {
            supplierId: state.purchasesSupplierAId,
            documentNumber: docA,
            date: '2026-02-10',
            items: [{ productId: state.purchasesProduct1Id, quantity: '1', unitCost: '100' }],
        });

        const purchaseB = await createPurchase(page, {
            supplierId: state.purchasesSupplierBId,
            documentNumber: docB,
            date: '2026-02-15',
            items: [{ productId: state.purchasesProduct1Id, quantity: '1', unitCost: '100' }],
        });

        page.once('dialog', (dialog) => dialog.accept());
        await page.getByRole('button', { name: 'Cancelar' }).click();
        await expect(page.getByText('Compra cancelada.')).toBeVisible();
        expect(purchaseB.id).toBeTruthy();

        await page.goto('/app/purchases');
        await expect(purchaseRow(page, docA)).toBeVisible();
        await expect(purchaseRow(page, docB)).toBeVisible();

        await page.locator('#filter_supplier').selectOption(String(state.purchasesSupplierAId));
        await page.getByRole('button', { name: 'Filtrar' }).click();
        await expect(page).toHaveURL(new RegExp(`supplier_id=${state.purchasesSupplierAId}`));
        await expect(purchaseRow(page, docA)).toBeVisible();
        await expect(purchaseRow(page, docB)).toHaveCount(0);

        await page.getByRole('link', { name: 'Limpiar' }).click();
        await expect(page).toHaveURL(/\/app\/purchases$/);

        await page.locator('#filter_status').selectOption('draft');
        await page.getByRole('button', { name: 'Filtrar' }).click();
        await expect(page).toHaveURL(/status=draft/);
        await expect(purchaseRow(page, docA)).toBeVisible();
        await expect(purchaseRow(page, docB)).toHaveCount(0);

        await page.getByRole('link', { name: 'Limpiar' }).click();
        await page.locator('#filter_status').selectOption('canceled');
        await page.getByRole('button', { name: 'Filtrar' }).click();
        await expect(purchaseRow(page, docB)).toBeVisible();
        await expect(purchaseRow(page, docA)).toHaveCount(0);

        await page.getByRole('link', { name: 'Limpiar' }).click();
        await page.locator('#filter_from').fill('2026-02-12');
        await page.locator('#filter_to').fill('2026-02-20');
        await page.getByRole('button', { name: 'Filtrar' }).click();
        await expect(page).toHaveURL(/from=2026-02-12/);
        await expect(page).toHaveURL(/to=2026-02-20/);
        await expect(purchaseRow(page, docB)).toBeVisible();
        await expect(purchaseRow(page, docA)).toHaveCount(0);

        await page.getByRole('link', { name: 'Limpiar' }).click();
        await expect(page).toHaveURL(/\/app\/purchases$/);
        await expect(purchaseRow(page, docA)).toBeVisible();
        await expect(purchaseRow(page, docB)).toBeVisible();
    });
});

test.describe('permisos de compras', () => {
    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

        test('no ve compras en el sidebar y recibe 403 en listado y creación', async ({ page }) => {
            await page.goto('/app');
            await expect(
                page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Compras', exact: true }),
            ).toHaveCount(0);

            const indexResponse = await page.goto('/app/purchases');
            expect(indexResponse?.status()).toBe(403);

            const createResponse = await page.goto('/app/purchases/create');
            expect(createResponse?.status()).toBe(403);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

        test('puede abrir listado y formulario de compras', async ({ page }) => {
            const indexResponse = await page.goto('/app/purchases');
            expect(indexResponse?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Compras' })).toBeVisible();
            await expect(page.getByRole('link', { name: 'Nueva compra' })).toBeVisible();

            const createResponse = await page.goto('/app/purchases/create');
            expect(createResponse?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Nueva compra' })).toBeVisible();
        });
    });
});
