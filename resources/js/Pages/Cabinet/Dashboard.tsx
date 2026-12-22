import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Archive, Building2, Check, Clipboard, ExternalLink, Plus, RotateCcw, Users } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { PageProps } from '@/types';
import { useState } from 'react';

interface CompanySummary {
    id: number;
    name: string;
    email: string | null;
    management_mode: string;
    status: 'active' | 'inactive' | 'archived';
    can_manage: boolean;
    can_manage_members: boolean;
    can_open: boolean;
}

interface CabinetSummary {
    id: number;
    name: string;
    role: string;
    can_create: boolean;
    own_company: { id: number; name: string; can_open: boolean } | null;
    companies: CompanySummary[];
    archived_companies: CompanySummary[];
}

interface DashboardProps {
    cabinets: CabinetSummary[];
    flash?: { success?: string; error?: string; access_message?: string };
}

export default function Dashboard({ cabinets }: DashboardProps) {
    const { flash } = usePage<PageProps & DashboardProps>().props;
    const [copyState, setCopyState] = useState<'idle' | 'copied' | 'error'>('idle');
    const companyCount = cabinets.reduce((count, cabinet) => count + cabinet.companies.length, 0);
    const archivedCount = cabinets.reduce((count, cabinet) => count + cabinet.archived_companies.length, 0);

    const copyAccessMessage = async () => {
        if (!flash?.access_message || !navigator.clipboard?.writeText) {
            setCopyState('error');
            return;
        }

        try {
            await navigator.clipboard.writeText(flash.access_message);
            setCopyState('copied');
        } catch (error) {
            if (error instanceof DOMException) {
                setCopyState('error');
                return;
            }
            throw error;
        }
    };

    return (
        <ErpLayout>
            <Head title="Espace cabinet" />
            <main className="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                <header className="flex flex-wrap items-start justify-between gap-5">
                    <div className="flex items-start gap-4">
                        <span className="hidden rounded-2xl bg-brand-navy p-3 text-white shadow-sm sm:inline-flex">
                            <Building2 aria-hidden="true" size={26} />
                        </span>
                        <div>
                            <p className="text-sm font-semibold uppercase tracking-wide text-brand-navy dark:text-brand-gold-light">Gestion multi-sociétés</p>
                            <h1 className="mt-1 text-3xl font-bold tracking-tight text-slate-900 dark:text-white">Espace cabinet</h1>
                            <p className="mt-2 max-w-2xl text-sm leading-6 text-slate-600 dark:text-slate-300">
                                Retrouvez votre propre comptabilité et les sociétés de vos mandats, sans mélanger leurs données.
                            </p>
                        </div>
                    </div>
                </header>

                {flash?.success && <p role="status" className="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">{flash.success}</p>}
                {flash?.error && <p role="alert" className="mt-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">{flash.error}</p>}

                {flash?.access_message && (
                    <section className="mt-6 rounded-2xl border border-brand-navy/15 bg-brand-navy/[0.03] p-5 dark:border-brand-gold/20 dark:bg-brand-gold/5" aria-labelledby="access-created-title">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <h2 id="access-created-title" className="font-semibold text-slate-900 dark:text-white">Accès administrateur principal créé</h2>
                                <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">Copiez ce message pour le transmettre de manière sécurisée à votre client.</p>
                            </div>
                            <button type="button" onClick={copyAccessMessage} className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-brand-navy px-4 py-2 text-sm font-semibold text-white hover:bg-brand-navy/90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy">
                                {copyState === 'copied' ? <Check aria-hidden="true" size={16} /> : <Clipboard aria-hidden="true" size={16} />}
                                {copyState === 'copied' ? 'Copié' : 'Copier les accès'}
                            </button>
                        </div>
                        <pre className="mt-4 whitespace-pre-wrap break-words rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-700 dark:border-gray-700 dark:bg-gray-900 dark:text-slate-200">{flash.access_message}</pre>
                        {copyState === 'error' && <p role="alert" className="mt-2 text-sm text-red-700 dark:text-red-300">La copie automatique est indisponible. Sélectionnez le texte et copiez-le manuellement.</p>}
                    </section>
                )}

                <section className="mt-7 grid gap-4 sm:grid-cols-3">
                    <SummaryCard icon={Building2} label="Sociétés gérées" value={companyCount} />
                    <SummaryCard icon={Archive} label="Sociétés archivées" value={archivedCount} />
                    <SummaryCard icon={Users} label="Cabinets accessibles" value={cabinets.length} />
                </section>

                <div className="mt-8 space-y-8">
                    {cabinets.map((cabinet) => (
                        <section key={cabinet.id} className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                            <header className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 px-5 py-4 dark:border-gray-700 sm:px-6">
                                <div>
                                    <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Cabinet</p>
                                    <h2 className="mt-1 text-xl font-semibold text-slate-900 dark:text-white">{cabinet.name}</h2>
                                </div>
                                {cabinet.can_create && (
                                    <Link href={route('cabinet.companies.create')} className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-brand-navy px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-navy/90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy">
                                        <Plus aria-hidden="true" size={17} />
                                        Créer une société
                                    </Link>
                                )}
                            </header>

                            <div className="space-y-7 p-5 sm:p-6">
                                <section aria-labelledby={`own-company-${cabinet.id}`}>
                                    <h3 id={`own-company-${cabinet.id}`} className="text-sm font-semibold text-slate-900 dark:text-white">Comptabilité de votre cabinet</h3>
                                    {cabinet.own_company ? (
                                        <div className="mt-3 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-brand-navy/15 bg-brand-navy/[0.03] p-4 dark:border-brand-gold/20 dark:bg-brand-gold/5">
                                            <div>
                                                <p className="font-medium text-slate-900 dark:text-white">{cabinet.own_company.name}</p>
                                                <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">Espace comptable privé du cabinet</p>
                                            </div>
                                            {cabinet.own_company.can_open && <SwitchCompanyButton companyId={cabinet.own_company.id} label="Ouvrir mon espace" />}
                                        </div>
                                    ) : (
                                        <p className="mt-3 rounded-xl border border-dashed border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                                            L’espace comptable propre à ce cabinet n’est pas encore initialisé. Contactez le super-administrateur.
                                        </p>
                                    )}
                                </section>

                                <section aria-labelledby={`managed-companies-${cabinet.id}`}>
                                    <div className="flex flex-wrap items-end justify-between gap-3">
                                        <div>
                                            <h3 id={`managed-companies-${cabinet.id}`} className="text-sm font-semibold text-slate-900 dark:text-white">Entreprises clientes</h3>
                                            <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">Accès limités aux sociétés liées à ce cabinet par un mandat actif.</p>
                                        </div>
                                        <span className="text-xs font-medium text-slate-500 dark:text-slate-400">{cabinet.companies.length} active(s)</span>
                                    </div>
                                    {cabinet.companies.length ? (
                                        <ul className="mt-3 grid gap-3 lg:grid-cols-2">
                                            {cabinet.companies.map((company) => (
                                                <CompanyCard key={company.id} company={company} />
                                            ))}
                                        </ul>
                                    ) : (
                                        <p className="mt-3 rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500 dark:border-gray-600 dark:text-slate-400">
                                            Aucune entreprise cliente accessible pour le moment.
                                        </p>
                                    )}
                                </section>

                                {cabinet.archived_companies.length > 0 && (
                                    <section aria-labelledby={`archived-companies-${cabinet.id}`}>
                                        <h3 id={`archived-companies-${cabinet.id}`} className="text-sm font-semibold text-slate-900 dark:text-white">Sociétés archivées</h3>
                                        <ul className="mt-3 grid gap-3 lg:grid-cols-2">
                                            {cabinet.archived_companies.map((company) => (
                                                <CompanyCard key={company.id} company={company} archived />
                                            ))}
                                        </ul>
                                    </section>
                                )}
                            </div>
                        </section>
                    ))}
                </div>
            </main>
        </ErpLayout>
    );
}

