import ErpLayout from '@/Layouts/ErpLayout';
import { Head, useForm } from '@inertiajs/react';
import { useMoneyFormatter } from '@/lib/formatMoney';

interface Props {
    employee: { id: number; matricule: string; full_name: string; department: string | null; position: string | null; hire_date: string | null } | null;
    leaveBalance: { entitled: number; used: number; remaining: number };
    payslips: Array<{ id: number; period: string; gross_salary: number; net_salary: number; status: string }>;
    leaves: Array<{ id: number; leave_type: string; start_date: string; end_date: string; days_count: number; status: string; reason: string | null }>;
}

export default function EmployeePortal({ employee, leaveBalance, payslips, leaves }: Props) {
    const { formatMoney } = useMoneyFormatter();
    const form = useForm({ leave_type: 'annual', start_date: '', end_date: '', reason: '' });

    return (
        <ErpLayout>
            <Head title="Mon espace employé" />
            <div className="mx-auto max-w-5xl space-y-6 py-4">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">Mon espace employé</h1>
                    {employee ? (
                        <p className="mt-1 text-sm text-gray-500">{employee.matricule} · {employee.full_name} {employee.position ? `— ${employee.position}` : ''}</p>
                    ) : (
                        <p className="mt-2 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Aucun dossier employé n’est encore rattaché à votre adresse e-mail dans cette entreprise. Contactez les Ressources Humaines.</p>
                    )}
                </div>

                {employee && (
                    <>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div className="rounded-xl border bg-white p-4"><p className="text-xs uppercase text-gray-500">Droits annuels</p><p className="mt-1 text-2xl font-bold">{leaveBalance.entitled} j</p></div>
                            <div className="rounded-xl border bg-white p-4"><p className="text-xs uppercase text-gray-500">Congés pris</p><p className="mt-1 text-2xl font-bold">{leaveBalance.used} j</p></div>
                            <div className="rounded-xl border bg-white p-4"><p className="text-xs uppercase text-gray-500">Solde restant</p><p className="mt-1 text-2xl font-bold text-emerald-700">{leaveBalance.remaining} j</p></div>
                        </div>

                        <section className="rounded-xl bg-white p-5 shadow-sm">
                            <h2 className="mb-3 font-bold text-gray-900">Demander un congé / une absence</h2>
                            <form onSubmit={(e) => { e.preventDefault(); form.post(route('employee.portal.leave'), { onSuccess: () => form.reset() }); }} className="grid gap-3 md:grid-cols-4">
                                <select value={form.data.leave_type} onChange={(e) => form.setData('leave_type', e.target.value)} className="rounded-md border-gray-300 text-sm">
                                    <option value="annual">Congé annuel</option>
                                    <option value="sick">Maladie</option>
                                    <option value="maternity">Maternité</option>
                                    <option value="unpaid">Sans solde</option>
                                </select>
                                <input type="date" value={form.data.start_date} onChange={(e) => form.setData('start_date', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <input type="date" value={form.data.end_date} onChange={(e) => form.setData('end_date', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <button type="submit" disabled={form.processing} className="rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white">Envoyer</button>
                                <input placeholder="Motif (optionnel)" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className="rounded-md border-gray-300 text-sm md:col-span-4" />
                            </form>
                        </section>

                        <section className="rounded-xl bg-white p-5 shadow-sm">
                            <h2 className="mb-3 font-bold text-gray-900">Mes bulletins de paie</h2>
                            <div className="divide-y">
                                {payslips.length === 0 ? <p className="text-sm text-gray-500">Aucun bulletin disponible.</p> : payslips.map((ps) => (
                                    <div key={ps.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                                        <span className="font-medium">{ps.period}</span>
                                        <span className="font-mono">{formatMoney(ps.net_salary)}</span>
                                        <a href={route('payroll.payslips.pdf', ps.id)} className="text-xs font-semibold text-indigo-600 hover:underline">Télécharger PDF</a>
                                    </div>
                                ))}
                            </div>
                        </section>

                        <section className="rounded-xl bg-white p-5 shadow-sm">
                            <h2 className="mb-3 font-bold text-gray-900">Historique de mes congés</h2>
                            <div className="divide-y">
                                {leaves.length === 0 ? <p className="text-sm text-gray-500">Aucune demande enregistrée.</p> : leaves.map((l) => (
                                    <div key={l.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                                        <span>{l.leave_type} · {l.start_date} → {l.end_date} ({l.days_count} j)</span>
                                        <span className="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold">{l.status}</span>
                                    </div>
                                ))}
                            </div>
                        </section>
                    </>
                )}
            </div>
        </ErpLayout>
    );
}
