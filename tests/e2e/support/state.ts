import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const currentDir = path.dirname(fileURLToPath(import.meta.url));

export const e2eDir = path.resolve(currentDir, '..');
export const stateFile = path.join(e2eDir, '.state.json');

export type E2eRole = 'owner' | 'admin' | 'cashier' | 'warehouse' | 'platformAdmin';

export interface E2eUser {
    email: string;
    name: string;
    pin: string | null;
}

export interface E2eState {
    runId: string;
    tenantId: number;
    tenantSlug: string;
    tenantName: string;
    centralDomain: string;
    password: string;
    branchId: number;
    warehouseId: number;
    secondBranchId: number;
    secondWarehouseId: number;
    categoryName: string;
    taxName: string;
    productId: number;
    productSku: string;
    productName: string;
    lowStockProductId: number;
    lowStockProductSku: string;
    lowStockProductName: string;
    deviceId: number;
    deviceName: string;
    pairingCode: string;
    terminalDeviceId: number;
    terminalDeviceName: string;
    terminalPairingCode: string;
    cashierName: string;
    cashierPin: string;
    users: Record<E2eRole, E2eUser>;
    passwordReset: {
        email: string;
        token: string;
        currentPassword: string;
        newPassword: string;
    };
    settingsUser: {
        email: string;
        name: string;
        password: string;
    };
    settingsTenantId: number;
    settingsTenantSlug: string;
    settingsTenantName: string;
    locationsUser: {
        email: string;
        name: string;
        password: string;
    };
    locationsTenantId: number;
    locationsTenantSlug: string;
    locationsTenantName: string;
    locationsBranchName: string;
    locationsWarehouseName: string;
    catalogUser: {
        email: string;
        name: string;
        password: string;
    };
    catalogTenantId: number;
    catalogTenantSlug: string;
    catalogTenantName: string;
    productsUser: {
        email: string;
        name: string;
        password: string;
    };
    productsTenantId: number;
    productsTenantSlug: string;
    productsTenantName: string;
    productsCategoryId: number;
    productsCategoryName: string;
    productsTaxId: number;
    productsTaxName: string;
    productsWarehouseId: number;
    productsWarehouseName: string;
    importUser: {
        email: string;
        name: string;
        password: string;
    };
    importTenantId: number;
    importTenantSlug: string;
    importTenantName: string;
    importCategoryId: number;
    importCategoryName: string;
    importTaxId: number;
    importTaxName: string;
    importWarehouseId: number;
    importWarehouseName: string;
    inventoryUser: {
        email: string;
        name: string;
        password: string;
    };
    inventoryTenantId: number;
    inventoryTenantSlug: string;
    inventoryTenantName: string;
    inventoryWarehouseId: number;
    inventoryWarehouseName: string;
    inventorySecondWarehouseId: number;
    inventorySecondWarehouseName: string;
    inventoryTransferProductId: number;
    inventoryTransferProductName: string;
    inventoryTransferProductSku: string;
    inventoryLowProductId: number;
    inventoryLowProductName: string;
    inventoryLowProductSku: string;
    inventoryAdjustProductId: number;
    inventoryAdjustProductName: string;
    inventoryAdjustProductSku: string;
    suppliersUser: {
        email: string;
        name: string;
        password: string;
    };
    suppliersTenantId: number;
    suppliersTenantSlug: string;
    suppliersTenantName: string;
    suppliersWithPurchasesId: number;
    suppliersWithPurchasesName: string;
    suppliersWithPurchasesDocument: string;
    purchasesUser: {
        email: string;
        name: string;
        password: string;
    };
    purchasesTenantId: number;
    purchasesTenantSlug: string;
    purchasesTenantName: string;
    purchasesWarehouseId: number;
    purchasesWarehouseName: string;
    purchasesSupplierAId: number;
    purchasesSupplierAName: string;
    purchasesSupplierBId: number;
    purchasesSupplierBName: string;
    purchasesTaxName: string;
    purchasesProduct1Id: number;
    purchasesProduct1Name: string;
    purchasesProduct1Sku: string;
    purchasesProduct1Cost: string;
    purchasesProduct2Id: number;
    purchasesProduct2Name: string;
    purchasesProduct2Sku: string;
    purchasesProduct2Cost: string;
    documentsUser: {
        email: string;
        name: string;
        password: string;
    };
    documentsTenantId: number;
    documentsTenantSlug: string;
    documentsTenantName: string;
    documentsWarehouseId: number;
    documentsWarehouseName: string;
    documentsSupplierId: number;
    documentsSupplierName: string;
    documentsSupplierDocument: string;
    documentsCategoryId: number;
    documentsCategoryName: string;
    documentsTaxId: number;
    documentsTaxName: string;
    documentsProduct1Id: number;
    documentsProduct1Name: string;
    documentsProduct1Sku: string;
    documentsProduct2Id: number;
    documentsProduct2Name: string;
    documentsProduct2Sku: string;
    posDevicesUser: {
        email: string;
        name: string;
        password: string;
    };
    posDevicesTenantId: number;
    posDevicesTenantSlug: string;
    posDevicesTenantName: string;
    posDevicesBranch1Id: number;
    posDevicesBranch1Name: string;
    posDevicesWarehouse1Id: number;
    posDevicesWarehouse1Name: string;
    posDevicesBranch2Id: number;
    posDevicesBranch2Name: string;
    posDevicesWarehouse2Id: number;
    posDevicesWarehouse2Name: string;
    supportUser: {
        email: string;
        name: string;
        password: string;
    };
    supportTenantId: number;
    supportTenantSlug: string;
    supportTenantName: string;
    teamUser: {
        email: string;
        name: string;
        password: string;
    };
    teamAdminUser: {
        email: string;
        name: string;
        password: string;
    };
    teamExistingUser: {
        email: string;
        name: string;
        password: string;
    };
    teamTenantId: number;
    teamTenantSlug: string;
    teamTenantName: string;
    salesUser: {
        email: string;
        name: string;
        password: string;
    };
    salesCashierUser: {
        email: string;
        name: string;
        password: string;
    };
    salesTenantId: number;
    salesTenantSlug: string;
    salesTenantName: string;
    salesBranchId: number;
    salesBranchName: string;
    salesWarehouseId: number;
    salesWarehouseName: string;
    salesDeviceId: number;
    salesDeviceName: string;
    salesSecondDeviceId: number;
    salesSecondDeviceName: string;
    salesProduct1Name: string;
    salesProduct1Sku: string;
    salesProduct2Name: string;
    salesProduct2Sku: string;
    salesAcceptedId: number;
    salesAcceptedFolio: string;
    salesNeedsReviewId: number;
    salesNeedsReviewFolio: string;
    salesOldDate: string;
    salesRecentDate: string;
    salesCashierName: string;
    returnsUser: {
        email: string;
        name: string;
        password: string;
    };
    returnsCashierUser: {
        email: string;
        name: string;
        password: string;
    };
    returnsTenantId: number;
    returnsTenantSlug: string;
    returnsTenantName: string;
    returnsBranchId: number;
    returnsBranchName: string;
    returnsWarehouseId: number;
    returnsWarehouseName: string;
    returnsProductName: string;
    returnsProductSku: string;
    returnsDeviceId: number;
    returnsDeviceName: string;
    returnsOwnerSaleId: number;
    returnsOwnerSaleFolio: string;
    returnsCashierSaleId: number;
    returnsCashierSaleFolio: string;
    returnsValidationSaleId: number;
    returnsValidationSaleFolio: string;
    returnsOwnerName: string;
    returnsCashierName: string;
    cashSessionsUser: {
        email: string;
        name: string;
        password: string;
    };
    cashSessionsCashierUser: {
        email: string;
        name: string;
        password: string;
    };
    cashSessionsTenantId: number;
    cashSessionsTenantSlug: string;
    cashSessionsTenantName: string;
    cashSessionsBranchName: string;
    cashSessionsWarehouseName: string;
    cashSessionsProductName: string;
    cashSessionsProductSku: string;
    cashSessionsClosedDeviceId: number;
    cashSessionsClosedDeviceName: string;
    cashSessionsOpenDeviceId: number;
    cashSessionsOpenDeviceName: string;
    cashSessionsClosedId: number;
    cashSessionsOpenId: number;
    cashSessionsClosedSaleId: number;
    cashSessionsClosedSaleFolio: string;
    cashSessionsOpenSaleId: number;
    cashSessionsOpenSaleFolio: string;
    cashSessionsOldDate: string;
    cashSessionsRecentDate: string;
    cashSessionsOwnerName: string;
    cashSessionsCashierName: string;
    reportsUser: {
        email: string;
        name: string;
        password: string;
    };
    reportsTenantId: number;
    reportsTenantSlug: string;
    reportsTenantName: string;
    reportsBranch1Id: number;
    reportsBranch1Name: string;
    reportsWarehouse1Id: number;
    reportsWarehouse1Name: string;
    reportsBranch2Id: number;
    reportsBranch2Name: string;
    reportsWarehouse2Id: number;
    reportsWarehouse2Name: string;
    reportsProductAName: string;
    reportsProductASku: string;
    reportsProductBName: string;
    reportsProductBSku: string;
    reportsSupplier1Name: string;
    reportsSupplier2Name: string;
    reportsPurchase1Id: number;
    reportsPurchase1Document: string;
    reportsPurchase2Document: string;
    reportsPurchase3Document: string;
    reportsClosedSessionId: number;
    reportsOpenSessionId: number;
    reportsSaleDate: string;
    reportsReturnDate: string;
    reportsPurchaseDate: string;
    reportsPaymentDate: string;
    reportsFromDate: string;
    reportsToDate: string;
    reportsOwnerName: string;
    reportsCashierName: string;
    reportSchedulesUser: {
        email: string;
        name: string;
        password: string;
    };
    reportSchedulesTenantId: number;
    reportSchedulesTenantSlug: string;
    reportSchedulesTenantName: string;
    reportSchedulesBranch1Id: number;
    reportSchedulesBranch1Name: string;
    reportSchedulesBranch2Id: number;
    reportSchedulesBranch2Name: string;
    reportSchedulesOwnerEmail: string;
    initialCatalogUser: {
        email: string;
        name: string;
        password: string;
    };
    initialCatalogTenantId: number;
    initialCatalogTenantSlug: string;
    initialCatalogTenantName: string;
    initialCatalogTaxId: number;
    initialCatalogTaxName: string;
    initialCatalogProduct1Barcode: string;
    initialCatalogProduct1Name: string;
    initialCatalogProduct1Sku: string;
    initialCatalogProduct2Barcode: string;
    initialCatalogProduct2Name: string;
    initialCatalogProduct2Sku: string;
    initialCatalogDeviceId: number;
    initialCatalogDeviceName: string;
    initialCatalogPairingCode: string;
    initialCatalogOwnerName: string;
    initialCatalogOwnerPin: string;
}

function readStateText(file: string): string {
    const buffer = fs.readFileSync(file);

    if (buffer.length >= 2 && buffer[0] === 0xff && buffer[1] === 0xfe) {
        return buffer.subarray(2).toString('utf16le');
    }

    if (buffer.length >= 4 && buffer[0] === 0x00 && buffer[1] === 0x7b) {
        return buffer.toString('utf16le');
    }

    return buffer.toString('utf8').replace(/^\uFEFF/, '');
}

export function loadState(): E2eState {
    if (!fs.existsSync(stateFile)) {
        throw new Error(
            'Falta tests/e2e/.state.json. Ejecuta `php tests/e2e/prepare.php > tests/e2e/.state.json` (en Docker: `docker compose exec -T app php tests/e2e/prepare.php > tests/e2e/.state.json`) antes de las pruebas E2E.',
        );
    }

    return JSON.parse(readStateText(stateFile)) as E2eState;
}
