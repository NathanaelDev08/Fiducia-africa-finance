import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import ViewSwitcher, { ViewMode } from '@/Components/ViewSwitcher';
import { useDisplayViewMode } from '@/lib/useDisplayViewMode';
import KanbanBoard from '@/Components/KanbanBoard';
import SummaryCard from '@/Components/SummaryCard';
import { Activity, Building2, Eye, MailWarning, ShieldCheck, Users } from 'lucide-react';

export default function Index({ auth, companies, filters, metrics }: any) {
    const [search, setSearch] = useState(filters.search || '');
    const [view, setView] = useDisplayViewMode();

    const handleSearch = (e: any) => {
        e.preventDefault();
        router.get('/super-admin/companies', { search }, { preserveState: true });
    };

    const toggleActive = (company: any) => {
        if (confirm(company.is_active ? `Suspendre "${company.name}" ?` : `Réactiver "${company.name}" ?`)) {
            router.post(`/super-admin/companies/${company.id}/toggle-active`);
        }
    };

    const deleteCompany = (company: any) => {
        if (confirm(`ATTENTION : supprimer « ${company.name} » effacera toutes ses données (employés, bulletins, factures, etc.). Continuer ?`)) {
            router.delete(`/super-admin/companies/${company.id}`);
        }
    };

    return (
        <ErpLayout>
            <Head title="Entreprises - Super Admin" />
            <div className="py-8 px-6">
                <div className="mb-6 flex items-center justify-between">
                    <h1 className="text-2xl font-bold"> Gestion des Entreprises</h1>
                    <div className="flex items-center gap-3">
                        <ViewSwitcher value={view} onChange={setView} />
                        <Link href="/super-admin/cabinets" className="rounded border px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            Cabinets
                        </Link>
                        <Link href="/super-admin/companies/create" className="rounded bg-blue-600 px-4 py-2 text-white hover:bg-blue-700">
                            + Nouvelle entreprise
                        </Link>
                    </div>
                </div>

                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-6">
                    <SummaryCard label="Entreprises actives" value={metrics.companies_active} detail={`${metrics.companies_total} au total`} icon={Building2} />
                    <SummaryCard label="Actives · 30 jours" value={metrics.companies_active_30d} detail="avec activité enregistrée" icon={Activity} />
                    <SummaryCard label="Utilisateurs actifs" value={metrics.active_users_30d} detail="sur les 30 derniers jours" icon={Users} />
                    <SummaryCard label="Pages consultées" value={metrics.page_views_30d} detail="sur les 30 derniers jours" icon={Eye} />
                    <SummaryCard label="Abonnements actifs" value={metrics.active_subscriptions} detail="actifs ou en essai" icon={ShieldCheck} />
                    <SummaryCard label="Invitations en attente" value={metrics.pending_activations} detail={`${metrics.open_support_requests} demandes support ouvertes`} icon={MailWarning} />
                </div>

                <form onSubmit={handleSearch} className="mb-4">
                    <input
                        type="text"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Rechercher une entreprise..."
                        className="w-full rounded border px-4 py-2 md:w-1/3"
                    />
                </form>

                {view === 'list' ? (
                    <div className="overflow-x-auto rounded-lg bg-white shadow">
                        <table className="w-full min-w-[1050px]">
                            <thead className="bg-gray-50">
                                <tr className="text-left text-sm text-gray-600">
                                    <th className="px-4 py-3">Entreprise</th>
                                    <th className="px-4 py-3">Devise</th>
                                    <th className="px-4 py-3">Utilisateurs</th>
                                    <th className="px-4 py-3">Employés</th>
                                    <th className="px-4 py-3">Actifs · 30 j</th>
                                    <th className="px-4 py-3">Pages · 30 j</th>
                                    <th className="px-4 py-3">Invitations</th>
                                    <th className="px-4 py-3">Dernière activité</th>
                                    <th className="px-4 py-3">Abonnement</th>
                                    <th className="px-4 py-3">Statut</th>
                                    <th className="px-4 py-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {companies.data.map((c: any) => (
                                    <tr key={c.id} className="border-t hover:bg-gray-50">
                                        <td className="px-4 py-3">
                                            <Link href={`/super-admin/companies/${c.id}`} className="font-medium text-blue-600 hover:underline">
                                                {c.name}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3">{c.currency}</td>
                                        <td className="px-4 py-3">{c.active_users_count || 0}/{c.users_count || 0} actifs</td>
                                        <td className="px-4 py-3">{c.employees_count || 0}</td>
                                        <td className="px-4 py-3">{c.active_users_30d || 0}</td>
                                        <td className="px-4 py-3">{c.page_views_30d || 0}</td>
                                        <td className="px-4 py-3">{c.pending_activation_count || 0}</td>
                                        <td className="px-4 py-3 text-xs text-gray-500">{c.last_activity_at ? new Date(c.last_activity_at).toLocaleDateString('fr-FR') : 'Aucune activité'}</td>
                                        <td className="px-4 py-3">
                                            {c.subscriptions?.[0]?.plan ? (
                                                <span className="text-sm">{c.subscriptions[0].plan.name}</span>
                                            ) : (
                                                <span className="text-sm text-gray-400">Aucun</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <span className={`rounded px-2 py-1 text-xs ${c.is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}`}>
                                                {c.is_active ? 'Active' : 'Suspendue'}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 space-x-2">
                                            <Link href={`/super-admin/companies/${c.id}/edit`} className="crud-action-button">Éditer</Link>
                                            <button onClick={() => toggleActive(c)} className={c.is_active ? 'text-orange-600' : 'text-green-600'}>
                                                {c.is_active ? 'Suspendre' : 'Réactiver'}
                                            </button>
                                            <button onClick={() => deleteCompany(c)} className="text-red-600 hover:underline">Supprimer</button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <KanbanBoard
                        data={companies.data}
                        rowKey={(c: any) => c.id}
                        groupBy={(c: any) => (c.is_active ? 'active' : 'suspended')}
                        columns={[
                            { key: 'active', label: 'Actives', colorClass: 'bg-green-100 text-green-800' },
                            { key: 'suspended', label: 'Suspendues', colorClass: 'bg-red-100 text-red-800' },
                        ]}
                        emptyMessage="Aucune entreprise"
                        renderCard={(c: any) => (
                            <div className="rounded-lg border border-gray-200 bg-white p-3 shadow-sm">
                                <Link href={`/super-admin/companies/${c.id}`} className="font-medium text-blue-600 hover:underline">{c.name}</Link>
                                <div className="mt-1 text-xs text-gray-500">
                                    {c.currency} · {c.users_count || 0} utilisateur(s) · {c.employees_count || 0} employé(s)
                                </div>
                                <div className="mt-1 text-xs text-gray-500">
                                    {c.active_users_30d || 0} actif(s) · 30 j · {c.page_views_30d || 0} pages · {c.pending_activation_count || 0} invitation(s) en attente
                                </div>
                                <div className="mt-1 text-xs text-gray-500">
                                    {c.subscriptions?.[0]?.plan ? c.subscriptions[0].plan.name : 'Aucun abonnement'}
                                </div>
                                <div className="mt-3 flex gap-3 border-t border-gray-100 pt-2 text-xs">
                                    <Link href={`/super-admin/companies/${c.id}/edit`} className="crud-action-button">Éditer</Link>
                                    <button onClick={() => toggleActive(c)} className={c.is_active ? 'text-orange-600' : 'text-green-600'}>
                                        {c.is_active ? 'Suspendre' : 'Réactiver'}
                                    </button>
                                    <button onClick={() => deleteCompany(c)} className="text-red-600 hover:underline">Supprimer</button>
                                </div>
                            </div>
                        )}
                    />
                )}
            </div>
        </ErpLayout>
    );
}
