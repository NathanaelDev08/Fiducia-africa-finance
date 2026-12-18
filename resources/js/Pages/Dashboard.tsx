import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    ArrowDownLeft,
    ArrowRight,
    ArrowUpRight,
    BookOpenText,
    Clock3,
    FileText,
    RefreshCw,
    Receipt,
    ShoppingBag,
    ShoppingCart,
    TrendingDown,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';
import SummaryCard from '@/Components/SummaryCard';
import { formatLocale, translateText, useTranslation } from '@/lib/i18n';

type MetricValue = number | string | null | undefined;
type DashboardAlert = string | { type?: string; message?: string };

interface DashboardCompany {
    id?: number;
    name?: string;
    currency?: string;
}

interface DashboardMetrics {
    revenue_year?: MetricValue;
    revenue?: MetricValue;
    expenses_year?: MetricValue;
    expenses?: MetricValue;
    treasury?: MetricValue;
    cash?: MetricValue;
    clients?: MetricValue;
    suppliers?: MetricValue;
    invoices_pending?: MetricValue;
    invoices_pending_total?: MetricValue;
    receipts_count?: MetricValue;
    receipts_total?: MetricValue;
    active_employees?: MetricValue;
    employees?: MetricValue;
    payslips?: MetricValue;
    receivables?: MetricValue;
    payables?: MetricValue;
    net_result_year?: MetricValue;
    payroll_mass_current_month?: MetricValue;
    tax_payable?: MetricValue;
}

interface InvoiceRow {
    id: number;
    reference?: string;
    client?: string;
    date?: string | null;
    total?: MetricValue;
    status?: string;
}

interface ReceiptRow {
    id: number;
    reference?: string;
    client?: string;
    date?: string | null;
    amount?: MetricValue;
}

interface PurchaseRow {
    id: number;
    reference?: string;
    supplier?: string;
    date?: string | null;
    total?: MetricValue;
    status?: string;
}

interface DashboardPayload {
    company?: DashboardCompany;
    metrics?: DashboardMetrics;
    alerts?: DashboardAlert[];
    generated_at?: string;
    recent_invoices?: InvoiceRow[];
    recent_receipts?: ReceiptRow[];
    recent_purchases?: PurchaseRow[];
}

interface Props {
    company?: DashboardCompany;
    metrics?: DashboardMetrics;
    erpData?: DashboardPayload | null;
    generated_at?: string;
    recentInvoices?: InvoiceRow[];
    recentReceipts?: ReceiptRow[];
    recentPurchases?: PurchaseRow[];
    alerts?: DashboardAlert[];
    dashboardPreferences?: { metrics?: string[] };
    filters?: { date_from?: string; date_to?: string };
}

const toNumber = (value: MetricValue) => Number(value) || 0;
const fmt = (value: MetricValue, locale: string) => toNumber(value).toLocaleString(formatLocale(locale), { maximumFractionDigits: 0 });
const fdate = (date: string | null | undefined, locale: string) => {
    if (!date) return '—';
    const parsedDate = new Date(date);
    if (Number.isNaN(parsedDate.getTime())) return date;
    return parsedDate.toLocaleDateString(formatLocale(locale));
};

