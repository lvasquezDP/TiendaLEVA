import { expect, test, type Browser, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { escapeRegExp, uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const supportHeaders = { 'X-Tenant': state.supportTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };
const baseURL = process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8000';

const pngBuffer = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2nWQAAAAASUVORK5CYII=', 'base64');

function pdfBuffer(label: string): Buffer {
    return Buffer.from(`%PDF-1.4\n${label}\n%%EOF\n`, 'utf8');
}

function sidebarSupportLink(page: Page) {
    return page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: /^Soporte/ });
}

async function createConversation(
    page: Page,
    options: {
        subject: string;
        body: string;
        category?: string;
        attachment?: { name: string; mimeType: string; buffer: Buffer };
    },
): Promise<string> {
    await page.goto('/app/support');
    await expect(page.getByRole('heading', { name: 'Soporte', exact: true })).toBeVisible();

    if ((await page.getByTestId('support-form').count()) === 0) {
        await page.getByTestId('support-new').click();
    }

    await page.getByTestId('support-subject').fill(options.subject);
    await page.getByTestId('support-category').selectOption(options.category ?? 'general');
    await page.getByTestId('support-body').fill(options.body);

    if (options.attachment) {
        await page.getByTestId('support-attachments').setInputFiles(options.attachment);
        await expect(page.getByText(options.attachment.name)).toBeVisible();
    }

    await page.getByTestId('support-submit').click();
    await expect(page.getByText('Consulta enviada a soporte.')).toBeVisible();
    await expect(page).toHaveURL(/\/app\/support\/\d+$/);

    return page.url().match(/\/app\/support\/(\d+)$/)![1];
}

async function openAdminInbox(browser: Browser) {
    const context = await browser.newContext({
        storageState: authFile('platformAdmin'),
        baseURL,
    });
    const page = await context.newPage();

    const response = await page.goto('/admin/soporte');
    expect(response?.status()).toBe(200);
    await expect(page.getByPlaceholder('Buscar por asunto o tienda...')).toBeVisible();

    return { context, page };
}

