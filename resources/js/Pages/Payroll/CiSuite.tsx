import ErpLayout from '@/Layouts/ErpLayout';
import TabBar from '@/Components/TabBar';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Download, FileText } from 'lucide-react';
import { useMoneyFormatter } from '@/lib/formatMoney';

interface Props {
    initialTab: string;
    year: number;
    employees: Array<{ id: number; name: string; hire_date: string | null }>;
    timeEntries: Array<any>;
    loans: Array<any>;
    settlements: Array<any>;
    statutory: {
        year: number;
        employees_count: number;
        employees: Array<any>;
        disa_cnps: { masse_salariale: number; cotisations_patronales: number };
        fdfp: { assiette: number; taxe_apprentissage_0_4: number; formation_continue_1_2: number; total_fdfp: number };
        etat_301: { total_brut: number; total_imposable: number; total_its: number };
    };
}

type TabKey = 'pointage' | 'prets' | 'stc' | 'etats';

export default function CiSuite({ initialTab, year, employees, timeEntries, loans, settlements, statutory }: Props) {
    const { formatMoney } = useMoneyFormatter();
    const [tab, setTab] = useState<TabKey>((initialTab as TabKey) || 'pointage');
    const [syncPeriod, setSyncPeriod] = useState(new Date().toISOString().slice(0, 7));

    const timeForm = useForm({
        employee_id: '', work_date: new Date().toISOString().slice(0, 10),
        hours_worked: '8', overtime_15: '0', overtime_50: '0', overtime_75: '0', overtime_100: '0', absence_hours: '0', note: '',
    });
    const loanForm = useForm({
        employee_id: '', type: 'advance', principal_amount: '', monthly_deduction: '',
        start_period: new Date().toISOString().slice(0, 7), post_accounting: false, notes: '',
    });
    const stcForm = useForm({
        employee_id: '', termination_date: new Date().toISOString().slice(0, 10), reason: 'dismissal',
        years_of_service: '1', average_monthly_salary: '', leave_days_remaining: '0', notes: '',
    });

    const tabs = [
        { key: 'pointage' as TabKey, label: 'Pointage & HS' },
        { key: 'prets' as TabKey, label: 'Prêts & Acomptes (421)' },
        { key: 'stc' as TabKey, label: 'Solde de Tout Compte' },
        { key: 'etats' as TabKey, label: 'DISA / CNPS / FDFP / 301' },
    ];

    return (
        <ErpLayout>
            <Head title="Suite Paie & RH (CI)" />
            <div className="mx-auto max-w-7xl space-y-6 py-4">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">Suite Paie &amp; RH — Côte d’Ivoire / UEMOA</h1>
                    <p className="mt-1 text-sm text-gray-500">Pointage heures sup., prêts/avances compte 421, STC &amp; certificats PDF, DISA/CNPS, FDFP et État 301.</p>
                </div>

                <TabBar tabs={tabs} activeKey={tab} onChange={setTab} ariaLabel="Suite Paie CI" />

                <div className="rounded-b-xl bg-white p-6 shadow-sm dark:bg-gray-800">
                    {tab === 'pointage' && (
                        <div className="space-y-6">
                            <form onSubmit={(e) => { e.preventDefault(); timeForm.post(route('payroll.ci.time.store'), { onSuccess: () => timeForm.reset('note') }); }} className="grid gap-3 rounded-lg border p-4 md:grid-cols-4">
                                <select value={timeForm.data.employee_id} onChange={(e) => timeForm.setData('employee_id', e.target.value)} className="rounded-md border-gray-300 text-sm" required>
                                    <option value="">Employé</option>
                                    {employees.map((emp) => <option key={emp.id} value={emp.id}>{emp.name}</option>)}
                                </select>
                                <input type="date" value={timeForm.data.work_date} onChange={(e) => timeForm.setData('work_date', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <input type="number" step="0.5" placeholder="Heures travaillées" value={timeForm.data.hours_worked} onChange={(e) => timeForm.setData('hours_worked', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <input type="number" step="0.5" placeholder="HS 15%" value={timeForm.data.overtime_15} onChange={(e) => timeForm.setData('overtime_15', e.target.value)} className="rounded-md border-gray-300 text-sm" />
                                <input type="number" step="0.5" placeholder="HS 50%" value={timeForm.data.overtime_50} onChange={(e) => timeForm.setData('overtime_50', e.target.value)} className="rounded-md border-gray-300 text-sm" />
                                <input type="number" step="0.5" placeholder="HS 75%" value={timeForm.data.overtime_75} onChange={(e) => timeForm.setData('overtime_75', e.target.value)} className="rounded-md border-gray-300 text-sm" />
                                <input type="number" step="0.5" placeholder="HS 100%" value={timeForm.data.overtime_100} onChange={(e) => timeForm.setData('overtime_100', e.target.value)} className="rounded-md border-gray-300 text-sm" />
                                <button type="submit" className="rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white">Enregistrer pointage</button>
                            </form>

                            <div className="flex flex-wrap items-center gap-3 rounded-lg bg-indigo-50 p-3">
                                <span className="text-sm font-medium text-indigo-900">Injecter les heures sup. en variables de paie :</span>
                                <input type="month" value={syncPeriod} onChange={(e) => setSyncPeriod(e.target.value)} className="rounded-md border-gray-300 text-sm" />
                                <button type="button" onClick={() => router.post(route('payroll.ci.time.sync'), { period: syncPeriod })} className="rounded-lg bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white">Synchroniser vers la paie</button>
                            </div>

                            <table className="w-full text-sm">
                                <thead className="bg-gray-50 text-xs uppercase text-gray-600">
                                    <tr><th className="p-2 text-left">Date</th><th className="p-2 text-left">Employé</th><th className="p-2 text-right">Heures</th><th className="p-2 text-right">HS15</th><th className="p-2 text-right">HS50</th><th className="p-2 text-right">HS75</th><th className="p-2 text-right">HS100</th></tr>
                                </thead>
                                <tbody className="divide-y">
                                    {timeEntries.map((t) => (
                                        <tr key={t.id}><td className="p-2 font-mono text-xs">{t.work_date}</td><td className="p-2">{t.employee_name}</td><td className="p-2 text-right">{t.hours_worked}</td><td className="p-2 text-right">{t.overtime_15}</td><td className="p-2 text-right">{t.overtime_50}</td><td className="p-2 text-right">{t.overtime_75}</td><td className="p-2 text-right">{t.overtime_100}</td></tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {tab === 'prets' && (
                        <div className="space-y-6">
                            <form onSubmit={(e) => { e.preventDefault(); loanForm.post(route('payroll.ci.loans.store'), { onSuccess: () => loanForm.reset('principal_amount', 'monthly_deduction', 'notes') }); }} className="grid gap-3 rounded-lg border p-4 md:grid-cols-3">
                                <select value={loanForm.data.employee_id} onChange={(e) => loanForm.setData('employee_id', e.target.value)} className="rounded-md border-gray-300 text-sm" required>
                                    <option value="">Employé</option>
                                    {employees.map((emp) => <option key={emp.id} value={emp.id}>{emp.name}</option>)}
                                </select>
                                <select value={loanForm.data.type} onChange={(e) => loanForm.setData('type', e.target.value)} className="rounded-md border-gray-300 text-sm">
                                    <option value="advance">Acompte / Avance</option>
                                    <option value="loan">Prêt salarié</option>
                                </select>
                                <input type="month" value={loanForm.data.start_period} onChange={(e) => loanForm.setData('start_period', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <input type="number" min="1" placeholder="Montant accordé" value={loanForm.data.principal_amount} onChange={(e) => loanForm.setData('principal_amount', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <input type="number" min="1" placeholder="Retenue mensuelle" value={loanForm.data.monthly_deduction} onChange={(e) => loanForm.setData('monthly_deduction', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={loanForm.data.post_accounting} onChange={(e) => loanForm.setData('post_accounting', e.target.checked)} /> Générer l’OD compte 421</label>
                                <button type="submit" className="rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white md:col-span-3">Enregistrer le prêt / acompte</button>
                            </form>

                            <table className="w-full text-sm">
                                <thead className="bg-gray-50 text-xs uppercase text-gray-600">
                                    <tr><th className="p-2 text-left">Réf.</th><th className="p-2 text-left">Employé</th><th className="p-2 text-right">Principal</th><th className="p-2 text-right">Mensualité</th><th className="p-2 text-right">Restant</th><th className="p-2 text-center">Statut</th><th className="p-2 text-right">Action</th></tr>
                                </thead>
                                <tbody className="divide-y">
                                    {loans.map((l) => (
                                        <tr key={l.id}>
                                            <td className="p-2 font-mono text-xs">{l.reference}</td>
                                            <td className="p-2">{l.employee_name}</td>
                                            <td className="p-2 text-right font-mono">{formatMoney(l.principal_amount)}</td>
                                            <td className="p-2 text-right font-mono">{formatMoney(l.monthly_deduction)}</td>
                                            <td className="p-2 text-right font-mono font-bold">{formatMoney(l.remaining_balance)}</td>
                                            <td className="p-2 text-center text-xs">{l.status === 'settled' ? 'Soldé' : 'Actif'}</td>
                                            <td className="p-2 text-right">
                                                {l.status === 'active' && (
                                                    <button type="button" onClick={() => router.post(route('payroll.ci.loans.deduct', l.id), { period: new Date().toISOString().slice(0, 7) })} className="rounded bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white">Retenir échéance</button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {tab === 'stc' && (
                        <div className="space-y-6">
                            <form onSubmit={(e) => { e.preventDefault(); stcForm.post(route('payroll.ci.stc.store')); }} className="grid gap-3 rounded-lg border p-4 md:grid-cols-3">
                                <select value={stcForm.data.employee_id} onChange={(e) => stcForm.setData('employee_id', e.target.value)} className="rounded-md border-gray-300 text-sm" required>
                                    <option value="">Employé</option>
                                    {employees.map((emp) => <option key={emp.id} value={emp.id}>{emp.name}</option>)}
                                </select>
                                <input type="date" value={stcForm.data.termination_date} onChange={(e) => stcForm.setData('termination_date', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <select value={stcForm.data.reason} onChange={(e) => stcForm.setData('reason', e.target.value)} className="rounded-md border-gray-300 text-sm">
                                    <option value="dismissal">Licenciement</option>
                                    <option value="resignation">Démission</option>
                                    <option value="retirement">Retraite</option>
                                    <option value="mutual">Rupture conventionnelle</option>
                                    <option value="end_cdd">Fin de CDD</option>
                                </select>
                                <input type="number" step="0.1" placeholder="Ancienneté (années)" value={stcForm.data.years_of_service} onChange={(e) => stcForm.setData('years_of_service', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <input type="number" min="0" placeholder="Salaire moyen mensuel" value={stcForm.data.average_monthly_salary} onChange={(e) => stcForm.setData('average_monthly_salary', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <input type="number" step="0.5" min="0" placeholder="Congés restants (jours)" value={stcForm.data.leave_days_remaining} onChange={(e) => stcForm.setData('leave_days_remaining', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <button type="submit" className="rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white md:col-span-3">Calculer le STC (barème CI)</button>
                            </form>

                            <table className="w-full text-sm">
                                <thead className="bg-gray-50 text-xs uppercase text-gray-600">
                                    <tr><th className="p-2 text-left">Employé</th><th className="p-2 text-left">Fin</th><th className="p-2 text-right">Ind. Lic.</th><th className="p-2 text-right">Préavis</th><th className="p-2 text-right">Congés</th><th className="p-2 text-right">Total brut</th><th className="p-2 text-right">PDF</th></tr>
                                </thead>
                                <tbody className="divide-y">
                                    {settlements.map((s) => (
                                        <tr key={s.id}>
                                            <td className="p-2">{s.employee_name}</td>
                                            <td className="p-2 font-mono text-xs">{s.termination_date}</td>
                                            <td className="p-2 text-right font-mono">{formatMoney(s.severance_pay)}</td>
                                            <td className="p-2 text-right font-mono">{formatMoney(s.notice_pay)}</td>
                                            <td className="p-2 text-right font-mono">{formatMoney(s.leave_pay)}</td>
                                            <td className="p-2 text-right font-mono font-bold">{formatMoney(s.total_gross)}</td>
                                            <td className="p-2 text-right">
                                                <a href={route('payroll.ci.stc.certificate', s.id)} className="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 hover:underline">
                                                    <FileText className="h-3.5 w-3.5" /> Certificat
                                                </a>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {tab === 'etats' && (
                        <div className="space-y-5">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="font-bold text-gray-900 dark:text-gray-100">Synthèse annuelle {statutory.year} ({statutory.employees_count} salarié(s))</h2>
                                <div className="flex gap-2">
                                    <a href={route('payroll.ci.export', { format: 'pdf', year })} className="inline-flex items-center gap-1.5 rounded-lg bg-brand-navy px-3.5 py-2 text-xs font-medium text-white"><FileText className="h-4 w-4" /> PDF CNPS/FDFP/301</a>
                                    <a href={route('payroll.ci.export', { format: 'csv', year })} className="inline-flex items-center gap-1.5 rounded-lg border px-3.5 py-2 text-xs font-medium"><Download className="h-4 w-4" /> CSV télé-déclaration</a>
                                </div>
                            </div>
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                                <div className="rounded-xl border p-4"><p className="text-xs uppercase text-gray-500">DISA / CNPS</p><p className="mt-1 font-mono text-lg font-bold">{formatMoney(statutory.disa_cnps.cotisations_patronales)}</p><p className="text-xs text-gray-500">Masse brute : {formatMoney(statutory.disa_cnps.masse_salariale)}</p></div>
                                <div className="rounded-xl border p-4"><p className="text-xs uppercase text-gray-500">FDFP (0,4% + 1,2%)</p><p className="mt-1 font-mono text-lg font-bold">{formatMoney(statutory.fdfp.total_fdfp)}</p><p className="text-xs text-gray-500">TA : {formatMoney(statutory.fdfp.taxe_apprentissage_0_4)} · FPC : {formatMoney(statutory.fdfp.formation_continue_1_2)}</p></div>
                                <div className="rounded-xl border p-4"><p className="text-xs uppercase text-gray-500">État 301 / ITS</p><p className="mt-1 font-mono text-lg font-bold">{formatMoney(statutory.etat_301.total_its)}</p><p className="text-xs text-gray-500">Imposable : {formatMoney(statutory.etat_301.total_imposable)}</p></div>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </ErpLayout>
    );
}
