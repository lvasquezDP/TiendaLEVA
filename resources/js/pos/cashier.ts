import { db, getMeta, removeMeta, setMeta } from './db';
import type { PosCashier } from './types';

const ACTIVE_CASHIER_KEY = 'active_cashier';

async function sha256Hex(input: string): Promise<string> {
    const data = new TextEncoder().encode(input);
    const digest = await crypto.subtle.digest('SHA-256', data);

    return Array.from(new Uint8Array(digest))
        .map((byte) => byte.toString(16).padStart(2, '0'))
        .join('');
}

export async function hashPosPin(salt: string, pin: string): Promise<string> {
    return sha256Hex(`${salt}:${pin}`);
}

export async function verifyPosPin(cashier: PosCashier, pin: string): Promise<boolean> {
    if (!cashier.pin_salt || !cashier.pin_hash) {
        return false;
    }

    const candidate = await hashPosPin(cashier.pin_salt, pin);

    return candidate === cashier.pin_hash;
}

export async function getPosCashiers(): Promise<PosCashier[]> {
    const rows = await db.cashiers.toArray();

    return rows
        .filter((cashier) => cashier.can_operate_pos && cashier.pin_salt !== null && cashier.pin_hash !== null)
        .sort((left, right) => left.name.localeCompare(right.name, 'es'));
}

export async function getActiveCashier(): Promise<PosCashier | null> {
    const uuid = await getMeta<string>(ACTIVE_CASHIER_KEY);

    if (!uuid) {
        return null;
    }

    const cashier = await db.cashiers.get(uuid);

    if (!cashier || !cashier.can_operate_pos || !cashier.pin_salt || !cashier.pin_hash) {
        await removeMeta(ACTIVE_CASHIER_KEY);

        return null;
    }

    return cashier;
}

export async function setActiveCashier(cashier: PosCashier): Promise<void> {
    await setMeta(ACTIVE_CASHIER_KEY, cashier.uuid);
}

export async function clearActiveCashier(): Promise<void> {
    await removeMeta(ACTIVE_CASHIER_KEY);
}
