import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

interface CompanyData {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    tax_regime: string;
    currency: string;
    timezone: string;
    archived: boolean;
}

export default function Edit({ company }: { company: CompanyData }) {
    const form = useForm({
        name: company.name,
        email: company.email ?? '',
        phone: company.phone ?? '',
        address: company.address ?? '',
        tax_regime: company.tax_regime,
        currency: company.currency,
        timezone: company.timezone,
    });

    return (
        <ErpLayout>
            <Head title={`Modifier ${company.name}`} />
            <main className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
                <Link href={route('cabinet.dashboard')} className="inline-flex items-center gap-2 text-sm font-medium text-brand-navy hover:underline dark:text-brand-gold-light">
                    <ArrowLeft aria-hidden="true" size={16} /> Retour à l’espace cabinet
                </Link>
                <header className="mt-5">
                    <h1 className="text-3xl font-bold tracking-tight text-slate-900 dark:text-white">Modifier la société</h1>
                    <p className="mt-2 text-sm text-slate-600 dark:text-slate-300">{company.name} · les données comptables ne sont pas modifiées par ce formulaire.</p>
                </header>

                <form onSubmit={(event) => {
                    event.preventDefault();
                    form.put(route('cabinet.companies.update', company.id));
                }} className="mt-7 space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-6">
                    <Field label="Nom de la société" error={form.errors.name}>
                        <input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} required maxLength={255} className={inputClass} />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="E-mail" error={form.errors.email}>
                            <input type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} className={inputClass} />
                        </Field>
                        <Field label="Téléphone" error={form.errors.phone}>
                            <input value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} className={inputClass} />
                        </Field>
                    </div>
                    <Field label="Adresse" error={form.errors.address}>
                        <textarea value={form.data.address} onChange={(event) => form.setData('address', event.target.value)} rows={3} className={inputClass} />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Régime fiscal" error={form.errors.tax_regime}>
                            <select value={form.data.tax_regime} onChange={(event) => form.setData('tax_regime', event.target.value)} className={inputClass}>
                                <option value="tce">TCE</option>
                                <option value="tee">TEE</option>
                                <option value="micro_entreprise">Micro-entreprise</option>
                                <option value="reel_simplifie">Réel simplifié</option>
                                <option value="reel_normal">Réel normal</option>
                            </select>
                        </Field>
                        <Field label="Devise" error={form.errors.currency}>
                            <select value={form.data.currency} onChange={(event) => form.setData('currency', event.target.value)} className={inputClass}>
                                <option value="XOF">XOF</option><option value="EUR">EUR</option><option value="USD">USD</option><option value="GBP">GBP</option>
                            </select>
                        </Field>
                        <Field label="Fuseau horaire" error={form.errors.timezone}>
                            <input value={form.data.timezone} onChange={(event) => form.setData('timezone', event.target.value)} required maxLength={100} className={inputClass} />
                        </Field>
                    </div>
                    <div className="flex flex-wrap justify-end gap-3 pt-2">
                        <Link href={route('cabinet.dashboard')} className="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-gray-600 dark:text-slate-200 dark:hover:bg-gray-700">Annuler</Link>
                        <button type="submit" disabled={form.processing} className="inline-flex min-h-11 items-center rounded-xl bg-brand-navy px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-navy/90 disabled:opacity-50">
                            {form.processing ? 'Enregistrement…' : 'Enregistrer'}
                        </button>
                    </div>
                </form>
            </main>
        </ErpLayout>
    );
}

const inputClass = 'mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15 dark:border-gray-600 dark:bg-gray-900 dark:text-white';

function Field({ label, error, children }: { label: string; error?: string; children: React.ReactNode }) {
    return <label className="block text-sm font-medium text-slate-700 dark:text-slate-200">{label}{children}{error && <span className="mt-1 block text-sm font-normal text-red-600">{error}</span>}</label>;
}
