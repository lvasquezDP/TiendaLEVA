import { expect, test, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const documentsHeaders = { 'X-Tenant': state.documentsTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

interface CfdiLineInput {
    code: string;
    description: string;
    qty: number;
    price: number;
    tax?: number;
}

function escapeXml(value: string): string {
    return value.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&apos;');
}

function buildCfdi(options: { folio: string; uuid: string; lines: CfdiLineInput[]; date?: string; serie?: string }): string {
    const serie = options.serie ?? 'F';
    const date = options.date ?? '2026-12-15T10:30:00';
    let subtotal = 0;
    let taxTotal = 0;

    const concepts = options.lines
        .map((line) => {
            const tax = line.tax ?? 0.16;
            const lineBase = line.qty * line.price;
            const lineTax = lineBase * tax;
            subtotal += lineBase;
            taxTotal += lineTax;

            return `<cfdi:Concepto ClaveProdServ="01010101" NoIdentificacion="${escapeXml(line.code)}" Cantidad="${line.qty}" ClaveUnidad="H87" Unidad="Pieza" Descripcion="${escapeXml(line.description)}" ValorUnitario="${line.price}" Importe="${lineBase.toFixed(2)}" ObjetoImp="02"><cfdi:Impuestos><cfdi:Traslados><cfdi:Traslado Base="${lineBase.toFixed(2)}" Impuesto="002" TipoFactor="Tasa" TasaOCuota="${tax.toFixed(6)}" Importe="${lineTax.toFixed(2)}"/></cfdi:Traslados></cfdi:Impuestos></cfdi:Concepto>`;
        })
        .join('');

    return `<?xml version="1.0" encoding="UTF-8"?>
<cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" Version="4.0" Serie="${serie}" Folio="${escapeXml(options.folio)}" Fecha="${date}" Moneda="MXN" SubTotal="${subtotal.toFixed(2)}" Total="${(subtotal + taxTotal).toFixed(2)}" TipoDeComprobante="I" MetodoPago="PUE" FormaPago="01" LugarExpedicion="06600">
  <cfdi:Emisor Rfc="${state.documentsSupplierDocument}" Nombre="${escapeXml(state.documentsSupplierName)}" RegimenFiscal="601"/>
  <cfdi:Conceptos>${concepts}</cfdi:Conceptos>
  <cfdi:Impuestos TotalImpuestosTrasladados="${taxTotal.toFixed(2)}">
    <cfdi:Traslados>
      <cfdi:Traslado Base="${subtotal.toFixed(2)}" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.160000" Importe="${taxTotal.toFixed(2)}"/>
    </cfdi:Traslados>
  </cfdi:Impuestos>
  <cfdi:Complemento>
    <tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" Version="1.1" UUID="${escapeXml(options.uuid)}"/>
  </cfdi:Complemento>
</cfdi:Comprobante>`;
}

function reviewLine(page: Page, code: string) {
    return page.locator('main form table tbody tr').filter({ hasText: `Código: ${code}` });
}

async function uploadDocument(page: Page, name: string, contents: string, mimeType = 'application/xml'): Promise<string> {
    await page.goto('/app/supplier-documents/create');
    await expect(page.getByRole('heading', { name: 'Importar ticket o factura de proveedor' })).toBeVisible();

    const submit = page.getByRole('button', { name: 'Subir y procesar' });
    await expect(submit).toBeDisabled();

    await page.locator('#file').setInputFiles({
        name,
        mimeType,
        buffer: Buffer.from(contents, 'utf8'),
    });
    await expect(submit).toBeEnabled();
    await submit.click();

    await expect(page).toHaveURL(/\/app\/supplier-documents\/\d+$/);
    await expect(page.getByText('Documento subido. Revisa las líneas antes de confirmar.')).toBeVisible();

    const id = page.url().match(/\/app\/supplier-documents\/(\d+)$/)?.[1];
    expect(id).toBeTruthy();

    return id!;
}

async function waitForReview(page: Page): Promise<void> {
    await expect(page.getByText('Datos extraídos del documento')).toBeVisible({ timeout: 25_000 });
    await expect(page.getByText('En revisión', { exact: true }).first()).toBeVisible();
}

async function waitForFailed(page: Page): Promise<void> {
    await expect(page.getByText('No se pudo leer el documento.')).toBeVisible({ timeout: 25_000 });
    await expect(page.getByText('Error', { exact: true }).first()).toBeVisible();
}

test.describe('facturas de proveedor como dueño', () => {
    test.use({ storageState: authFile('documents'), extraHTTPHeaders: documentsHeaders });

    test('sube un XML CFDI, procesa y muestra cabecera, líneas relacionadas y totales', async ({ page }) => {
        const suffix = uniqueSuffix();
        const folio = `F${suffix}`;
        const uuid = `UUID-${suffix}`;
        const docNumber = `F-${folio}`;
        const xml = buildCfdi({
            folio,
            uuid,
            lines: [
                { code: state.documentsProduct1Sku, description: state.documentsProduct1Name, qty: 2, price: 100 },
                { code: state.documentsProduct2Sku, description: state.documentsProduct2Name, qty: 1, price: 50 },
                { code: `NUEVO-${suffix}`, description: `Artículo sin catálogo ${suffix}`, qty: 3, price: 20 },
            ],
        });

        const documentId = await uploadDocument(page, `factura-${suffix}.xml`, xml);
        await waitForReview(page);

        await expect(page.getByRole('heading', { name: `Documento #${documentId}` })).toBeVisible();
        await expect(page.getByText(`factura-${suffix}.xml`)).toBeVisible();
        await expect(page.getByText('Datos extraídos del documento')).toBeVisible();
        await expect(page.getByText(state.documentsSupplierName).first()).toBeVisible();
        await expect(page.getByText(state.documentsSupplierDocument).first()).toBeVisible();
        await expect(page.getByText(docNumber).first()).toBeVisible();
        await expect(page.getByText('2026-12-15').first()).toBeVisible();
        await expect(page.getByText(/CFDI 4\.0/)).toBeVisible();
        await expect(page.getByText(new RegExp(uuid))).toBeVisible();
        await expect(page.getByText('Moneda: MXN')).toBeVisible();

        await expect(page.locator('#supplier_id')).toHaveValue(String(state.documentsSupplierId));
        await expect(page.locator('#warehouse_id')).toHaveValue(String(state.documentsWarehouseId));
        await expect(page.locator('#document_number')).toHaveValue(docNumber);
        await expect(page.locator('#purchased_at')).toHaveValue('2026-12-15');

        const line1 = reviewLine(page, state.documentsProduct1Sku);
        await expect(line1).toBeVisible();
        await expect(line1.locator('select')).toHaveValue(String(state.documentsProduct1Id));
        await expect(line1).toContainText('SKU');
        await expect(line1.locator('input[type="number"]').nth(0)).toHaveValue('2');
        expect(Number(await line1.locator('input[type="number"]').nth(1).inputValue())).toBe(100);

        const line2 = reviewLine(page, state.documentsProduct2Sku);
        await expect(line2).toBeVisible();
        await expect(line2.locator('select')).toHaveValue(String(state.documentsProduct2Id));
        await expect(line2).toContainText('SKU');

        const line3 = reviewLine(page, `NUEVO-${suffix}`);
        await expect(line3).toBeVisible();
        await expect(line3.locator('select')).toHaveValue('');
        await expect(line3).toContainText('Sin relacionar');

        await expect(page.getByText(/Subtotal calculado:/)).toContainText(/310[.,]00/);
        await expect(page.getByText(/Impuestos calculados:/)).toContainText(/49[.,]60/);
        await expect(page.getByText(/Total calculado:/)).toContainText(/359[.,]60/);
        await expect(page.getByText(/Los totales calculados/)).toHaveCount(0);

        const downloadLink = page.getByRole('link', { name: /Descargar archivo/ });
        await expect(downloadLink).toHaveAttribute('href', new RegExp(`/app/supplier-documents/${documentId}/file$`));
        const fileResponse = await page.request.get((await downloadLink.getAttribute('href'))!);
        expect(fileResponse.status()).toBe(200);
        expect(await fileResponse.text()).toContain('<cfdi:Comprobante');

        const previewResponse = await page.request.get(`/app/supplier-documents/${documentId}/preview`);
        expect(previewResponse.status()).toBe(404);
        await expect(page.locator('main iframe, main embed')).toHaveCount(0);
    });

    test('edita cantidades y costos, ignora líneas, cambia producto manual y guarda borrador', async ({ page }) => {
        const suffix = uniqueSuffix();
        const folio = `D${suffix}`;
        const uuid = `UUID-${suffix}`;
        const docNumber = `F-${folio}`;
        const ignoredCode = `IGN-${suffix}`;
        const manualCode = `MAN-${suffix}`;
        const xml = buildCfdi({
            folio,
            uuid,
            lines: [
                { code: state.documentsProduct1Sku, description: state.documentsProduct1Name, qty: 2, price: 100 },
                { code: ignoredCode, description: `Artículo ignorado ${suffix}`, qty: 3, price: 20 },
                { code: manualCode, description: `Artículo manual ${suffix}`, qty: 1, price: 50 },
            ],
        });

        await uploadDocument(page, `editar-${suffix}.xml`, xml);
        await waitForReview(page);

        const line1 = reviewLine(page, state.documentsProduct1Sku);
        await line1.locator('input[type="number"]').nth(0).fill('5');
        await line1.locator('input[type="number"]').nth(1).fill('90');

        const ignoredLine = reviewLine(page, ignoredCode);
        await ignoredLine.getByLabel('No incluir').check();

        const manualLine = reviewLine(page, manualCode);
        await manualLine.locator('select').selectOption(String(state.documentsProduct1Id));
        await expect(manualLine).toContainText('Manual');

        await expect(page.getByText(/Subtotal calculado:/)).toContainText(/500[.,]00/);
        await expect(page.getByText(/Impuestos calculados:/)).toContainText(/80[.,]00/);
        await expect(page.getByText(/Total calculado:/)).toContainText(/580[.,]00/);
        await expect(page.getByText(/Los totales calculados/)).toBeVisible();
        await expect(page.getByText(/no coinciden con los del documento/)).toBeVisible();

        await page.locator('#notes').fill(`Notas factura ${suffix}`);
        await page.getByRole('button', { name: 'Guardar borrador' }).click();

        await expect(page).toHaveURL(/\/app\/purchases\/\d+$/);
        await expect(page.getByText('Documento importado como compra en borrador.')).toBeVisible();
        await expect(page.getByText('Borrador', { exact: true }).first()).toBeVisible();
        await expect(page.getByText(state.documentsSupplierName).first()).toBeVisible();
        await expect(page.getByText(docNumber).first()).toBeVisible();
        await expect(page.getByText(`Notas factura ${suffix}`)).toBeVisible();
        await expect(page.getByText(/580[.,]00/).first()).toBeVisible();
        await expect(page.locator('main table tbody tr').filter({ hasText: state.documentsProduct1Name })).toHaveCount(2);
        await expect(page.locator('main table tbody tr').filter({ hasText: state.documentsProduct2Name })).toHaveCount(0);

        await page.goto('/app/inventory');
        await expect(page.getByRole('heading', { name: 'Inventario' })).toBeVisible();
        await expect(page.locator('main table tbody tr').filter({ hasText: state.documentsProduct1Name })).toHaveCount(0);
    });

    test('crea y relaciona un producto desde una línea de la revisión', async ({ page }) => {
        const suffix = uniqueSuffix();
        const folio = `P${suffix}`;
        const uuid = `UUID-${suffix}`;
        const code = `NUEVO-${suffix}`;
        const description = `Artículo nuevo ${suffix}`;
        const xml = buildCfdi({
            folio,
            uuid,
            lines: [{ code, description, qty: 4, price: 30 }],
        });

        await uploadDocument(page, `producto-${suffix}.xml`, xml);
        await waitForReview(page);

        const line = reviewLine(page, code);
        await expect(line).toContainText('Sin relacionar');
        await line.getByRole('button', { name: 'Crear producto nuevo' }).click();

        const dialog = page.getByRole('dialog');
        await expect(dialog.getByText('Crear producto para la línea #1')).toBeVisible();
        await expect(dialog.locator('#new_product_name')).toHaveValue(description);
        await expect(dialog.locator('#new_product_sku')).toHaveValue(code);

        await dialog.locator('#new_product_sku').fill(state.documentsProduct1Sku);
        await dialog.getByRole('button', { name: 'Crear y relacionar' }).click();
        await expect(dialog.getByText('Ese SKU ya existe en esta tienda.')).toBeVisible();

        const newSku = `NUEVO-P-${suffix}`;
        await dialog.locator('#new_product_sku').fill(newSku);
        await dialog.locator('#new_product_category').selectOption(String(state.documentsCategoryId));
        await dialog.locator('#new_product_price').fill('45');
        await dialog.locator('#new_product_cost').fill('25');
        await dialog.getByRole('button', { name: 'Crear y relacionar' }).click();

        await expect(dialog).toBeHidden();
        await expect(page.getByText(`Producto ${description} creado y relacionado con la línea.`)).toBeVisible();
        await expect(line.locator('select')).not.toHaveValue('');
        await expect(line).toContainText('Manual');

        await page.goto('/app/products');
        const search = page.getByPlaceholder('Buscar por nombre, SKU o código de barras');
        await search.fill(newSku);
        await page.getByRole('button', { name: 'Buscar' }).click();
        const row = page.locator('main table tbody tr').filter({ hasText: newSku });
        await expect(row).toBeVisible();
        await expect(row).toContainText(description);
        await expect(row.locator('td').nth(4)).toHaveText('0');

        await page.goto('/app/inventory');
        await expect(page.getByRole('heading', { name: 'Inventario' })).toBeVisible();
        await expect(page.locator('main table tbody tr').filter({ hasText: newSku })).toHaveCount(0);
    });

    test('confirma y recibe la factura, suma stock y marca el documento como confirmado', async ({ page }) => {
        const suffix = uniqueSuffix();
        const folio = `R${suffix}`;
        const uuid = `UUID-${suffix}`;
        const docNumber = `F-${folio}`;
        const xml = buildCfdi({
            folio,
            uuid,
            lines: [
                { code: state.documentsProduct1Sku, description: state.documentsProduct1Name, qty: 2, price: 100 },
                { code: state.documentsProduct2Sku, description: state.documentsProduct2Name, qty: 1, price: 50 },
            ],
        });

        await uploadDocument(page, `recibir-${suffix}.xml`, xml);
        await waitForReview(page);

        page.once('dialog', (dialog) => dialog.accept());
        await page.getByRole('button', { name: 'Confirmar y recibir' }).click();

        await expect(page).toHaveURL(/\/app\/purchases\/\d+$/);
        await expect(page.getByText('Documento confirmado. La compra fue recibida y el stock se actualizó.')).toBeVisible();
        await expect(page.getByText('Recibida', { exact: true }).first()).toBeVisible();
        await expect(page.getByText(state.documentsSupplierName).first()).toBeVisible();
        await expect(page.getByText(docNumber).first()).toBeVisible();
        await expect(page.getByText(/290[.,]00/).first()).toBeVisible();

        await page.goto('/app/inventory');
        const stock1 = page
            .locator('main table tbody tr')
            .filter({ hasText: state.documentsProduct1Name })
            .filter({ hasText: state.documentsWarehouseName });
        const stock2 = page
            .locator('main table tbody tr')
            .filter({ hasText: state.documentsProduct2Name })
            .filter({ hasText: state.documentsWarehouseName });
        await expect(stock1.locator('td').nth(2)).toContainText('2 unit');
        await expect(stock2.locator('td').nth(2)).toContainText('1 unit');

        await page.goto('/app/supplier-documents');
        await expect(page.getByRole('heading', { name: 'Tickets y facturas importadas' })).toBeVisible();
        const documentRow = page.locator('main table tbody tr').filter({ hasText: docNumber });
        await expect(documentRow).toHaveCount(1);
        await expect(documentRow).toContainText('Confirmada');
    });

    test('marca como fallido un XML inválido, permite descargar el original y subir otra factura', async ({ page }) => {
        const suffix = uniqueSuffix();
        const contents = `<archivo-roto-${suffix}>esto no es un cfdi`;

        await uploadDocument(page, `roto-${suffix}.xml`, contents);
        await waitForFailed(page);

        await expect(page.getByText(/No se pudo interpretar el CFDI/)).toBeVisible();

        const downloadLink = page.getByRole('link', { name: /Descargar archivo/ });
        const fileResponse = await page.request.get((await downloadLink.getAttribute('href'))!);
        expect(fileResponse.status()).toBe(200);
        expect(await fileResponse.text()).toContain(`archivo-roto-${suffix}`);

        await page.getByRole('link', { name: 'Subir otro documento' }).click();
        await expect(page).toHaveURL(/\/app\/supplier-documents\/create$/);
        await expect(page.getByRole('heading', { name: 'Importar ticket o factura de proveedor' })).toBeVisible();
    });

    test('rechaza archivos con formato no soportado y permanece en la carga', async ({ page }) => {
        await page.goto('/app/supplier-documents/create');
        await expect(page.getByRole('heading', { name: 'Importar ticket o factura de proveedor' })).toBeVisible();

        await page.locator('#file').setInputFiles({
            name: 'notas.txt',
            mimeType: 'text/plain',
            buffer: Buffer.from('esto no es una factura', 'utf8'),
        });
        await page.getByRole('button', { name: 'Subir y procesar' }).click();

        await expect(page.getByText('Formato no soportado. Sube un XML CFDI, un PDF o una foto (JPG, PNG o WebP).')).toBeVisible();
        await expect(page).toHaveURL(/\/app\/supplier-documents\/create$/);

        await page.goto('/app/supplier-documents');
        await expect(page.getByText('notas.txt')).toHaveCount(0);
    });

    test('rechaza confirmar dos veces el mismo documento del proveedor', async ({ page }) => {
        const suffix = uniqueSuffix();
        const folio = `U${suffix}`;
        const uuid = `UUID-${suffix}`;
        const docNumber = `F-${folio}`;
        const xml = buildCfdi({
            folio,
            uuid,
            lines: [{ code: state.documentsProduct1Sku, description: state.documentsProduct1Name, qty: 1, price: 100 }],
        });

        await uploadDocument(page, `duplicado-${suffix}.xml`, xml);
        await waitForReview(page);
        await page.getByRole('button', { name: 'Guardar borrador' }).click();
        await expect(page).toHaveURL(/\/app\/purchases\/\d+$/);
        await expect(page.getByText('Documento importado como compra en borrador.')).toBeVisible();

        await uploadDocument(page, `duplicado-${suffix}.xml`, xml);
        await waitForReview(page);
        await page.getByRole('button', { name: 'Guardar borrador' }).click();

        await expect(page.getByText('Ya hay una compra de este proveedor con ese documento.')).toBeVisible();
        await expect(page).toHaveURL(/\/app\/supplier-documents\/\d+$/);
        await expect(page.getByText('En revisión', { exact: true }).first()).toBeVisible();

        await page.goto('/app/purchases');
        const purchaseRows = page.locator('main table tbody tr').filter({ hasText: docNumber });
        await expect(purchaseRows).toHaveCount(1);
    });
});

test.describe('permisos de facturas de proveedor', () => {
    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

        test('no ve facturas en el sidebar y recibe 403 en listado y creación', async ({ page }) => {
            await page.goto('/app');
            await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Tickets', exact: true })).toHaveCount(0);

            const indexResponse = await page.goto('/app/supplier-documents');
            expect(indexResponse?.status()).toBe(403);

            const createResponse = await page.goto('/app/supplier-documents/create');
            expect(createResponse?.status()).toBe(403);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

        test('puede abrir listado y carga de facturas', async ({ page }) => {
            const indexResponse = await page.goto('/app/supplier-documents');
            expect(indexResponse?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Tickets y facturas importadas' })).toBeVisible();

            const createResponse = await page.goto('/app/supplier-documents/create');
            expect(createResponse?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Importar ticket o factura de proveedor' })).toBeVisible();
            await expect(page.locator('#file')).toBeVisible();
        });
    });
});
