import { expect, test, type Locator, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const scheduleHeaders = { 'X-Tenant': state.reportSchedulesTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

function scheduleCard(page: Page, name: string): Locator {
    return page.locator('[data-testid^="schedule-card-"]').filter({ hasText: name });
}

async function addRecipient(form: Locator, page: Page, email: string): Promise<void> {
    await page.locator('#schedule_new_recipient').fill(email);
    await form.getByRole('button', { name: 'Agregar', exact: true }).click();
    await expect(form.locator('span.rounded-full').filter({ hasText: email.toLowerCase() })).toBeVisible();
}

async function openNewSchedule(page: Page): Promise<Locator> {
    await page.getByTestId('schedule-new').click();
    const form = page.getByTestId('schedule-form');
    await expect(form).toBeVisible();
    await expect(form.getByText('Nuevo reporte programado')).toBeVisible();

    return form;
}

test.describe('reportes programados como dueño de tienda', () => {
    test.use({ storageState: authFile('reportSchedules'), extraHTTPHeaders: scheduleHeaders });

    test('muestra el estado vacío y valida formulario, frecuencia y destinatarios', async ({ page }) => {
        await page.goto('/app/reports/schedule');
        await expect(page.getByRole('heading', { name: 'Reportes programados' })).toBeVisible();
        await expect(page.getByText('America/Mexico_City').first()).toBeVisible();
        await expect(
            page.getByText('Aún no hay reportes programados. Crea uno para enviar ventas, caja, inventario o compras por correo.'),
        ).toBeVisible();
        await expect(page.getByText('Todavía no hay envíos registrados.')).toBeVisible();

        const form = await openNewSchedule(page);

        await expect(page.locator('#schedule_frequency')).toHaveValue('monthly');
        await expect(page.locator('#schedule_send_time')).toHaveValue('08:00');
        await expect(page.locator('#schedule_day_of_month')).toBeVisible();
        await expect(page.locator('#schedule_day_of_month')).toHaveValue('1');
        await expect(page.locator('#schedule_weekday')).toHaveCount(0);
        await expect(page.getByTestId('schedule-enabled')).toBeChecked();
        await expect(page.getByTestId('schedule-include-owners')).toBeChecked();
        await expect(page.locator('#schedule_content_mode')).toHaveValue('all');
        await expect(page.getByTestId('schedule-format-csv')).toBeChecked();
        await expect(page.getByTestId('schedule-format-xls')).toBeChecked();
        await expect(form).toContainText(`Dueños actuales: ${state.reportSchedulesOwnerEmail}`);

        await page.locator('#schedule_frequency').selectOption('weekly');
        await expect(page.locator('#schedule_weekday')).toBeVisible();
        await expect(page.locator('#schedule_day_of_month')).toHaveCount(0);
        await page.locator('#schedule_frequency').selectOption('daily');
        await expect(page.locator('#schedule_weekday')).toHaveCount(0);
        await expect(page.locator('#schedule_day_of_month')).toHaveCount(0);
        await page.locator('#schedule_frequency').selectOption('monthly');
        await expect(page.locator('#schedule_day_of_month')).toBeVisible();

        await page.locator('#schedule_new_recipient').fill('correo-invalido');
        await form.getByRole('button', { name: 'Agregar', exact: true }).click();
        await expect(form.getByText('Escribe un correo válido.')).toBeVisible();

        await addRecipient(form, page, 'Contador@Ejemplo.com');
        await page.locator('#schedule_new_recipient').fill('contador@ejemplo.com');
        await form.getByRole('button', { name: 'Agregar', exact: true }).click();
        await expect(form.getByText('Ese correo ya está en la lista.')).toBeVisible();
        await form.getByRole('button', { name: 'Quitar contador@ejemplo.com' }).click();
        await expect(form.locator('span.rounded-full').filter({ hasText: 'contador@ejemplo.com' })).toHaveCount(0);

        await form.getByRole('button', { name: 'Crear reporte' }).click();
        await expect(form.getByText('Indica un nombre para el reporte programado.')).toBeVisible();

        await page.locator('#schedule_name').fill('Borrador validación');
        await page.getByTestId('schedule-include-owners').uncheck();
        await form.getByRole('button', { name: 'Crear reporte' }).click();
        await expect(form.getByText('Agrega al menos un correo adicional o activa el envío a dueños.')).toBeVisible();

        await page.getByTestId('schedule-include-owners').check();
        await form.getByRole('button', { name: 'Cancelar' }).click();
        await expect(page.getByTestId('schedule-form')).toHaveCount(0);
        await expect(
            page.getByText('Aún no hay reportes programados. Crea uno para enviar ventas, caja, inventario o compras por correo.'),
        ).toBeVisible();
        await expect(page.locator('[data-testid^="schedule-card-"]')).toHaveCount(0);
    });

    test('valida que el reporte personalizado requiera al menos una sección', async ({ page }) => {
        await page.goto('/app/reports/schedule');
        const form = await openNewSchedule(page);

        await page.locator('#schedule_name').fill('Personalizado vacío');
        await page.locator('#schedule_content_mode').selectOption('custom');
        await expect(page.getByTestId('schedule-section-summary')).toBeVisible();
        await form.getByRole('button', { name: 'Crear reporte' }).click();

        await expect(form.getByText('Selecciona al menos una sección para el reporte personalizado.')).toBeVisible();
    });

    test('crea un reporte mensual personalizado con sucursal y destinatarios', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Mensual Contador ${suffix}`;
        const extraRecipient = `contador-${suffix}@ejemplo.test`;

        await page.goto('/app/reports/schedule');
        const form = await openNewSchedule(page);

        await page.locator('#schedule_name').fill(name);
        await page.locator('#schedule_frequency').selectOption('monthly');
        await page.locator('#schedule_day_of_month').fill('15');
        await page.locator('#schedule_send_time').fill('08:30');
        await page.locator('#schedule_branch').selectOption(String(state.reportSchedulesBranch2Id));
        await addRecipient(form, page, extraRecipient);
        await page.locator('#schedule_content_mode').selectOption('custom');
        await page.getByTestId('schedule-section-summary').check();
        await page.getByTestId('schedule-section-inventory').check();

        await form.getByRole('button', { name: 'Crear reporte' }).click();
        await expect(page.getByText('Reporte programado creado.')).toBeVisible();
        await expect(page.getByTestId('schedule-form')).toHaveCount(0);

        const card = scheduleCard(page, name);
        await expect(card).toBeVisible();
        await expect(card).toContainText('Activo');
        await expect(card).toContainText('Día 15 de cada mes a las 08:30');
        await expect(card).toContainText(state.reportSchedulesBranch2Name);
        await expect(card).toContainText('Dueños actuales');
        await expect(card).toContainText(extraRecipient);
        await expect(card).toContainText('Resumen y utilidad, Inventario valorizado');
        await expect(card).toContainText(/CSV \(UTF-8\).*Excel \(\.xls\)/);
        await expect(card).toContainText('Aún sin envíos');
    });

    test('edita frecuencia, destinatarios y contenido, envía prueba y elimina con confirmación', async ({ page }) => {
        const suffix = uniqueSuffix();
        const originalName = `Diario ${suffix}`;
        const editedName = `Semanal Editado ${suffix}`;
        const firstRecipient = `externo-${suffix}@ejemplo.test`;
        const secondRecipient = `otro-${suffix}@ejemplo.test`;

        await page.goto('/app/reports/schedule');
        const form = await openNewSchedule(page);
        await page.locator('#schedule_name').fill(originalName);
        await page.locator('#schedule_frequency').selectOption('daily');
        await page.getByTestId('schedule-include-owners').uncheck();
        await addRecipient(form, page, firstRecipient);
        await page.getByTestId('schedule-format-xls').uncheck();
        await form.getByRole('button', { name: 'Crear reporte' }).click();
        await expect(page.getByText('Reporte programado creado.')).toBeVisible();

        const originalCard = scheduleCard(page, originalName);
        await expect(originalCard).toBeVisible();
        await expect(originalCard).toContainText('Diario a las 08:00');
        await expect(originalCard).toContainText('Dueños no incluidos');
        await expect(originalCard).toContainText(firstRecipient);
        await expect(originalCard).toContainText('Reporte completo');
        await expect(originalCard).toContainText('CSV (UTF-8)');
        await expect(originalCard).not.toContainText('Excel (.xls)');

        await originalCard.getByRole('button', { name: 'Editar' }).click();
        const editForm = page.getByTestId('schedule-form');
        await expect(editForm).toContainText('Editar reporte programado');
        await expect(page.locator('#schedule_name')).toHaveValue(originalName);
        await expect(page.locator('#schedule_frequency')).toHaveValue('daily');
        await expect(editForm).toContainText(firstRecipient);

        await page.locator('#schedule_name').fill(editedName);
        await page.locator('#schedule_frequency').selectOption('weekly');
        await expect(page.locator('#schedule_weekday')).toBeVisible();
        await page.locator('#schedule_weekday').selectOption('5');
        await page.locator('#schedule_send_time').fill('10:15');
        await page.locator('#schedule_branch').selectOption(String(state.reportSchedulesBranch1Id));
        await page.getByTestId('schedule-include-owners').check();
        await addRecipient(editForm, page, secondRecipient);
        await page.locator('#schedule_content_mode').selectOption('custom');
        await page.getByTestId('schedule-section-summary').check();
        await page.getByTestId('schedule-section-cash_sessions').check();
        await page.getByTestId('schedule-format-xls').check();

        await editForm.getByRole('button', { name: 'Guardar cambios' }).click();
        await expect(page.getByText('Reporte programado actualizado.')).toBeVisible();
        await expect(page.getByTestId('schedule-form')).toHaveCount(0);
        await expect(scheduleCard(page, originalName)).toHaveCount(0);

        const card = scheduleCard(page, editedName);
        await expect(card).toBeVisible();
        await expect(card).toContainText('Viernes a las 10:15');
        await expect(card).toContainText(state.reportSchedulesBranch1Name);
        await expect(card).toContainText('Activo');
        await expect(card).toContainText('Dueños actuales');
        await expect(card).toContainText(firstRecipient);
        await expect(card).toContainText(secondRecipient);
        await expect(card).toContainText('Resumen y utilidad, Cierres de caja');
        await expect(card).toContainText('CSV (UTF-8)');
        await expect(card).toContainText('Excel (.xls)');
        await expect(card).toContainText('Aún sin envíos');

        page.once('dialog', (dialog) => dialog.dismiss());
        await card.getByRole('button', { name: 'Enviar prueba' }).click();
        await expect(page.getByText(/Reporte de prueba en cola para/)).toHaveCount(0);

        page.once('dialog', (dialog) => dialog.accept());
        await card.getByRole('button', { name: 'Enviar prueba' }).click();
        await expect(page.getByText('Reporte de prueba en cola para 3 destinatarios.')).toBeVisible();
        await expect(card).toContainText('En cola');
        await expect(card).toContainText('3 destinatarios');
        const runRow = page.locator('main table tbody tr').filter({ hasText: editedName });
        await expect(runRow).toBeVisible();
        await expect(runRow).toContainText('Prueba');
        await expect(runRow).toContainText('En cola');
        await expect(runRow).toContainText('3');

        page.once('dialog', (dialog) => dialog.dismiss());
        await card.getByRole('button', { name: 'Eliminar' }).click();
        await expect(card).toBeVisible();

        page.once('dialog', (dialog) => dialog.accept());
        await card.getByRole('button', { name: 'Eliminar' }).click();
        await expect(page.getByText(`Reporte programado "${editedName}" eliminado.`)).toBeVisible();
        await expect(scheduleCard(page, editedName)).toHaveCount(0);
        await expect(page.locator('main table tbody tr').filter({ hasText: editedName })).toHaveCount(0);
    });
});

test.describe('reportes programados como cajero', () => {
    test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

    test('no ve reportes en el sidebar y recibe 403 en programados', async ({ page }) => {
        await page.goto('/app');
        await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Reportes', exact: true })).toHaveCount(0);

        const response = await page.goto('/app/reports/schedule');
        expect(response?.status()).toBe(403);
    });
});

test.describe('reportes programados como almacén', () => {
    test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

    test('no ve reportes en el sidebar y recibe 403 en programados', async ({ page }) => {
        await page.goto('/app');
        await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Reportes', exact: true })).toHaveCount(0);

        const response = await page.goto('/app/reports/schedule');
        expect(response?.status()).toBe(403);
    });
});
