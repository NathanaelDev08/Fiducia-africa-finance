export const taxRegimeOptions = [
    { value: 'tce', label: 'Entreprenant — Taxe communale (TCE)' },
    { value: 'tee', label: "Entreprenant — Taxe d'État (TEE)" },
    { value: 'micro_entreprise', label: 'Régime des microentreprises (RME)' },
    { value: 'reel_simplifie', label: "Régime réel simplifié d'imposition (RSI)" },
    { value: 'reel_normal', label: "Régime réel normal d'imposition (RNI)" },
] as const;

export interface TaxRegimeDefinition {
    code: string;
    label: string;
    min_turnover_exclusive: number;
    max_turnover_inclusive: number | null;
}

export function suggestTaxRegime(turnover: string | number, regimes: TaxRegimeDefinition[]) {
    if (typeof turnover === 'string' && turnover.trim() === '') return null;
    const amount = Number(turnover);
    if (!Number.isFinite(amount) || amount < 0) return null;

    return regimes.find((regime) =>
        amount > regime.min_turnover_exclusive
        && (regime.max_turnover_inclusive === null || amount <= regime.max_turnover_inclusive)
    ) ?? null;
}
