import { expect, test, type Locator, type Page } from '@playwright/test';
import { authFile } from '../support/auth';
import { uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

const teamHeaders = { 'X-Tenant': state.teamTenantSlug };
const mainHeaders = { 'X-Tenant': state.tenantSlug };

function memberRow(page: Page, email: string) {
    return page.locator('main table tbody tr').filter({ hasText: email });
}

function badge(scope: Page | Locator, text: string) {
    return scope.locator('div.rounded-full').filter({ hasText: text });
}

async function fillAddMemberForm(page: Page, values: { name: string; email: string; password?: string; role: string }): Promise<void> {
    await page.locator('#team_name').fill(values.name);
    await page.locator('#team_email').fill(values.email);
    await page.locator('#team_password').fill(values.password ?? '');
    await page.locator('#team_role').selectOption(values.role);
}

async function submitAddMember(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Agregar al equipo' }).click();
}

test.describe('equipo como dueño de tienda', () => {
    test.use({ storageState: authFile('team'), extraHTTPHeaders: teamHeaders });

    test('valida altas, agrega usuarios nuevos y existentes, cambia rol, configura PIN y elimina', async ({ page }) => {
        const suffix = uniqueSuffix();
        const newName = `Cajera Equipo ${suffix}`;
        const newEmail = `cajera-${suffix}@tiendaleva.test`;

        await page.goto('/app/team');
        await expect(page.getByRole('heading', { name: 'Equipo', exact: true })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Agregar al equipo' })).toBeVisible();

        const ownerRow = memberRow(page, state.teamUser.email);
        await expect(ownerRow).toBeVisible();
        await expect(ownerRow.locator('select')).toBeDisabled();
        await expect(badge(ownerRow, 'Tú')).toHaveCount(1);
        await expect(badge(ownerRow, 'Dueño')).toHaveCount(1);
        await expect(ownerRow.getByRole('button', { name: /Eliminar a/ })).toHaveCount(0);

        const adminRow = memberRow(page, state.teamAdminUser.email);
        await expect(adminRow).toBeVisible();
        await expect(adminRow.locator('select')).toHaveValue('admin');

        await submitAddMember(page);
        await expect(page.getByText('El nombre es obligatorio.')).toBeVisible();
        await expect(page.getByText('El correo electrónico es obligatorio.')).toBeVisible();

        await page.locator('#team_name').fill(newName);
        await page.locator('#team_email').fill('correo-invalido');
        await expect(page.locator('#team_email')).toHaveJSProperty('validity.valid', false);
        await submitAddMember(page);
        await expect(page).toHaveURL(/\/app\/team$/);
        await expect(page.getByText('Miembro agregado al equipo.')).toHaveCount(0);

        await page.locator('#team_email').fill(newEmail);
        await page.locator('#team_password').fill('');
        await submitAddMember(page);
        await expect(page.getByText('La contraseña es obligatoria para crear un usuario nuevo.')).toBeVisible();

        await page.locator('#team_password').fill('123');
        await submitAddMember(page);
        await expect(page.getByText('La contraseña debe tener al menos 8 caracteres.')).toBeVisible();

        await fillAddMemberForm(page, {
            name: newName,
            email: newEmail,
            password: 'secret1234',
            role: 'cashier',
        });
        await submitAddMember(page);
        await expect(page.getByText('Miembro agregado al equipo.')).toBeVisible();

        const newRow = memberRow(page, newEmail);
        await expect(newRow).toBeVisible();
        await expect(newRow).toContainText(newName);
        await expect(newRow.locator('select')).toHaveValue('cashier');
        await expect(newRow).toContainText('Sin PIN POS');

        await fillAddMemberForm(page, {
            name: 'Nombre duplicado',
            email: newEmail,
            password: 'secret1234',
            role: 'cashier',
        });
        await submitAddMember(page);
        await expect(page.getByText('Este usuario ya pertenece al equipo de la tienda.')).toBeVisible();
        await expect(memberRow(page, newEmail)).toHaveCount(1);

        await fillAddMemberForm(page, {
            name: 'Nombre que se ignora',
            email: state.teamExistingUser.email,
            password: '',
            role: 'warehouse',
        });
        await submitAddMember(page);
        await expect(page.getByText('Miembro agregado al equipo.')).toBeVisible();

        const existingRow = memberRow(page, state.teamExistingUser.email);
        await expect(existingRow).toBeVisible();
        await expect(existingRow).toContainText(state.teamExistingUser.name);
        await expect(existingRow.locator('select')).toHaveValue('warehouse');
        await expect(existingRow.getByRole('button', { name: /PIN/ })).toHaveCount(0);
        await expect(existingRow).not.toContainText('Sin PIN POS');

        await newRow.locator('select').selectOption('warehouse');
        await newRow.getByRole('button', { name: 'Guardar' }).click();
        await expect(page.getByText('Rol actualizado.')).toBeVisible();
        await expect(newRow.locator('select')).toHaveValue('warehouse');
        await expect(newRow.getByRole('button', { name: /PIN/ })).toHaveCount(0);

        await newRow.locator('select').selectOption('cashier');
        await newRow.getByRole('button', { name: 'Guardar' }).click();
        await expect(page.getByText('Rol actualizado.')).toBeVisible();
        await expect(newRow.locator('select')).toHaveValue('cashier');
        await expect(newRow).toContainText('Sin PIN POS');

        await newRow.getByRole('button', { name: 'Configurar PIN' }).click();
        const pinInput = newRow.getByLabel(`PIN POS de ${newName}`);
        await expect(pinInput).toBeVisible();
        const savePin = newRow.getByRole('button', { name: 'Guardar PIN' });
        await expect(savePin).toBeDisabled();
        await pinInput.fill('12');
        await expect(savePin).toBeDisabled();
        await pinInput.fill('1234');
        await expect(savePin).toBeEnabled();
        await savePin.click();
        await expect(page.getByText('PIN POS actualizado. Se sincronizará con las terminales.')).toBeVisible();
        await expect(newRow).toContainText('PIN POS listo');
        await expect(newRow.getByRole('button', { name: 'Cambiar PIN' })).toBeVisible();
        await expect(pinInput).toHaveCount(0);

        const deleteNew = newRow.getByRole('button', { name: `Eliminar a ${newName}` });
        page.once('dialog', (dialog) => dialog.dismiss());
        await deleteNew.click();
        await expect(newRow).toBeVisible();

        page.once('dialog', (dialog) => dialog.accept());
        await deleteNew.click();
        await expect(page.getByText('Miembro eliminado del equipo.')).toBeVisible();
        await expect(memberRow(page, newEmail)).toHaveCount(0);

        page.once('dialog', (dialog) => dialog.accept());
        await existingRow.getByRole('button', { name: `Eliminar a ${state.teamExistingUser.name}` }).click();
        await expect(memberRow(page, state.teamExistingUser.email)).toHaveCount(0);
        await expect(memberRow(page, state.teamUser.email)).toBeVisible();
        await expect(memberRow(page, state.teamAdminUser.email)).toBeVisible();
    });

    test('puede agregar otro dueño y administrar su rol sin tocar su propio registro', async ({ page }) => {
        const suffix = uniqueSuffix();
        const secondOwnerName = `Segundo Dueño ${suffix}`;
        const secondOwnerEmail = `owner2-${suffix}@tiendaleva.test`;

        await page.goto('/app/team');
        await expect(page.getByRole('heading', { name: 'Equipo', exact: true })).toBeVisible();

        const ownerRow = memberRow(page, state.teamUser.email);
        await expect(ownerRow.locator('select')).toBeDisabled();
        await expect(ownerRow.getByRole('button', { name: /Eliminar a/ })).toHaveCount(0);

        await expect(page.locator('#team_role option[value="owner"]')).toHaveCount(1);
        await fillAddMemberForm(page, {
            name: secondOwnerName,
            email: secondOwnerEmail,
            password: 'secret1234',
            role: 'owner',
        });
        await submitAddMember(page);
        await expect(page.getByText('Miembro agregado al equipo.')).toBeVisible();

        const secondRow = memberRow(page, secondOwnerEmail);
        await expect(secondRow).toBeVisible();
        await expect(secondRow.locator('select')).toHaveValue('owner');
        await expect(badge(secondRow, 'Dueño')).toHaveCount(1);

        await secondRow.locator('select').selectOption('admin');
        await secondRow.getByRole('button', { name: 'Guardar' }).click();
        await expect(page.getByText('Rol actualizado.')).toBeVisible();
        await expect(secondRow.locator('select')).toHaveValue('admin');
        await expect(badge(secondRow, 'Dueño')).toHaveCount(0);

        page.once('dialog', (dialog) => dialog.accept());
        await secondRow.getByRole('button', { name: `Eliminar a ${secondOwnerName}` }).click();
        await expect(page.getByText('Miembro eliminado del equipo.')).toBeVisible();
        await expect(memberRow(page, secondOwnerEmail)).toHaveCount(0);
        await expect(badge(ownerRow, 'Dueño')).toHaveCount(1);
    });
});

test.describe('equipo como administrador de tienda', () => {
    test.use({ storageState: authFile('teamAdmin'), extraHTTPHeaders: teamHeaders });

    test('no puede tocar dueños y sí administra miembros no dueños', async ({ page }) => {
        const suffix = uniqueSuffix();
        const name = `Cajero Admin ${suffix}`;
        const email = `cajero-admin-${suffix}@tiendaleva.test`;

        await page.goto('/app/team');
        await expect(page.getByRole('heading', { name: 'Equipo', exact: true })).toBeVisible();

        const ownerRow = memberRow(page, state.teamUser.email);
        await expect(ownerRow).toBeVisible();
        await expect(ownerRow.locator('select')).toBeDisabled();
        await expect(ownerRow.getByRole('button', { name: /Eliminar a/ })).toHaveCount(0);
        await expect(ownerRow.getByRole('button', { name: /PIN/ })).toHaveCount(0);

        await expect(page.locator('#team_role option[value="owner"]')).toHaveCount(0);
        await expect(page.locator('#team_role option')).toHaveCount(3);
        await expect(page.locator('#team_role option[value="admin"]')).toHaveCount(1);
        await expect(page.locator('#team_role option[value="cashier"]')).toHaveCount(1);
        await expect(page.locator('#team_role option[value="warehouse"]')).toHaveCount(1);

        await fillAddMemberForm(page, {
            name,
            email,
            password: 'secret1234',
            role: 'cashier',
        });
        await submitAddMember(page);
        await expect(page.getByText('Miembro agregado al equipo.')).toBeVisible();

        const row = memberRow(page, email);
        await expect(row).toBeVisible();
        await expect(row.locator('select')).toHaveValue('cashier');
        await expect(row).toContainText('Sin PIN POS');

        await row.getByRole('button', { name: 'Configurar PIN' }).click();
        const pinInput = row.getByLabel(`PIN POS de ${name}`);
        await pinInput.fill('4321');
        await row.getByRole('button', { name: 'Guardar PIN' }).click();
        await expect(page.getByText('PIN POS actualizado. Se sincronizará con las terminales.')).toBeVisible();
        await expect(row).toContainText('PIN POS listo');

        await row.locator('select').selectOption('warehouse');
        await row.getByRole('button', { name: 'Guardar' }).click();
        await expect(page.getByText('Rol actualizado.')).toBeVisible();
        await expect(row.locator('select')).toHaveValue('warehouse');
        await expect(row.getByRole('button', { name: /PIN/ })).toHaveCount(0);

        page.once('dialog', (dialog) => dialog.accept());
        await row.getByRole('button', { name: `Eliminar a ${name}` }).click();
        await expect(page.getByText('Miembro eliminado del equipo.')).toBeVisible();
        await expect(memberRow(page, email)).toHaveCount(0);
    });
});

test.describe('permisos de equipo', () => {
    test.describe('cajero', () => {
        test.use({ storageState: authFile('cashier'), extraHTTPHeaders: mainHeaders });

        test('no ve equipo en el sidebar y recibe 403', async ({ page }) => {
            await page.goto('/app');
            await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Equipo' })).toHaveCount(0);

            const response = await page.goto('/app/team');
            expect(response?.status()).toBe(403);
        });
    });

    test.describe('almacén', () => {
        test.use({ storageState: authFile('warehouse'), extraHTTPHeaders: mainHeaders });

        test('no ve equipo en el sidebar y recibe 403', async ({ page }) => {
            await page.goto('/app');
            await expect(page.locator('[data-sidebar="sidebar"]').getByRole('link', { name: 'Equipo' })).toHaveCount(0);

            const response = await page.goto('/app/team');
            expect(response?.status()).toBe(403);
        });
    });
});
