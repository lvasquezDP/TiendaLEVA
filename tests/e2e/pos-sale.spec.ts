import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const currentDir = path.dirname(fileURLToPath(import.meta.url));

interface E2EState {
    tenantSlug: string;
    tenantName: string;
    pairingCode: string;
    productSku: string;
    productName: string;
    deviceName: string;
    cashierName: string;
    cashierPin: string;
}

function loadState(): E2EState {
    const file = path.join(currentDir, '.state.json');

    if (!fs.existsSync(file)) {
        throw new Error(
            'Falta tests/e2e/.state.json. Ejecuta `php tests/e2e/prepare.php > tests/e2e/.state.json` (o el equivalente en Docker) antes de las pruebas E2E.',
        );
    }

    return JSON.parse(fs.readFileSync(file, 'utf8')) as E2EState;
}

const state = loadState();
const baseURL = process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8000';

test.use({
    baseURL,
    // En local/testing ResolveTenant acepta el header X-Tenant, así evitamos
    // depender de resolución DNS de subdominios en el navegador de pruebas.
    extraHTTPHeaders: {
        'X-Tenant': state.tenantSlug,
    },
});

test('empareja una terminal y registra una venta en efectivo con ticket', async ({ page }) => {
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

    await expect(page.getByTestId('pos-cash-opening-input')).toBeVisible();
    await page.getByTestId('pos-cash-opening-input').fill('500');
    await page.getByTestId('pos-cash-open-submit').click();
    await expect(page.getByTestId('pos-cash-status')).toBeVisible();

    const product = page.getByTestId(`pos-product-${state.productSku}`);
    await expect(product).toBeVisible({ timeout: 15_000 });
    await product.click();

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
});
