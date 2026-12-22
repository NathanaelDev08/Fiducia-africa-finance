import { Head, router } from '@inertiajs/react';
import { Building2 } from 'lucide-react';

interface CompanyOption { id: number; name: string; }

export default function Select({ companies }: { companies: CompanyOption[] }) {
    return (
        <div className="min-h-screen bg-slate-50 px-4 py-12">
            <Head title="Choisir une société" />
            <main className="mx-auto max-w-3xl">
                <p className="text-sm font-semibold uppercase tracking-widest text-brand-navy">Fiducia Africa</p>
                <h1 className="mt-2 text-3xl font-bold text-slate-900">Choisissez une société</h1>
                <p className="mt-2 text-slate-600">Chaque espace de travail est isolé. Sélectionnez explicitement la société à ouvrir.</p>
                <div className="mt-8 grid gap-3 sm:grid-cols-2">
                    {companies.map((company) => (
                        <button
                            key={company.id}
                            type="button"
                            onClick={() => router.post('/auth/switch-company', { company_id: company.id })}
                            className="flex items-center gap-4 rounded-xl border border-slate-200 bg-white p-5 text-left shadow-sm transition hover:border-brand-navy hover:shadow"
                        >
                            <span className="rounded-lg bg-brand-navy/10 p-3 text-brand-navy"><Building2 aria-hidden="true" className="h-6 w-6" /></span>
                            <span className="font-semibold text-slate-900">{company.name}</span>
                        </button>
                    ))}
                </div>
                {companies.length === 0 && <p className="mt-8 rounded-lg border bg-white p-5 text-slate-600">Aucune société ne vous est actuellement attribuée.</p>}
            </main>
        </div>
    );
}
