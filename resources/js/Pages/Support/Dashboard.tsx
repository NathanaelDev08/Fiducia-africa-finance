import { FormEvent, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { decodePaginationLabel } from '@/lib/decodePaginationLabel';
import { Activity, Building2, Eye, ShieldCheck, Users } from 'lucide-react';
import SummaryCard from '@/Components/SummaryCard';
import FormSections from '@/Components/FormSections';

type Company = {
    id: number;
    name: string;
    currency: string;
    users_count: number;
    active_users_count: number;
    pending_activation_count: number;
    active_users_30d: number;
    page_views_30d: number;
    last_activity_at: string | null;
};

type SupportRequest = {
    id: number;
    company_id: number;
    company: { name: string };
    status: string;
    reason: string;
    approval_expires_at: string | null;
    expires_at: string | null;
};

const requestStatus: Record<string, string> = {
    pending: 'En attente d’approbation',
    approved: 'Approuvée',
    active: 'Session active',
    denied: 'Refusée',
    expired: 'Expirée',
    ended: 'Terminée',
    revoked: 'Révoquée',
};

export default function SupportDashboard({ companies, requests, metrics }: any) {
    const [selectedCompany, setSelectedCompany] = useState<number | null>(null);
    const form = useForm({ reason: '' });
    const { auth, flash } = usePage<any>().props;

    const submitRequest = (event: FormEvent, companyId: number) => {
        event.preventDefault();
        form.post(`/support/companies/${companyId}/requests`, {
            onSuccess: () => {
                setSelectedCompany(null);
                form.reset();
            },
        });
    };

    const requestFor = (companyId: number) => (requests as SupportRequest[]).find(
        (request) => request.company_id === companyId
            && ['pending', 'approved', 'active'].includes(request.status),
    );

    return (
        <div className="min-h-screen bg-slate-50">
            <Head title="Portail Support" />
            <header className="border-b bg-white">
                <div className="mx-auto flex max-w-7xl items-center justify-between px-4 py-4 sm:px-6">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wide text-blue-700">FIDUCIA AFRIC</p>
                        <h1 className="text-xl font-bold text-gray-900">Portail Support</h1>
                    </div>
                    <div className="flex items-center gap-4 text-sm">
                        <span className="hidden text-gray-600 sm:inline">{auth?.user?.name}</span>
                        <Link href="/logout" method="post" as="button" className="text-gray-600 hover:text-gray-900">Déconnexion</Link>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-7xl space-y-8 px-4 py-6 sm:px-6">
                {flash?.success && <div role="status" className="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800">{flash.success}</div>}
                {flash?.error && <div role="alert" className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{flash.error}</div>}
                <section className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <SummaryCard label="Entreprises" value={metrics.companies_total} detail={`${metrics.companies_active} actives`} icon={Building2} />
                    <SummaryCard label="Actives sur 30 jours" value={metrics.companies_active_30d} detail="entreprises avec activité" icon={Activity} />
                    <SummaryCard label="Utilisateurs actifs" value={metrics.active_users_30d} detail="sur les 30 derniers jours" icon={Users} />
                    <SummaryCard label="Pages consultées" value={metrics.page_views_30d} detail="sur les 30 derniers jours" icon={Eye} />
                </section>

                <section className="overflow-hidden rounded-xl bg-white shadow-sm">
                    <div className="flex items-center gap-3 border-b px-5 py-4">
                        <ShieldCheck className="h-5 w-5 text-blue-700" />
                        <div>
                            <h2 className="font-semibold text-gray-900">Entreprises utilisatrices</h2>
                            <p className="text-sm text-gray-500">Toute session d’assistance doit être demandée et approuvée par un administrateur du tenant.</p>
                        </div>
                    </div>
                    <div className="divide-y">
                        {(companies.data as Company[]).map((company) => {
                            const openRequest = requestFor(company.id);
                            return (
                                <article key={company.id} className="grid gap-4 px-5 py-4 lg:grid-cols-[1fr_auto]">
                                    <div className="min-w-0">
                                        <h3 className="font-semibold text-gray-900">{company.name}</h3>
                                        <div className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-xs text-gray-500">
                                            <span>{company.active_users_count}/{company.users_count} utilisateurs actifs</span>
                                            <span>{company.active_users_30d} actifs · 30 j</span>
                                            <span>{company.page_views_30d} pages · 30 j</span>
                                            <span>{company.pending_activation_count} invitations en attente</span>
                                            <span>Dernière activité : {company.last_activity_at ? new Date(company.last_activity_at).toLocaleString('fr-FR') : 'Aucune donnée'}</span>
                                        </div>
                                    </div>
                                    <div className="flex items-start gap-2">
                                        {openRequest?.status === 'approved' && (
                                            <button onClick={() => router.post(`/support/requests/${openRequest.id}/start`)} className="rounded-md bg-blue-900 px-3 py-2 text-sm text-white hover:bg-blue-800">
                                                Démarrer (4 h max.)
                                            </button>
                                        )}
                                        {openRequest?.status === 'active' && (
                                            <button onClick={() => router.post(`/support/requests/${openRequest.id}/resume`)} className="rounded-md bg-blue-900 px-3 py-2 text-sm text-white hover:bg-blue-800">
                                                Reprendre la session
                                            </button>
                                        )}
                                        {openRequest && openRequest.status !== 'approved' && openRequest.status !== 'active' && (
                                            <span className="rounded-full bg-amber-50 px-3 py-2 text-xs text-amber-800">{requestStatus[openRequest.status]}</span>
                                        )}
                                        {!openRequest && selectedCompany !== company.id && (
                                            <button onClick={() => setSelectedCompany(company.id)} className="rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                                Demander un accès
                                            </button>
                                        )}
                                    </div>
                                    {selectedCompany === company.id && !openRequest && (
                                        <FormSections sections={[{
                                            title: 'Demande d’accès',
                                            description: `Motif de l’intervention auprès de ${company.name}.`,
                                            content: (
                                        <form onSubmit={(event) => submitRequest(event, company.id)} className="space-y-2 lg:col-span-2">
                                            <label htmlFor={`reason-${company.id}`} className="block text-sm font-medium text-gray-700">Motif de l’intervention</label>
                                            <textarea
                                                id={`reason-${company.id}`}
                                                value={form.data.reason}
                                                onChange={(event) => form.setData('reason', event.target.value)}
                                                className="w-full rounded-md border-gray-300"
                                                rows={3}
                                                minLength={10}
                                                maxLength={1000}
                                                required
                                            />
                                            {form.errors.reason && <p className="text-sm text-red-600">{form.errors.reason}</p>}
                                            <div className="flex justify-end gap-2">
                                                <button type="button" onClick={() => setSelectedCompany(null)} className="rounded-md border px-3 py-2 text-sm">Annuler</button>
                                                <button disabled={form.processing} className="rounded-md bg-gray-900 px-3 py-2 text-sm text-white disabled:opacity-50">Envoyer la demande</button>
                                            </div>
                                        </form>
                                            ),
                                        }]} />
                                    )}
                                </article>
                            );
                        })}
                        {companies.data.length === 0 && <p className="px-5 py-8 text-center text-sm text-gray-500">Aucune entreprise active.</p>}
                    </div>
                    {companies.links && (
                        <nav aria-label="Pagination" className="flex flex-wrap gap-2 border-t px-5 py-4">
                            {companies.links.map((link: any, index: number) => (
                                <Link
                                    key={index}
                                    href={link.url || '#'}
                                    preserveScroll
                                    className={`rounded px-3 py-1 text-sm ${link.active ? 'bg-gray-900 text-white' : 'bg-gray-100 text-gray-700'} ${!link.url ? 'pointer-events-none opacity-50' : ''}`}
                                >
                                    {decodePaginationLabel(link.label)}
                                </Link>
                            ))}
                        </nav>
                    )}
                </section>

                <section className="overflow-hidden rounded-xl bg-white shadow-sm">
                    <h2 className="border-b px-5 py-4 font-semibold text-gray-900">Mes demandes d’assistance</h2>
                    <div className="divide-y">
                        {(requests as SupportRequest[]).map((request) => (
                            <div key={request.id} className="flex flex-wrap items-center justify-between gap-2 px-5 py-4">
                                <div>
                                    <div className="font-medium text-gray-900">{request.company.name}</div>
                                    <div className="text-sm text-gray-500">{request.reason}</div>
                                </div>
                                <div className="text-right text-sm">
                                    <div className="font-medium text-gray-700">{requestStatus[request.status] || request.status}</div>
                                    {request.expires_at && <div className="text-xs text-gray-500">Expire {new Date(request.expires_at).toLocaleString('fr-FR')}</div>}
                                    {request.approval_expires_at && request.status === 'approved' && <div className="text-xs text-gray-500">Approbation valable jusqu’au {new Date(request.approval_expires_at).toLocaleString('fr-FR')}</div>}
                                </div>
                            </div>
                        ))}
                        {requests.length === 0 && <p className="px-5 py-8 text-center text-sm text-gray-500">Aucune demande envoyée.</p>}
                    </div>
                </section>
            </main>
        </div>
    );
}
