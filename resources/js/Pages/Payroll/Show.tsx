import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import { Banknote, BookOpen, CircleDollarSign, ExternalLink, Landmark, Wallet } from 'lucide-react';
import SummaryCard from '@/Components/SummaryCard';
import TabBar from '@/Components/TabBar';
import useModulePermissions from '@/Components/useModulePermissions';
import FormSections from '@/Components/FormSections';
import { subscribeToPayrollDataUpdates } from '@/lib/payroll-data-sync';
import { currencyLabel, useMoneyFormatter } from '@/lib/formatMoney';

interface Payslip {
    id: number;
    employee: { id: number; full_name: string; matricule: string; department: string };
    base_salary: number;
    gross_salary: number;
    total_deductions: number;
    net_salary: number;
    employer_contributions: number;
}

interface AccountingEntryItem {
    account_number: string;
    account_name: string;
    description: string;
    debit: number;
    credit: number;
}

interface AccountingEntry {
    id: number;
    reference: string;
    entry_date: string;
    description: string;
    journal_code?: string | null;
    journal_name: string;
    total_debit: number;
    total_credit: number;
    items: AccountingEntryItem[];
}

interface HistoryEntry {
    description: string;
    user: string;
    created_at: string;
    properties: string | null;
}

interface PayRunDetails {
    id: number;
    name: string;
    reference: string;
    period_start: string;
    period_end: string;
    payment_date: string | null;
    status: string;
    is_locked: boolean;
    accounting_entry_id: number | null;
    payslips: Payslip[];
    totals: { gross: number; net: number; deductions: number; employer: number };
    accounting_entry: AccountingEntry | null;
    history: HistoryEntry[];
}

interface Props {
    payRun: PayRunDetails;
    initialTab: string;
    employees: { id: number; name: string; matricule: string }[];
    payItems: { id: number; code: string; name: string; type: string }[];
    payrollVariables: PayrollVariable[];
    payrollReport: PayrollReport;
    preflight: { can_validate: boolean; issues: { severity: 'blocking' | 'warning'; code: string; message: string }[] };
    permissions: { validate: boolean; post: boolean };
}

interface PayrollReport {
    statutoryLines: { label: string; type: string; amount: number }[];
    departments: { department: string; employees: number; gross: number; deductions: number; net: number; employer: number }[];
    reconciliation: { gross: number; deductions: number; net: number; difference: number; employer_cost: number };
    paymentReconciliation: PaymentLiability[];
    payments: PayrollPaymentRecord[];
    rules: { source: string; provisional: boolean; calculated_at: string | null; warnings: string[] };
}

interface PaymentLiability {
    code: string;
    label: string;
    due: number;
    paid: number;
    remaining: number;
    status: 'paid' | 'partial' | 'due';
}

interface PayrollPaymentRecord {
    id: number;
    liability_code: string;
    amount: number;
    paid_on: string | null;
    reference: string | null;
    payment_method: 'bank' | 'cash';
    journal_entry_id: number | null;
    journal_reference: string | null;
    created_by: string;
}

interface PayrollVariable {
    id: number;
    employee: string;
    pay_item: string;
    pay_item_code: string;
    amount: number;
    quantity: number | null;
    effective_date: string | null;
    description: string | null;
}

type TabKey = 'overview' | 'bulletins' | 'comptabilite' | 'historique';

const STATUS_CONFIG: Record<string, { label: string; color: string }> = {
    draft: { label: 'Brouillon', color: 'bg-gray-100 text-gray-800' },
    calculated: { label: 'Calculée', color: 'bg-blue-100 text-blue-800' },
    validated: { label: 'Validée', color: 'bg-green-100 text-green-800' },
    posted: { label: 'Comptabilisée', color: 'bg-purple-100 text-purple-800' },
    locked: { label: 'Verrouillée', color: 'bg-red-100 text-red-800' },
};

