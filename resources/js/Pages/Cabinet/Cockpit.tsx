import ErpLayout from '@/Layouts/ErpLayout';
import { Head, router } from '@inertiajs/react';

interface Dossier {
    id: number;
    name: string;
    currency: string;
    overdue_taxes: number;
    unposted_payrolls: number;
    unmatched_bank_lines: number;
    anomalies: number;
    pending_documents: number;
    risk_level: 'low' | 'medium' | 'high';
}

interface Props {
    dossiers: Dossier[];
    totals: { companies: number; overdue_taxes: number; unposted_payrolls: number; unmatched_bank_lines: number; anomalies: number };
}

export default function Cockpit({ dossiers, totals }: Props) {
    const riskBadge = (level: Dossier['risk_level']) => {
        if (level === 'high') return 'bg-red-100 text-red-800';
        if (level === 'medium') return 'bg-amber-100 text-amber-800';
        return 'bg-emerald-100 text-emerald-800';
    };

    return (
        <ErpLayout>
            <Head title="Cockpit multi-dossiers" />
            <div className="mx-auto max-w-7xl space-y-6 py-4">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">Cockpit multi-dossiers Cabinet</h1>
                    <p className="mt-1 text-sm text-gray-500">Vue consolidée des déclarations en retard, paies non comptabilisées, rapprochements et anomalies.</p>
                </div>

                <div className="grid grid-cols-2 gap-4 md:grid-cols-5">
                    <div className="rounded-xl border bg-white p-4"><p className="text-xs uppercase text-gray-500">Dossiers</p><p className="mt-1 text-2xl font-bold">{totals.companies}</p></div>
                    <div className="rounded-xl border bg-white p-4"><p className="text-xs uppercase text-gray-500">Fisc en retard</p><p className="mt-1 text-2xl font-bold text-red-700">{totals.overdue_taxes}</p></div>
                    <div className="rounded-xl border bg-white p-4"><p className="text-xs uppercase text-gray-500">Paies à poster</p><p className="mt-1 text-2xl font-bold text-amber-700">{totals.unposted_payrolls}</p></div>
                    <div className="rounded-xl border bg-white p-4"><p className="text-xs uppercase text-gray-500">Lignes banc.</p><p className="mt-1 text-2xl font-bold text-indigo-700">{totals.unmatched_bank_lines}</p></div>
                    <div className="rounded-xl border bg-white p-4"><p className="text-xs uppercase text-gray-500">Anomalies</p><p className="mt-1 text-2xl font-bold text-rose-700">{totals.anomalies}</p></div>
                </div>

                <div className="overflow-x-auto rounded-xl bg-white shadow-sm">
                    <table className="w-full text-sm">
                        <thead className="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr><th className="p-3 text-left">Entreprise</th><th className="p-3 text-center">Fisc retard</th><th className="p-3 text-center">Paies non compt.</th><th className="p-3 text-center">Rapproch.</th><th className="p-3 text-center">Pièces attendues</th><th className="p-3 text-center">Anomalies</th><th className="p-3 text-center">Risque</th><th className="p-3 text-right">Action</th></tr>
                        </thead>
                        <tbody className="divide-y">
                            {dossiers.map((d) => (
                                <tr key={d.id} className="hover:bg-gray-50">
                                    <td className="p-3 font-semibold">{d.name}</td>
                                    <td className="p-3 text-center font-mono">{d.overdue_taxes}</td>
                                    <td className="p-3 text-center font-mono">{d.unposted_payrolls}</td>
                                    <td className="p-3 text-center font-mono">{d.unmatched_bank_lines}</td>
                                    <td className="p-3 text-center font-mono">{d.pending_documents}</td>
                                    <td className="p-3 text-center font-mono">{d.anomalies}</td>
                                    <td className="p-3 text-center"><span className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${riskBadge(d.risk_level)}`}>{d.risk_level}</span></td>
                                    <td className="p-3 text-right">
                                        <button type="button" onClick={() => router.post('/auth/switch-company', { company_id: d.id })} className="rounded-lg bg-brand-navy px-3 py-1.5 text-xs font-medium text-white">Ouvrir</button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </ErpLayout>
    );
}
