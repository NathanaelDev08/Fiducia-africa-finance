import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link } from '@inertiajs/react';
import { Activity, Building2, FileText, Receipt, Users, BriefcaseBusiness, ShieldCheck } from 'lucide-react';
import SummaryCard from '@/Components/SummaryCard';

export default function Dashboard({ auth, stats, recentCompanies }: any) {
    const cards = [
        { label: 'Entreprises', value: stats.companies_total, detail: `${stats.companies_active} actives`, icon: Building2, href: '/super-admin/companies' },
        { label: 'Actives · 30 jours', value: stats.companies_active_30d, detail: 'entreprises avec activité', icon: Activity, href: '/super-admin/companies' },
        { label: 'Utilisateurs actifs', value: stats.active_users_30d, detail: 'sur les 30 derniers jours', icon: Users, href: '/super-admin/companies' },
        { label: 'Abonnements actifs', value: stats.active_subscriptions, detail: 'actifs ou en essai', icon: ShieldCheck, href: '/super-admin/companies' },
        { label: 'Utilisateurs', value: stats.users_total, detail: 'tous rôles', icon: Users, href: '/super-admin/users' },
        { label: 'Employés', value: stats.employees_total, detail: 'toutes entreprises', icon: BriefcaseBusiness, href: '/super-admin/companies' },
        { label: 'Bulletins de paie', value: stats.payslips_total, detail: 'générés', icon: FileText, href: '/super-admin/companies' },
        { label: 'Factures', value: stats.invoices_total, detail: 'ventes', icon: Receipt, href: '/super-admin/companies' },
    ];

    return (
        <ErpLayout>
            <Head title="Super Admin - Dashboard" />
            <div className="py-8 px-6">
                <div className="mb-6 flex items-center justify-between">
                    <h1 className="text-2xl font-bold text-gray-800"> Administration Plateforme</h1>
                    <div className="space-x-2">
                        <Link href="/super-admin/companies/create" className="rounded bg-blue-600 px-4 py-2 text-white hover:bg-blue-700">
                            + Nouvelle entreprise
                        </Link>
                        <Link href="/super-admin/users/create" className="rounded bg-indigo-600 px-4 py-2 text-white hover:bg-indigo-700">
                            + Nouvel utilisateur
                        </Link>
                        <Link href="/super-admin/support-users" className="rounded bg-gray-900 px-4 py-2 text-white hover:bg-gray-800">
                            Comptes Support
                        </Link>
                        <Link href="/super-admin/feedback" className="rounded bg-emerald-600 px-4 py-2 text-white hover:bg-emerald-700">
                            Avis testeurs
                        </Link>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-4 md:grid-cols-3 lg:grid-cols-4">
                    {cards.map((card) => (
                        <SummaryCard key={card.label} label={card.label} value={card.value} detail={card.detail} icon={card.icon} href={card.href} />
                    ))}
                </div>

                <div className="mt-8 rounded-lg bg-white p-6 shadow">
                    <h2 className="mb-4 text-lg font-semibold">Entreprises récentes</h2>
                    <table className="w-full">
                        <thead>
                            <tr className="border-b text-left text-sm text-gray-500">
                                <th className="pb-2">Nom</th>
                                <th className="pb-2">Devise</th>
                                <th className="pb-2">Statut</th>
                                <th className="pb-2">Actifs · 30 j</th>
                                <th className="pb-2">Activité récente</th>
                                <th className="pb-2">Créée le</th>
                            </tr>
                        </thead>
                        <tbody>
                            {recentCompanies.map((c: any) => (
                                <tr key={c.id} className="border-b hover:bg-gray-50">
                                    <td className="py-2">
                                        <Link href={`/super-admin/companies/${c.id}`} className="text-blue-600 hover:underline">{c.name}</Link>
                                    </td>
                                    <td className="py-2">{c.currency}</td>
                                    <td className="py-2">
                                        <span className={`rounded px-2 py-1 text-xs ${c.is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}`}>
                                            {c.is_active ? 'Active' : 'Suspendue'}
                                        </span>
                                    </td>
                                    <td className="py-2">{c.active_users_30d}</td>
                                    <td className="py-2 text-sm text-gray-500">
                                        {c.last_activity_at ? new Date(c.last_activity_at).toLocaleDateString('fr-FR') : 'Aucune activité'}
                                    </td>
                                    <td className="py-2 text-sm text-gray-500">{new Date(c.created_at).toLocaleDateString('fr-FR')}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </ErpLayout>
    );
}
