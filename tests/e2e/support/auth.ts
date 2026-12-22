import fs from 'node:fs';
import path from 'node:path';
import { expect, type BrowserContext, type Page } from '@playwright/test';
import { escapeRegExp } from './helpers';
import { e2eDir } from './state';

export function authFile(role: string): string {
    return path.join(e2eDir, '.auth', `${role}.json`);
}

export async function loginAs(page: Page, email: string, password: string): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Email address').fill(email);
    await page.getByLabel('Password').fill(password);
    await page.getByRole('button', { name: 'Log in' }).click();
    await expect(page).toHaveURL(/\/dashboard$/);
}

export async function logout(page: Page, displayName: string): Promise<void> {
    await page.getByRole('button', { name: new RegExp(escapeRegExp(displayName)) }).click();
    await page.getByRole('menuitem', { name: 'Log out' }).click();
    await expect(page).toHaveURL(/\/$/);
}

export async function saveStorageState(context: BrowserContext, role: string): Promise<void> {
    const file = authFile(role);
    fs.mkdirSync(path.dirname(file), { recursive: true });
    await context.storageState({ path: file });
}
