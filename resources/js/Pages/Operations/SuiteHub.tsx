import ErpLayout from '@/Layouts/ErpLayout';
import TabBar from '@/Components/TabBar';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { useMoneyFormatter } from '@/lib/formatMoney';

interface Props {
    initialTab: string;
    year: number;
    forecast: {
        current_cash: number;
        monthly_payroll_estimate: number;
        horizons: Array<{ horizon_days: number; target_date: string; expected_inflows: number; expected_payables: number; expected_payroll: number; expected_taxes: number; projected_balance: number }>;
    };
    budgets: Array<any>;
    accounts: Array<{ id: number; number: string; name: string }>;
    departments: Array<{ id: number; name: string }>;
    campaigns: Array<any>;
    warehouses: Array<{ id: number; name: string }>;
    fneInvoices: Array<any>;
    fneLiveConfigured: boolean;
    clients: Array<{ id: number; code: string; name: string }>;
    portalLink?: string | null;
}

type TabKey = 'forecast' | 'budgets' | 'inventaire' | 'fne' | 'portail';

export default function SuiteHub(p: Props) {
    const { formatMoney } = useMoneyFormatter();
    const [tab, setTab] = useState<TabKey>((p.initialTab as TabKey) || 'forecast');
    const [scanCode, setScanCode] = useState('');
    const [scanQty, setScanQty] = useState('0');
    const [selectedClient, setSelectedClient] = useState('');

    const budgetForm = useForm({ fiscal_year: String(p.year), name: '', account_id: '', department_id: '', annual_amount: '', warning_threshold_pct: '85' });
    const campForm = useForm({ name: '', warehouse_id: '' });

    const tabs = [
        { key: 'forecast' as TabKey, label: 'Prévisionnel 30/60/90j' },
        { key: 'budgets' as TabKey, label: 'Budgets & Alertes' },
        { key: 'inventaire' as TabKey, label: 'Inventaire physique' },
        { key: 'fne' as TabKey, label: 'Certification FNE / DGI' },
        { key: 'portail' as TabKey, label: 'Portail Client' },
    ];

    return (
        <ErpLayout>
            <Head title="Suite Opérations & FNE" />
            <div className="mx-auto max-w-7xl space-y-6 py-4">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">Opérations, Budgets, Inventaire mobile &amp; FNE</h1>
                    <p className="mt-1 text-sm text-gray-500">Prévisionnel de trésorerie dynamique, contrôle budgétaire, campagnes d’inventaire, FNE/DGI et portail client sans compte.</p>
                </div>

                <TabBar tabs={tabs} activeKey={tab} onChange={setTab} ariaLabel="Suite opérations" />

                <div className="rounded-b-xl bg-white p-6 shadow-sm dark:bg-gray-800">
                    {tab === 'forecast' && (
                        <div className="space-y-4">
                            <p className="text-sm text-gray-600">Solde trésorerie actuel (Cl. 5) : <strong className="font-mono">{formatMoney(p.forecast.current_cash)}</strong> · Masse salariale mensuelle estimée : <strong className="font-mono">{formatMoney(p.forecast.monthly_payroll_estimate)}</strong></p>
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                                {p.forecast.horizons.map((h) => (
                                    <div key={h.horizon_days} className="rounded-xl border p-4 space-y-1.5 text-sm">
                                        <p className="text-xs font-bold uppercase text-brand-navy">À {h.horizon_days} jours ({h.target_date})</p>
                                        <p>Encaissements attendus : <span className="font-mono text-emerald-700">+{formatMoney(h.expected_inflows)}</span></p>
                                        <p>Dettes fournisseurs : <span className="font-mono text-rose-700">-{formatMoney(h.expected_payables)}</span></p>
                                        <p>Salaires estimés : <span className="font-mono text-rose-700">-{formatMoney(h.expected_payroll)}</span></p>
                                        <p>Impôts en attente : <span className="font-mono text-rose-700">-{formatMoney(h.expected_taxes)}</span></p>
                                        <p className={`border-t pt-2 font-mono text-base font-bold ${h.projected_balance >= 0 ? 'text-emerald-700' : 'text-red-700'}`}>
                                            Solde projeté : {formatMoney(h.projected_balance)}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {tab === 'budgets' && (
                        <div className="space-y-6">
                            <form onSubmit={(e) => { e.preventDefault(); budgetForm.post(route('operations.suite.budgets.store'), { onSuccess: () => budgetForm.reset('name', 'annual_amount') }); }} className="grid gap-3 rounded-lg border p-4 md:grid-cols-5">
                                <input placeholder="Nom du budget" value={budgetForm.data.name} onChange={(e) => budgetForm.setData('name', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <select value={budgetForm.data.account_id} onChange={(e) => budgetForm.setData('account_id', e.target.value)} className="rounded-md border-gray-300 text-sm" required>
                                    <option value="">Compte charge (Cl. 6)</option>
                                    {p.accounts.map((a) => <option key={a.id} value={a.id}>{a.number} — {a.name}</option>)}
                                </select>
                                <select value={budgetForm.data.department_id} onChange={(e) => budgetForm.setData('department_id', e.target.value)} className="rounded-md border-gray-300 text-sm">
                                    <option value="">Tous départements</option>
                                    {p.departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                                </select>
                                <input type="number" min="1" placeholder="Budget annuel" value={budgetForm.data.annual_amount} onChange={(e) => budgetForm.setData('annual_amount', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <button type="submit" className="rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white">Créer</button>
                            </form>

                            <table className="w-full text-sm">
                                <thead className="bg-gray-50 text-xs uppercase text-gray-600">
                                    <tr><th className="p-2 text-left">Budget</th><th className="p-2 text-left">Compte</th><th className="p-2 text-right">Budget</th><th className="p-2 text-right">Réalisé</th><th className="p-2 text-right">Consommation</th></tr>
                                </thead>
                                <tbody className="divide-y">
                                    {p.budgets.map((b) => (
                                        <tr key={b.id}>
                                            <td className="p-2 font-medium">{b.name}</td>
                                            <td className="p-2 font-mono text-xs">{b.account_number} — {b.account_name}</td>
                                            <td className="p-2 text-right font-mono">{formatMoney(b.annual_amount)}</td>
                                            <td className="p-2 text-right font-mono">{formatMoney(b.actual_amount)}</td>
                                            <td className="p-2 text-right font-mono">
                                                <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${b.is_exceeded ? 'bg-red-100 text-red-800' : b.is_alert ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'}`}>
                                                    {b.utilization_pct} %
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {tab === 'inventaire' && (
                        <div className="space-y-6">
                            <form onSubmit={(e) => { e.preventDefault(); campForm.post(route('operations.suite.campaigns.store'), { onSuccess: () => campForm.reset() }); }} className="flex flex-wrap gap-3 rounded-lg border p-4">
                                <input placeholder="Nom de la campagne (ex: Inventaire Q4)" value={campForm.data.name} onChange={(e) => campForm.setData('name', e.target.value)} className="flex-1 rounded-md border-gray-300 text-sm" required />
                                <select value={campForm.data.warehouse_id} onChange={(e) => campForm.setData('warehouse_id', e.target.value)} className="rounded-md border-gray-300 text-sm">
                                    <option value="">Tous entrepôts</option>
                                    {p.warehouses.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}
                                </select>
                                <button type="submit" className="rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white">Ouvrir campagne</button>
                            </form>

                            {p.campaigns.map((c) => (
                                <section key={c.id} className="space-y-3 rounded-xl border p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div><p className="font-bold">{c.name} <span className="font-mono text-xs text-gray-500">({c.code})</span></p></div>
                                        {c.status === 'open' ? (
                                            <button type="button" onClick={() => router.post(route('operations.suite.campaigns.validate', c.id))} className="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white">Valider &amp; ajuster stocks</button>
                                        ) : <span className="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">Validée</span>}
                                    </div>
                                    {c.status === 'open' && (
                                        <div className="flex flex-wrap gap-2">
                                            <input placeholder="Scan code-barres / code article" value={scanCode} onChange={(e) => setScanCode(e.target.value)} className="flex-1 rounded-md border-gray-300 text-sm" />
                                            <input type="number" step="0.01" min="0" placeholder="Qté comptée" value={scanQty} onChange={(e) => setScanQty(e.target.value)} className="w-32 rounded-md border-gray-300 text-sm" />
                                            <button type="button" onClick={() => router.post(route('operations.suite.campaigns.count', c.id), { barcode_or_code: scanCode, counted_qty: scanQty }, { onSuccess: () => setScanCode('') })} className="rounded-lg bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white">Compter</button>
                                        </div>
                                    )}
                                </section>
                            ))}
                        </div>
                    )}

                    {tab === 'fne' && (
                        <div className="space-y-4">
                            {!p.fneLiveConfigured && (
                                <p className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                                    Mode <strong>préparation (bac à sable)</strong> : configurez <code>FNE_API_URL</code> et <code>FNE_API_KEY</code> pour activer la certification DGI Côte d’Ivoire en direct.
                                </p>
                            )}
                            <table className="w-full text-sm">
                                <thead className="bg-gray-50 text-xs uppercase text-gray-600">
                                    <tr><th className="p-2 text-left">Réf.</th><th className="p-2 text-left">Client</th><th className="p-2 text-right">Total TTC</th><th className="p-2 text-center">Statut FNE</th><th className="p-2 text-right">Action</th></tr>
                                </thead>
                                <tbody className="divide-y">
                                    {p.fneInvoices.map((inv) => (
                                        <tr key={inv.id}>
                                            <td className="p-2 font-mono text-xs">{inv.reference}</td>
                                            <td className="p-2">{inv.client_name}</td>
                                            <td className="p-2 text-right font-mono">{formatMoney(inv.total_ttc)}</td>
                                            <td className="p-2 text-center text-xs">{inv.fne_number ? `${inv.fne_status} (${inv.fne_number})` : 'Non certifiée'}</td>
                                            <td className="p-2 text-right">
                                                <button type="button" onClick={() => router.post(route('operations.suite.fne.certify', inv.id))} className="rounded bg-brand-navy px-2.5 py-1 text-xs font-medium text-white">Certifier FNE</button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {tab === 'portail' && (
                        <div className="space-y-4">
                            <p className="text-sm text-gray-600">Générez un lien sécurisé temporaire permettant à un client de consulter ses factures et signer ses devis sans créer de compte.</p>
                            <div className="flex flex-wrap gap-3">
                                <select value={selectedClient} onChange={(e) => setSelectedClient(e.target.value)} className="rounded-md border-gray-300 text-sm">
                                    <option value="">Choisir un client</option>
                                    {p.clients.map((c) => <option key={c.id} value={c.id}>{c.code} — {c.name}</option>)}
                                </select>
                                <button type="button" disabled={!selectedClient} onClick={() => router.post(route('operations.suite.portal-links.store'), { entity_type: 'client', entity_id: selectedClient })} className="rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white disabled:opacity-50">Générer le lien (30j)</button>
                            </div>
                            {p.portalLink && (
                                <div className="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm">
                                    <p className="font-semibold text-emerald-900">Lien portail généré :</p>
                                    <a href={p.portalLink} target="_blank" rel="noreferrer" className="break-all font-mono text-xs text-indigo-700 underline">{p.portalLink}</a>
                                </div>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </ErpLayout>
    );
}
