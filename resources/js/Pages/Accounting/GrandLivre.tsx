import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router } from '@inertiajs/react';
import { PageProps } from '@/types';
import Tabs from '@/Components/Tabs';
import { BookOpen, Download, ExternalLink, FileText, Filter, List, Notebook, Printer, RotateCcw, Scale } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface AccountOption {
    id: number;
    number: string;
    name: string;
}

interface JournalOption {
    id: number;
    code: string;
    name: string;
}

interface LedgerMovement {
    id: number;
    entry_id: number;
    entry_date: string;
    journal_code: string;
    reference: string | null;
    description: string | null;
    status: string;
    debit: number;
    credit: number;
    running_balance: number;
}

interface LedgerAccount {
    account_id: number;
    account_number: string;
    account_name: string;
    opening_balance: number;
    total_debit: number;
    total_credit: number;
    closing_balance: number;
    movements: LedgerMovement[];
}

interface LedgerSummary {
    opening_balance: number;
    total_debit: number;
    total_credit: number;
    closing_balance: number;
    movements_count: number;
    accounts_count: number;
}

interface LedgerFilters {
    account_id: string;
    journal_id: string;
    date_from: string;
    date_to: string;
    status: 'posted' | 'all' | 'draft';
}

type GrandLivreProps = PageProps<{
    activeTab: string;
    accounts: AccountOption[];
    journals: JournalOption[];
    filters: LedgerFilters;
    ledgerAccounts: LedgerAccount[];
    summary: LedgerSummary;
}>;

const formatMoney = (value: number) =>
    (value || 0).toLocaleString('fr-FR', { minimumFractionDigits: 0, maximumFractionDigits: 2 }) + ' FCFA';

