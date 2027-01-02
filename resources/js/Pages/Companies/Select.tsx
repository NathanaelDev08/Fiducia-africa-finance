import CompanySelectCarousel from '@/Components/CompanySelectCarousel';
import { Head, router } from '@inertiajs/react';
import { ArrowRight, Building2, CheckCircle2, LogOut, Search, ShieldCheck } from 'lucide-react';
import { useMemo, useState } from 'react';

interface CompanyOption {
    id: number;
    name: string;
    currency?: string;
    role?: string;
    role_label?: string;
    is_cabinet?: boolean;
    is_active_session?: boolean;
}

interface Props {
    companies: CompanyOption[];
    activeCompanyId?: number | null;
    user?: {
        name: string;
        email: string;
    };
}

export default function Select({ companies, user }: Props) {
    const [search, setSearch] = useState('');
    const [openingId, setOpeningId] = useState<number | null>(null);

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return companies;
        return companies.filter(
            (c) =>
                c.name.toLowerCase().includes(q) ||
                (c.role_label && c.role_label.toLowerCase().includes(q)) ||
                (c.currency && c.currency.toLowerCase().includes(q)),
        );
    }, [companies, search]);

    const openCompany = (companyId: number) => {
        if (openingId !== null) return;
        setOpeningId(companyId);
        router.post(
            '/auth/switch-company',
            { company_id: companyId },
            {
                onError: () => setOpeningId(null),
                onFinish: () => setOpeningId(null),
            },
        );
    };

    return (
        <div className="min-h-screen bg-gradient-to-b from-slate-50 via-white to-slate-100 py-6 sm:py-8">
            <Head title="Choisir une société" />

            <main className="w-full px-4 sm:px-8 lg:px-12">
                {/* Barre supérieure */}
                <div className="mb-8 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 pb-4">
                    <div className="flex items-center gap-3">
                        <img
                            src="/images/logo.png"
                            alt="FIDUCIA AFRIC"
                            className="h-10 w-auto object-contain"
                            onError={(e) => { (e.target as HTMLImageElement).style.display = 'none'; }}
                        />
                        <div>
                            <p className="text-xs font-bold uppercase tracking-widest text-brand-navy">FIDUCIA AFRIC</p>
                            <p className="text-xs text-slate-500">Portail multi-sociétés sécurisé</p>
                        </div>
                    </div>

                    <div className="flex items-center gap-3">
                        {user && (
                            <div className="hidden text-right sm:block">
                                <p className="text-xs font-semibold text-slate-800">{user.name}</p>
                                <p className="text-[11px] text-slate-500">{user.email}</p>
                            </div>
                        )}
                        <button
                            type="button"
                            onClick={() => router.post('/logout')}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 shadow-sm transition hover:bg-slate-50"
                        >
                            <LogOut className="h-3.5 w-3.5" />
                            Déconnexion
                        </button>
                    </div>
                </div>

                {/* Grille principale : Sélecteur à gauche + Carrousel illustré à droite */}
                <div className="grid items-start gap-8 lg:grid-cols-12">
                    <div className="lg:col-span-7">
                        <div className="flex flex-wrap items-end justify-between gap-4">
                            <div>
                                <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                                    Choisissez une société
                                </h1>
                                <p className="mt-1.5 text-sm text-slate-600">
                                    Chaque espace de travail est strictement isolé. Sélectionnez la société à ouvrir.
                                </p>
                            </div>
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-brand-navy-light px-3 py-1 text-xs font-semibold text-brand-navy">
                                {companies.length} société{companies.length > 1 ? 's' : ''} accessible{companies.length > 1 ? 's' : ''}
                            </span>
                        </div>

                        {/* Barre de recherche */}
                        {companies.length > 2 && (
                            <div className="relative mt-5">
                                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="search"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Rechercher une société par nom, rôle ou devise..."
                                    className="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-10 pr-4 text-sm text-slate-800 shadow-sm placeholder:text-slate-400 focus:border-brand-navy focus:ring-brand-navy"
                                />
                            </div>
                        )}

                        {/* Grille des sociétés */}
                        <div className="mt-5 grid gap-3.5 sm:grid-cols-2">
                            {filtered.map((company) => {
                                const isOpening = openingId === company.id;
                                return (
                                    <button
                                        key={company.id}
                                        type="button"
                                        disabled={openingId !== null}
                                        onClick={() => openCompany(company.id)}
                                        className={`group flex items-center justify-between gap-3 rounded-xl border bg-white p-4 text-left shadow-sm transition-all duration-150 hover:-translate-y-0.5 hover:border-brand-navy hover:shadow-md disabled:cursor-wait disabled:opacity-70 ${
                                            company.is_active_session
                                                ? 'border-brand-navy/60 ring-1 ring-brand-navy/20'
                                                : 'border-slate-200'
                                        }`}
                                    >
                                        <div className="flex min-w-0 items-start gap-3.5">
                                            <span className="mt-0.5 flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-navy/10 text-brand-navy transition group-hover:bg-brand-navy group-hover:text-white">
                                                <Building2 aria-hidden="true" className="h-5 w-5" />
                                            </span>
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="text-sm font-semibold leading-snug text-slate-900">
                                                        {company.name}
                                                    </span>
                                                    {company.is_active_session && (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
                                                            <CheckCircle2 className="h-3 w-3" />
                                                            Active
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px]">
                                                    {company.role_label && (
                                                        <span
                                                            className={`rounded-md px-2 py-0.5 font-medium ${
                                                                company.is_cabinet
                                                                    ? 'bg-indigo-50 text-indigo-700'
                                                                    : 'bg-slate-100 text-slate-700'
                                                            }`}
                                                        >
                                                            {company.role_label}
                                                        </span>
                                                    )}
                                                    {company.currency && (
                                                        <span className="rounded-md bg-amber-50 px-2 py-0.5 font-mono font-medium text-amber-800">
                                                            {company.currency}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        </div>

                                        <span className="shrink-0 text-xs font-medium text-slate-400 transition group-hover:translate-x-0.5 group-hover:text-brand-navy">
                                            {isOpening ? (
                                                <span className="text-brand-navy">Ouverture...</span>
                                            ) : (
                                                <ArrowRight className="h-5 w-5" />
                                            )}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        {companies.length > 0 && filtered.length === 0 && (
                            <div className="mt-6 rounded-xl border border-slate-200 bg-white p-6 text-center text-sm text-slate-500">
                                Aucune société ne correspond à « {search} ».
                            </div>
                        )}

                        {companies.length === 0 && (
                            <div className="mt-8 rounded-xl border border-slate-200 bg-white p-6 text-center">
                                <p className="font-medium text-slate-800">Aucune société ne vous est actuellement attribuée.</p>
                                <p className="mt-1 text-xs text-slate-500">
                                    Contactez votre administrateur ou votre cabinet comptable pour obtenir un accès.
                                </p>
                            </div>
                        )}

                        <div className="mt-6 flex items-center gap-2 text-xs text-slate-500">
                            <ShieldCheck className="h-4 w-4 shrink-0 text-emerald-600" />
                            <span>Isolation multi-tenant stricte : comptabilité, paie, stocks et documents cloisonnés par société.</span>
                        </div>
                    </div>

                    {/* Carrousel illustré */}
                    <div className="lg:col-span-5">
                        <CompanySelectCarousel />
                    </div>
                </div>
            </main>
        </div>
    );
}
