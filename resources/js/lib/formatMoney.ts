import { usePage } from '@inertiajs/react';

const CURRENCY_LABELS: Record<string, string> = {
    XOF: 'FCFA',
    XAF: 'FCFA',
    FCFA: 'FCFA',
    EUR: '€',
    USD: '$',
    GBP: '£',
};

export function currencyLabel(currency?: string | null): string {
    if (!currency) return 'FCFA';
    const normalized = currency.trim().toUpperCase();
    return CURRENCY_LABELS[normalized] ?? normalized;
}

export function formatMoney(
    value: number | string | null | undefined,
    currency?: string | null,
    options?: { minimumFractionDigits?: number; maximumFractionDigits?: number },
): string {
    const numeric = typeof value === 'string' ? Number(value) : Number(value ?? 0);
    const safe = Number.isFinite(numeric) ? numeric : 0;
    const min = options?.minimumFractionDigits ?? 0;
    const max = options?.maximumFractionDigits ?? 2;
    const formatted = safe.toLocaleString('fr-FR', {
        minimumFractionDigits: min,
        maximumFractionDigits: max,
    });
    return `${formatted} ${currencyLabel(currency)}`;
}

export function useMoneyFormatter(): {
    currency: string;
    formatMoney: (
        value: number | string | null | undefined,
        options?: { minimumFractionDigits?: number; maximumFractionDigits?: number },
    ) => string;
} {
    const page = usePage();
    const currentCompany = (page.props as { currentCompany?: { currency?: string } | null }).currentCompany;
    const currency = currentCompany?.currency || 'XOF';

    return {
        currency,
        formatMoney: (value, options) => formatMoney(value, currency, options),
    };
}