export default function Show({ payRun, initialTab, employees, payItems, payrollVariables, payrollReport, preflight, permissions }: Props) {
    const { canEdit } = useModulePermissions('payroll');
    const [activeTab, setActiveTab] = useState<TabKey>((initialTab as TabKey) || 'overview');
    const [confirmAction, setConfirmAction] = useState<{ label: string; route: string; color: string } | null>(null);

    useEffect(() => {
        const url = new URL(window.location.href);
        url.searchParams.set('tab', activeTab);
        window.history.replaceState({}, '', url.toString());
    }, [activeTab]);

    useEffect(() => subscribeToPayrollDataUpdates(() => {
        router.reload({ only: ['payRun'] });
    }), []);

    const executeAction = () => {
        if (!confirmAction) return;
        const payload = confirmAction.route === route('payroll.validate', payRun.id) ? { confirm_anomalies: true } : {};
        router.post(confirmAction.route, payload, { onFinish: () => setConfirmAction(null) });
    };

    const canCalculate = canEdit && payRun.status === 'draft' && !payRun.is_locked;
    const canValidate = canEdit && permissions.validate && preflight.can_validate && payRun.status === 'calculated' && !payRun.is_locked;
    const canPost = canEdit && permissions.post && payRun.status === 'validated' && !payRun.accounting_entry_id && !payRun.is_locked;
    const hasAccountingEntry = Boolean(payRun.accounting_entry_id && payRun.accounting_entry);
    const canLock = canEdit && payRun.status === 'posted' && !payRun.is_locked;

    const openAccountingTab = () => {
        setActiveTab('comptabilite');
        window.setTimeout(() => {
            document.getElementById('comptabilite-od')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 50);
    };

    const cfg = STATUS_CONFIG[payRun.status] || STATUS_CONFIG.draft;

    const tabs = [
        { key: 'overview' as TabKey, label: 'Vue d\'ensemble' },
        { key: 'bulletins' as TabKey, label: 'Bulletins' },
        { key: 'comptabilite' as TabKey, label: 'Comptabilité' },
        { key: 'historique' as TabKey, label: 'Historique' },
    ];

    return (
        <ErpLayout>
            <Head title={payRun.name} />
            <div className="py-6">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

                    {/* HEADER */}
                    <div className="bg-white rounded-lg shadow-sm p-6">
                        <Link href={route('payroll.index')} className="text-sm text-indigo-600 hover:underline mb-2 inline-block">← Retour aux périodes</Link>

                        <div className="flex flex-wrap justify-between items-start gap-4 mt-2">
                            <div>
                                <h1 className="text-2xl font-bold text-gray-900">{payRun.name}</h1>
                                <div className="flex flex-wrap gap-4 mt-2 text-sm text-gray-600">
                                    <span> Réf : <span className="font-mono">{payRun.reference}</span></span>
                                    <span> {new Date(payRun.period_start).toLocaleDateString('fr-FR')} → {new Date(payRun.period_end).toLocaleDateString('fr-FR')}</span>
                                    {payRun.payment_date && <span> Paiement : {new Date(payRun.payment_date).toLocaleDateString('fr-FR')}</span>}
                                    <span className={'inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-semibold ' + cfg.color}>
                                        {cfg.label}
                                    </span>
                                </div>
                            </div>

                            <div className="flex flex-wrap gap-2">
                                {canCalculate && (
                                    <button onClick={() => setConfirmAction({ label: 'Calculer les bulletins', route: route('payroll.calculate', payRun.id), color: 'blue' })}
                                        className="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-md text-sm">
                                         Calculer
                                    </button>
                                )}
                                {canValidate && (
                                    <button onClick={() => setConfirmAction({ label: 'Valider la période', route: route('payroll.validate', payRun.id), color: 'green' })}
                                        className="bg-green-600 hover:bg-green-700 text-white font-medium py-2 px-4 rounded-md text-sm">
                                        Valider
                                    </button>
                                )}
                                {canPost && (
                                    <button onClick={() => setConfirmAction({ label: 'Comptabiliser (OD de paie)', route: route('payroll.post', payRun.id), color: 'purple' })}
                                        className="bg-purple-600 hover:bg-purple-700 text-white font-medium py-2 px-4 rounded-md text-sm">
                                         Comptabiliser
                                    </button>
                                )}
                                {hasAccountingEntry && (
                                    <button
                                        type="button"
                                        onClick={openAccountingTab}
                                        className="inline-flex items-center gap-1.5 bg-purple-600 hover:bg-purple-700 text-white font-medium py-2 px-4 rounded-md text-sm"
                                        title="Afficher les écritures OD de paie"
                                    >
                                        <BookOpen className="h-4 w-4" />
                                        Comptabilisée
                                    </button>
                                )}
                                {canLock && (
                                    <button onClick={() => setConfirmAction({ label: 'Verrouiller définitivement', route: route('payroll.lock', payRun.id), color: 'red' })}
                                        className="bg-red-600 hover:bg-red-700 text-white font-medium py-2 px-4 rounded-md text-sm">
                                         Verrouiller
                                    </button>
                                )}
                            </div>
                        </div>

                    </div>

                    {payRun.status === 'calculated' && preflight.issues.length > 0 && (
                        <section aria-label="Contrôles préalables de paie" className={`rounded-lg border p-4 ${preflight.can_validate ? 'border-amber-300 bg-amber-50 text-amber-950' : 'border-red-300 bg-red-50 text-red-950'}`}>
                            <h2 className="font-semibold">Contrôles avant validation</h2>
                            <ul className="mt-2 list-disc space-y-1 pl-5 text-sm">
                                {preflight.issues.map((issue, index) => <li key={`${issue.code}-${index}`}>{issue.message}{issue.severity === 'warning' ? ' (à confirmer)' : ' (bloquant)'}</li>)}
                            </ul>
                        </section>
                    )}

                    {/* BARRE D'ONGLETS */}
                    <TabBar tabs={tabs} activeKey={activeTab} onChange={setActiveTab} ariaLabel="Navigation de la période de paie" />

                    <div className="bg-white rounded-b-lg shadow-sm p-6">
                        {activeTab === 'overview' && (
                            <OverviewTab
                                payRun={payRun}
                                employees={employees}
                                payItems={payItems}
                                payrollVariables={payrollVariables}
                                payrollReport={payrollReport}
                            />
                        )}
                        {activeTab === 'bulletins' && <BulletinsTab payRun={payRun} />}
                        {activeTab === 'comptabilite' && <ComptabiliteTab payRun={payRun} payments={payrollReport.payments} />}
                        {activeTab === 'historique' && <HistoriqueTab payRun={payRun} />}
                    </div>
                </div>
            </div>

            {/* MODAL DE CONFIRMATION */}
            {confirmAction && (
                <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
                    <div className="bg-white rounded-lg shadow-2xl max-w-md w-full">
                        <div className="p-6">
                            <h2 className="text-lg font-bold text-gray-900">Confirmer l'action</h2>
                            <p className="mt-2 text-sm text-gray-600">Êtes-vous sûr de vouloir <strong>{confirmAction.label}</strong> ?</p>
                        </div>
                        <div className="p-6 border-t bg-gray-50 flex justify-end gap-3 rounded-b-lg">
                            <button onClick={() => setConfirmAction(null)} className="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50">Annuler</button>
                            <button onClick={executeAction} className={`px-4 py-2 text-sm font-medium text-white rounded-md bg-${confirmAction.color}-600 hover:bg-${confirmAction.color}-700`}>Confirmer</button>
                        </div>
                    </div>
                </div>
            )}
        </ErpLayout>
    );
}

/* ===== ONGLET 1 : VUE D'ENSEMBLE ===== */
function OverviewTab({ payRun, employees, payItems, payrollVariables, payrollReport }: {
    payRun: PayRunDetails;
    employees: Props['employees'];
    payItems: Props['payItems'];
    payrollVariables: PayrollVariable[];
    payrollReport: PayrollReport;
}) {
    const { formatMoney } = useMoneyFormatter();
    return (
        <div className="space-y-6">
            <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                <SummaryCard label="Salaire brut" value={formatMoney(payRun.totals.gross)} icon={Banknote} />
                <SummaryCard label="Retenues" value={formatMoney(payRun.totals.deductions)} icon={CircleDollarSign} valueClassName="text-rose-700 dark:text-rose-400" />
                <SummaryCard label="Net à payer" value={formatMoney(payRun.totals.net)} icon={Wallet} valueClassName="text-emerald-700 dark:text-emerald-400" />
                <SummaryCard label="Charges patronales" value={formatMoney(payRun.totals.employer)} icon={Landmark} />
            </div>

            <div className="bg-gray-50 rounded-lg p-6">
                <h3 className="font-bold text-gray-800 mb-4"> Synthèse de la période</h3>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <p className="text-sm text-gray-600 mb-2"><strong>Nombre de bulletins :</strong> {payRun.payslips.length}</p>
                        <p className="text-sm text-gray-600 mb-2"><strong>Période :</strong> du {new Date(payRun.period_start).toLocaleDateString('fr-FR')} au {new Date(payRun.period_end).toLocaleDateString('fr-FR')}</p>
                        {payRun.payment_date && <p className="text-sm text-gray-600 mb-2"><strong>Date de paiement :</strong> {new Date(payRun.payment_date).toLocaleDateString('fr-FR')}</p>}
                    </div>
                    <div>
                        <p className="text-sm text-gray-600 mb-2"><strong>Salaire moyen brut :</strong> {payRun.payslips.length > 0 ? formatMoney(payRun.totals.gross / payRun.payslips.length) : '—'}</p>
                        <p className="text-sm text-gray-600 mb-2"><strong>Salaire moyen net :</strong> {payRun.payslips.length > 0 ? formatMoney(payRun.totals.net / payRun.payslips.length) : '—'}</p>
                        <p className="text-sm text-gray-600 mb-2"><strong>Coût total entreprise :</strong> {formatMoney(payRun.totals.gross + payRun.totals.employer)}</p>
                    </div>
                </div>
            </div>
            <PayrollVariables
                payRun={payRun}
                employees={employees}
                payItems={payItems}
                variables={payrollVariables}
                report={payrollReport}
            />
            <PayrollPayments payRun={payRun} report={payrollReport} />
        </div>
    );
}

function PayrollPayments({ payRun, report }: { payRun: PayRunDetails; report: PayrollReport }) {
    const { formatMoney, currency } = useMoneyFormatter();
    const { canCreate } = useModulePermissions('payroll');
    const payableLiabilities = report.paymentReconciliation.filter((liability) => liability.remaining > 0);
    const form = useForm({
        liability_code: payableLiabilities[0]?.code ?? '',
        amount: '',
        paid_on: new Date().toISOString().slice(0, 10),
        payment_method: 'bank',
        payment_reference: '',
        notes: '',
    });
    const selected = payableLiabilities.find((liability) => liability.code === form.data.liability_code);
    const canRecordPayment = canCreate && ['posted', 'locked'].includes(payRun.status);

    return (
        <section className="rounded-lg border border-gray-200 p-5">
            <div className="mb-4">
                <h3 className="font-bold text-gray-800">Paiements et rapprochement des obligations</h3>
                <p className="mt-1 text-sm text-gray-600">Suivez les paiements partiels ou complets et le solde restant par organisme.</p>
            </div>
            {canRecordPayment && payableLiabilities.length > 0 && (
                <form
                    className="mb-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(route('payroll.payments.store', payRun.id), {
                            preserveScroll: true,
                            onSuccess: () => form.reset('amount', 'payment_reference', 'notes'),
                        });
                    }}
                >
                    <FormSections sections={[
                        {
                            title: 'Règlement',
                            content: (
                                <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                    <label className="text-sm">
                                        Obligation
                                        <select required value={form.data.liability_code} onChange={(event) => form.setData('liability_code', event.target.value)} className="mt-1 w-full rounded-md border-gray-300 text-sm">
                                            {payableLiabilities.map((liability) => <option key={liability.code} value={liability.code}>{liability.label} — reste {formatMoney(liability.remaining)}</option>)}
                                        </select>
                                    </label>
                                    <label className="text-sm">
                                        Montant payé ({currencyLabel(currency)})
                                        <input required type="number" min="0.01" step="0.01" max={selected?.remaining} value={form.data.amount} onChange={(event) => form.setData('amount', event.target.value)} className="mt-1 w-full rounded-md border-gray-300 text-sm" />
                                        {form.errors.amount && <span className="text-xs text-red-600">{form.errors.amount}</span>}
                                    </label>
                                    <label className="text-sm">
                                        Date de paiement
                                        <input required type="date" value={form.data.paid_on} onChange={(event) => form.setData('paid_on', event.target.value)} className="mt-1 w-full rounded-md border-gray-300 text-sm" />
                                        {form.errors.paid_on && <span className="text-xs text-red-600">{form.errors.paid_on}</span>}
                                    </label>
                                    <label className="text-sm">
                                        Mode de paiement
                                        <select required value={form.data.payment_method} onChange={(event) => form.setData('payment_method', event.target.value as 'bank' | 'cash')} className="mt-1 w-full rounded-md border-gray-300 text-sm">
                                            <option value="bank">Banque</option>
                                            <option value="cash">Caisse</option>
                                        </select>
                                    </label>
                                </div>
                            ),
                        },
                        {
                            title: 'Références et note',
                            content: (
                                <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                    <label className="text-sm md:col-span-2">
                                        Référence du règlement
                                        <input type="text" maxLength={100} value={form.data.payment_reference} onChange={(event) => form.setData('payment_reference', event.target.value)} className="mt-1 w-full rounded-md border-gray-300 text-sm" />
                                        {form.errors.payment_reference && <span className="text-xs text-red-600">{form.errors.payment_reference}</span>}
                                    </label>
                                    <label className="text-sm">
                                        Note (facultative)
                                        <input type="text" maxLength={1000} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} className="mt-1 w-full rounded-md border-gray-300 text-sm" />
                                        {form.errors.notes && <span className="text-xs text-red-600">{form.errors.notes}</span>}
                                    </label>
                                    <div className="flex items-end">
                                        <button disabled={form.processing || !selected} className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50">
                                            Enregistrer le paiement
                                        </button>
                                    </div>
                                </div>
                            ),
                        },
                    ]} />
                </form>
            )}
            {!canRecordPayment && (
                <p className="mb-4 rounded-md bg-amber-50 p-3 text-sm text-amber-800">Comptabilisez la période avant d’enregistrer des règlements.</p>
            )}
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="bg-gray-50 text-left text-xs uppercase text-gray-600">
                        <tr><th className="p-2">Obligation</th><th className="p-2 text-right">Dû</th><th className="p-2 text-right">Payé</th><th className="p-2 text-right">Reste</th><th className="p-2">État</th></tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100">
                        {report.paymentReconciliation.length === 0 ? (
                            <tr><td colSpan={5} className="p-4 text-center text-gray-500">Les obligations apparaîtront après le calcul de la paie.</td></tr>
                        ) : report.paymentReconciliation.map((liability) => (
                            <tr key={liability.code}>
                                <td className="p-2">{liability.label}</td>
                                <td className="p-2 text-right">{formatMoney(liability.due)}</td>
                                <td className="p-2 text-right">{formatMoney(liability.paid)}</td>
                                <td className="p-2 text-right">{formatMoney(liability.remaining)}</td>
                                <td className="p-2">{liability.status === 'paid' ? 'Payé' : liability.status === 'partial' ? 'Partiel' : 'À payer'}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {report.payments.length > 0 && (
                <div className="mt-5">
                    <h4 className="mb-2 font-semibold text-gray-800">Historique des règlements</h4>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-gray-50 text-left text-xs uppercase text-gray-600">
                                <tr><th className="p-2">Date</th><th className="p-2">Obligation</th><th className="p-2">Mode</th><th className="p-2">Référence</th><th className="p-2">Écriture</th><th className="p-2 text-right">Montant</th><th className="p-2">Saisi par</th></tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {report.payments.map((payment) => (
                                    <tr key={payment.id}>
                                        <td className="p-2">{payment.paid_on ? new Date(`${payment.paid_on}T00:00:00`).toLocaleDateString('fr-FR') : '—'}</td>
                                        <td className="p-2">{report.paymentReconciliation.find((item) => item.code === payment.liability_code)?.label ?? payment.liability_code}</td>
                                        <td className="p-2">{payment.payment_method === 'cash' ? 'Caisse' : 'Banque'}</td>
                                        <td className="p-2">{payment.reference ?? '—'}</td>
                                        <td className="p-2 font-mono">
                                            {payment.journal_entry_id && payment.journal_reference ? (
                                                <Link
                                                    href={route('accounting.index', { entry_id: payment.journal_entry_id })}
                                                    className="text-indigo-600 hover:underline"
                                                >
                                                    {payment.journal_reference}
                                                </Link>
                                            ) : (
                                                payment.journal_reference ?? '—'
                                            )}
                                        </td>
                                        <td className="p-2 text-right">{formatMoney(payment.amount)}</td>
                                        <td className="p-2">{payment.created_by}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </section>
    );
}

function PayrollVariables({ payRun, employees, payItems, variables, report }: {
    payRun: PayRunDetails;
    employees: Props['employees'];
    payItems: Props['payItems'];
    variables: PayrollVariable[];
    report: PayrollReport;
}) {
    const { canCreate, canDelete } = useModulePermissions('payroll');
    const { formatMoney, currency } = useMoneyFormatter();
    const form = useForm({
        employee_id: '',
        pay_item_id: '',
        amount: '',
        quantity: '',
        effective_date: payRun.period_start,
        description: '',
    });
    const selectedItem = payItems.find((item) => String(item.id) === form.data.pay_item_id);
    const normalizedCode = selectedItem?.code.replace(/-/g, '_').toUpperCase() ?? '';
    const requiresQuantity = /^(HEURES_SUP|HS)_?T?[1-4]$/.test(normalizedCode)
        || ['ABSENCE_JOURS', 'RETARD_HEURES'].includes(normalizedCode);
    const quantityLabel = normalizedCode === 'ABSENCE_JOURS'
        ? 'Nombre de jours d’absence'
        : normalizedCode === 'RETARD_HEURES'
            ? 'Heures de retard'
            : 'Nombre d’heures supplémentaires';
    const canEdit = canCreate && payRun.status === 'draft' && !payRun.is_locked;
    const canDeleteVariable = canDelete && payRun.status === 'draft' && !payRun.is_locked;

    return (
        <section className="rounded-lg border border-gray-200 p-5">
            <div className="mb-4">
                <h3 className="font-bold text-gray-800">Variables de paie</h3>
                <p className="mt-1 text-sm text-gray-600">
                    Saisissez les heures supplémentaires, absences, primes, avances ou autres rubriques avant de calculer la période.
                </p>
            </div>

            {canEdit ? (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(route('payroll.variables.store', payRun.id), {
                            preserveScroll: true,
                            onSuccess: () => form.reset('amount', 'quantity', 'description'),
                        });
                    }}
                >
                    <FormSections sections={[
                        {
                            title: 'Employé et rubrique',
                            content: (
                                <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                    <label className="text-sm">
                                        Employé
                                        <select required value={form.data.employee_id} onChange={(event) => form.setData('employee_id', event.target.value)} className="mt-1 w-full rounded-md border-gray-300 text-sm">
                                            <option value="">Sélectionner</option>
                                            {employees.map((employee) => <option key={employee.id} value={employee.id}>{employee.name} — {employee.matricule}</option>)}
                                        </select>
                                        {form.errors.employee_id && <span className="text-xs text-red-600">{form.errors.employee_id}</span>}
                                    </label>
                                    <label className="text-sm">
                                        Rubrique
                                        <select required value={form.data.pay_item_id} onChange={(event) => form.setData('pay_item_id', event.target.value)} className="mt-1 w-full rounded-md border-gray-300 text-sm">
                                            <option value="">Sélectionner</option>
                                            {payItems.map((item) => <option key={item.id} value={item.id}>{item.name} ({item.code})</option>)}
                                        </select>
                                        {form.errors.pay_item_id && <span className="text-xs text-red-600">{form.errors.pay_item_id}</span>}
                                    </label>
                                </div>
                            ),
                        },
                        {
                            title: 'Valeur et date d’effet',
                            content: (
                                <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                    <label className="text-sm">
                                        {requiresQuantity ? quantityLabel : `Montant (${currencyLabel(currency)})`}
                                        <input
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            required
                                            value={requiresQuantity ? form.data.quantity : form.data.amount}
                                            onChange={(event) => form.setData(requiresQuantity ? 'quantity' : 'amount', event.target.value)}
                                            className="mt-1 w-full rounded-md border-gray-300 text-sm"
                                        />
                                        {form.errors.amount && <span className="text-xs text-red-600">{form.errors.amount}</span>}
                                        {form.errors.quantity && <span className="text-xs text-red-600">{form.errors.quantity}</span>}
                                    </label>
                                    <label className="text-sm">
                                        Date d’effet
                                        <input type="date" required min={payRun.period_start} max={payRun.period_end} value={form.data.effective_date} onChange={(event) => form.setData('effective_date', event.target.value)} className="mt-1 w-full rounded-md border-gray-300 text-sm" />
                                        {form.errors.effective_date && <span className="text-xs text-red-600">{form.errors.effective_date}</span>}
                                    </label>
                                    <label className="text-sm">
                                        Motif (facultatif)
                                        <input type="text" maxLength={1000} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} className="mt-1 w-full rounded-md border-gray-300 text-sm" />
                                        {form.errors.description && <span className="text-xs text-red-600">{form.errors.description}</span>}
                                    </label>
                                    <div className="flex items-end">
                                        <button disabled={form.processing || employees.length === 0 || payItems.length === 0} className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50">
                                            Ajouter la variable
                                        </button>
                                    </div>
                                </div>
                            ),
                        },
                    ]} />
                </form>
            ) : (
                <p className="rounded-md bg-amber-50 p-3 text-sm text-amber-800">
                    La période n’est plus en brouillon. Les variables sont consultables mais ne peuvent plus être modifiées.
                </p>
            )}

            <div className="mt-5 overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="border-b bg-gray-50 text-left text-xs uppercase text-gray-600">
                        <tr>
                            <th className="p-2">Employé</th>
                            <th className="p-2">Rubrique</th>
                            <th className="p-2">Date</th>
                            <th className="p-2 text-right">Quantité</th>
                            <th className="p-2 text-right">Montant</th>
                            {canDeleteVariable && <th className="p-2">Action</th>}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100">
                        {variables.length === 0 ? (
                            <tr><td colSpan={canDeleteVariable ? 6 : 5} className="p-5 text-center text-gray-500">Aucune variable saisie pour cette période.</td></tr>
                        ) : variables.map((variable) => (
                            <tr key={variable.id}>
                                <td className="p-2">{variable.employee}</td>
                                <td className="p-2">{variable.pay_item}{variable.description && <p className="text-xs text-gray-500">{variable.description}</p>}</td>
                                <td className="p-2">{variable.effective_date ? new Date(`${variable.effective_date}T00:00:00`).toLocaleDateString('fr-FR') : '—'}</td>
                                <td className="p-2 text-right">{variable.quantity ?? '—'}</td>
                                <td className="p-2 text-right">{variable.amount ? formatMoney(variable.amount) : '—'}</td>
                                {canDeleteVariable && (
                                    <td className="p-2">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                if (window.confirm('Supprimer cette variable de paie ?')) {
                                                    router.delete(route('payroll.variables.destroy', [payRun.id, variable.id]), { preserveScroll: true });
                                                }
                                            }}
                                            className="text-xs text-red-600 hover:underline"
                                        >
                                            Supprimer
                                        </button>
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <div className="mt-8 grid gap-6 lg:grid-cols-2">
                <div>
                    <h4 className="mb-2 font-semibold text-gray-800">Cotisations et retenues légales</h4>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-gray-50 text-left text-xs uppercase text-gray-600">
                                <tr><th className="p-2">Libellé</th><th className="p-2">Nature</th><th className="p-2 text-right">Montant</th></tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {report.statutoryLines.length === 0 ? (
                                    <tr><td colSpan={3} className="p-4 text-center text-gray-500">Les montants apparaîtront après le calcul.</td></tr>
                                ) : report.statutoryLines.map((line, index) => (
                                    <tr key={`${line.label}-${index}`}>
                                        <td className="p-2">{line.label}</td>
                                        <td className="p-2">{line.type === 'tax' ? 'Impôt' : line.type === 'tax_credit' ? 'Réduction RICF' : line.type === 'employee_contribution' ? 'Part salariale' : 'Part patronale'}</td>
                                        <td className="p-2 text-right">{formatMoney(line.amount)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
                <div>
                    <h4 className="mb-2 font-semibold text-gray-800">Synthèse par département</h4>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-gray-50 text-left text-xs uppercase text-gray-600">
                                <tr><th className="p-2">Département</th><th className="p-2 text-right">Effectif</th><th className="p-2 text-right">Brut</th><th className="p-2 text-right">Net</th></tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {report.departments.length === 0 ? (
                                    <tr><td colSpan={4} className="p-4 text-center text-gray-500">Les montants apparaîtront après le calcul.</td></tr>
                                ) : report.departments.map((department) => (
                                    <tr key={department.department}>
                                        <td className="p-2">{department.department}</td>
                                        <td className="p-2 text-right">{department.employees}</td>
                                        <td className="p-2 text-right">{formatMoney(department.gross)}</td>
                                        <td className="p-2 text-right">{formatMoney(department.net)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div className="mt-6 rounded-lg border border-gray-200 p-4">
                <h4 className="font-semibold text-gray-800">Rapprochement de la période</h4>
                <div className="mt-3 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-5">
                    <p>Brut : <strong>{formatMoney(report.reconciliation.gross)}</strong></p>
                    <p>Retenues : <strong>{formatMoney(report.reconciliation.deductions)}</strong></p>
                    <p>Net à payer : <strong>{formatMoney(report.reconciliation.net)}</strong></p>
                    <p>Écart : <strong className={report.reconciliation.difference === 0 ? 'text-emerald-700' : 'text-red-700'}>{formatMoney(report.reconciliation.difference)}</strong></p>
                    <p>Coût employeur : <strong>{formatMoney(report.reconciliation.employer_cost)}</strong></p>
                </div>
            </div>

            {report.rules.provisional && (
                <div className="mt-6 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                    <p className="font-semibold">Paramètres provisoires — {report.rules.source}</p>
                    {report.rules.calculated_at && <p className="mt-1">Règles figées au calcul du {new Date(report.rules.calculated_at).toLocaleString('fr-FR')}.</p>}
                    <ul className="mt-2 list-inside list-disc space-y-1">
                        {report.rules.warnings.map((warning, index) => <li key={index}>{warning}</li>)}
                    </ul>
                </div>
            )}
        </section>
    );
}

/* ===== ONGLET 2 : BULLETINS ===== */
function BulletinsTab({ payRun }: { payRun: PayRunDetails }) {
    const { formatMoney } = useMoneyFormatter();
    const { canDelete } = useModulePermissions('payroll');
    const [search, setSearch] = useState('');
    const filtered = payRun.payslips.filter((ps) =>
        !search ||
        ps.employee.full_name.toLowerCase().includes(search.toLowerCase()) ||
        ps.employee.matricule.toLowerCase().includes(search.toLowerCase())
    );

    return (
        <div>
            <div className="mb-4 flex justify-between items-center">
                <input type="text" placeholder="Rechercher (nom, matricule)..." value={search} onChange={(e) => setSearch(e.target.value)} className="rounded-md border-gray-300 text-sm max-w-xs" />
                <span className="text-sm text-gray-500">{filtered.length} bulletin(s)</span>
            </div>
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="bg-gray-50 border-b">
                        <tr>
                            <th className="p-3 text-left text-xs font-semibold text-gray-600 uppercase">Matricule</th>
                            <th className="p-3 text-left text-xs font-semibold text-gray-600 uppercase">Employé</th>
                            <th className="p-3 text-left text-xs font-semibold text-gray-600 uppercase">Département</th>
                            <th className="p-3 text-right text-xs font-semibold text-gray-600 uppercase">Brut</th>
                            <th className="p-3 text-right text-xs font-semibold text-gray-600 uppercase">Retenues</th>
                            <th className="p-3 text-right text-xs font-semibold text-gray-600 uppercase">Net</th>
                            <th className="p-3 text-center text-xs font-semibold text-gray-600 uppercase">PDF</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100">
                        {filtered.length === 0 ? (
                            <tr><td colSpan={7} className="p-8 text-center text-gray-500">
                                {payRun.payslips.length === 0 ? 'Aucun bulletin. Cliquez sur "Calculer" pour les générer.' : 'Aucun résultat pour cette recherche.'}
                            </td></tr>
                        ) : filtered.map((ps) => (
                            <tr key={ps.id} className="hover:bg-gray-50">
                                <td className="p-3 font-mono text-xs text-gray-700">{ps.employee.matricule}</td>
                                <td className="p-3 font-medium text-gray-900">{ps.employee.full_name}</td>
                                <td className="p-3 text-xs text-gray-600">{ps.employee.department}</td>
                                <td className="p-3 text-right font-mono">{formatMoney(ps.gross_salary)}</td>
                                <td className="p-3 text-right font-mono text-red-600">- {formatMoney(ps.total_deductions)}</td>
                                <td className="p-3 text-right font-mono font-bold text-green-700">{formatMoney(ps.net_salary)}</td>
                                <td className="p-3 text-center">
                                    <div className="flex items-center justify-center gap-1.5">
<a href={route('payroll.payslip.view', ps.id)} target="_blank" rel="noopener noreferrer" title="Aperçu du bulletin" className="inline-flex items-center bg-blue-600 hover:bg-blue-700 text-white text-xs font-medium px-2 py-1.5 rounded-md"> Voir</a>
<a href={route('payroll.payslip.pdf', ps.id)} title="Télécharger le PDF" className="inline-flex items-center bg-red-600 hover:bg-red-700 text-white text-xs font-medium px-2 py-1.5 rounded-md"> PDF</a>
{canDelete && <button type="button" onClick={() => { if (window.confirm('Supprimer ce bulletin ?')) router.delete(route('payroll.payslip.destroy', ps.id)); }} title="Supprimer" className="inline-flex items-center bg-white border border-red-300 text-red-600 hover:bg-red-50 text-xs font-medium px-2 py-1.5 rounded-md">Supprimer</button>}
</div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

/* ===== ONGLET 3 : COMPTABILITÉ ===== */
function ComptabiliteTab({ payRun, payments }: { payRun: PayRunDetails; payments: PayrollPaymentRecord[] }) {
    const { formatMoney } = useMoneyFormatter();
    const postedPayments = payments.filter((payment) => payment.journal_entry_id && payment.journal_reference);

    if (!payRun.accounting_entry) {
        return (
            <div id="comptabilite-od" className="text-center py-12">
                <div className="text-6xl mb-4"></div>
                <h3 className="text-lg font-bold text-gray-700 mb-2">Aucune écriture comptable</h3>
                <p className="text-sm text-gray-500 mb-4">Cette période n'a pas encore été comptabilisée.</p>
                <p className="text-xs text-gray-400">Utilisez le bouton "Comptabiliser" dans l'en-tête pour générer l'OD de paie.</p>
            </div>
        );
    }

    const entry = payRun.accounting_entry;

    return (
        <div id="comptabilite-od" className="space-y-6">
            <div className="bg-purple-50 border border-purple-200 rounded-lg p-4">
                <div className="flex flex-wrap justify-between items-center gap-4">
                    <div>
                        <p className="text-xs text-purple-600 uppercase font-semibold">Écriture comptable OD de paie</p>
                        <p className="text-lg font-bold text-purple-900 mt-1">
                            {entry.journal_code ? `${entry.journal_code} ` : 'OD '}#{entry.id} — {entry.reference}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-4">
                        <div className="text-right text-sm text-purple-700">
                            <p>Journal : <strong>{entry.journal_name}</strong></p>
                            <p>Date : <strong>{new Date(entry.entry_date).toLocaleDateString('fr-FR')}</strong></p>
                        </div>
                        <Link
                            href={route('accounting.index', { entry_id: entry.id })}
                            className="inline-flex items-center gap-1.5 rounded-md bg-purple-600 px-3 py-2 text-xs font-semibold text-white hover:bg-purple-700"
                        >
                            <ExternalLink className="h-3.5 w-3.5" />
                            Ouvrir l&apos;écriture OD
                        </Link>
                    </div>
                </div>
            </div>

            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="bg-gray-50 border-b">
                        <tr>
                            <th className="p-3 text-left text-xs font-semibold text-gray-600 uppercase">N° Compte</th>
                            <th className="p-3 text-left text-xs font-semibold text-gray-600 uppercase">Libellé</th>
                            <th className="p-3 text-left text-xs font-semibold text-gray-600 uppercase">Description</th>
                            <th className="p-3 text-right text-xs font-semibold text-gray-600 uppercase">Débit</th>
                            <th className="p-3 text-right text-xs font-semibold text-gray-600 uppercase">Crédit</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100">
                        {entry.items.map((item, i) => (
                            <tr key={i} className="hover:bg-gray-50">
                                <td className="p-3 font-mono text-xs">{item.account_number}</td>
                                <td className="p-3 text-gray-900">{item.account_name}</td>
                                <td className="p-3 text-xs text-gray-600">{item.description}</td>
                                <td className="p-3 text-right font-mono">{item.debit > 0 ? formatMoney(item.debit) : '—'}</td>
                                <td className="p-3 text-right font-mono">{item.credit > 0 ? formatMoney(item.credit) : '—'}</td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot className="bg-gray-50 font-bold border-t-2 border-gray-300">
                        <tr>
                            <td colSpan={3} className="p-3 text-right uppercase text-xs">Totaux</td>
                            <td className="p-3 text-right font-mono">{formatMoney(entry.total_debit)}</td>
                            <td className="p-3 text-right font-mono">{formatMoney(entry.total_credit)}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {Math.abs(entry.total_debit - entry.total_credit) < 0.01 && (
                <div className="bg-green-50 border border-green-200 rounded-lg p-4 text-center">
                    <p className="text-green-800 font-semibold">Écriture équilibrée (Débit = Crédit)</p>
                </div>
            )}

            {postedPayments.length > 0 && (
                <div className="rounded-lg border border-gray-200 p-4">
                    <h4 className="text-sm font-semibold text-gray-800 mb-3">Écritures de règlement liées ({postedPayments.length})</h4>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-gray-50 border-b">
                                <tr>
                                    <th className="p-2 text-left text-xs font-semibold text-gray-600 uppercase">Date</th>
                                    <th className="p-2 text-left text-xs font-semibold text-gray-600 uppercase">Poste</th>
                                    <th className="p-2 text-right text-xs font-semibold text-gray-600 uppercase">Montant</th>
                                    <th className="p-2 text-right text-xs font-semibold text-gray-600 uppercase">Écriture</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {postedPayments.map((payment) => (
                                    <tr key={payment.id}>
                                        <td className="p-2 text-xs text-gray-600">{payment.paid_on ? new Date(payment.paid_on).toLocaleDateString('fr-FR') : '—'}</td>
                                        <td className="p-2 font-mono text-xs">{payment.liability_code}</td>
                                        <td className="p-2 text-right font-mono">{formatMoney(payment.amount)}</td>
                                        <td className="p-2 text-right">
                                            <Link
                                                href={route('accounting.index', { entry_id: payment.journal_entry_id })}
                                                className="inline-flex items-center gap-1 font-mono text-xs font-semibold text-purple-700 hover:underline"
                                            >
                                                {payment.journal_reference}
                                                <ExternalLink className="h-3 w-3" />
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </div>
    );
}

/* ===== ONGLET 4 : HISTORIQUE ===== */
function HistoriqueTab({ payRun }: { payRun: PayRunDetails }) {
    return (
        <div>
            <div className="mb-4">
                <p className="text-sm text-gray-600">Journal d'audit de cette période ({payRun.history.length} événement(s))</p>
            </div>
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="bg-gray-50 border-b">
                        <tr>
                            <th className="p-3 text-left text-xs font-semibold text-gray-600 uppercase">Date</th>
                            <th className="p-3 text-left text-xs font-semibold text-gray-600 uppercase">Utilisateur</th>
                            <th className="p-3 text-left text-xs font-semibold text-gray-600 uppercase">Action</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100">
                        {payRun.history.length === 0 ? (
                            <tr><td colSpan={3} className="p-8 text-center text-gray-500">Aucun événement enregistré.</td></tr>
                        ) : payRun.history.map((h, i) => (
                            <tr key={i} className="hover:bg-gray-50">
                                <td className="p-3 text-xs text-gray-600 font-mono">{h.created_at}</td>
                                <td className="p-3 font-medium text-gray-900">{h.user}</td>
                                <td className="p-3 text-gray-700">{h.description}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