function SummaryCard({ icon: Icon, label, value }: { icon: LucideIcon; label: string; value: number }) {
    return (
        <div className="flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <span className="rounded-xl bg-brand-navy/5 p-3 text-brand-navy dark:bg-brand-gold/10 dark:text-brand-gold-light"><Icon aria-hidden="true" size={20} /></span>
            <div><p className="text-sm text-slate-500 dark:text-slate-400">{label}</p><p className="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{value}</p></div>
        </div>
    );
}

function CompanyCard({ company, archived = false }: { company: CompanySummary; archived?: boolean }) {
    return (
        <li className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 p-4 dark:border-gray-700 sm:flex-row sm:items-center">
            <div className="min-w-0">
                <p className="truncate font-medium text-slate-900 dark:text-white">{company.name}</p>
                <p className="mt-1 truncate text-sm text-slate-500 dark:text-slate-400">{company.email || 'Aucun courriel de contact'}</p>
                <p className="mt-2 text-xs text-slate-500 dark:text-slate-400">
                    {company.management_mode === 'HYBRID' ? 'Gestion hybride' : 'Gestion par le cabinet'}
                    {archived ? ' · Archivée' : company.status === 'inactive' ? ' · Suspendue' : ''}
                </p>
            </div>
            <div className="flex shrink-0 flex-wrap gap-2">
                {archived ? (
                    company.can_manage && (
                        <button type="button" onClick={() => router.post(route('cabinet.companies.restore', company.id), {}, { preserveScroll: true })} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-gray-600 dark:text-slate-200 dark:hover:bg-gray-700">
                            <RotateCcw aria-hidden="true" size={15} /> Restaurer
                        </button>
                    )
                ) : (
                    <>
                        {company.can_manage_members && company.can_open && <ManageUsersButton companyId={company.id} />}
                        {company.can_manage && <Link href={route('cabinet.companies.edit', company.id)} className="inline-flex min-h-9 items-center rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-gray-600 dark:text-slate-200 dark:hover:bg-gray-700">Modifier</Link>}
                        {company.can_open && <SwitchCompanyButton companyId={company.id} label="Ouvrir" />}
                        {company.can_manage && (
                            <button type="button" onClick={() => router.post(route('cabinet.companies.archive', company.id), {}, { preserveScroll: true, onBefore: () => window.confirm(`Archiver ${company.name} ? Les données seront conservées.`) })} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-red-200 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50 dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950/40">
                                <Archive aria-hidden="true" size={15} /> Archiver
                            </button>
                        )}
                    </>
                )}
            </div>
        </li>
    );
}

function SwitchCompanyButton({ companyId, label }: { companyId: number; label: string }) {
    return (
        <button type="button" onClick={() => router.post(route('tenant.company.switch'), { company_id: companyId })} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-brand-navy px-3 py-2 text-sm font-semibold text-white hover:bg-brand-navy/90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy">
            {label}<ExternalLink aria-hidden="true" size={15} />
        </button>
    );
}

function ManageUsersButton({ companyId }: { companyId: number }) {
    return (
        <button type="button" onClick={() => router.post(route('tenant.company.switch'), { company_id: companyId }, {
            onSuccess: () => router.visit(route('settings.index', { tab: 'user-management' })),
        })} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-gray-600 dark:text-slate-200 dark:hover:bg-gray-700">
            <Users aria-hidden="true" size={15} /> Utilisateurs
        </button>
    );
}
