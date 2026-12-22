import { expect, test } from '@playwright/test';
import { loginAs, logout } from '../support/auth';
import { uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

test.describe('ajustes de cuenta', () => {
    test('permite actualizar nombre y correo, valida duplicados y restaura el perfil', async ({ page }) => {
        await loginAs(page, state.settingsUser.email, state.settingsUser.password);

        await page.goto('/settings/profile');
        await expect(page.getByRole('heading', { name: 'Profile information' })).toBeVisible();
        await expect(page.getByLabel('Name')).toHaveValue(state.settingsUser.name);
        await expect(page.getByLabel('Email address')).toHaveValue(state.settingsUser.email);

        const editedName = `Usuario Ajustes ${uniqueSuffix()}`;
        const editedEmail = `ajustes-${uniqueSuffix()}@tiendaleva.test`;

        await page.getByLabel('Name').fill(editedName);
        await page.getByLabel('Email address').fill(editedEmail);
        await page.getByRole('button', { name: 'Save' }).click();
        await expect(page.getByText('Saved', { exact: true })).toBeVisible();

        await page.reload();
        await expect(page.getByLabel('Name')).toHaveValue(editedName);
        await expect(page.getByLabel('Email address')).toHaveValue(editedEmail);

        await page.getByLabel('Email address').fill(state.users.owner.email);
        await page.getByRole('button', { name: 'Save' }).click();
        await expect(page.locator('p.text-red-600').first()).toBeVisible();
        await expect(page).toHaveURL(/\/settings\/profile$/);

        await page.getByLabel('Name').fill(state.settingsUser.name);
        await page.getByLabel('Email address').fill(state.settingsUser.email);
        await page.getByRole('button', { name: 'Save' }).click();
        await expect(page.getByText('Saved', { exact: true })).toBeVisible();
    });

    test('valida contraseña actual y confirmación, cambia la contraseña y permite iniciar con ella', async ({ page }) => {
        const newPassword = 'password-ajustes-e2e';

        await loginAs(page, state.settingsUser.email, state.settingsUser.password);

        const currentPassword = page.getByLabel('Current password');
        const newPasswordInput = page.getByLabel('New password');
        const confirmPassword = page.getByLabel('Confirm password');
        const submit = () => page.getByRole('button', { name: 'Save password' }).click();

        await page.goto('/settings/password');
        await expect(page.getByRole('heading', { name: 'Update password' })).toBeVisible();

        await currentPassword.fill('contrasena-incorrecta');
        await newPasswordInput.fill(newPassword);
        await confirmPassword.fill(newPassword);
        await submit();
        await expect(currentPassword).toHaveValue('');
        await expect(page.locator('p.text-red-600').first()).toBeVisible();

        await currentPassword.fill(state.settingsUser.password);
        await newPasswordInput.fill(newPassword);
        await confirmPassword.fill('confirmacion-distinta');
        await submit();
        await expect(newPasswordInput).toHaveValue('');
        await expect(page.locator('p.text-red-600').first()).toBeVisible();

        await currentPassword.fill(state.settingsUser.password);
        await newPasswordInput.fill(newPassword);
        await confirmPassword.fill(newPassword);
        await submit();
        await expect(page.getByText('Saved', { exact: true })).toBeVisible();

        await logout(page, state.settingsUser.name);

        await loginAs(page, state.settingsUser.email, newPassword);
        await expect(page.getByRole('heading', { name: 'Bienvenido a TiendaLEVA' })).toBeVisible();

        await page.goto('/settings/password');
        await currentPassword.fill(newPassword);
        await newPasswordInput.fill(state.settingsUser.password);
        await confirmPassword.fill(state.settingsUser.password);
        await submit();
        await expect(page.getByText('Saved', { exact: true })).toBeVisible();
    });

    test('cambia la apariencia y la conserva después de recargar', async ({ page }) => {
        await loginAs(page, state.settingsUser.email, state.settingsUser.password);

        await page.goto('/settings/appearance');
        await expect(page.getByRole('heading', { name: 'Appearance settings' })).toBeVisible();

        await page.getByRole('button', { name: 'Light' }).click();
        await expect(page.locator('html')).not.toHaveClass(/\bdark\b/);
        expect(await page.evaluate(() => localStorage.getItem('appearance'))).toBe('light');

        await page.reload();
        await expect(page.locator('html')).not.toHaveClass(/\bdark\b/);
        expect(await page.evaluate(() => localStorage.getItem('appearance'))).toBe('light');

        await page.getByRole('button', { name: 'Dark' }).click();
        await expect(page.locator('html')).toHaveClass(/\bdark\b/);
        expect(await page.evaluate(() => localStorage.getItem('appearance'))).toBe('dark');

        await page.getByRole('button', { name: 'System' }).click();
        expect(await page.evaluate(() => localStorage.getItem('appearance'))).toBe('system');

        await page.reload();
        expect(await page.evaluate(() => localStorage.getItem('appearance'))).toBe('system');

        await page.getByRole('button', { name: 'Dark' }).click();
        await expect(page.locator('html')).toHaveClass(/\bdark\b/);
    });
});
