import { expect, test } from '@playwright/test';
import { authFile } from '../support/auth';
import { loadState } from '../support/state';

const state = loadState();

test.use({
    storageState: authFile('initialCatalog'),
    extraHTTPHeaders: {
        'X-Tenant': state.initialCatalogTenantSlug,
    },
});

test('carga catálogo inicial, captura precios y muestra imágenes en el POS también sin conexión', async ({ page }) => {
    test.setTimeout(180_000);

    await page.setViewportSize({ width: 1440, height: 900 });

    // Carga inicial desde el panel de la tienda.
    await page.goto('/app/products');
    await expect(page.getByRole('heading', { name: 'Productos' })).toBeVisible();
    await page.getByTestId('products-initial-catalog-link').click();
    await expect(page.getByRole('heading', { name: 'Cargar catálogo inicial' })).toBeVisible();

    for (const barcode of [state.initialCatalogProduct1Barcode, state.initialCatalogProduct2Barcode]) {
        await page.getByTestId('seed-search').fill(barcode);
        await page.getByRole('button', { name: 'Buscar' }).click();
        await expect(page.getByTestId(`seed-item-${barcode}`)).toBeVisible();
        await page.getByTestId(`seed-check-${barcode}`).check();
        await expect(page.getByTestId(`seed-check-${barcode}`)).toBeChecked();
    }

    await page.getByTestId('seed-default-tax').selectOption(String(state.initialCatalogTaxId));
    await expect(page.getByText('2 seleccionados')).toBeVisible();
    await page.screenshot({ path: 'test-results/catalogo-inicial-escritorio.png' });
    await page.setViewportSize({ width: 1024, height: 768 });
    await page.screenshot({ path: 'test-results/catalogo-inicial-tablet.png' });
    await page.setViewportSize({ width: 1440, height: 900 });

    await page.getByTestId('seed-import-submit').click();
    await expect(page).toHaveURL(/\/app\/products\/catalog\/price-capture$/);
    await expect(page.getByText(/Se cargaron 2 productos del catálogo inicial/)).toBeVisible();

    // Captura rápida de precios y activación.
    await expect(page.getByTestId(`price-input-${state.initialCatalogProduct1Barcode}`)).toBeVisible();
    await expect(page.getByTestId(`tax-select-${state.initialCatalogProduct1Barcode}`)).toHaveValue(String(state.initialCatalogTaxId));
    await page.getByTestId(`price-input-${state.initialCatalogProduct1Barcode}`).fill('18.50');
    await page.getByTestId(`cost-input-${state.initialCatalogProduct1Barcode}`).fill('11.00');
    await page.getByTestId(`stock-input-${state.initialCatalogProduct1Barcode}`).fill('12');
    await page.getByTestId(`price-input-${state.initialCatalogProduct2Barcode}`).fill('24.00');
    await expect(page.getByTestId(`tax-select-${state.initialCatalogProduct1Barcode}`)).toHaveValue(String(state.initialCatalogTaxId));
    await expect(page.getByTestId(`tax-select-${state.initialCatalogProduct2Barcode}`)).toHaveValue(String(state.initialCatalogTaxId));
    await page.screenshot({ path: 'test-results/captura-precios-escritorio.png' });
    await page.setViewportSize({ width: 1024, height: 768 });
    await page.screenshot({ path: 'test-results/captura-precios-tablet.png' });
    await page.setViewportSize({ width: 1440, height: 900 });

    await page.getByTestId('price-capture-submit').click();
    await expect(page.getByText(/Se activaron 2 productos con precio/)).toBeVisible();
    await expect(page.getByTestId('price-capture-empty')).toBeVisible();

    await page.goto('/app/products');
    const savedProductRow = page.locator('main table tbody tr').filter({ hasText: state.initialCatalogProduct1Barcode });
    await expect(savedProductRow).toContainText(state.initialCatalogTaxName);

    // El catálogo activo ya aparece en el POS con imágenes guardadas en TiendaLEVA.
    await page.goto('/pos');
    await page.getByTestId('pos-pairing-input').fill(state.initialCatalogPairingCode);
    await page.getByTestId('pos-pair-submit').click();
    await expect(page.getByRole('heading', { name: new RegExp(state.initialCatalogDeviceName) })).toBeVisible();

    const cashierOption = page.getByTestId('pos-cashier-option').filter({ hasText: state.initialCatalogOwnerName });
    await expect(cashierOption).toBeVisible({ timeout: 15_000 });
    await cashierOption.click();
    await page.getByTestId('pos-cashier-pin-input').fill(state.initialCatalogOwnerPin);
    await page.getByTestId('pos-cashier-unlock-submit').click();
    await expect(page.getByTestId('pos-cashier-status')).toContainText(state.initialCatalogOwnerName);

    const openingInput = page.getByTestId('pos-cash-opening-input');
    const cashStatus = page.getByTestId('pos-cash-status');
    await expect(openingInput.or(cashStatus)).toBeVisible();
    if (await openingInput.isVisible()) {
        await openingInput.fill('500');
        await page.getByTestId('pos-cash-open-submit').click();
    }
    await expect(cashStatus).toBeVisible();

    await page.getByTestId('pos-nav-products').click();
    await expect(page.getByTestId('pos-products-view')).toBeVisible();
    await expect(page.getByTestId(`pos-product-${state.initialCatalogProduct1Sku}`)).toBeVisible({ timeout: 25_000 });
    await expect(page.getByTestId(`pos-product-${state.initialCatalogProduct1Sku}`)).toContainText('Unidad');
    await expect(page.getByTestId(`pos-product-image-${state.initialCatalogProduct1Sku}`)).toHaveAttribute('src', /^blob:/);
    await expect(page.getByTestId(`pos-product-image-${state.initialCatalogProduct2Sku}`)).toHaveAttribute('src', /^blob:/);
    await page.screenshot({ path: 'test-results/catalogo-pos-productos-escritorio.png' });
    await page.setViewportSize({ width: 1024, height: 768 });
    await page.screenshot({ path: 'test-results/catalogo-pos-productos-tablet.png' });
    await page.setViewportSize({ width: 1440, height: 900 });

    await page.getByTestId(`pos-product-${state.initialCatalogProduct1Sku}`).click();
    await expect(page.getByTestId('pos-sell-view')).toBeVisible();
    await expect(page.getByTestId(`pos-cart-item-${state.initialCatalogProduct1Sku}`)).toBeVisible();
    await expect(page.getByTestId(`pos-cart-image-${state.initialCatalogProduct1Sku}`)).toHaveAttribute('src', /^blob:/);
    await page.screenshot({ path: 'test-results/catalogo-pos-carrito-escritorio.png' });
    await page.setViewportSize({ width: 1024, height: 768 });
    await page.screenshot({ path: 'test-results/catalogo-pos-carrito-tablet.png' });
    await page.setViewportSize({ width: 1440, height: 900 });

    // Sin conexión: las imágenes salen de la caché local (Dexie) y no se pide red.
    await page.context().setOffline(true);
    await expect(page.getByText('Sin conexión')).toBeVisible();
    await page.getByTestId('pos-nav-products').click();
    await expect(page.getByTestId('pos-products-view')).toBeVisible();
    await expect(page.getByTestId(`pos-product-image-${state.initialCatalogProduct1Sku}`)).toHaveAttribute('src', /^blob:/);
    await expect(page.getByTestId(`pos-product-image-${state.initialCatalogProduct2Sku}`)).toHaveAttribute('src', /^blob:/);
    await page.getByTestId('pos-nav-sell').click();
    await expect(page.getByTestId(`pos-cart-image-${state.initialCatalogProduct1Sku}`)).toHaveAttribute('src', /^blob:/);
    await page.screenshot({ path: 'test-results/catalogo-pos-carrito-offline-tablet.png' });
    await page.context().setOffline(false);
});
