import { test as setup } from '@playwright/test';
import { loginAs, saveStorageState } from './support/auth';
import { loadState, type E2eRole } from './support/state';

const state = loadState();

const roles: E2eRole[] = ['owner', 'admin', 'cashier', 'warehouse', 'platformAdmin'];

for (const role of roles) {
    setup(`autenticar ${role}`, async ({ page, context }) => {
        const user = state.users[role];

        await loginAs(page, user.email, state.password);
        await saveStorageState(context, role);
    });
}