export default function GrandLivre({ activeTab, accounts, journals, filters, ledgerAccounts, summary }: GrandLivreProps) {
    const [accountId, setAccountId] = useState(filters.account_id || '');
    const [journalId, setJournalId] = useState(filters.journal_id || '');
    const [dateFrom, setDateFrom] = useState(filters.date_from || '');
    const [dateTo, setDateTo] = useState(filters.date_to || '');
    const [status, setStatus] = useState<LedgerFilters['status']>(filters.status || 'posted');
    const [loading, setLoading] = useState(false);

    const tabs = [
        { label: 'Écritures', href: route('accounting.index'), active: activeTab === 'ecritures', icon: FileText },
        { label: 'Plan Comptable', href: route('accounting.plan'), active: activeTab === 'plan', icon: List },
        { label: 'Journaux', href: route('accounting.journals'), active: activeTab === 'journaux', icon: Notebook },
        { label: 'Balance', href: route('accounting.balance'), active: activeTab === 'balance', icon: Scale },
        { label: 'Grand Livre', href: route('accounting.grand-livre'), active: activeTab === 'grand-livre', icon: BookOpen },
    ];

    const buildQuery = (extra: Record<string, string> = {}) => {
        const params: Record<string, string> = { status, ...extra };
        if (accountId) params.account_id = accountId;
        if (journalId) params.journal_id = journalId;
        if (dateFrom) params.date_from = dateFrom;
        if (dateTo) params.date_to = dateTo;
        return params;
    };

    const applyFilters = (event: FormEvent) => {
        event.preventDefault();
        setLoading(true);
        router.get(route('accounting.grand-livre'), buildQuery(), {
            preserveState: true,
            preserveScroll: true,
            only: ['ledgerAccounts', 'summary', 'filters'],
            onFinish: () => setLoading(false),
        });
    };

    const resetFilters = () => {
        setAccountId('');
        setJournalId('');
        setDateFrom('');
        setDateTo('');
        setStatus('posted');
        setLoading(true);
        router.get(route('accounting.grand-livre'), { status: 'posted' }, {
            preserveState: true,
            preserveScroll: true,
            only: ['ledgerAccounts', 'summary', 'filters'],
            onFinish: () => setLoading(false),
        });
    };

    const exportUrl = route('accounting.grand-livre', buildQuery({ export: 'csv' }));

    return (
        <ErpLayout>
            <Head title="Grand Livre" />
            <div className="accounting-page space-y-6 py-2">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">Grand Livre</h1>
                        <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Détail des mouvements comptables et soldes progressifs par compte SYSCOHADA.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2 print:hidden">
                        <a
                            href={exportUrl}
                            className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
                        >
                            <Download className="h-4 w-4" />
                            Exporter CSV
                        </a>
                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="inline-flex items-center gap-2 rounded-lg bg-brand-navy px-3.5 py-2 text-sm font-medium text-white hover:bg-brand-navy/90"
                        >
                            <Printer className="h-4 w-4" />
                            Imprimer
                        </button>
                    </div>
                </div>

                <div className="print:hidden">
                    <Tabs tabs={tabs} />
                </div>

                <form
                    onSubmit={applyFilters}
                    className="grid grid-cols-1 gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800 md:grid-cols-2 lg:grid-cols-6 print:hidden"
                >
                    <div className="lg:col-span-2">
                        <label htmlFor="gl-account" className="text-xs font-semibold uppercase text-gray-600 dark:text-gray-300">
                            Compte
                        </label>
                        <select
                            id="gl-account"
                            value={accountId}
                            onChange={(e) => setAccountId(e.target.value)}
                            className="w-full"
                        >
                            <option value="">Tous les comptes</option>
                            {accounts.map((account) => (
                                <option key={account.id} value={account.id}>
                                    {account.number} — {account.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="gl-journal" className="text-xs font-semibold uppercase text-gray-600 dark:text-gray-300">
                            Journal
                        </label>
                        <select
                            id="gl-journal"
                            value={journalId}
                            onChange={(e) => setJournalId(e.target.value)}
                            className="w-full"
                        >
                            <option value="">Tous les journaux</option>
                            {journals.map((journal) => (
                                <option key={journal.id} value={journal.id}>
                                    {journal.code} — {journal.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="gl-from" className="text-xs font-semibold uppercase text-gray-600 dark:text-gray-300">
                            Du
                        </label>
                        <input id="gl-from" type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} className="w-full" />
                    </div>

                    <div>
                        <label htmlFor="gl-to" className="text-xs font-semibold uppercase text-gray-600 dark:text-gray-300">
                            Au
                        </label>
                        <input id="gl-to" type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} className="w-full" />
                    </div>

                    <div>
                        <label htmlFor="gl-status" className="text-xs font-semibold uppercase text-gray-600 dark:text-gray-300">
                            Statut
                        </label>
                        <select
                            id="gl-status"
                            value={status}
                            onChange={(e) => setStatus(e.target.value as LedgerFilters['status'])}
                            className="w-full"
                        >
                            <option value="posted">Validées</option>
                            <option value="all">Validées + Brouillons</option>
                            <option value="draft">Brouillons</option>
                        </select>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 md:col-span-2 lg:col-span-6">
                        <button type="submit" disabled={loading} className="inline-flex items-center gap-1.5 rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white hover:bg-brand-navy/90">
                            <Filter className="h-4 w-4" />
                            {loading ? 'Chargement...' : 'Filtrer'}
                        </button>
                        <button
                            type="button"
                            onClick={resetFilters}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200"
                        >
                            <RotateCcw className="h-4 w-4" />
                            Réinitialiser
                        </button>
                        <span className="ml-auto text-xs text-gray-500 dark:text-gray-400">
                            {summary.accounts_count} compte(s) · {summary.movements_count} mouvement(s)
                        </span>
                    </div>
                </form>

                {/* KPIs */}
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <p className="text-xs font-semibold uppercase text-gray-500">Solde d&apos;ouverture</p>
                        <p className="mt-1 font-mono text-lg font-bold text-gray-900 dark:text-gray-100">{formatMoney(summary.opening_balance)}</p>
                    </div>
                    <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <p className="text-xs font-semibold uppercase text-gray-500">Total Débit</p>
                        <p className="mt-1 font-mono text-lg font-bold text-emerald-700 dark:text-emerald-400">{formatMoney(summary.total_debit)}</p>
                    </div>
                    <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <p className="text-xs font-semibold uppercase text-gray-500">Total Crédit</p>
                        <p className="mt-1 font-mono text-lg font-bold text-indigo-700 dark:text-indigo-400">{formatMoney(summary.total_credit)}</p>
                    </div>
                    <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <p className="text-xs font-semibold uppercase text-gray-500">Solde de clôture</p>
                        <p className="mt-1 font-mono text-lg font-bold text-brand-navy dark:text-brand-gold">{formatMoney(summary.closing_balance)}</p>
                    </div>
                </div>

                {/* Skeleton during partial reload */}
                {loading ? (
                    <div className="space-y-4">
                        {[0, 1].map((key) => (
                            <div key={key} className="animate-pulse rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800">
                                <div className="mb-4 h-5 w-64 rounded bg-gray-200 dark:bg-gray-700" />
                                <div className="space-y-2">
                                    <div className="h-4 w-full rounded bg-gray-100 dark:bg-gray-700/60" />
                                    <div className="h-4 w-11/12 rounded bg-gray-100 dark:bg-gray-700/60" />
                                    <div className="h-4 w-10/12 rounded bg-gray-100 dark:bg-gray-700/60" />
                                </div>
                            </div>
                        ))}
                    </div>
                ) : ledgerAccounts.length === 0 ? (
                    <div className="rounded-xl border border-gray-200 bg-white p-10 text-center dark:border-gray-700 dark:bg-gray-800">
                        <BookOpen className="mx-auto mb-3 h-10 w-10 text-gray-300" />
                        <p className="font-semibold text-gray-700 dark:text-gray-200">Aucun mouvement trouvé pour cette sélection</p>
                        <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Essayez d&apos;élargir la période, de sélectionner « Validées + Brouillons » ou de consulter les écritures.
                        </p>
                        <Link
                            href={route('accounting.index')}
                            className="mt-4 inline-flex items-center gap-2 rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white hover:bg-brand-navy/90"
                        >
                            Consulter les écritures comptables
                        </Link>
                    </div>
                ) : (
                    <div className="space-y-6">
                        {ledgerAccounts.map((ledger) => (
                            <section
                                key={ledger.account_id}
                                className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 bg-brand-navy-light/50 px-5 py-3 dark:border-gray-700 dark:bg-gray-700/50">
                                    <h2 className="text-base font-bold text-brand-navy dark:text-brand-gold">
                                        <span className="mr-2 font-mono">{ledger.account_number}</span>
                                        {ledger.account_name}
                                    </h2>
                                    <div className="flex flex-wrap gap-4 text-xs text-gray-600 dark:text-gray-300">
                                        <span>Ouverture : <strong className="font-mono">{formatMoney(ledger.opening_balance)}</strong></span>
                                        <span>Clôture : <strong className="font-mono text-brand-navy dark:text-brand-gold">{formatMoney(ledger.closing_balance)}</strong></span>
                                    </div>
                                </div>

                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr>
                                                <th className="p-3 text-left text-xs font-semibold uppercase text-gray-600">Date</th>
                                                <th className="p-3 text-left text-xs font-semibold uppercase text-gray-600">Journal</th>
                                                <th className="p-3 text-left text-xs font-semibold uppercase text-gray-600">Référence</th>
                                                <th className="p-3 text-left text-xs font-semibold uppercase text-gray-600">Libellé</th>
                                                <th className="p-3 text-right text-xs font-semibold uppercase text-gray-600">Débit</th>
                                                <th className="p-3 text-right text-xs font-semibold uppercase text-gray-600">Crédit</th>
                                                <th className="p-3 text-right text-xs font-semibold uppercase text-gray-600">Solde</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                            {Math.abs(ledger.opening_balance) >= 0.005 && (
                                                <tr className="bg-amber-50/50 dark:bg-amber-900/10">
                                                    <td colSpan={6} className="p-3 text-xs font-semibold uppercase text-amber-800 dark:text-amber-300">
                                                        Solde à nouveau (ouverture)
                                                    </td>
                                                    <td className="p-3 text-right font-mono font-semibold text-amber-900 dark:text-amber-200">
                                                        {formatMoney(ledger.opening_balance)}
                                                    </td>
                                                </tr>
                                            )}
                                            {ledger.movements.map((movement) => (
                                                <tr key={movement.id}>
                                                    <td className="whitespace-nowrap p-3 font-mono text-xs text-gray-600 dark:text-gray-300">
                                                        {new Date(movement.entry_date).toLocaleDateString('fr-FR')}
                                                    </td>
                                                    <td className="p-3 font-mono text-xs font-semibold text-gray-700 dark:text-gray-200">
                                                        {movement.journal_code}
                                                    </td>
                                                    <td className="whitespace-nowrap p-3">
                                                        <Link
                                                            href={route('accounting.index', { entry_id: movement.entry_id })}
                                                            className="inline-flex items-center gap-1 font-mono text-xs font-semibold text-indigo-600 hover:underline dark:text-brand-gold"
                                                        >
                                                            {movement.reference || `#${movement.entry_id}`}
                                                            <ExternalLink className="h-3 w-3 print:hidden" />
                                                        </Link>
                                                    </td>
                                                    <td className="p-3 text-gray-800 dark:text-gray-200">{movement.description || '—'}</td>
                                                    <td className="whitespace-nowrap p-3 text-right font-mono text-emerald-700 dark:text-emerald-400">
                                                        {movement.debit > 0 ? formatMoney(movement.debit) : '—'}
                                                    </td>
                                                    <td className="whitespace-nowrap p-3 text-right font-mono text-indigo-700 dark:text-indigo-400">
                                                        {movement.credit > 0 ? formatMoney(movement.credit) : '—'}
                                                    </td>
                                                    <td className="whitespace-nowrap p-3 text-right font-mono font-semibold text-gray-900 dark:text-gray-100">
                                                        {formatMoney(movement.running_balance)}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                        <tfoot>
                                            <tr className="border-t-2 border-gray-200 bg-gray-50 font-bold dark:border-gray-600 dark:bg-gray-700/50">
                                                <td colSpan={4} className="p-3 text-right text-xs uppercase text-gray-600 dark:text-gray-300">
                                                    Totaux du compte {ledger.account_number}
                                                </td>
                                                <td className="whitespace-nowrap p-3 text-right font-mono text-emerald-700 dark:text-emerald-400">
                                                    {formatMoney(ledger.total_debit)}
                                                </td>
                                                <td className="whitespace-nowrap p-3 text-right font-mono text-indigo-700 dark:text-indigo-400">
                                                    {formatMoney(ledger.total_credit)}
                                                </td>
                                                <td className="whitespace-nowrap p-3 text-right font-mono text-brand-navy dark:text-brand-gold">
                                                    {formatMoney(ledger.closing_balance)}
                                                </td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </section>
                        ))}
                    </div>
                )}
            </div>
        </ErpLayout>
    );
}
