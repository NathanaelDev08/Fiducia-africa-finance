import ErpLayout from '@/Layouts/ErpLayout';
import SummaryCard from '@/Components/SummaryCard';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Building2, Check, Clipboard, Plus, Search, ShieldCheck, UserPlus, Users, X } from 'lucide-react';
import { useState } from 'react';

interface CabinetMember {
    id: number;
    name: string;
    email: string;
    pivot?: { role: string };
}

interface Cabinet {
    id: number;
    name: string;
    company_id: number | null;
    companies_count: number;
    users: CabinetMember[];
}

interface UserOption {
    id: number;
    name: string;
    email: string;
    type: string;
}

interface PageFlash {
    flash?: { success?: string; error?: string; access_message?: string };
}

const roleLabels: Record<string, string> = {
    owner: 'Propriétaire',
    admin: 'Administrateur',
    member: 'Membre',
};

export default function Index({ cabinets, users }: { cabinets: Cabinet[]; users: UserOption[] }) {
    const { flash } = usePage().props as PageFlash;
    const [search, setSearch] = useState('');
    const createForm = useForm({
        name: '',
        admin_name: '',
        admin_email: '',
        admin_password: '',
        admin_password_confirmation: '',
    });
    const [copyState, setCopyState] = useState<'idle' | 'copied' | 'error'>('idle');

    const copyAccessMessage = async (message: string) => {
        if (!navigator.clipboard?.writeText) {
            setCopyState('error');
            return;
        }
        try {
            await navigator.clipboard.writeText(message);
            setCopyState('copied');
        } catch (error) {
            if (error instanceof DOMException) {
                setCopyState('error');
                return;
            }
            throw error;
        }
    };

    const filteredCabinets = cabinets.filter((cabinet) => {
        const query = search.trim().toLocaleLowerCase('fr');
        return !query
            || cabinet.name.toLocaleLowerCase('fr').includes(query)
            || cabinet.users.some((user) => `${user.name} ${user.email}`.toLocaleLowerCase('fr').includes(query));
    });
    const companyCount = cabinets.reduce((total, cabinet) => total + cabinet.companies_count, 0);
    const memberCount = cabinets.reduce((total, cabinet) => total + cabinet.users.length, 0);

    return (
        <ErpLayout>
            <Head title="Cabinets — Super Admin" />
            <div className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
                <Link
                    href="/super-admin/companies"
                    className="inline-flex items-center gap-2 text-sm font-medium text-brand-navy transition hover:text-brand-navy/75 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy dark:text-brand-gold-light"
                >
                    <ArrowLeft aria-hidden="true" size={16} />
                    Retour aux entreprises
                </Link>

                <header className="mt-5 flex flex-wrap items-start justify-between gap-4">
                    <div className="flex items-start gap-4">
                        <span className="hidden rounded-2xl bg-brand-navy p-3 text-white shadow-sm sm:inline-flex">
                            <Building2 aria-hidden="true" size={26} />
                        </span>
                        <div>
                            <p className="text-sm font-semibold uppercase tracking-wide text-brand-navy dark:text-brand-gold-light">
                                Administration
                            </p>
                            <h1 className="mt-1 text-3xl font-bold tracking-tight text-slate-900 dark:text-white">Cabinets</h1>
                            <p className="mt-2 max-w-2xl text-sm leading-6 text-slate-600 dark:text-slate-300">
                                Organisez les équipes de cabinet et gérez leurs rattachements aux sociétés.
                            </p>
                        </div>
                    </div>
                </header>

                {flash?.success && (
                    <p role="status" className="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">
                        {flash.success}
                    </p>
                )}
                {flash?.error && (
                    <p role="alert" className="mt-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
                        {flash.error}
                    </p>
                )}
                {flash?.access_message && (
                    <section className="mt-6 rounded-2xl border border-brand-navy/15 bg-brand-navy/[0.03] p-5 dark:border-brand-gold/20 dark:bg-brand-gold/5">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <h2 className="font-semibold text-slate-900 dark:text-white">Accès du propriétaire du cabinet</h2>
                                <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">Copiez ce message pour le transmettre au responsable du cabinet.</p>
                            </div>
                            <button type="button" onClick={() => copyAccessMessage(flash.access_message!)} className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-brand-navy px-4 py-2 text-sm font-semibold text-white hover:bg-brand-navy/90">
                                {copyState === 'copied' ? <Check aria-hidden="true" size={16} /> : <Clipboard aria-hidden="true" size={16} />}
                                {copyState === 'copied' ? 'Copié' : 'Copier les accès'}
                            </button>
                        </div>
                        <pre className="mt-4 whitespace-pre-wrap break-words rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-700 dark:border-gray-700 dark:bg-gray-900 dark:text-slate-200">{flash.access_message}</pre>
                        {copyState === 'error' && <p role="alert" className="mt-2 text-sm text-red-700 dark:text-red-300">La copie automatique est indisponible. Sélectionnez le texte et copiez-le manuellement.</p>}
                    </section>
                )}

                <div className="mt-7 grid gap-4 sm:grid-cols-3">
                    <SummaryCard label="Cabinets actifs" value={cabinets.length} detail="structures configurées" icon={Building2} />
                    <SummaryCard label="Sociétés rattachées" value={companyCount} detail="sur l’ensemble des cabinets" icon={ShieldCheck} />
                    <SummaryCard label="Membres de cabinet" value={memberCount} detail="accès actifs" icon={Users} />
                </div>

                <section className="mt-7 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <div className="flex flex-col gap-4 bg-gradient-to-r from-brand-navy to-slate-700 p-5 text-white sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div className="flex items-start gap-3">
                            <span className="mt-0.5 rounded-xl bg-white/10 p-2.5">
                                <Plus aria-hidden="true" size={20} />
                            </span>
                            <div>
                                <h2 className="font-semibold">Créer un cabinet</h2>
                                <p className="mt-1 text-sm text-white/75">Un espace comptable privé et un compte propriétaire seront créés pour ce cabinet.</p>
                            </div>
                        </div>
                    </div>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            createForm.post('/super-admin/cabinets', {
                                onSuccess: () => createForm.reset('admin_password', 'admin_password_confirmation'),
                            });
                        }}
                        className="grid gap-4 p-5 sm:grid-cols-2 sm:px-6"
                    >
                        <label htmlFor="cabinet-name" className="text-sm font-medium text-slate-700 dark:text-slate-200">
                            Nom du cabinet
                            <input
                                id="cabinet-name"
                                value={createForm.data.name}
                                onChange={(event) => createForm.setData('name', event.target.value)}
                                required
                                maxLength={255}
                                autoComplete="organization"
                                placeholder="Ex. Cabinet comptable Abidjan"
                                aria-invalid={Boolean(createForm.errors.name)}
                                aria-describedby={createForm.errors.name ? 'cabinet-name-error' : undefined}
                                className="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                            />
                            {createForm.errors.name && <span id="cabinet-name-error" className="mt-1 block text-sm text-red-600">{createForm.errors.name}</span>}
                        </label>
                        <label className="text-sm font-medium text-slate-700 dark:text-slate-200">
                            Nom du propriétaire
                            <input value={createForm.data.admin_name} onChange={(event) => createForm.setData('admin_name', event.target.value)} required maxLength={255} autoComplete="name" className="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15 dark:border-gray-600 dark:bg-gray-900 dark:text-white" />
                            {createForm.errors.admin_name && <span className="mt-1 block text-sm text-red-600">{createForm.errors.admin_name}</span>}
                        </label>
                        <label className="text-sm font-medium text-slate-700 dark:text-slate-200">
                            E-mail de connexion du propriétaire
                            <input type="email" value={createForm.data.admin_email} onChange={(event) => createForm.setData('admin_email', event.target.value)} required autoComplete="email" className="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15 dark:border-gray-600 dark:bg-gray-900 dark:text-white" />
                            {createForm.errors.admin_email && <span className="mt-1 block text-sm text-red-600">{createForm.errors.admin_email}</span>}
                        </label>
                        <label className="text-sm font-medium text-slate-700 dark:text-slate-200">
                            Mot de passe temporaire
                            <input type="password" value={createForm.data.admin_password} onChange={(event) => createForm.setData('admin_password', event.target.value)} required minLength={8} autoComplete="new-password" className="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15 dark:border-gray-600 dark:bg-gray-900 dark:text-white" />
                            {createForm.errors.admin_password && <span className="mt-1 block text-sm text-red-600">{createForm.errors.admin_password}</span>}
                        </label>
                        <label className="text-sm font-medium text-slate-700 dark:text-slate-200">
                            Confirmer le mot de passe
                            <input type="password" value={createForm.data.admin_password_confirmation} onChange={(event) => createForm.setData('admin_password_confirmation', event.target.value)} required minLength={8} autoComplete="new-password" className="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15 dark:border-gray-600 dark:bg-gray-900 dark:text-white" />
                            {createForm.errors.admin_password_confirmation && <span className="mt-1 block text-sm text-red-600">{createForm.errors.admin_password_confirmation}</span>}
                        </label>
                        <div className="sm:col-span-2 sm:text-right">
                            <button type="submit" disabled={createForm.processing || !createForm.data.name.trim() || !createForm.data.admin_name.trim() || !createForm.data.admin_email.trim() || !createForm.data.admin_password} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand-navy px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-navy/90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy disabled:cursor-not-allowed disabled:opacity-50">
                                <Plus aria-hidden="true" size={17} />
                                {createForm.processing ? 'Création…' : 'Créer le cabinet et son espace'}
                            </button>
                        </div>
                    </form>
                </section>

                <section className="mt-9">
                    <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h2 className="text-xl font-semibold text-slate-900 dark:text-white">Cabinets configurés</h2>
                            <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                {cabinets.length} {cabinets.length > 1 ? 'cabinet(s)' : 'cabinet'}
                            </p>
                        </div>
                        {cabinets.length > 0 && (
                            <label className="relative block w-full sm:max-w-xs">
                                <span className="sr-only">Rechercher un cabinet ou un membre</span>
                                <Search aria-hidden="true" size={17} className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="search"
                                    value={search}
                                    onChange={(event) => setSearch(event.target.value)}
                                    placeholder="Rechercher un cabinet ou un membre"
                                    className="w-full rounded-xl border border-slate-300 bg-white py-2.5 pl-9 pr-3 text-sm shadow-sm outline-none transition placeholder:text-slate-400 focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15 dark:border-gray-600 dark:bg-gray-800 dark:text-white"
                                />
                            </label>
                        )}
                    </div>

                    <div className="space-y-4">
                        {filteredCabinets.map((cabinet) => (
                            <CabinetCard key={cabinet.id} cabinet={cabinet} users={users} />
                        ))}

                        {cabinets.length === 0 && (
                            <div className="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-10 text-center shadow-sm dark:border-gray-600 dark:bg-gray-800">
                                <span className="mx-auto inline-flex rounded-2xl bg-brand-navy/5 p-4 text-brand-navy dark:bg-brand-gold/10 dark:text-brand-gold-light">
                                    <Building2 aria-hidden="true" size={28} />
                                </span>
                                <h3 className="mt-4 text-base font-semibold text-slate-900 dark:text-white">Aucun cabinet pour le moment</h3>
                                <p className="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500 dark:text-slate-400">
                                    Créez un cabinet, puis ajoutez son responsable. Vous pourrez ensuite lui donner accès aux sociétés concernées.
                                </p>
                            </div>
                        )}

                        {cabinets.length > 0 && filteredCabinets.length === 0 && (
                            <div className="rounded-2xl border border-slate-200 bg-white px-6 py-8 text-center text-sm text-slate-500 dark:border-gray-700 dark:bg-gray-800 dark:text-slate-400">
                                Aucun cabinet ou membre ne correspond à « {search} ».
                            </div>
                        )}
                    </div>
                </section>
            </div>
        </ErpLayout>
    );
}

