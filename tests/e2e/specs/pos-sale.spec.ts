import { expect, test } from '@playwright/test';
import { loadState } from '../support/state';

const state = loadState();

test.use({
    // En local/testing ResolveTenant acepta el header X-Tenant, así evitamos
    // depender de resolución DNS de subdominios en el navegador de pruebas.
    extraHTTPHeaders: {
        'X-Tenant': state.tenantSlug,
    },
});

test('empareja una terminal, vende, devuelve y sincroniza una venta offline', async ({ page }) => {
    await page.goto('/pos');

    await expect(page.getByTestId('pos-pairing-input')).toBeVisible();
    await page.getByTestId('pos-pairing-input').fill(state.pairingCode);
    await page.getByTestId('pos-pair-submit').click();

    await expect(page.getByRole('heading', { name: new RegExp(state.deviceName) })).toBeVisible();

    const cashierOption = page.getByTestId('pos-cashier-option').filter({ hasText: state.cashierName });
    await expect(cashierOption).toBeVisible({ timeout: 15_000 });
    await cashierOption.click();
    await page.getByTestId('pos-cashier-pin-input').fill(state.cashierPin);
    await page.getByTestId('pos-cashier-unlock-submit').click();
    await expect(page.getByTestId('pos-cashier-status')).toContainText(state.cashierName);

    const openingInput = page.getByTestId('pos-cash-opening-input');
    const cashStatus = page.getByTestId('pos-cash-status');
    await expect(openingInput.or(cashStatus)).toBeVisible();

    if (await openingInput.isVisible()) {
        await openingInput.fill('500');
        await page.getByTestId('pos-cash-open-submit').click();
    }

    await expect(cashStatus).toBeVisible();

    await page.getByTestId('pos-cash-movement-open').click();
    await page.getByTestId('pos-cash-movement-type').selectOption('deposit');
    await page.getByTestId('pos-cash-movement-amount').fill('50');
    await page.getByTestId('pos-cash-movement-reason').fill('Cambio extra E2E');
    await page.getByTestId('pos-cash-movement-submit').click();
    await expect(page.getByTestId('pos-cash-movement-submit')).toBeHidden();

    await page.getByTestId('pos-cash-movement-open').click();
    await expect(page.getByText('Cambio extra E2E')).toBeVisible();
    await page.getByTestId('pos-cash-movement-close').click();

    await page.getByTestId('pos-search-input').fill(state.productSku);
    await page.getByTestId(`pos-search-result-${state.productSku}`).click();

    await expect(page.getByTestId('pos-pay-open')).toBeEnabled();
    await page.getByTestId('pos-pay-open').click();

    await page.getByTestId('pos-received-input').fill('500');
    await expect(page.getByTestId('pos-change')).toContainText(/384[.,]00/);

    await page.getByTestId('pos-payment-submit').click();

    await expect(page.getByRole('heading', { name: 'Venta registrada' })).toBeVisible();
    const receipt = page.getByTestId('pos-receipt');
    await expect(receipt).toBeVisible();
    await expect(receipt).toContainText(state.productName);
    await expect(receipt).toContainText(/116[.,]00/);

    const receiptText = await receipt.innerText();
    const folio = receiptText.match(/Folio\s+([A-Z0-9-]+)/i)?.[1];
    expect(folio).toBeTruthy();

    await page.getByTestId('pos-receipt-close').click();
    await expect(receipt).toBeHidden();

    await page.getByTestId('pos-returns-open').click();
    await page.getByTestId('pos-return-folio-input').fill(folio!);
    await page.getByTestId('pos-return-search').click();
    await expect(page.getByTestId('pos-return-qty-0')).toBeVisible();
    await page.getByTestId('pos-return-qty-0').fill('1');
    await page.getByTestId('pos-return-submit').click();
    await expect(page.getByTestId('pos-return-done')).toBeVisible();
    await page.getByTestId('pos-return-done').click();

    // Red intermitente: vender sin conexión, ver la venta en cola y sincronizarla al volver.
    await page.context().setOffline(true);
    await expect(page.getByText('Sin conexión')).toBeVisible();

    await page.getByTestId('pos-search-input').fill(state.productSku);
    await page.getByTestId(`pos-search-result-${state.productSku}`).click();
    await expect(page.getByTestId('pos-pay-open')).toBeEnabled();
    await page.getByTestId('pos-pay-open').click();
    await page.getByTestId('pos-received-input').fill('500');
    await page.getByTestId('pos-payment-submit').click();

    await expect(page.getByRole('heading', { name: /En cola de env.o/i })).toBeVisible();
    const queuedReceipt = page.getByTestId('pos-receipt');
    await expect(queuedReceipt).toContainText(/PENDIENTE DE ENV.O/i);
    await page.getByTestId('pos-receipt-close').click();

    await expect(page.getByTestId('pos-queue-open')).toContainText('1');
    await page.getByTestId('pos-queue-open').click();
    await expect(page.getByRole('heading', { name: 'Cola y sincronización' })).toBeVisible();
    await expect(page.getByText('Pendientes de envío (1)')).toBeVisible();

    await page.context().setOffline(false);
    await expect(page.getByText('Todo sincronizado.')).toBeVisible({ timeout: 20_000 });
    await page.getByTestId('pos-queue-close').click();
    await expect(page.getByTestId('pos-queue-open')).not.toContainText('1');
});