test.describe('soporte como dueño de tienda', () => {
    test.use({ storageState: authFile('support'), extraHTTPHeaders: supportHeaders });

    test('valida el formulario y crea una consulta con adjunto y respuesta', async ({ page }) => {
        const suffix = uniqueSuffix();
        const subject = `No puedo abrir caja ${suffix}`;
        const body = `Me aparece un error al abrir la sesión ${suffix}`;
        const pngName = `captura-${suffix}.png`;
        const replyBody = `Adjunto detalle adicional ${suffix}`;
        const pdfName = `detalle-${suffix}.pdf`;

        await page.goto('/app/support');
        await expect(page.getByRole('heading', { name: 'Soporte', exact: true })).toBeVisible();
        await expect(sidebarSupportLink(page)).toBeVisible();
        await expect(
            page.getByText('Aún no tienes consultas de soporte. Abre una nueva para recibir ayuda del asistente o del equipo.'),
        ).toBeVisible();
        await expect(page.getByTestId('support-form')).toBeVisible();

        await page.getByTestId('support-submit').click();
        await expect(page.getByText('Escribe tu consulta o adjunta un archivo.')).toBeVisible();

        await page.getByTestId('support-body').fill(body);
        await page.getByTestId('support-submit').click();
        await expect(page.getByText('Escribe un asunto para tu consulta.')).toBeVisible();
        await expect(page).toHaveURL(/\/app\/support$/);

        await page.getByTestId('support-subject').fill(subject);
        await page.getByTestId('support-body').fill('');
        await page.getByTestId('support-submit').click();
        await expect(page.getByText('Escribe tu consulta o adjunta un archivo.')).toBeVisible();

        await page.getByTestId('support-body').fill(body);
        await page.getByTestId('support-category').selectOption('cash');
        await page.getByTestId('support-attachments').setInputFiles({
            name: pngName,
            mimeType: 'image/png',
            buffer: pngBuffer,
        });
        await expect(page.getByText(new RegExp(escapeRegExp(pngName)))).toBeVisible();

        await page.getByRole('button', { name: `Quitar ${pngName}` }).click();
        await expect(page.getByText(new RegExp(escapeRegExp(pngName)))).toHaveCount(0);

        await page.getByTestId('support-attachments').setInputFiles({
            name: pngName,
            mimeType: 'image/png',
            buffer: pngBuffer,
        });
        await page.getByTestId('support-submit').click();

        await expect(page.getByText('Consulta enviada a soporte.')).toBeVisible();
        await expect(page).toHaveURL(/\/app\/support\/\d+$/);
        await expect(page.getByRole('heading', { name: subject })).toBeVisible();
        await expect(page.getByText('Requiere soporte').first()).toBeVisible();
        await expect(page.getByText('Atención por el equipo de soporte')).toBeVisible();
        await expect(page.getByText(body)).toBeVisible();
        await expect(page.getByText(state.supportUser.name).first()).toBeVisible();
        await expect(page.getByText('Dueño').first()).toBeVisible();
        await expect(page.getByRole('img', { name: pngName })).toBeVisible();

        const pngLink = page.locator('a[href*="/support/attachments/"]').filter({ hasText: pngName });
        await expect(pngLink).toBeVisible();
        const pngHref = await pngLink.getAttribute('href');
        expect(pngHref).toMatch(/\/support\/attachments\/\d+$/);
        const pngResponse = await page.request.get(pngHref!);
        expect(pngResponse.status()).toBe(200);
        expect(pngResponse.headers()['content-type']).toContain('image/png');
        expect((await pngResponse.body()).subarray(0, 8).toString('hex')).toBe('89504e470d0a1a0a');

        await page.getByTestId('support-reply-submit').click();
        await expect(page.getByText('Escribe un mensaje o adjunta un archivo.')).toBeVisible();

        await page.getByTestId('support-reply-body').fill(replyBody);
        await page.getByTestId('support-reply-attachments').setInputFiles({
            name: pdfName,
            mimeType: 'application/pdf',
            buffer: pdfBuffer(`Adjunto ${suffix}`),
        });
        await expect(page.getByText(new RegExp(escapeRegExp(pdfName)))).toBeVisible();
        await page.getByTestId('support-reply-submit').click();

        await expect(page.getByText('Mensaje enviado.')).toBeVisible();
        await expect(page.getByText(replyBody)).toBeVisible();
        const pdfLink = page.locator('a[href*="/support/attachments/"]').filter({ hasText: pdfName });
        await expect(pdfLink).toBeVisible();
        const pdfHref = await pdfLink.getAttribute('href');
        const pdfResponse = await page.request.get(pdfHref!);
        expect(pdfResponse.status()).toBe(200);
        expect(pdfResponse.headers()['content-type']).toContain('application/pdf');
        expect(await pdfResponse.text()).toContain(`Adjunto ${suffix}`);

        await page.getByRole('link', { name: 'Volver a soporte' }).click();
        await expect(page.getByRole('heading', { name: 'Soporte', exact: true })).toBeVisible();

        const conversationCard = page.locator('[data-testid^="support-conversation-"]').filter({ hasText: subject });
        await expect(conversationCard).toBeVisible();
        await expect(conversationCard).toContainText(subject);
        await expect(conversationCard).toContainText('Caja y cobros');
        await expect(conversationCard).toContainText('Requiere soporte');
        await expect(conversationCard).toContainText(replyBody);
        await expect(conversationCard).not.toContainText('sin leer');
    });

    test('recibe respuesta de soporte con no leídos, adjunto y reapertura al cerrar', async ({ page, browser }) => {
        const suffix = uniqueSuffix();
        const subject = `Duda de inventario ${suffix}`;
        const body = `No aparece el stock ${suffix}`;
        const adminReply = `Respuesta del equipo de soporte ${suffix}`;
        const adminPdf = `solucion-${suffix}.pdf`;
        const followUp = `Seguimiento de la tienda ${suffix}`;

        const conversationId = await createConversation(page, {
            subject,
            body,
            category: 'inventory',
        });

        await page.goto('/app');
        await expect(page.getByRole('heading', { name: `Panel de ${state.supportTenantName}` })).toBeVisible();

        const { context: adminContext, page: adminPage } = await openAdminInbox(browser);
        const search = adminPage.getByPlaceholder('Buscar por asunto o tienda...');
        await search.fill(subject);

        const conversationButton = adminPage.locator('button.si-conv').filter({ hasText: subject });
        await expect(conversationButton).toBeVisible();
        await expect(conversationButton).toContainText(state.supportTenantName);
        await expect(conversationButton).toContainText('Requiere soporte');
        await expect(conversationButton.locator('.si-pill.is-unread')).toHaveText('1');

        const statusFilter = adminPage.getByLabel('Filtrar por estado');
        await statusFilter.selectOption('closed');
        await expect(conversationButton).toHaveCount(0);
        await statusFilter.selectOption('all');
        await expect(conversationButton).toBeVisible();

        await conversationButton.click();
        const thread = adminPage.locator('.si-thread-body');
        await expect(adminPage.locator('.si-thread-head')).toContainText(subject);
        await expect(thread.getByText(body)).toBeVisible();
        await expect(conversationButton.locator('.si-pill.is-unread')).toHaveCount(0);

        await adminPage.getByRole('button', { name: 'Enviar respuesta' }).click();
        await expect(adminPage.getByText('Escribe una respuesta o adjunta un archivo.')).toBeVisible();

        const assignSelect = adminPage.getByLabel('Asignar agente');
        const currentAssignee = await assignSelect.inputValue();
        await assignSelect.selectOption('');
        await expect(adminPage.getByText('Conversación sin asignar')).toBeVisible();
        await expect(conversationButton).toContainText('Sin asignar');
        void currentAssignee;

        const assignmentFilter = adminPage.getByLabel('Filtrar por asignación');
        await assignmentFilter.selectOption('unassigned');
        await expect(conversationButton).toBeVisible();
        await assignmentFilter.selectOption('all');

        await adminPage.getByRole('button', { name: 'Asignarme' }).click();
        await expect(adminPage.getByText('Conversación asignada')).toBeVisible();
        await expect(conversationButton).toContainText(`Asignada a ${state.users.platformAdmin.name}`);

        const replyFileInput = adminPage.getByLabel('Adjuntar archivos');
        await replyFileInput.setInputFiles({
            name: adminPdf,
            mimeType: 'application/pdf',
            buffer: pdfBuffer(`Solución ${suffix}`),
        });
        await expect(adminPage.locator('.si-file-list').getByText(adminPdf)).toBeVisible();

        await adminPage.getByLabel('Respuesta').fill(adminReply);
        await adminPage.getByRole('button', { name: 'Enviar respuesta' }).click();
        await expect(adminPage.getByText('Respuesta enviada')).toBeVisible();
        await expect(thread.getByText(adminReply)).toBeVisible();
        await expect(thread.getByRole('link', { name: new RegExp(escapeRegExp(adminPdf)) })).toBeVisible();
        await expect(adminPage.locator('.si-thread-head span.si-pill')).toHaveText('Pendiente de tienda');

        await page.goto('/app/support');
        await expect(page.getByRole('heading', { name: 'Soporte', exact: true })).toBeVisible();
        const sidebar = sidebarSupportLink(page);
        await expect(sidebar).toContainText('1');

        const conversationCard = page.getByTestId(`support-conversation-${conversationId}`);
        await expect(conversationCard).toBeVisible();
        await expect(conversationCard).toContainText(subject);
        await expect(conversationCard).toContainText('Pendiente de tienda');
        await expect(conversationCard).toContainText(adminReply);
        await expect(conversationCard).toContainText('1 sin leer');

        await conversationCard.click();
        await expect(page).toHaveURL(new RegExp(`/app/support/${conversationId}$`));
        await expect(page.getByRole('heading', { name: subject })).toBeVisible();
        await expect(page.getByText('Pendiente de tienda').first()).toBeVisible();
        await expect(page.getByText(adminReply)).toBeVisible();
        await expect(page.getByText(state.users.platformAdmin.name).first()).toBeVisible();
        await expect(page.getByText('Soporte').first()).toBeVisible();

        const supportPdfLink = page.locator('a[href*="/support/attachments/"]').filter({ hasText: adminPdf });
        await expect(supportPdfLink).toBeVisible();
        const supportPdfHref = await supportPdfLink.getAttribute('href');
        const supportPdfResponse = await page.request.get(supportPdfHref!);
        expect(supportPdfResponse.status()).toBe(200);
        expect(supportPdfResponse.headers()['content-type']).toContain('application/pdf');
        expect(await supportPdfResponse.text()).toContain(`Solución ${suffix}`);

        await expect(sidebar).not.toContainText('1');
        await page.getByRole('link', { name: 'Volver a soporte' }).click();
        await expect(page.getByTestId(`support-conversation-${conversationId}`)).not.toContainText('sin leer');

        await adminPage.getByLabel('Cambiar estado').selectOption('closed');
        await expect(adminPage.getByText('Estado actualizado')).toBeVisible();
        await expect(adminPage.locator('.si-thread-head span.si-pill')).toHaveText('Cerrado');

        await page.goto(`/app/support/${conversationId}`);
        await expect(page.getByText('Cerrado').first()).toBeVisible();
        await expect(page.getByText('Esta conversación está cerrada. Si respondes, se reabrirá para que soporte la revise.')).toBeVisible();

        await page.getByTestId('support-reply-body').fill(followUp);
        await page.getByTestId('support-reply-submit').click();
        await expect(page.getByText('Mensaje enviado.')).toBeVisible();
        await expect(page.getByText(followUp)).toBeVisible();
        await expect(page.getByText('Requiere soporte').first()).toBeVisible();
        await expect(page.getByText('Esta conversación está cerrada. Si respondes, se reabrirá para que soporte la revise.')).toHaveCount(0);

        await adminContext.close();
    });

    test('aísla conversaciones y adjuntos de otras tiendas', async ({ page, browser }) => {
        const suffix = uniqueSuffix();
        const subject = `Consulta privada ${suffix}`;
        const pngName = `privado-${suffix}.png`;

        const conversationId = await createConversation(page, {
            subject,
            body: `Contenido privado ${suffix}`,
            attachment: { name: pngName, mimeType: 'image/png', buffer: pngBuffer },
        });

        const attachmentHref = await page.locator('a[href*="/support/attachments/"]').filter({ hasText: pngName }).getAttribute('href');
        expect(attachmentHref).toMatch(/\/support\/attachments\/\d+$/);

        const otherContext = await browser.newContext({
            storageState: authFile('owner'),
            extraHTTPHeaders: mainHeaders,
            baseURL,
        });
        const otherPage = await otherContext.newPage();

        const indexResponse = await otherPage.goto('/app/support');
        expect(indexResponse?.status()).toBe(200);
        await expect(otherPage.getByRole('heading', { name: 'Soporte', exact: true })).toBeVisible();
        await expect(otherPage.getByText(subject)).toHaveCount(0);

        const conversationResponse = await otherPage.goto(`/app/support/${conversationId}`);
        expect(conversationResponse?.status()).toBe(404);

        const attachmentResponse = await otherPage.request.get(attachmentHref!);
        expect(attachmentResponse.status()).toBe(403);

        await otherContext.close();
    });
});

