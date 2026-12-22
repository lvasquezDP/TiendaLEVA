import { expect, test } from '@playwright/test';
import { loginAs, logout } from '../support/auth';
import { uniqueSuffix } from '../support/helpers';
import { loadState } from '../support/state';

const state = loadState();

test.describe('autenticación y registro', () => {
    test('un visitante puede iniciar sesión y cerrar sesión', async ({ page }) => {
        await page.goto('/');
        await expect(page.getByRole('heading', { name: "Let's get started" })).toBeVisible();

        await page.getByRole('link', { name: 'Log in' }).click();
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByRole('heading', { name: 'Log in to your account' })).toBeVisible();

        await loginAs(page, state.users.owner.email, state.password);
        await expect(page.getByRole('heading', { name: 'Bienvenido a TiendaLEVA' })).toBeVisible();

        await logout(page, state.users.owner.name);
        await expect(page.getByRole('link', { name: 'Log in' })).toBeVisible();
    });

    test('las credenciales inválidas muestran error y no abren el dashboard', async ({ page }) => {
        await page.goto('/login');
        await page.getByLabel('Email address').fill(state.users.owner.email);
        await page.getByLabel('Password').fill('contrasena-incorrecta');
        await page.getByRole('button', { name: 'Log in' }).click();

        await expect(page).toHaveURL(/\/login$/);
        await expect.soft(page.getByText('These credentials do not match our records.')).toBeVisible();

        await page.goto('/dashboard');
        await expect(page).toHaveURL(/\/login$/);
    });

    test('el registro valida slug y contraseña, crea la tienda y muestra el onboarding', async ({ page }) => {
        const suffix = uniqueSuffix();
        const storeName = `Tienda Registro ${suffix}`;
        const autoSlug = `tienda-registro-${suffix}`;
        const validSlug = `registro-${suffix}`;
        const email = `registro-${suffix}@tiendaleva.test`;
        const password = 'secret1234';

        await page.goto('/register');
        await expect(page.getByRole('heading', { name: 'Crea tu tienda' })).toBeVisible();

        await page.getByLabel('Tu nombre').fill('Dueño Registro');
        await page.getByLabel('Nombre de la tienda').fill(storeName);
        await expect(page.getByLabel('Subdominio')).toHaveValue(autoSlug);

        await page.getByLabel('Correo electrónico').fill(email);
        await page.getByLabel('Subdominio').fill('admin');
        await page.getByLabel('Contraseña', { exact: true }).fill(password);
        await page.getByLabel('Confirmar contraseña').fill(password);
        await page.getByRole('button', { name: 'Crear cuenta y tienda' }).click();
        await expect(page.getByText('Ese subdominio está reservado. Elige otro.')).toBeVisible();

        await page.getByLabel('Subdominio').fill(state.tenantSlug);
        await page.getByLabel('Contraseña', { exact: true }).fill(password);
        await page.getByLabel('Confirmar contraseña').fill(password);
        await page.getByRole('button', { name: 'Crear cuenta y tienda' }).click();
        await expect(page.getByText('Ese subdominio ya está en uso.')).toBeVisible();

        await page.getByLabel('Subdominio').fill(validSlug);
        await page.getByLabel('Contraseña', { exact: true }).fill(password);
        await page.getByLabel('Confirmar contraseña').fill('otra-contrasena');
        await page.getByRole('button', { name: 'Crear cuenta y tienda' }).click();
        await expect(page.getByText('Las contraseñas no coinciden.')).toBeVisible();

        await page.getByLabel('Contraseña', { exact: true }).fill(password);
        await page.getByLabel('Confirmar contraseña').fill(password);
        await page.getByRole('button', { name: 'Crear cuenta y tienda' }).click();

        await expect(page).toHaveURL(/\/stores\/\d+\/settings\?onboarding=1$/);
        await expect.soft(page.getByText(`Tu tienda "${storeName}" está lista. Completa la configuración inicial.`)).toBeVisible();
        await expect(page.getByText('Tu tienda está creada')).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Configuración de la tienda' })).toBeVisible();
        await expect(page.getByLabel('Nombre de la tienda')).toHaveValue(storeName);
        await expect(page.getByLabel('Moneda')).toHaveValue('MXN');
        await expect(page.getByLabel('Zona horaria')).toHaveValue('America/Mexico_City');

        await page.getByRole('link', { name: 'Saltar por ahora' }).click();

        await expect(page).toHaveURL(/\/dashboard$/);
        await expect(page.getByRole('heading', { name: 'Bienvenido a TiendaLEVA' })).toBeVisible();
        await expect(page.getByText(storeName)).toBeVisible();
        await expect(page.getByText(`${validSlug}.${state.centralDomain}`)).toBeVisible();
        await expect(page.getByText('En prueba').first()).toBeVisible();
        await expect(page.getByText('Plan Básico').first()).toBeVisible();
    });

    test('permite solicitar recuperación y restablecer la contraseña con token', async ({ page }) => {
        await page.goto('/forgot-password');
        await expect(page.getByRole('heading', { name: 'Forgot password' })).toBeVisible();

        // Usa un correo inexistente para no regenerar el token preparado del usuario de reset.
        await page.getByLabel('Email address').fill('recuperacion-inexistente@tiendaleva.test');
        await page.getByRole('button', { name: 'Email password reset link' }).click();
        await expect(page.getByText('A reset link will be sent if the account exists.')).toBeVisible();

        await page.goto(
            `/reset-password/${encodeURIComponent(state.passwordReset.token)}?email=${encodeURIComponent(state.passwordReset.email)}`,
        );
        await expect(page.getByRole('heading', { name: 'Reset password' })).toBeVisible();
        await expect(page.getByLabel('Email')).toHaveValue(state.passwordReset.email);

        await page.getByLabel('Password', { exact: true }).fill(state.passwordReset.newPassword);
        await page.getByLabel('Confirm password').fill(state.passwordReset.newPassword);
        await page.getByRole('button', { name: 'Reset password' }).click();

        await expect(page).toHaveURL(/\/login$/);
        await expect.soft(page.getByText('Your password has been reset!')).toBeVisible();

        await loginAs(page, state.passwordReset.email, state.passwordReset.newPassword);
        await expect(page.getByRole('heading', { name: 'Bienvenido a TiendaLEVA' })).toBeVisible();
    });
});
