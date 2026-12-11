import { usePage } from '@inertiajs/react';

interface SharedFlashProps {
    [key: string]: unknown;
    flash?: {
        success?: string | null;
        error?: string | null;
    };
}

export function FlashMessages() {
    const { flash } = usePage<SharedFlashProps>().props;

    if (!flash?.success && !flash?.error) {
        return null;
    }

    return (
        <div className="space-y-2 px-4 pt-4">
            {flash.success && (
                <div className="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-300">
                    {flash.success}
                </div>
            )}
            {flash.error && (
                <div className="border-destructive/30 bg-destructive/10 text-destructive rounded-lg border px-4 py-3 text-sm">
                    {flash.error}
                </div>
            )}
        </div>
    );
}