test.describe('permisos de soporte', () => {
    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

        test('puede abrir el chat de soporte desde el sidebar', async ({ page }) => {
            const response = await page.goto('/app/support');
            expect(response?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Soporte', exact: true })).toBeVisible();
            await expect(sidebarSupportLink(page)).toBeVisible();
            await expect(page.getByTestId('support-new')).toBeVisible();
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

        test('puede abrir el chat de soporte desde el sidebar', async ({ page }) => {
            const response = await page.goto('/app/support');
            expect(response?.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'Soporte', exact: true })).toBeVisible();
            await expect(sidebarSupportLink(page)).toBeVisible();
            await expect(page.getByTestId('support-new')).toBeVisible();
        });
    });

    test.describe('dueño de tienda', () => {
        test.use({ storageState: authFile('owner'), extraHTTPHeaders: mainHeaders });

        test('no puede entrar a la bandeja de plataforma', async ({ page }) => {
            const response = await page.goto('/admin/soporte');
            expect(response?.status()).toBe(403);
        });
    });

    test.describe('administrador de plataforma', () => {
        test.use({ storageState: authFile('platformAdmin') });

        test('abre la bandeja global de soporte', async ({ page }) => {
            const response = await page.goto('/admin/soporte');
            expect(response?.status()).toBe(200);
            await expect(page.getByPlaceholder('Buscar por asunto o tienda...')).toBeVisible();
            await expect(page.getByLabel('Filtrar por estado')).toHaveValue('all');
            await expect(page.getByLabel('Filtrar por asignación')).toHaveValue('all');
        });
    });
});
