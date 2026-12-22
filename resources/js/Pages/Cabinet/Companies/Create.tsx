import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Building2 } from 'lucide-react';

interface CabinetOption { id: number; name: string; }
interface ModuleOption { code: string; name: string; }
interface ModulePermission { can_view: boolean; can_create: boolean; can_edit: boolean; can_delete: boolean; }
interface CompanyForm {
    name: string;
    cabinet_id: string;
    management_mode: 'CABINET_MANAGED' | 'HYBRID';
    email: string;
    phone: string;
    address: string;
    admin_name: string;
    admin_email: string;
    admin_password: string;
    admin_password_confirmation: string;
    permissions: {
        company: { manage_company: boolean; manage_members: boolean };
        modules: Record<string, ModulePermission>;
    };
}

export default function Create({ cabinets, modules }: { cabinets: CabinetOption[]; modules: ModuleOption[] }) {
    const form = useForm<CompanyForm>({
        name: '',
        cabinet_id: cabinets[0] ? String(cabinets[0].id) : '',
        management_mode: 'CABINET_MANAGED',
        email: '',
        phone: '',
        address: '',
        admin_name: '',
        admin_email: '',
        admin_password: '',
        admin_password_confirmation: '',
        permissions: {
            company: { manage_company: true, manage_members: true },
            modules: Object.fromEntries(modules.map((module) => [module.code, {
                can_view: true,
                can_create: true,
                can_edit: true,
                can_delete: true,
            }])),
        },
    });

    const toggleModulePermission = (code: string, key: keyof ModulePermission) => {
        const existing = form.data.permissions.modules[code] ?? {
            can_view: false, can_create: false, can_edit: false, can_delete: false,
        };
        const nextPermission = { ...existing, [key]: !existing[key] };
        if (key === 'can_view' && !nextPermission.can_view) {
            nextPermission.can_create = false;
            nextPermission.can_edit = false;
            nextPermission.can_delete = false;
        }
        form.setData('permissions', {
            ...form.data.permissions,
            modules: { ...form.data.permissions.modules, [code]: nextPermission },
        });
    };

    const changeManagementMode = (mode: CompanyForm['management_mode']) => {
        form.setData('management_mode', mode);
        form.setData('permissions', mode === 'CABINET_MANAGED'
            ? {
                company: { manage_company: true, manage_members: true },
                modules: Object.fromEntries(modules.map((module) => [module.code, {
                    can_view: true, can_create: true, can_edit: true, can_delete: true,
                }])),
            }
            : {
                company: { manage_company: false, manage_members: false },
                modules: Object.fromEntries(modules.map((module) => [module.code, {
                    can_view: true, can_create: false, can_edit: false, can_delete: false,
                }])),
            });
    };

    return (
        <ErpLayout>
            <Head title="Créer une société — Espace cabinet" />
            <main className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6 lg:px-8">
                <Link href={route('cabinet.dashboard')} className="inline-flex items-center gap-2 text-sm font-medium text-brand-navy hover:underline dark:text-brand-gold-light">
                    <ArrowLeft aria-hidden="true" size={16} /> Retour à l’espace cabinet
                </Link>
                <header className="mt-5 flex items-start gap-4">
                    <span className="hidden rounded-2xl bg-brand-navy p-3 text-white sm:inline-flex"><Building2 aria-hidden="true" size={25} /></span>
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight text-slate-900 dark:text-white">Créer une société cliente</h1>
                        <p className="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">Un compte administrateur principal sera créé pour l’entreprise. Son mot de passe pourra être copié depuis l’espace cabinet.</p>
                    </div>
                </header>

                <form onSubmit={(event) => {
                    event.preventDefault();
                    form.post(route('tenant.companies.create'), {
                        onSuccess: () => form.reset('admin_password', 'admin_password_confirmation'),
                    });
                }} className="mt-7 space-y-6">
                    <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-6">
                        <h2 className="text-lg font-semibold text-slate-900 dark:text-white">Informations de la société</h2>
                        <Field label="Nom de la société" error={form.errors.name}>
                            <input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} required maxLength={255} autoComplete="organization" className={inputClass} />
                        </Field>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Cabinet responsable" error={form.errors.cabinet_id}>
                                <select value={form.data.cabinet_id} onChange={(event) => form.setData('cabinet_id', event.target.value)} required className={inputClass}>
                                    {cabinets.map((cabinet) => <option key={cabinet.id} value={cabinet.id}>{cabinet.name}</option>)}
                                </select>
                            </Field>
                            <Field label="Mode de gestion" error={form.errors.management_mode}>
                                <select value={form.data.management_mode} onChange={(event) => changeManagementMode(event.target.value as CompanyForm['management_mode'])} className={inputClass}>
                                    <option value="CABINET_MANAGED">Gérée par le cabinet</option>
                                    <option value="HYBRID">Hybride — droits personnalisés</option>
                                </select>
                            </Field>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Adresse e-mail de la société" error={form.errors.email}>
                                <input type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} autoComplete="email" className={inputClass} />
                            </Field>
                            <Field label="Téléphone" error={form.errors.phone}>
                                <input value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} autoComplete="tel" className={inputClass} />
                            </Field>
                        </div>
                        <Field label="Adresse" error={form.errors.address}>
                            <textarea value={form.data.address} onChange={(event) => form.setData('address', event.target.value)} rows={2} className={inputClass} />
                        </Field>
                    </section>

                    {form.data.management_mode === 'HYBRID' && (
                        <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-6">
                            <div>
                                <h2 className="text-lg font-semibold text-slate-900 dark:text-white">Permissions explicites du cabinet</h2>
                                <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">Les permissions non cochées restent refusées. Elles pourront être révoquées par le super-administrateur.</p>
                            </div>
                            <div className="flex flex-wrap gap-4">
                                <label className="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                                    <input type="checkbox" checked={form.data.permissions.company.manage_company} onChange={() => form.setData('permissions', { ...form.data.permissions, company: { ...form.data.permissions.company, manage_company: !form.data.permissions.company.manage_company } })} />
                                    Gérer les informations et l’archivage
                                </label>
                                <label className="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                                    <input type="checkbox" checked={form.data.permissions.company.manage_members} onChange={() => form.setData('permissions', { ...form.data.permissions, company: { ...form.data.permissions.company, manage_members: !form.data.permissions.company.manage_members } })} />
                                    Gérer les utilisateurs
                                </label>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[36rem] text-left text-sm">
                                    <thead><tr className="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-gray-700 dark:text-slate-400"><th className="py-2 pr-3">Module</th><th className="px-2 py-2">Voir</th><th className="px-2 py-2">Créer</th><th className="px-2 py-2">Modifier</th><th className="px-2 py-2">Supprimer</th></tr></thead>
                                    <tbody>
                                        {modules.map((module) => {
                                            const permissions = form.data.permissions.modules[module.code];
                                            return (
                                                <tr key={module.code} className="border-b border-slate-100 last:border-0 dark:border-gray-700">
                                                    <th scope="row" className="py-2.5 pr-3 font-medium text-slate-800 dark:text-slate-200">{module.name}</th>
                                                    {(['can_view', 'can_create', 'can_edit', 'can_delete'] as const).map((key) => (
                                                        <td key={key} className="px-2 py-2.5"><input type="checkbox" checked={permissions?.[key] ?? false} disabled={key !== 'can_view' && !permissions?.can_view} aria-label={`${module.name} — ${key}`} onChange={() => toggleModulePermission(module.code, key)} /></td>
                                                    ))}
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                            {form.errors.permissions && <p className="text-sm text-red-600">{form.errors.permissions}</p>}
                        </section>
                    )}

                    <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-6">
                        <div>
                            <h2 className="text-lg font-semibold text-slate-900 dark:text-white">Administrateur principal</h2>
                            <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">Ces identifiants seront affichés une seule fois après la création pour les transmettre au client.</p>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Nom complet" error={form.errors.admin_name}>
                                <input value={form.data.admin_name} onChange={(event) => form.setData('admin_name', event.target.value)} required maxLength={255} autoComplete="name" className={inputClass} />
                            </Field>
                            <Field label="Adresse e-mail de connexion" error={form.errors.admin_email}>
                                <input type="email" value={form.data.admin_email} onChange={(event) => form.setData('admin_email', event.target.value)} required autoComplete="email" className={inputClass} />
                            </Field>
                            <Field label="Mot de passe temporaire" error={form.errors.admin_password}>
                                <input type="password" value={form.data.admin_password} onChange={(event) => form.setData('admin_password', event.target.value)} required minLength={8} autoComplete="new-password" className={inputClass} />
                            </Field>
                            <Field label="Confirmer le mot de passe" error={form.errors.admin_password_confirmation}>
                                <input type="password" value={form.data.admin_password_confirmation} onChange={(event) => form.setData('admin_password_confirmation', event.target.value)} required minLength={8} autoComplete="new-password" className={inputClass} />
                            </Field>
                        </div>
                    </section>

                    <div className="flex flex-wrap justify-end gap-3">
                        <Link href={route('cabinet.dashboard')} className="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-gray-600 dark:text-slate-200 dark:hover:bg-gray-800">Annuler</Link>
                        <button type="submit" disabled={form.processing || !cabinets.length} className="inline-flex min-h-11 items-center rounded-xl bg-brand-navy px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-navy/90 disabled:cursor-not-allowed disabled:opacity-50">
                            {form.processing ? 'Création…' : 'Créer la société et son administrateur'}
                        </button>
                    </div>
                </form>
            </main>
        </ErpLayout>
    );
}

const inputClass = 'mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15 dark:border-gray-600 dark:bg-gray-900 dark:text-white';

function Field({ label, error, children }: { label: string; error?: string; children: React.ReactNode }) {
    return (
        <label className="block text-sm font-medium text-slate-700 dark:text-slate-200">
            {label}
            {children}
            {error && <span className="mt-1 block text-sm font-normal text-red-600">{error}</span>}
        </label>
    );
}
