import { expect, test, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { loadState } from '../support/state';

const state = loadState();

const reportsHeaders = { 'X-Tenant': state.reportsTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

function fixtureReportUrl(extra: Record<string, string | number> = {}): string {
    const params = new URLSearchParams({
        from: state.reportsFromDate,
        to: state.reportsToDate,
        ...Object.fromEntries(Object.entries(extra).map(([key, value]) => [key, String(value)])),
    });

    return `/app/reports?${params.toString()}`;
}

function formatDay(date: string): string {
    const [year, month, day] = date.split('-').map(Number);

    return new Intl.DateTimeFormat('es', { dateStyle: 'medium' }).format(new Date(year, month - 1, day));
}

function rowWithText(page: Page, text: string | RegExp) {
    return page.locator('main table tbody tr').filter({ hasText: text });
}

test.describe('reportes como dueño de tienda', () => {
    test.use({ storageState: authFile('reports'), extraHTTPHeaders: reportsHeaders });

    test('muestra KPIs, resumen, métodos de pago, ventas por día, productos, cajeros, cajas, inventario y compras', async ({ page }) => {
        await page.goto(fixtureReportUrl());
        await expect(page.getByRole('heading', { name: 'Reportes', exact: true })).toBeVisible();

        const netSalesKpi = page.getByTestId('report-kpi-net-sales');
        await expect(netSalesKpi).toContainText(/336[.,]40/);
        await expect(netSalesKpi).toContainText('3 ventas');
        await expect(netSalesKpi).toContainText('0 por revisar');

        const profitKpi = page.getByTestId('report-kpi-profit');
        await expect(profitKpi).toContainText(/110[.,]00/);
        await expect(profitKpi).toContainText('Margen 37.93%');

        const averageKpi = page.getByTestId('report-kpi-average');
        await expect(averageKpi).toContainText(/150[.,]80/);
        await expect(averageKpi).toContainText(/452[.,]40/);

        const cashKpi = page.getByTestId('report-kpi-cash');
        await expect(cashKpi).toContainText(/-[^0-9]*10[.,]00/);
        await expect(cashKpi).toContainText(/1 cierres.*1 abiertas.*1 con diferencia/);

        await expect(page.getByText('Subtotal vendido', { exact: true })).toBeVisible();
        await expect(page.getByText('Descuentos', { exact: true })).toBeVisible();
        await expect(page.getByText('Devoluciones (1)', { exact: true })).toBeVisible();
        await expect(page.getByText('Costo de ventas neto', { exact: true })).toBeVisible();
        await expect(page.getByText('Propinas (no cuentan como venta)', { exact: true })).toBeVisible();
        await expect(page.getByText(/390[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/62[.,]40/).first()).toBeVisible();
        await expect(page.getByText(/336[.,]40/).first()).toBeVisible();
        await expect(page.getByText(/180[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/110[.,]00/).first()).toBeVisible();
        await expect(page.getByText(/20[.,]00/).first()).toBeVisible();

        const cashMethodRow = rowWithText(page, 'Efectivo');
        await expect(cashMethodRow).toContainText(/332[.,]00/);
        await expect(cashMethodRow).toContainText(/116[.,]00/);
        await expect(cashMethodRow).toContainText(/216[.,]00/);
        const cardMethodRow = rowWithText(page, 'Tarjeta');
        await expect(cardMethodRow).toContainText(/140[.,]40/);
        await expect(cardMethodRow).toContainText(/0[.,]00/);

        const saleDayRow = rowWithText(page, formatDay(state.reportsSaleDate)).filter({
            hasText: /452[.,]40/,
        });
        await expect(saleDayRow).toBeVisible();
        await expect(saleDayRow).toContainText(/452[.,]40/);
        await expect(saleDayRow).toContainText(/0[.,]00/);
        const returnDayRow = rowWithText(page, formatDay(state.reportsReturnDate)).filter({
            hasText: /-.*116[.,]00/,
        });
        await expect(returnDayRow).toBeVisible();

        const productRow = page
            .locator('main table tbody tr')
            .filter({ hasText: state.reportsProductAName })
            .filter({ hasText: /290[.,]00/ });
        await expect(productRow).toBeVisible();
        await expect(productRow).toContainText(state.reportsProductASku);
        await expect(productRow.locator('td').nth(1)).toHaveText('4');
        await expect(productRow.locator('td').nth(2)).toHaveText('1');
        await expect(productRow.locator('td').nth(3)).toHaveText('3');
        await expect(productRow.locator('td').nth(4)).toContainText(/290[.,]00/);
        await expect(productRow.locator('td').nth(5)).toContainText(/180[.,]00/);
        await expect(productRow.locator('td').nth(6)).toContainText(/110[.,]00/);

        const cashierRow = rowWithText(page, state.reportsCashierName).filter({
            hasText: /336[.,]40/,
        });
        await expect(cashierRow).toBeVisible();
        await expect(cashierRow.locator('td').nth(1)).toHaveText('3');
        await expect(cashierRow.locator('td').nth(2)).toContainText(/452[.,]40/);
        await expect(cashierRow.locator('td').nth(3)).toContainText(/116[.,]00/);
        await expect(cashierRow.locator('td').nth(3)).toContainText('(1)');
        await expect(cashierRow.locator('td').nth(4)).toContainText(/336[.,]40/);
        await expect(cashierRow.locator('td').nth(5)).toContainText(/20[.,]00/);
        await expect(cashierRow.locator('td').nth(6)).toContainText(/150[.,]80/);

        const closedSessionRow = rowWithText(page, `Caja #${state.reportsClosedSessionId}`);
        await expect(closedSessionRow).toBeVisible();
        await expect(closedSessionRow).toContainText(state.reportsCashierName);
        await expect(closedSessionRow).toContainText(state.reportsOwnerName);
        await expect(closedSessionRow).toContainText(/500[.,]00/);
        await expect(closedSessionRow).toContainText(/882[.,]00/);
        await expect(closedSessionRow).toContainText(/872[.,]00/);
        await expect(closedSessionRow).toContainText(/-[^0-9]*10[.,]00/);
        await expect(closedSessionRow).toContainText('Cerrada');
        await expect(closedSessionRow.getByRole('link', { name: `Caja #${state.reportsClosedSessionId}` })).toHaveAttribute(
            'href',
            new RegExp(`/app/cash-sessions/${state.reportsClosedSessionId}$`),
        );

        const openSessionRow = rowWithText(page, `Caja #${state.reportsOpenSessionId}`);
        await expect(openSessionRow).toBeVisible();
        await expect(openSessionRow).toContainText('Abierta');
        await expect(openSessionRow).toContainText(/200[.,]00/);

        const inventoryCard = page.getByTestId('report-inventory');
        await expect(inventoryCard).toContainText('2 productos');
        await expect(inventoryCard).toContainText('38 unidades');
        await expect(inventoryCard).toContainText('1 alertas de stock bajo');
        await expect(inventoryCard).toContainText(/1[.,]?840[.,]00/);
        await expect(inventoryCard).toContainText('0.10x');

        const inventoryRows = inventoryCard.locator('table tbody tr');
        const inventoryProductA = inventoryRows.filter({ hasText: state.reportsProductASku });
        await expect(inventoryProductA.locator('td').nth(1)).toHaveText('27');
        await expect(inventoryProductA.locator('td').nth(2)).toContainText(/60[.,]00/);
        await expect(inventoryProductA.locator('td').nth(3)).toContainText(/1[.,]?620[.,]00/);
        await expect(inventoryProductA.locator('td').nth(4)).toHaveText('2');
        await expect(inventoryProductA.locator('td').nth(5)).toHaveText('0');
        const inventoryProductB = inventoryRows.filter({ hasText: state.reportsProductBSku });
        await expect(inventoryProductB.locator('td').nth(1)).toHaveText('11');
        await expect(inventoryProductB.locator('td').nth(3)).toContainText(/220[.,]00/);
        await expect(inventoryProductB.locator('td').nth(4)).toHaveText('2');
        await expect(inventoryProductB.locator('td').nth(5)).toHaveText('1');

        const purchasesCard = page.getByTestId('report-purchases');
        await expect(purchasesCard).toContainText('3 compras');
        await expect(purchasesCard).toContainText('1 recibidas');
        await expect(purchasesCard).toContainText(/348[.,]00/);
        await expect(purchasesCard).toContainText(/200[.,]00/);
        await expect(purchasesCard).toContainText(/148[.,]00/);
        await expect(purchasesCard).toContainText('1 borradores');
        await expect(purchasesCard).toContainText(/46[.,]40/);
        await expect(purchasesCard).toContainText('1 canceladas');
        await expect(purchasesCard).toContainText(/69[.,]60/);

        const purchasesTableRows = purchasesCard.locator('table tbody tr');
        const receivedPurchaseRow = purchasesTableRows.filter({ hasText: state.reportsPurchase1Document });
        await expect(receivedPurchaseRow).toContainText(state.reportsSupplier1Name);
        await expect(receivedPurchaseRow).toContainText(state.reportsWarehouse1Name);
        await expect(receivedPurchaseRow).toContainText('Recibida');
        await expect(receivedPurchaseRow).toContainText(/300[.,]00/);
        await expect(receivedPurchaseRow).toContainText(/48[.,]00/);
        await expect(receivedPurchaseRow).toContainText(/348[.,]00/);
        await expect(receivedPurchaseRow).toContainText(/200[.,]00/);
        await expect(receivedPurchaseRow).toContainText(/148[.,]00/);
        await expect(receivedPurchaseRow).toContainText('Pago parcial');
        await expect(receivedPurchaseRow.getByRole('link', { name: state.reportsPurchase1Document })).toHaveAttribute(
            'href',
            new RegExp(`/app/purchases/${state.reportsPurchase1Id}$`),
        );

        const draftPurchaseRow = purchasesTableRows.filter({ hasText: state.reportsPurchase2Document });
        await expect(draftPurchaseRow).toContainText('Borrador');
        await expect(draftPurchaseRow).toContainText(/46[.,]40/);
        const canceledPurchaseRow = purchasesTableRows.filter({ hasText: state.reportsPurchase3Document });
        await expect(canceledPurchaseRow).toContainText(state.reportsSupplier2Name);
        await expect(canceledPurchaseRow).toContainText(state.reportsWarehouse2Name);
        await expect(canceledPurchaseRow).toContainText('Cancelada');
        await expect(canceledPurchaseRow).toContainText(/69[.,]60/);

        const supplierCard = page.getByTestId('report-supplier-purchases');
        const supplier1Row = supplierCard.locator('table tbody tr').filter({ hasText: state.reportsSupplier1Name });
        await expect(supplier1Row).toContainText(/348[.,]00/);
        await expect(supplier1Row).toContainText(/200[.,]00/);
        await expect(supplier1Row).toContainText(/148[.,]00/);
        await expect(supplier1Row).toContainText(/46[.,]40/);
        const supplier2Row = supplierCard.locator('table tbody tr').filter({ hasText: state.reportsSupplier2Name });
        await expect(supplier2Row).toContainText(/69[.,]60/);

        const paymentCard = page.getByTestId('report-supplier-payments');
        await expect(paymentCard).toContainText('1 pago registrado');
        await expect(paymentCard).toContainText(/200[.,]00/);
        const paymentRow = paymentCard.locator('table tbody tr').filter({ hasText: state.reportsPurchase1Document });
        await expect(paymentRow).toContainText(state.reportsSupplier1Name);
        await expect(paymentRow).toContainText(state.reportsWarehouse1Name);
        await expect(paymentRow).toContainText('Transferencia');
        await expect(paymentRow).toContainText('TRF-REP');
        await expect(paymentRow).toContainText(state.reportsOwnerName);
        await expect(paymentRow).toContainText(/200[.,]00/);
        await expect(paymentRow.getByRole('link', { name: state.reportsPurchase1Document })).toHaveAttribute(
            'href',
            new RegExp(`/app/purchases/${state.reportsPurchase1Id}$`),
        );
    });

    test('filtra por sucursal y por rango de fechas, y restablece el periodo', async ({ page }) => {
        await page.goto(fixtureReportUrl());

        const branchSelect = page.locator('#report_branch');
        await branchSelect.selectOption(String(state.reportsBranch1Id));
        await page.getByRole('button', { name: 'Aplicar' }).click();
        await expect(page).toHaveURL(new RegExp(`branch_id=${state.reportsBranch1Id}`));
        await expect(page).toHaveURL(new RegExp(`from=${state.reportsFromDate}`));
        await expect(page).toHaveURL(new RegExp(`to=${state.reportsToDate}`));

        await expect(page.getByTestId('report-kpi-net-sales')).toContainText(/220[.,]40/);
        await expect(page.getByTestId('report-kpi-profit')).toContainText(/70[.,]00/);
        await expect(page.getByTestId('report-kpi-average')).toContainText(/168[.,]20/);
        await expect(page.getByTestId('report-kpi-cash')).toContainText(/-[^0-9]*10[.,]00/);

        const inventoryCard = page.getByTestId('report-inventory');
        await expect(inventoryCard).toContainText('26 unidades');
        await expect(inventoryCard).toContainText(/1[.,]?440[.,]00/);
        await expect(inventoryCard).toContainText('1 alertas de stock bajo');
        const purchasesCard = page.getByTestId('report-purchases');
        await expect(purchasesCard).toContainText('2 compras');
        await expect(purchasesCard).toContainText(/348[.,]00/);
        await expect(purchasesCard).toContainText(/200[.,]00/);
        await expect(purchasesCard).toContainText(/148[.,]00/);
        await expect(purchasesCard).toContainText(/46[.,]40/);
        await expect(purchasesCard).not.toContainText(state.reportsPurchase3Document);
        const supplierCard = page.getByTestId('report-supplier-purchases');
        await expect(supplierCard.locator('table tbody tr').filter({ hasText: state.reportsSupplier1Name })).toHaveCount(1);
        await expect(supplierCard.locator('table tbody tr').filter({ hasText: state.reportsSupplier2Name })).toHaveCount(0);
        await expect(page.getByTestId('report-supplier-payments')).toContainText('1 pago registrado');
        await expect(page.getByTestId('report-supplier-payments')).toContainText('TRF-REP');

        await branchSelect.selectOption(String(state.reportsBranch2Id));
        await page.getByRole('button', { name: 'Aplicar' }).click();
        await expect(page).toHaveURL(new RegExp(`branch_id=${state.reportsBranch2Id}`));
        await expect(page.getByTestId('report-kpi-net-sales')).toContainText(/116[.,]00/);
        await expect(page.getByTestId('report-kpi-profit')).toContainText(/40[.,]00/);
        await expect(page.getByTestId('report-kpi-average')).toContainText(/116[.,]00/);
        await expect(page.getByTestId('report-kpi-cash')).toContainText(/0[.,]00/);
        await expect(page.getByTestId('report-inventory')).toContainText('12 unidades');
        await expect(page.getByTestId('report-inventory')).toContainText(/400[.,]00/);
        await expect(page.getByTestId('report-inventory')).toContainText('0 alertas de stock bajo');
        const branch2Purchases = page.getByTestId('report-purchases');
        await expect(branch2Purchases).toContainText('1 compras');
        await expect(branch2Purchases).toContainText('0 recibidas');
        await expect(branch2Purchases).toContainText('1 canceladas');
        await expect(branch2Purchases).toContainText(/69[.,]60/);
        await expect(branch2Purchases).not.toContainText(state.reportsPurchase1Document);
        await expect(
            page.getByTestId('report-supplier-purchases').locator('table tbody tr').filter({ hasText: state.reportsSupplier2Name }),
        ).toHaveCount(1);
        await expect(
            page.getByTestId('report-supplier-purchases').locator('table tbody tr').filter({ hasText: state.reportsSupplier1Name }),
        ).toHaveCount(0);
        await expect(page.getByTestId('report-supplier-payments')).toContainText('No hay pagos a proveedores registrados en el periodo.');

        await page.goto(fixtureReportUrl());
        await page.locator('#report_from').fill('2099-01-01');
        await page.locator('#report_to').fill('2099-01-31');
        await page.getByRole('button', { name: 'Aplicar' }).click();

        await expect(page).toHaveURL(/from=2099-01-01/);
        await expect(page).toHaveURL(/to=2099-01-31/);
        await expect(page.getByTestId('report-kpi-net-sales')).toContainText(/0[.,]00/);
        await expect(page.getByTestId('report-kpi-profit')).toContainText(/0[.,]00/);
        await expect(page.getByTestId('report-kpi-average')).toContainText(/0[.,]00/);
        await expect(page.getByTestId('report-kpi-cash')).toContainText(/0[.,]00/);
        await expect(page.getByText('No hay ventas ni devoluciones en el periodo.')).toBeVisible();
        await expect(page.getByText('No hay cobros ni reembolsos en el periodo.')).toBeVisible();
        await expect(page.getByText('No hay productos vendidos en el periodo.')).toBeVisible();
        await expect(page.getByText('No hay ventas de cajeros en el periodo.')).toBeVisible();
        await expect(page.getByText('No hay sesiones de caja en el periodo.')).toBeVisible();
        await expect(page.getByText('No hay compras registradas en el periodo.')).toBeVisible();
        await expect(page.getByText('No hay compras por proveedor en el periodo.')).toBeVisible();
        await expect(page.getByText('No hay pagos a proveedores registrados en el periodo.')).toBeVisible();
        await expect(page.getByTestId('report-inventory')).toContainText('38 unidades');

        const reset = page.getByRole('link', { name: 'Restablecer' });
        await expect(reset).toBeVisible();
        await reset.click();
        await expect(page).toHaveURL(/\/app\/reports$/);
        await expect(page.getByRole('heading', { name: 'Reportes', exact: true })).toBeVisible();
    });

    test('exporta secciones en CSV y Excel con filtros aplicados', async ({ page }) => {
        const url = fixtureReportUrl({ branch_id: state.reportsBranch1Id });
        await page.goto(url);
        await expect(page.getByTestId('report-kpi-net-sales')).toContainText(/220[.,]40/);
        await expect(page.locator('a[download]')).toHaveCount(20);

        const summaryLinks = page.locator('a[download][href*="/app/reports/export/summary"]');
        await expect(summaryLinks).toHaveCount(2);
        const summaryCsvHref = await summaryLinks.nth(0).getAttribute('href');
        expect(summaryCsvHref).toContain('/app/reports/export/summary?');
        expect(summaryCsvHref).toContain(`from=${state.reportsFromDate}`);
        expect(summaryCsvHref).toContain(`to=${state.reportsToDate}`);
        expect(summaryCsvHref).toContain(`branch_id=${state.reportsBranch1Id}`);
        expect(summaryCsvHref).not.toContain('/xls');

        const summaryCsvResponse = await page.request.get(summaryCsvHref!);
        expect(summaryCsvResponse.status()).toBe(200);
        expect(summaryCsvResponse.headers()['content-type']).toContain('text/csv');
        expect(summaryCsvResponse.headers()['content-disposition']).toContain(
            `reporte-summary-${state.reportsFromDate}-a-${state.reportsToDate}.csv`,
        );
        const summaryBytes = await summaryCsvResponse.body();
        expect(Array.from(summaryBytes.subarray(0, 3))).toEqual([0xef, 0xbb, 0xbf]);
        const summaryCsv = summaryBytes.toString('utf8');
        expect(summaryCsv).toContain('Métrica,Valor');
        expect(summaryCsv).toContain('"Ventas registradas",2');
        expect(summaryCsv).toContain('"Ventas netas",220.40');
        expect(summaryCsv).toContain('"Utilidad bruta",70.00');

        const inventoryXlsLink = page.locator('a[download][href*="/app/reports/export/inventory/xls"]');
        await expect(inventoryXlsLink).toHaveCount(1);
        const inventoryXlsHref = await inventoryXlsLink.getAttribute('href');
        expect(inventoryXlsHref).toContain(`branch_id=${state.reportsBranch1Id}`);
        expect(inventoryXlsHref).toContain(`from=${state.reportsFromDate}`);
        const inventoryXlsResponse = await page.request.get(inventoryXlsHref!);
        expect(inventoryXlsResponse.status()).toBe(200);
        expect(inventoryXlsResponse.headers()['content-type']).toContain('application/vnd.ms-excel');
        expect(inventoryXlsResponse.headers()['content-disposition']).toContain(
            `reporte-inventory-${state.reportsFromDate}-a-${state.reportsToDate}.xls`,
        );
        const inventoryXls = await inventoryXlsResponse.text();
        expect(inventoryXls).toContain('<Workbook');
        expect(inventoryXls).toContain('ss:Name="Reporte"');
        expect(inventoryXls).toContain(state.reportsProductAName);
        expect(inventoryXls).toContain(state.reportsProductASku);
        expect(inventoryXls).toContain('1380.00');

        const paymentLinks = page.locator('a[download][href*="/app/reports/export/purchase_payments"]');
        await expect(paymentLinks).toHaveCount(2);
        const paymentCsvHref = await paymentLinks.nth(0).getAttribute('href');
        const paymentResponse = await page.request.get(paymentCsvHref!);
        expect(paymentResponse.status()).toBe(200);
        const paymentCsv = (await paymentResponse.body()).toString('utf8');
        expect(paymentCsv).toContain(state.reportsPaymentDate);
        expect(paymentCsv).toContain(state.reportsPurchase1Document);
        expect(paymentCsv).toContain(state.reportsSupplier1Name);
        expect(paymentCsv).toContain('Transferencia');
        expect(paymentCsv).toContain('TRF-REP');
        expect(paymentCsv).toContain('200.00');
        expect(paymentCsv).toContain(state.reportsOwnerName);

        const unknownSection = await page.request.get(
            fixtureReportUrl({ section: 'inventario' }).replace('/app/reports?', '/app/reports/export/inventario/csv?'),
        );
        expect(unknownSection.status()).toBe(404);
        const unsupportedFormat = await page.request.get(
            fixtureReportUrl({ section: 'inventory', format: 'pdf' }).replace('/app/reports?', '/app/reports/export/inventory/pdf?'),
        );
        expect(unsupportedFormat.status()).toBe(404);
    });
});

test.describe('reportes como cajero', () => {
    test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

    test('no ve reportes en el sidebar y recibe 403', async ({ page }) => {
        await page.goto('/app');
        await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Reportes', exact: true })).toHaveCount(0);

        const response = await page.goto('/app/reports');
        expect(response?.status()).toBe(403);
    });
});

test.describe('reportes como almacén', () => {
    test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

    test('no ve reportes en el sidebar y recibe 403', async ({ page }) => {
        await page.goto('/app');
        await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Reportes', exact: true })).toHaveCount(0);

        const response = await page.goto('/app/reports');
        expect(response?.status()).toBe(403);
    });
});
