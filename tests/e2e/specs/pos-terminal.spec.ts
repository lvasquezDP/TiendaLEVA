import { expect, test } from '@playwright/test';
import { loadState } from '../support/state';

const state = loadState();

test.use({
    extraHTTPHeaders: {
        'X-Tenant': state.tenantSlug,
    },
});

const money = (value: string) => new RegExp(value.replace('.', '[.,]'));

test('terminal POS: dashboard, productos, vender con ajuste, ventas, devolución y offline', async ({ page }) => {
    test.setTimeout(180_000);

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/pos');

    await expect(page.getByTestId('pos-pairing-input')).toBeVisible();
    await page.getByTestId('pos-pairing-input').fill(state.terminalPairingCode);
    await page.getByTestId('pos-pair-submit').click();

    await expect(page.getByRole('heading', { name: new RegExp(state.terminalDeviceName) })).toBeVisible();

    const cashierOption = page.getByTestId('pos-cashier-option').filter({ hasText: state.cashierName });
    await expect(cashierOption).toBeVisible({ timeout: 15_000 });
    await cashierOption.click();
    await page.getByTestId('pos-cashier-pin-input').fill(state.cashierPin);
    await page.getByTestId('pos-cashier-unlock-submit').click();
    await expect(page.getByTestId('pos-cashier-status')).toContainText(state.cashierName);

    const openingInput = page.getByTestId('pos-cash-opening-input');
    await expect(openingInput).toBeVisible();
    await openingInput.fill('500');
    await page.getByTestId('pos-cash-open-submit').click();
    await expect(page.getByTestId('pos-cash-status')).toContainText(money('500.00'));

    // Vender es la vista inicial al desbloquear.
    await expect(page.getByTestId('pos-sell-view')).toBeVisible();

    // Dashboard sin ventas.
    await page.getByTestId('pos-nav-dashboard').click();
    await expect(page.getByTestId('pos-dashboard')).toBeVisible();
    await expect(page.getByTestId('pos-dashboard-sales-total')).toContainText(money('0.00'));
    await expect(page.getByTestId('pos-dashboard-tickets')).toHaveText('0');
    await expect(page.getByTestId('pos-dashboard-average')).toContainText(money('0.00'));
    await expect(page.getByTestId('pos-dashboard-cash-expected')).toContainText(money('500.00'));
    await expect(page.getByTestId('pos-dashboard-methods-empty')).toBeVisible();
    await expect(page.getByTestId('pos-dashboard-recent-sales')).toContainText('Aún no hay ventas hoy');
    await expect(page.getByTestId('pos-dashboard-low-stock')).toContainText(state.lowStockProductName);
    await page.screenshot({ path: 'test-results/pos-dashboard-vacio-escritorio.png' });

    // Productos: búsqueda, filtro y agregar al carrito.
    await page.getByTestId('pos-nav-products').click();
    await expect(page.getByTestId('pos-products-view')).toBeVisible();
    await expect(page.getByTestId(`pos-product-${state.productSku}`)).toBeVisible();
    await expect(page.getByTestId(`pos-product-${state.lowStockProductSku}`)).toContainText('Stock bajo');

    await page.getByTestId('pos-products-search').fill(state.lowStockProductSku);
    await expect(page.getByTestId(`pos-product-${state.lowStockProductSku}`)).toBeVisible();
    await expect(page.getByTestId(`pos-product-${state.productSku}`)).toHaveCount(0);
    await page.getByTestId('pos-products-search').fill('');
    await page.getByTestId('pos-products-category').selectOption({ label: state.categoryName });
    await expect(page.getByTestId(`pos-product-${state.productSku}`)).toBeVisible();

    await page.screenshot({ path: 'test-results/pos-productos-escritorio.png' });
    await page.setViewportSize({ width: 1024, height: 768 });
    await page.screenshot({ path: 'test-results/pos-productos-tablet.png' });
    await page.setViewportSize({ width: 1440, height: 900 });

    await page.getByTestId(`pos-product-${state.productSku}`).click();
    await expect(page.getByTestId('pos-sell-view')).toBeVisible();

    const cartItem = page.getByTestId(`pos-cart-item-${state.productSku}`);
    await expect(cartItem).toContainText(state.productName);
    await expect(cartItem).toContainText(money('116.00'));

    // El carrito se conserva al navegar entre vistas.
    await page.getByTestId('pos-nav-dashboard').click();
    await expect(page.getByTestId('pos-dashboard')).toBeVisible();
    await page.getByTestId('pos-nav-sell').click();
    await expect(cartItem).toBeVisible();

    await cartItem.getByRole('button', { name: `Agregar uno de ${state.productName}` }).click();
    await expect(page.getByTestId(`pos-line-qty-${state.productSku}`)).toHaveText('2');
    await cartItem.getByRole('button', { name: `Quitar uno de ${state.productName}` }).click();
    await expect(page.getByTestId(`pos-line-qty-${state.productSku}`)).toHaveText('1');

    // Ajuste a la cuenta con el teclado tipo calculadora: 10+5 = $15.
    for (const key of ['1', '0', 'add', '5']) {
        await page.getByTestId(`pos-adjustment-key-${key}`).click();
    }
    await expect(page.getByTestId('pos-adjustment-display')).toHaveValue('10+5');
    await expect(page.getByTestId('pos-adjustment-row')).toContainText(money('15.00'));
    await expect(page.getByTestId('pos-cart-total')).toContainText(money('131.00'));
    await page.getByTestId('pos-adjustment-reason').fill('Cargo por envío');

    await page.screenshot({ path: 'test-results/pos-vender-escritorio.png' });
    await page.setViewportSize({ width: 1024, height: 768 });
    const tabletLayout = await page.evaluate(() => {
        const body = document.querySelector<HTMLElement>('[data-testid="pos-sell-aside-body"]');
        const keypad = document.querySelector<HTMLElement>('[aria-label="Teclado de ajuste a la cuenta"]');
        const footer = document.querySelector<HTMLElement>('[data-testid="pos-sell-aside-footer"]');
        const pay = document.querySelector<HTMLElement>('[data-testid="pos-pay-open"]');
        const lastKey = document.querySelector<HTMLElement>('[data-testid="pos-adjustment-key-add"]');
        const reason = document.querySelector<HTMLElement>('[data-testid="pos-adjustment-reason"]');

        if (!body || !keypad || !footer || !pay || !lastKey || !reason) {
            return null;
        }

        const keyRect = lastKey.getBoundingClientRect();
        const footerRect = footer.getBoundingClientRect();
        const payRect = pay.getBoundingClientRect();
        const reasonRect = reason.getBoundingClientRect();

        return {
            bodyScrollHeight: body.scrollHeight,
            bodyClientHeight: body.clientHeight,
            keyBottom: keyRect.bottom,
            footerTop: footerRect.top,
            reasonTop: reasonRect.top,
            bodyTop: body.getBoundingClientRect().top,
            payBottom: payRect.bottom,
            viewportHeight: window.innerHeight,
        };
    });
    expect(tabletLayout).not.toBeNull();
    if (tabletLayout !== null) {
        expect(tabletLayout.bodyScrollHeight).toBeLessThanOrEqual(tabletLayout.bodyClientHeight + 1);
        expect(tabletLayout.reasonTop).toBeGreaterThanOrEqual(tabletLayout.bodyTop);
        expect(tabletLayout.keyBottom).toBeLessThanOrEqual(tabletLayout.footerTop + 0.5);
        expect(tabletLayout.keyBottom).toBeLessThanOrEqual(tabletLayout.viewportHeight);
        expect(tabletLayout.payBottom).toBeLessThanOrEqual(tabletLayout.viewportHeight);
    }
    await page.screenshot({ path: 'test-results/pos-vender-tablet.png' });
    await page.setViewportSize({ width: 1440, height: 900 });

    await page.getByTestId('pos-pay-open').click();
    await expect(page.getByRole('dialog', { name: 'Cobrar venta' })).toBeVisible();
    await page.getByTestId('pos-received-input').fill('500');
    await expect(page.getByTestId('pos-change')).toContainText(money('369.00'));
    await page.getByTestId('pos-payment-submit').click();

    await expect(page.getByRole('heading', { name: 'Venta registrada' })).toBeVisible();
    const receipt = page.getByTestId('pos-receipt');
    await expect(receipt).toContainText(state.productName);
    await expect(receipt).toContainText('Ajuste a la cuenta');
    await expect(receipt).toContainText(money('15.00'));
    await expect(receipt).toContainText(money('131.00'));
    const receiptText = await receipt.innerText();
    const folio = receiptText.match(/Folio\s+([A-Z0-9-]+)/i)?.[1];
    expect(folio).toBeTruthy();
    await page.screenshot({ path: 'test-results/pos-ticket-ajuste-escritorio.png' });
    await page.getByTestId('pos-receipt-close').click();
    await expect(receipt).toBeHidden();

    // Venta offline con ajuste negativo: queda en cola y se sincroniza al volver.
    await page.context().setOffline(true);
    await expect(page.getByText('Sin conexión')).toBeVisible();

    await page.getByTestId('pos-search-input').fill(state.lowStockProductSku);
    await page.getByTestId(`pos-search-result-${state.lowStockProductSku}`).click();
    await expect(page.getByTestId(`pos-cart-item-${state.lowStockProductSku}`)).toContainText(state.lowStockProductName);
    for (const key of ['sub', '5']) {
        await page.getByTestId(`pos-adjustment-key-${key}`).click();
    }
    await expect(page.getByTestId('pos-adjustment-display')).toHaveValue('-5');
    await expect(page.getByTestId('pos-cart-total')).toContainText(money('53.00'));

    await page.getByTestId('pos-pay-open').click();
    await page.getByTestId('pos-received-input').fill('100');
    await expect(page.getByTestId('pos-change')).toContainText(money('47.00'));
    await page.getByTestId('pos-payment-submit').click();

    await expect(page.getByRole('heading', { name: /En cola de envío/i })).toBeVisible();
    const queuedReceipt = page.getByTestId('pos-receipt');
    await expect(queuedReceipt).toContainText(/PENDIENTE DE ENVÍO/i);
    await expect(queuedReceipt).toContainText(money('53.00'));
    const queuedText = await queuedReceipt.innerText();
    const queuedFolio = queuedText.match(/Folio\s+([A-Z0-9-]+)/i)?.[1];
    expect(queuedFolio).toBeTruthy();
    await page.getByTestId('pos-receipt-close').click();
    await expect(page.getByTestId('pos-queue-open')).toContainText('1');

    await page.getByTestId('pos-nav-sales').click();
    await expect(page.getByTestId('pos-sales-view')).toBeVisible();
    const queuedRow = page.getByTestId(`pos-sale-row-${queuedFolio!}`);
    await expect(queuedRow).toContainText('En cola');
    await expect(queuedRow).toContainText(money('53.00'));

    await page.context().setOffline(false);
    await expect(page.getByTestId('pos-queue-open')).not.toContainText('1', { timeout: 25_000 });
    await expect(queuedRow).toContainText('Aceptada', { timeout: 20_000 });

    // Dashboard con ventas y efectivo esperado.
    await page.getByTestId('pos-nav-dashboard').click();
    await expect(page.getByTestId('pos-dashboard-sales-total')).toContainText(money('184.00'));
    await expect(page.getByTestId('pos-dashboard-tickets')).toHaveText('2');
    await expect(page.getByTestId('pos-dashboard-average')).toContainText(money('92.00'));
    await expect(page.getByTestId('pos-dashboard-cash-expected')).toContainText(money('684.00'));
    await expect(page.getByTestId('pos-dashboard-recent-sales')).toContainText(folio!);
    await expect(page.getByTestId('pos-dashboard-top-products')).toContainText(state.productName);
    await page.screenshot({ path: 'test-results/pos-dashboard-escritorio.png' });
    await page.setViewportSize({ width: 1024, height: 768 });
    await page.screenshot({ path: 'test-results/pos-dashboard-tablet.png' });
    await page.setViewportSize({ width: 1440, height: 900 });

    // Ventas: filtros, detalle, reimpresión y devolución con ajuste proporcional.
    await page.getByTestId('pos-nav-sales').click();
    await expect(page.getByTestId('pos-sales-view')).toBeVisible();
    await page.screenshot({ path: 'test-results/pos-ventas-escritorio.png' });
    await page.setViewportSize({ width: 1024, height: 768 });
    await page.screenshot({ path: 'test-results/pos-ventas-tablet.png' });
    await page.setViewportSize({ width: 1440, height: 900 });

    await page.getByTestId('pos-sales-search').fill(folio!);
    await expect(page.getByTestId(`pos-sale-row-${folio!}`)).toBeVisible();
    await expect(page.getByTestId(`pos-sale-row-${queuedFolio!}`)).toHaveCount(0);
    await page.getByTestId('pos-sales-search').fill('');
    await page.getByTestId('pos-sales-method').selectOption('cash');
    await page.getByTestId('pos-sales-status').selectOption('accepted');
    await expect(page.getByTestId(`pos-sale-row-${folio!}`)).toBeVisible();
    await expect(page.getByTestId(`pos-sale-row-${queuedFolio!}`)).toBeVisible();

    await page.getByTestId(`pos-sale-detail-${folio!}`).click();
    const detail = page.getByTestId('pos-sale-detail');
    await expect(detail).toBeVisible();
    await expect(detail).toContainText('Ajuste a la cuenta');
    await expect(detail).toContainText('Cargo por envío');
    await expect(detail).toContainText(money('15.00'));
    await page.screenshot({ path: 'test-results/pos-venta-detalle-escritorio.png' });

    await page.getByTestId('pos-sale-reprint').click();
    await expect(page.getByTestId('pos-receipt')).toContainText(state.productName);
    await expect(page.getByTestId('pos-receipt')).toContainText(money('131.00'));
    await page.getByTestId('pos-receipt-close').click();
    await expect(page.getByTestId('pos-receipt')).toBeHidden();

    await page.getByTestId('pos-sale-return').click();
    await expect(page.getByRole('dialog', { name: 'Devoluciones' })).toBeVisible();
    await expect(page.getByTestId('pos-return-qty-0')).toBeVisible();
    await page.getByTestId('pos-return-qty-0').fill('1');
    await expect(page.getByTestId('pos-return-adjustment')).toContainText(money('15.00'));
    await page.screenshot({ path: 'test-results/pos-devolucion-ajuste-escritorio.png' });
    await page.getByTestId('pos-return-submit').click();
    await expect(page.getByTestId('pos-return-done')).toBeVisible();
    await expect(page.getByRole('dialog', { name: 'Devoluciones' })).toContainText(money('131.00'));
    await page.getByTestId('pos-return-done').click();

    // Tras devolver la venta con ajuste, el efectivo esperado baja del cobro.
    await page.getByTestId('pos-nav-dashboard').click();
    await expect(page.getByTestId('pos-dashboard-cash-expected')).toContainText(money('553.00'));
});
