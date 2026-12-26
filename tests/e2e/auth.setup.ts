import { test as setup } from '@playwright/test';
import { loginAs, saveStorageState } from './support/auth';
import { loadState, type E2eRole } from './support/state';

const state = loadState();

const sessions: Array<{ key: string; email: string; password: string }> = [
    ...(['owner', 'admin', 'cashier', 'warehouse', 'platformAdmin'] satisfies E2eRole[]).map((role) => ({
        key: role,
        email: state.users[role].email,
        password: state.password,
    })),
    { key: 'settings', email: state.settingsUser.email, password: state.settingsUser.password },
    { key: 'locations', email: state.locationsUser.email, password: state.locationsUser.password },
    { key: 'catalog', email: state.catalogUser.email, password: state.catalogUser.password },
    { key: 'products', email: state.productsUser.email, password: state.productsUser.password },
    { key: 'import', email: state.importUser.email, password: state.importUser.password },
    { key: 'inventory', email: state.inventoryUser.email, password: state.inventoryUser.password },
    { key: 'suppliers', email: state.suppliersUser.email, password: state.suppliersUser.password },
    { key: 'purchases', email: state.purchasesUser.email, password: state.purchasesUser.password },
    { key: 'documents', email: state.documentsUser.email, password: state.documentsUser.password },
    { key: 'posDevices', email: state.posDevicesUser.email, password: state.posDevicesUser.password },
    { key: 'support', email: state.supportUser.email, password: state.supportUser.password },
    { key: 'team', email: state.teamUser.email, password: state.teamUser.password },
    { key: 'teamAdmin', email: state.teamAdminUser.email, password: state.teamAdminUser.password },
    { key: 'sales', email: state.salesUser.email, password: state.salesUser.password },
    { key: 'salesCashier', email: state.salesCashierUser.email, password: state.salesCashierUser.password },
    { key: 'returns', email: state.returnsUser.email, password: state.returnsUser.password },
    { key: 'returnsCashier', email: state.returnsCashierUser.email, password: state.returnsCashierUser.password },
    { key: 'cashSessions', email: state.cashSessionsUser.email, password: state.cashSessionsUser.password },
    {
        key: 'cashSessionsCashier',
        email: state.cashSessionsCashierUser.email,
        password: state.cashSessionsCashierUser.password,
    },
    { key: 'reports', email: state.reportsUser.email, password: state.reportsUser.password },
    {
        key: 'reportSchedules',
        email: state.reportSchedulesUser.email,
        password: state.reportSchedulesUser.password,
    },
    {
        key: 'initialCatalog',
        email: state.initialCatalogUser.email,
        password: state.initialCatalogUser.password,
    },
];

for (const session of sessions) {
    setup(`autenticar ${session.key}`, async ({ page, context }) => {
        await loginAs(page, session.email, session.password);
        await saveStorageState(context, session.key);
    });
}