const statusBadge = (status: string | undefined, locale: string) => {
    const cfg: Record<string, string> = {
        paid: 'bg-emerald-50 text-emerald-800 ring-emerald-600/20',
        validated: 'bg-blue-50 text-blue-800 ring-blue-600/20',
        pending: 'bg-amber-50 text-amber-800 ring-amber-600/20',
        overdue: 'bg-red-50 text-red-800 ring-red-600/20',
        draft: 'bg-slate-100 text-slate-700 ring-slate-500/20',
        cancelled: 'bg-slate-100 text-slate-500 ring-slate-500/20',
    };
    const label: Record<string, string> = {
        paid: 'Payée',
        validated: 'Validée',
        pending: 'En attente',
        overdue: 'En retard',
        draft: 'Brouillon',
        cancelled: 'Annulée',
    };
    const normalizedStatus = status?.toLowerCase() || 'pending';

    return (
        <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${cfg[normalizedStatus] || cfg.pending}`}>
            {translateText(label[normalizedStatus] || status || 'En attente', locale)}
        </span>
    );
};

function EmptyTableRow({
    colSpan,
    message,
    href,
    action,
}: {
    colSpan: number;
    message: string;
    href: string;
    action: string;
}) {
    return (
        <tr>
            <td colSpan={colSpan} className="p-6 text-center">
                <p className="text-sm font-medium text-slate-700 dark:text-gray-200">{message}</p>
                <Link href={href} className="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-brand-navy hover:underline dark:text-brand-gold-light">
                    {action}<ArrowRight aria-hidden="true" className="h-4 w-4" />
                </Link>
            </td>
        </tr>
    );
}

function fupdated(date: string | undefined, locale: string) {
    if (!date) return '—';
    const parsedDate = new Date(date);
    return Number.isNaN(parsedDate.getTime()) ? '—' : parsedDate.toLocaleString(formatLocale(locale));
}

export default function Dashboard({ 
    company = {}, 
    metrics = {}, 
    erpData = null,
    generated_at,
    recentInvoices = [], 
    recentReceipts = [], 
    recentPurchases = [], 
    alerts = [],
    dashboardPreferences = {},
    filters = {},
}: Props) {
    const { t, locale } = useTranslation();
    const [isRefreshing, setIsRefreshing] = useState(false);
    const [showMetricSettings, setShowMetricSettings] = useState(false);
    const [dateFrom, setDateFrom] = useState(filters.date_from ?? '');
    const [dateTo, setDateTo] = useState(filters.date_to ?? '');
    const [selectedMetrics, setSelectedMetrics] = useState<string[]>(
        dashboardPreferences.metrics ?? []
    );
    const refreshInProgress = useRef(false);
    const payload = erpData ?? {};
    const effectiveCompany = payload.company ?? company ?? {};
    const effectiveMetrics = payload.metrics ?? metrics ?? {};
    const effectiveAlerts = payload.alerts ?? alerts;
    const invoiceRows = recentInvoices.length > 0 ? recentInvoices : payload.recent_invoices ?? [];
    const receiptRows = recentReceipts.length > 0 ? recentReceipts : payload.recent_receipts ?? [];
    const purchaseRows = recentPurchases.length > 0 ? recentPurchases : payload.recent_purchases ?? [];
    const alertMessages = effectiveAlerts.map((alert) =>
        typeof alert === 'string' ? alert : alert.message ?? alert.type ?? t('Alerte à traiter')
    );
    const updatedAt = fupdated(generated_at ?? payload.generated_at, locale);
    const currency = effectiveCompany.currency || 'FCFA';

    const m = {
        revenue: effectiveMetrics.revenue_year ?? effectiveMetrics.revenue,
        expenses: effectiveMetrics.expenses_year ?? effectiveMetrics.expenses,
        cash: effectiveMetrics.treasury ?? effectiveMetrics.cash,
        invoices_pending: effectiveMetrics.invoices_pending,
        invoices_pending_total: effectiveMetrics.invoices_pending_total,
        receipts_count: effectiveMetrics.receipts_count,
        receipts_total: effectiveMetrics.receipts_total,
        employees: effectiveMetrics.active_employees ?? effectiveMetrics.employees,
        receivables: effectiveMetrics.receivables,
        payables: effectiveMetrics.payables,
        payroll: effectiveMetrics.payroll_mass_current_month,
        tax_payable: effectiveMetrics.tax_payable,
    };

    const cards = [
        { id: 'revenue', label: t("Chiffre d'affaires HT (période)"), value: `${fmt(m.revenue, locale)} ${currency}`, icon: TrendingUp, valueClassName: 'text-emerald-700 dark:text-emerald-400' },
        { id: 'expenses', label: t('Achats / Dépenses HT (période)'), value: `${fmt(m.expenses, locale)} ${currency}`, icon: TrendingDown, valueClassName: 'text-rose-700 dark:text-rose-400' },
        { id: 'cash', label: t('Trésorerie'), value: `${fmt(m.cash, locale)} ${currency}`, icon: Wallet },
        { id: 'pending_invoices', label: t('Factures en attente'), value: `${fmt(m.invoices_pending, locale)} (${fmt(m.invoices_pending_total, locale)} ${currency})`, icon: Clock3, valueClassName: 'text-amber-700 dark:text-amber-400' },
        { id: 'receipts', label: t('Reçus encaissés'), value: `${fmt(m.receipts_count, locale)} (${fmt(m.receipts_total, locale)} ${currency})`, icon: Receipt },
        { id: 'employees', label: t('Employés actifs'), value: fmt(m.employees, locale), icon: Users },
        ...(m.receivables != null ? [{ id: 'receivables', label: t('Créances clients'), value: `${fmt(m.receivables, locale)} ${currency}`, icon: ArrowDownLeft }] : []),
        ...(m.payables != null ? [{ id: 'payables', label: t('Dettes fournisseurs'), value: `${fmt(m.payables, locale)} ${currency}`, icon: ArrowUpRight }] : []),
        ...(m.tax_payable != null ? [{ id: 'tax_payable', label: t('Impôts à payer'), value: `${fmt(m.tax_payable, locale)} ${currency}`, icon: Receipt }] : []),
        ...(m.payroll != null ? [{ id: 'payroll', label: t('Masse salariale sur la période'), value: `${fmt(m.payroll, locale)} ${currency}`, icon: Wallet }] : []),
    ];
    const visibleCards = selectedMetrics.length === 0
        ? cards
        : cards.filter((card) => selectedMetrics.includes(card.id));

    const hasRecentActivity =
        invoiceRows.length + receiptRows.length + purchaseRows.length > 0
        || [m.revenue, m.expenses, m.cash, m.invoices_pending, m.receipts_count, m.employees, m.receivables, m.payables]
            .some((value) => toNumber(value) !== 0);

    const refreshDashboard = useCallback(() => {
        if (document.hidden || refreshInProgress.current) return;

        refreshInProgress.current = true;
        setIsRefreshing(true);
        router.reload({
            onFinish: () => {
                refreshInProgress.current = false;
                setIsRefreshing(false);
            },
        });
    }, []);

    useEffect(() => {
        const intervalId = window.setInterval(refreshDashboard, 30_000);
        return () => window.clearInterval(intervalId);
    }, [refreshDashboard]);

    const quickActions = [
        { title: t('Ventes'), description: t('Clients et facturation'), href: route('sales.index'), icon: ShoppingBag },
        { title: t('Achats'), description: t('Fournisseurs et dépenses'), href: route('purchasing.index'), icon: ShoppingCart },
        { title: t('Nouvelle écriture'), description: t('Saisie comptable'), href: route('accounting.ecritures.create'), icon: BookOpenText },
        { title: t('Documents'), description: t('Factures et reçus'), href: route('documents.index'), icon: FileText },
    ];

    return (
        <ErpLayout>
            <Head title={t('Tableau de bord')} />
            <div className="py-4 sm:py-6">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div className="mb-7 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div className="min-w-0">
                            <p className="mb-1 text-xs font-semibold uppercase tracking-[0.16em] text-brand-navy dark:text-brand-gold-light">{t('Vue d’ensemble')}</p>
                            <h1 className="text-2xl font-bold text-slate-950 dark:text-gray-100 sm:text-3xl">{effectiveCompany.name || t('Tableau de bord')}</h1>
                            <p className="mt-2 text-sm text-slate-600 dark:text-gray-300">{t('Suivez l’activité, la trésorerie et les opérations récentes de votre entreprise.')}</p>
                            <p className="mt-1 text-xs text-slate-500 dark:text-gray-400">{t('Actualisé le')} {updatedAt}</p>
                            <p className="mt-1 text-xs text-slate-500 dark:text-gray-400">{t('Actualisation automatique toutes les 30 secondes lorsque l’onglet est actif.')}</p>
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            <button
                                type="button"
                                onClick={() => setShowMetricSettings((value) => !value)}
                                className="inline-flex min-h-11 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
                            >
                                {t('Personnaliser')}
                            </button>
                            <button
                                type="button"
                                onClick={refreshDashboard}
                                disabled={isRefreshing}
                                className="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:border-slate-400 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700"
                            >
                                <RefreshCw aria-hidden="true" className={`h-4 w-4 ${isRefreshing ? 'animate-spin' : ''}`} />
                                {t(isRefreshing ? 'Actualisation...' : 'Actualiser')}
                            </button>
                        </div>
                    </div>

                    <form method="get" action={window.location.pathname} className="mb-6 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <label className="grid gap-1 text-sm font-medium text-slate-700 dark:text-gray-200">
                            {t('Du')}
                            <input type="date" name="date_from" value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} className="rounded-md border-slate-300 text-sm dark:border-gray-600 dark:bg-gray-900" />
                        </label>
                        <label className="grid gap-1 text-sm font-medium text-slate-700 dark:text-gray-200">
                            {t('Au')}
                            <input type="date" name="date_to" min={dateFrom || undefined} value={dateTo} onChange={(event) => setDateTo(event.target.value)} className="rounded-md border-slate-300 text-sm dark:border-gray-600 dark:bg-gray-900" />
                        </label>
                        <button type="submit" className="rounded-md bg-brand-navy px-4 py-2 text-sm font-semibold text-white">{t('Filtrer')}</button>
                        <a href={window.location.pathname} className="px-2 py-2 text-sm font-medium text-slate-600 hover:underline dark:text-gray-300">{t('Réinitialiser')}</a>
                    </form>

                    {showMetricSettings && (
                        <section className="mb-7 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                            <div className="mb-3 flex items-center justify-between gap-3">
                                <div>
                                    <h2 className="text-sm font-bold text-slate-900 dark:text-gray-100">{t('Indicateurs affichés')}</h2>
                                    <p className="mt-1 text-xs text-slate-500 dark:text-gray-400">{t('Aucune sélection affiche tous les indicateurs.')}</p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => router.patch(route('dashboard.preferences'), { metrics: selectedMetrics }, {
                                        preserveScroll: true,
                                        onSuccess: () => setShowMetricSettings(false),
                                    })}
                                    className="rounded-lg bg-brand-navy px-3 py-2 text-sm font-semibold text-white"
                                >
                                    {t('Enregistrer')}
                                </button>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {cards.map((card) => (
                                    <label key={card.id} className="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-gray-600">
                                        <input
                                            type="checkbox"
                                            checked={selectedMetrics.includes(card.id)}
                                            onChange={(event) => setSelectedMetrics((current) => event.target.checked
                                                ? [...current, card.id]
                                                : current.filter((id) => id !== card.id))}
                                        />
                                        {card.label}
                                    </label>
                                ))}
                            </div>
                        </section>
                    )}

                    {alertMessages.length > 0 && (
                        <section aria-labelledby="dashboard-alerts" className="mb-7 rounded-xl border border-amber-300 bg-amber-50 p-4 sm:p-5 dark:border-amber-800 dark:bg-amber-950/30">
                            <h2 id="dashboard-alerts" className="mb-2 text-sm font-bold text-amber-950 dark:text-amber-100">{t('Alertes à traiter')}</h2>
                            <ul className="space-y-2">
                                {alertMessages.map((message, index) => (
                                    <li key={`${index}-${message}`} className="text-sm text-amber-900 dark:text-amber-200">{message}</li>
                                ))}
                            </ul>
                        </section>
                    )}

                    <section aria-labelledby="dashboard-metrics" className="mb-8">
                        <div className="mb-3 flex items-end justify-between gap-3">
                            <div>
                                <h2 id="dashboard-metrics" className="text-base font-bold text-slate-900 dark:text-gray-100">{t('Indicateurs clés')}</h2>
                                <p className="mt-1 text-sm text-slate-500 dark:text-gray-400">{t('Montants en')} {currency}</p>
                            </div>
                        </div>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {visibleCards.map((c) => (
                            <SummaryCard key={c.label} label={c.label} value={c.value} icon={c.icon} valueClassName={'valueClassName' in c ? c.valueClassName : undefined} />
                        ))}
                        </div>
                    </section>

                    <section aria-labelledby="dashboard-quick-actions" className="mb-8">
                        <div className="mb-3">
                            <h2 id="dashboard-quick-actions" className="text-base font-bold text-slate-900 dark:text-gray-100">{t('Accès rapides')}</h2>
                            <p className="mt-1 text-sm text-slate-500 dark:text-gray-400">{t('Ouvrez directement les modules de gestion courants.')}</p>
                        </div>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            {quickActions.map(({ title, description, href, icon: Icon }) => (
                                <Link
                                    key={title}
                                    href={href}
                                    className="group flex min-h-20 items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-brand-navy/30 hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy dark:border-gray-700 dark:bg-gray-800"
                                >
                                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-navy/5 text-brand-navy dark:bg-brand-gold/10 dark:text-brand-gold-light">
                                        <Icon aria-hidden="true" className="h-5 w-5" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-semibold text-slate-900 dark:text-gray-100">{title}</span>
                                        <span className="mt-0.5 block truncate text-xs text-slate-500 dark:text-gray-400">{description}</span>
                                    </span>
                                    <ArrowRight aria-hidden="true" className="h-4 w-4 shrink-0 text-slate-400 transition group-hover:translate-x-0.5 group-hover:text-brand-navy dark:group-hover:text-brand-gold-light" />
                                </Link>
                            ))}
                        </div>
                    </section>

                    {!hasRecentActivity && (
                        <section className="mb-8 flex flex-col gap-4 rounded-xl border border-brand-navy/15 bg-gradient-to-r from-brand-navy/5 to-white p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6 dark:from-brand-navy/30 dark:to-gray-800">
                            <div>
                                <h2 className="text-base font-bold text-slate-900 dark:text-gray-100">{t('Aucune opération récente')}</h2>
                                <p className="mt-1 max-w-2xl text-sm text-slate-600 dark:text-gray-300">
                                    {t('Les factures, reçus et indicateurs se mettront à jour au fur et à mesure de vos opérations.')}
                                </p>
                            </div>
                            <Link href={route('sales.index')} className="inline-flex min-h-10 shrink-0 items-center justify-center gap-2 rounded-lg bg-brand-navy px-4 py-2 text-sm font-semibold text-white hover:bg-brand-navy-dark focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy">
                                {t('Ouvrir les ventes')}<ArrowRight aria-hidden="true" className="h-4 w-4" />
                            </Link>
                        </section>
                    )}

                    <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                        {/* FACTURES CLIENTS */}
                        <section className="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-5">
                            <div className="mb-3 flex items-center justify-between gap-3">
                                <h2 className="font-bold text-slate-900 dark:text-gray-100">{t('Dernières factures clients')}</h2>
                                <Link href={route('sales.index')} className="shrink-0 text-sm font-semibold text-brand-navy hover:underline dark:text-brand-gold-light">{t('Voir les ventes')}</Link>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-gray-50 dark:bg-gray-700 border-b">
                                        <tr>
                                            <th className="p-2 text-left text-xs uppercase text-gray-600 dark:text-gray-300">N°</th>
                                            <th className="p-2 text-left text-xs uppercase text-gray-600 dark:text-gray-300">{t('Client')}</th>
                                            <th className="p-2 text-left text-xs uppercase text-gray-600 dark:text-gray-300">{t('Date')}</th>
                                            <th className="p-2 text-right text-xs uppercase text-gray-600 dark:text-gray-300">{t('Montant TTC')}</th>
                                            <th className="p-2 text-center text-xs uppercase text-gray-600 dark:text-gray-300">{t('Statut')}</th>
                                            <th className="p-2 text-center text-xs uppercase text-gray-600 dark:text-gray-300">{t('Docs')}</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                        {invoiceRows.length === 0 && <EmptyTableRow colSpan={6} message={t('Aucune facture récente à afficher.')} href={route('sales.index')} action={t('Ouvrir les ventes')} />}
                                        {invoiceRows.map((inv) => (
                                            <tr key={inv.id}>
                                                <td className="p-2 font-mono text-xs">{inv.reference}</td>
                                                <td className="p-2">{inv.client}</td>
                                                <td className="p-2 whitespace-nowrap text-xs">{fdate(inv.date, locale)}</td>
                                                <td className="p-2 text-right font-mono">{fmt(inv.total, locale)} {currency}</td>
                                                <td className="p-2 text-center">{statusBadge(inv.status, locale)}</td>
                                                <td className="p-2 text-center whitespace-nowrap">
                                                    <a href={route('documents.invoice.view', inv.id)} target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:text-blue-800 text-xs font-medium mr-2" title={t('Aperçu')}>{t('Aperçu')}</a>
                                                    <a href={route('documents.invoice.pdf', inv.id)} className="text-red-600 hover:text-red-800 text-xs font-medium" title="PDF">PDF</a>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        {/* REÇUS */}
                        <section className="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-5">
                            <div className="mb-3 flex items-center justify-between gap-3">
                                <h2 className="font-bold text-slate-900 dark:text-gray-100">{t('Derniers reçus de paiement')}</h2>
                                <Link href={route('sales.index')} className="shrink-0 text-sm font-semibold text-brand-navy hover:underline dark:text-brand-gold-light">{t('Voir les ventes')}</Link>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-gray-50 dark:bg-gray-700 border-b">
                                        <tr>
                                            <th className="p-2 text-left text-xs uppercase text-gray-600 dark:text-gray-300">N°</th>
                                            <th className="p-2 text-left text-xs uppercase text-gray-600 dark:text-gray-300">{t('Client')}</th>
                                            <th className="p-2 text-left text-xs uppercase text-gray-600 dark:text-gray-300">{t('Date')}</th>
                                            <th className="p-2 text-right text-xs uppercase text-gray-600 dark:text-gray-300">{t('Montant')}</th>
                                            <th className="p-2 text-center text-xs uppercase text-gray-600 dark:text-gray-300">{t('Docs')}</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                        {receiptRows.length === 0 && <EmptyTableRow colSpan={5} message={t('Aucun reçu de paiement récent.')} href={route('sales.index')} action={t('Ouvrir les ventes')} />}
                                        {receiptRows.map((r) => (
                                            <tr key={r.id}>
                                                <td className="p-2 font-mono text-xs">{r.reference}</td>
                                                <td className="p-2">{r.client}</td>
                                                <td className="p-2 whitespace-nowrap text-xs">{fdate(r.date, locale)}</td>
                                                <td className="p-2 text-right font-mono text-emerald-700 dark:text-emerald-400">{fmt(r.amount, locale)} {currency}</td>
                                                <td className="p-2 text-center whitespace-nowrap">
                                                    <a href={route('documents.receipt.view', r.id)} target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:text-blue-800 text-xs font-medium mr-2" title={t('Aperçu')}>{t('Aperçu')}</a>
                                                    <a href={route('documents.receipt.pdf', r.id)} className="text-red-600 hover:text-red-800 text-xs font-medium" title="PDF">PDF</a>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </div>

                    {/* FACTURES FOURNISSEURS */}
                    <section className="mt-5 min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-5">
                        <div className="mb-3 flex items-center justify-between gap-3">
                            <h2 className="font-bold text-slate-900 dark:text-gray-100">{t('Dernières factures fournisseurs')}</h2>
                            <Link href={route('purchasing.index')} className="shrink-0 text-sm font-semibold text-brand-navy hover:underline dark:text-brand-gold-light">Voir les achats</Link>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="bg-gray-50 dark:bg-gray-700 border-b">
                                    <tr>
                                        <th className="p-2 text-left text-xs uppercase text-gray-600 dark:text-gray-300">N°</th>
                                        <th className="p-2 text-left text-xs uppercase text-gray-600 dark:text-gray-300">{t('Fournisseur')}</th>
                                        <th className="p-2 text-left text-xs uppercase text-gray-600 dark:text-gray-300">{t('Date')}</th>
                                        <th className="p-2 text-right text-xs uppercase text-gray-600 dark:text-gray-300">{t('Montant TTC')}</th>
                                        <th className="p-2 text-center text-xs uppercase text-gray-600 dark:text-gray-300">{t('Statut')}</th>
                                        <th className="p-2 text-center text-xs uppercase text-gray-600 dark:text-gray-300">{t('Docs')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                    {purchaseRows.length === 0 && <EmptyTableRow colSpan={6} message={t('Aucune facture fournisseur récente.')} href={route('purchasing.index')} action={t('Ouvrir les achats')} />}
                                    {purchaseRows.map((p) => (
                                        <tr key={p.id}>
                                            <td className="p-2 font-mono text-xs">{p.reference}</td>
                                            <td className="p-2">{p.supplier}</td>
                                            <td className="p-2">{fdate(p.date, locale)}</td>
                                            <td className="p-2 text-right font-mono">{fmt(p.total, locale)} {currency}</td>
                                            <td className="p-2 text-center">{statusBadge(p.status, locale)}</td>
                                            <td className="p-2 text-center whitespace-nowrap">
                                                <a href={route('documents.purchase.view', p.id)} target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:text-blue-800 text-xs font-medium mr-2" title={t('Aperçu')}>{t('Aperçu')}</a>
                                                <a href={route('documents.purchase.pdf', p.id)} className="text-red-600 hover:text-red-800 text-xs font-medium" title="PDF">PDF</a>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </div>
        </ErpLayout>
    );
}