function CabinetCard({ cabinet, users }: { cabinet: Cabinet; users: UserOption[] }) {
    return (
        <article className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <header className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 px-5 py-4 dark:border-gray-700 sm:px-6">
                <div className="flex min-w-0 items-center gap-3">
                    <span className="shrink-0 rounded-xl bg-brand-navy/5 p-2.5 text-brand-navy dark:bg-brand-gold/10 dark:text-brand-gold-light">
                        <Building2 aria-hidden="true" size={20} />
                    </span>
                    <div className="min-w-0">
                        <h3 className="truncate font-semibold text-slate-900 dark:text-white">{cabinet.name}</h3>
                        <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Cabinet actif</p>
                    </div>
                </div>
                <div className="flex flex-wrap gap-2 text-xs font-medium">
                    <span className="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1.5 text-slate-700 dark:bg-gray-700 dark:text-slate-200">
                        <Building2 aria-hidden="true" size={14} />
                        {cabinet.companies_count} société(s)
                    </span>
                    <span className="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1.5 text-slate-700 dark:bg-gray-700 dark:text-slate-200">
                        <Users aria-hidden="true" size={14} />
                        {cabinet.users.length} membre(s)
                    </span>
                </div>
            </header>
            {!cabinet.company_id && (
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-amber-200 bg-amber-50 px-5 py-3 dark:border-amber-900 dark:bg-amber-950/30 sm:px-6">
                    <p className="text-sm text-amber-900 dark:text-amber-200">Cet ancien cabinet n’a pas encore son espace comptable privé.</p>
                    <button type="button" onClick={() => router.post(`/super-admin/cabinets/${cabinet.id}/initialize-workspace`, {}, { preserveScroll: true })} className="inline-flex min-h-9 items-center gap-2 rounded-lg bg-brand-navy px-3 py-2 text-sm font-semibold text-white hover:bg-brand-navy/90">
                        <Plus aria-hidden="true" size={15} /> Initialiser l’espace
                    </button>
                </div>
            )}

            <div className="grid gap-6 p-5 sm:p-6 lg:grid-cols-[minmax(0,1.1fr)_minmax(19rem,0.9fr)]">
                <section aria-labelledby={`cabinet-members-${cabinet.id}`}>
                    <div className="flex items-center justify-between gap-3">
                        <h4 id={`cabinet-members-${cabinet.id}`} className="text-sm font-semibold text-slate-900 dark:text-white">
                            Équipe du cabinet
                        </h4>
                        <span className="text-xs text-slate-500 dark:text-slate-400">Accès actif</span>
                    </div>
                    {cabinet.users.length > 0 ? (
                        <ul className="mt-3 space-y-2">
                            {cabinet.users.map((user) => (
                                <li key={user.id} className="flex items-center justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2.5 dark:border-gray-700">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-navy/10 text-xs font-semibold text-brand-navy dark:bg-brand-gold/10 dark:text-brand-gold-light">
                                            {user.name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toLocaleUpperCase('fr')}
                                        </span>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium text-slate-800 dark:text-slate-100">{user.name}</p>
                                            <p className="truncate text-xs text-slate-500 dark:text-slate-400">{user.email}</p>
                                        </div>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        <span className="hidden rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-600 dark:bg-gray-700 dark:text-slate-300 sm:inline-flex">
                                            {roleLabels[user.pivot?.role ?? ''] ?? 'Membre'}
                                        </span>
                                        <button
                                            type="button"
                                            aria-label={`Révoquer l'accès de ${user.name}`}
                                            title={`Révoquer l'accès de ${user.name}`}
                                            onClick={() => {
                                                if (window.confirm(`Révoquer l'accès cabinet de ${user.name} ?`)) {
                                                    router.delete(`/super-admin/cabinets/${cabinet.id}/members/${user.id}`, { preserveScroll: true });
                                                }
                                            }}
                                            className="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-red-50 hover:text-red-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600 dark:hover:bg-red-950/40"
                                        >
                                            <X aria-hidden="true" size={16} />
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="mt-3 rounded-xl border border-dashed border-slate-300 px-4 py-5 text-sm text-slate-500 dark:border-gray-600 dark:text-slate-400">
                            Aucun membre pour l’instant. Ajoutez un propriétaire ou un administrateur pour gérer ce cabinet.
                        </p>
                    )}
                </section>

                <section className="rounded-2xl bg-slate-50 p-4 dark:bg-gray-900/60" aria-labelledby={`cabinet-add-member-${cabinet.id}`}>
                    <div className="flex items-center gap-2">
                        <UserPlus aria-hidden="true" size={17} className="text-brand-navy dark:text-brand-gold-light" />
                        <h4 id={`cabinet-add-member-${cabinet.id}`} className="text-sm font-semibold text-slate-900 dark:text-white">
                            Ajouter un membre
                        </h4>
                    </div>
                    <p className="mt-1.5 text-xs leading-5 text-slate-500 dark:text-slate-400">
                        Les comptes avec une affiliation entreprise active ne peuvent pas être convertis en compte cabinet.
                    </p>
                    <CabinetMemberForm cabinet={cabinet} users={users} />
                </section>
            </div>
        </article>
    );
}

function CabinetMemberForm({ cabinet, users }: { cabinet: Cabinet; users: UserOption[] }) {
    const form = useForm({ user_id: '', role: 'member' });

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/super-admin/cabinets/${cabinet.id}/members`, { onSuccess: () => form.reset(), preserveScroll: true });
            }}
            className="mt-3 space-y-3"
        >
            <label className="block text-xs font-medium text-slate-700 dark:text-slate-200">
                Utilisateur
                <select
                    aria-label={`Utilisateur à ajouter à ${cabinet.name}`}
                    value={form.data.user_id}
                    onChange={(event) => form.setData('user_id', event.target.value)}
                    required
                    disabled={users.length === 0}
                    className="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 outline-none transition focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15 disabled:cursor-not-allowed disabled:bg-slate-100 dark:border-gray-600 dark:bg-gray-800 dark:text-white dark:disabled:bg-gray-800"
                >
                    <option value="">Choisir un utilisateur</option>
                    {users.map((user) => <option key={user.id} value={user.id}>{user.name} — {user.email}</option>)}
                </select>
                {form.errors.user_id && <span className="mt-1 block text-sm text-red-600">{form.errors.user_id}</span>}
                {users.length === 0 && <span className="mt-1 block text-xs text-slate-500 dark:text-slate-400">Aucun compte disponible pour le moment.</span>}
            </label>

            <label className="block text-xs font-medium text-slate-700 dark:text-slate-200">
                Rôle dans le cabinet
                <select
                    aria-label={`Rôle dans ${cabinet.name}`}
                    value={form.data.role}
                    onChange={(event) => form.setData('role', event.target.value)}
                    className="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 outline-none transition focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15 dark:border-gray-600 dark:bg-gray-800 dark:text-white"
                >
                    <option value="owner">Propriétaire</option>
                    <option value="admin">Administrateur</option>
                    <option value="member">Membre</option>
                </select>
                {form.errors.role && <span className="mt-1 block text-sm text-red-600">{form.errors.role}</span>}
            </label>

            <button
                type="submit"
                disabled={form.processing || users.length === 0 || !form.data.user_id}
                className="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-xl bg-brand-navy px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-navy/90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy disabled:cursor-not-allowed disabled:opacity-50"
            >
                <UserPlus aria-hidden="true" size={16} />
                {form.processing ? 'Ajout en cours…' : 'Ajouter au cabinet'}
            </button>
        </form>
    );
}
