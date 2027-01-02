import CompanySelectCarousel from '@/Components/CompanySelectCarousel';
import { PageProps } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BookOpen,
    Bot,
    Briefcase,
    Building2,
    Calculator,
    CheckCircle2,
    FileCheck2,
    Landmark,
    Lock,
    ShieldCheck,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';

export default function Welcome() {
    const { auth } = usePage<PageProps>().props;

    const modules = [
        {
            icon: BookOpen,
            title: 'Comptabilité Odoo v19 & SYSCOHADA',
            desc: 'Pièces comptables, journaux dédiés (VE, AC, BQ, CA, OD), lettrage 411/401, Bilan, Compte de résultat, TAFIRE, Grand livre, Balance générale, FEC et clôture d’exercice.',
            color: 'text-[#1a3a6a]',
            bg: 'bg-blue-50',
        },
        {
            icon: Wallet,
            title: 'Paie & RH (Côte d’Ivoire / UEMOA)',
            desc: 'Bulletins PDF conformes (ITS, CNPS, FDFP), pointage et heures supplémentaires, prêts/avances, soldes de tout compte, portail employé et comptabilisation OD automatique.',
            color: 'text-[#2d6a4f]',
            bg: 'bg-green-50',
        },
        {
            icon: Landmark,
            title: 'Fiscalité, DGI & Facturation FNE',
            desc: 'Suivi TVA, État 301, DISA, calendrier d’échéances fiscales/sociales, certification FNE avec QR code et suivi budgétaire en temps réel.',
            color: 'text-[#b8860b]',
            bg: 'bg-amber-50',
        },
        {
            icon: TrendingUp,
            title: 'Ventes, Achats, Stocks & Trésorerie',
            desc: 'Devis signables en ligne, portail client/fournisseur, inventaire mobile, rapprochement bancaire et prévisionnel de trésorerie dynamique à 30/60/90 jours.',
            color: 'text-purple-600',
            bg: 'bg-purple-50',
        },
        {
            icon: Briefcase,
            title: 'Cockpit Cabinet Comptable',
            desc: 'Vue consolidée multi-dossiers pour cabinets mandatés : alertes déclaratives, paies à comptabiliser et espace d’échange sécurisé Cabinet ↔ Client.',
            color: 'text-indigo-600',
            bg: 'bg-indigo-50',
        },
        {
            icon: Bot,
            title: 'Assistant IA & Scan OCR Factures',
            desc: 'Extraction OCR des factures fournisseurs, détection de doublons/anomalies et Assistant IA connecté aux données réelles de l’entreprise selon vos droits.',
            color: 'text-emerald-700',
            bg: 'bg-emerald-50',
        },
    ];

    const stats = [
        { value: 'SYSCOHADA', label: 'Référentiel comptable' },
        { value: 'CI / UEMOA', label: 'Paie, CNPS & ITS' },
        { value: 'FNE / DGI', label: 'Facturation & fiscalité' },
        { value: 'IA & OCR', label: 'Pilotage & automatisation' },
    ];

    const steps = [
        {
            icon: Building2,
            num: '01',
            title: 'Configurer la société',
            desc: 'Initialisez le plan comptable SYSCOHADA, les journaux (VE, AC, BQ, CA, OD), les taxes, les catégories d’actifs et les modes de paiement.',
        },
        {
            icon: Users,
            num: '02',
            title: 'Attribuer les accès par module',
            desc: 'Chaque collaborateur ou cabinet mandaté reçoit des droits granulaires (lecture, création, édition, suppression) par société.',
        },
        {
            icon: FileCheck2,
            num: '03',
            title: 'Piloter & éditer vos états',
            desc: 'Saisissez vos pièces par journal, générez les OD de paie, suivez votre trésorerie 30/60/90j et imprimez vos liasses SYSCOHADA.',
        },
    ];

    const avantages = [
        'Saisie comptable guidée par journal (factures, banque, caisse, OD) façon Odoo v19',
        'Éditions comptables complètes : Bilan SYSCOHADA, Compte de résultat, Grand livre, Balance et FEC',
        'Paie CI/UEMOA complète avec portail employé et génération directe des écritures OD',
        'Isolation multi-sociétés stricte avec sélection explicite de l’espace actif',
        'Notifications & alertes en direct (échéances fiscales, factures, contrats, stocks)',
        'Assistant IA et scan OCR respectant strictement les permissions de chaque utilisateur',
    ];

    return (
        <div className="min-h-screen bg-[#f7f8fb] text-gray-900">
            <Head title="FIDUCIA AFRIC — ERP Comptabilité SYSCOHADA, Paie & Fiscalité" />

            {/* ═══════════ HEADER STICKY ═══════════ */}
            <header className="sticky top-0 z-40 border-b border-white/10 bg-[#1a3a6a]/95 shadow-sm backdrop-blur">
                <div className="flex h-16 w-full items-center justify-between px-4 sm:px-8 lg:px-12">
                    <div className="flex items-center gap-2.5">
                        <img
                            src="/images/logo-white.png"
                            alt="FIDUCIA AFRIC"
                            className="h-10 w-auto object-contain"
                            onError={(e) => {
                                (e.target as HTMLImageElement).style.display = 'none';
                            }}
                        />
                        <div className="leading-tight">
                            <div className="text-lg font-extrabold tracking-wide">
                                <span className="text-white">FIDUCIA</span>{' '}
                                <span className="text-[#e6b422]">AFRIC</span>
                            </div>
                            <div className="text-xs uppercase tracking-[0.2em] text-blue-100/70">
                                Conseils &amp; Finances
                            </div>
                        </div>
                    </div>

                    <nav className="hidden items-center gap-6 text-sm font-medium text-blue-100/80 md:flex">
                        <a href="#modules" className="hover:text-white">Modules</a>
                        <a href="#apercu" className="hover:text-white">Aperçu système</a>
                        <a href="#etapes" className="hover:text-white">Fonctionnement</a>
                        <a href="#avantages" className="hover:text-white">Sécurité</a>
                    </nav>

                    <div className="flex items-center gap-2">
                        {auth.user ? (
                            <Link
                                href={route('dashboard')}
                                className="inline-flex items-center gap-2 rounded-lg bg-white px-4 py-2 text-sm font-semibold text-[#1a3a6a] shadow hover:bg-blue-50"
                            >
                                Tableau de bord <ArrowRight className="h-4 w-4" />
                            </Link>
                        ) : (
                            <Link
                                href={route('login')}
                                className="inline-flex items-center gap-2 rounded-lg bg-[#b8860b] px-4 py-2 text-sm font-semibold text-white shadow hover:bg-[#96690a]"
                            >
                                Connexion <ArrowRight className="h-4 w-4" />
                            </Link>
                        )}
                    </div>
                </div>
            </header>

            {/* ═══════════ HERO ═══════════ */}
            <section className="relative overflow-hidden bg-gradient-to-br from-[#1a3a6a] via-[#16305a] to-[#0f2242] text-white">
                <div className="absolute -right-24 -top-24 h-96 w-96 rounded-full bg-[#b8860b]/20 blur-3xl" />
                <div className="absolute -bottom-32 -left-24 h-96 w-96 rounded-full bg-[#2d6a4f]/20 blur-3xl" />

                <div className="relative grid w-full items-center gap-12 px-4 py-14 sm:px-8 lg:grid-cols-12 lg:px-12 lg:py-20">
                    <div className="lg:col-span-7">
                        <div className="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-4 py-1.5 text-xs font-semibold tracking-wide">
                            Côte d’Ivoire &amp; Zone UEMOA · ERP Comptable, Paie &amp; Gestion
                        </div>

                        <h1 className="mt-6 text-4xl font-extrabold leading-tight lg:text-5xl">
                            Toute la gestion comptable, sociale et fiscale de votre entreprise
                        </h1>

                        <p className="mt-5 max-w-2xl text-lg leading-relaxed text-blue-100/90">
                            Pilotez votre <strong>comptabilité SYSCOHADA</strong> (journaux dédiés façon Odoo v19), la{' '}
                            <strong>paie CI/UEMOA</strong>, la <strong>facturation FNE/DGI</strong>, la{' '}
                            <strong>trésorerie 30/60/90j</strong> et vos <strong>dossiers cabinet</strong> dans un espace unifié et sécurisé.
                        </p>

                        <div className="mt-8 flex flex-wrap gap-3">
                            {auth.user ? (
                                <Link
                                    href={route('dashboard')}
                                    className="inline-flex items-center gap-2 rounded-xl bg-[#b8860b] px-6 py-3 font-bold text-white shadow-lg hover:bg-[#96690a]"
                                >
                                    Accéder à mon espace <ArrowRight className="h-5 w-5" />
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={route('login')}
                                        className="inline-flex items-center gap-2 rounded-xl bg-[#b8860b] px-6 py-3 font-bold text-white shadow-lg hover:bg-[#96690a]"
                                    >
                                        Se connecter <ArrowRight className="h-5 w-5" />
                                    </Link>
                                    <a
                                        href="mailto:contact@fiducia-africa.com"
                                        className="inline-flex items-center gap-2 rounded-xl border border-white/25 bg-white/10 px-6 py-3 font-semibold hover:bg-white/20"
                                    >
                                        Demander un accès
                                    </a>
                                </>
                            )}
                        </div>

                        <div className="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm text-blue-100/85">
                            <span className="inline-flex items-center gap-1.5">
                                <Calculator className="h-4 w-4 text-[#e6b422]" /> Comptabilité SYSCOHADA &amp; FEC
                            </span>
                            <span className="inline-flex items-center gap-1.5">
                                <ShieldCheck className="h-4 w-4 text-[#7fc49b]" /> Paie CNPS, ITS &amp; État 301
                            </span>
                            <span className="inline-flex items-center gap-1.5">
                                <CheckCircle2 className="h-4 w-4 text-[#e6b422]" /> Multi-sociétés &amp; Assistant IA
                            </span>
                        </div>
                    </div>

                    <div className="hidden lg:col-span-5 lg:block">
                        <div className="ml-auto max-w-md rounded-2xl bg-white p-8 shadow-2xl">
                            <img
                                src="/images/branding.png"
                                alt="FIDUCIA AFRIC — Système de gestion intégré"
                                className="h-auto w-full object-contain"
                                onError={(e) => {
                                    (e.target as HTMLImageElement).style.display = 'none';
                                }}
                            />
                        </div>
                    </div>
                </div>

                {/* Barre de repères */}
                <div className="relative border-t border-white/10 bg-white/5">
                    <div className="grid w-full grid-cols-2 gap-6 px-4 py-6 text-center sm:px-8 md:grid-cols-4 lg:px-12">
                        {stats.map((s) => (
                            <div key={s.label}>
                                <div className="text-2xl font-extrabold text-[#e6b422] lg:text-3xl">{s.value}</div>
                                <div className="mt-1 text-xs text-blue-100/80 lg:text-sm">{s.label}</div>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* ═══════════ APERÇU INTERACTIF EN CARROUSEL ═══════════ */}
            <section id="apercu" className="w-full px-4 py-14 sm:px-8 lg:px-12 lg:py-16">
                <div className="grid items-center gap-10 lg:grid-cols-12">
                    <div className="lg:col-span-5">
                        <div className="text-xs font-bold uppercase tracking-[0.25em] text-[#b8860b]">
                            Logique métier intégrée
                        </div>
                        <h2 className="mt-3 text-3xl font-extrabold text-[#1a3a6a]">
                            Un ERP pensé pour les directions financières et les cabinets
                        </h2>
                        <p className="mt-4 text-sm leading-relaxed text-gray-600">
                            De la saisie de la pièce comptable dans son journal jusqu’à l’édition de la liasse SYSCOHADA,
                            en passant par la paie, la trésorerie prévisionnelle et le contrôle par l’Assistant IA,
                            chaque module communique nativement tout en respectant l’isolation stricte de chaque société.
                        </p>
                        <div className="mt-6 grid grid-cols-2 gap-3 text-xs">
                            <div className="rounded-xl border border-gray-200 bg-white p-3.5 shadow-sm">
                                <div className="font-bold text-[#1a3a6a]">Mode Grille &amp; Classique</div>
                                <div className="mt-1 text-gray-500">Navigation fluide adaptée aux équipes terrain et comptables.</div>
                            </div>
                            <div className="rounded-xl border border-gray-200 bg-white p-3.5 shadow-sm">
                                <div className="font-bold text-[#1a3a6a]">Portails externes</div>
                                <div className="mt-1 text-gray-500">Accès employé (bulletins/congés) et liens clients sécurisés.</div>
                            </div>
                        </div>
                    </div>
                    <div className="lg:col-span-7">
                        <CompanySelectCarousel />
                    </div>
                </div>
            </section>

            {/* ═══════════ MODULES ═══════════ */}
            <section id="modules" className="w-full px-4 py-12 sm:px-8 lg:px-12 lg:py-16">
                <div className="max-w-2xl">
                    <div className="text-xs font-bold uppercase tracking-[0.25em] text-[#b8860b]">
                        Suite complète
                    </div>
                    <h2 className="mt-3 text-3xl font-extrabold text-[#1a3a6a] lg:text-4xl">
                        Tous les modules de votre gestion réunis
                    </h2>
                    <p className="mt-3 text-gray-600">
                        Des outils conformes aux pratiques comptables, sociales et fiscales de Côte d’Ivoire et de l’espace UEMOA.
                    </p>
                </div>

                <div className="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    {modules.map((m) => {
                        const Icon = m.icon;
                        return (
                            <div
                                key={m.title}
                                className="group rounded-2xl border border-gray-100 bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:shadow-xl"
                            >
                                <div className={`inline-flex rounded-xl p-3 ${m.bg}`}>
                                    <Icon className={`h-6 w-6 ${m.color}`} />
                                </div>
                                <h3 className="mt-4 text-lg font-bold text-gray-900 group-hover:text-[#1a3a6a]">
                                    {m.title}
                                </h3>
                                <p className="mt-2 text-sm leading-relaxed text-gray-600">{m.desc}</p>
                            </div>
                        );
                    })}
                </div>
            </section>

            {/* ═══════════ COMMENT ÇA MARCHE ═══════════ */}
            <section id="etapes" className="border-y border-gray-100 bg-white">
                <div className="w-full px-4 py-16 sm:px-8 lg:px-12">
                    <div>
                        <div className="text-xs font-bold uppercase tracking-[0.25em] text-[#2d6a4f]">
                            Mise en service
                        </div>
                        <h2 className="mt-3 text-3xl font-extrabold text-[#1a3a6a]">
                            Les principales étapes de déploiement
                        </h2>
                    </div>
                    <div className="mt-12 grid gap-8 md:grid-cols-3">
                        {steps.map((s) => {
                            const Icon = s.icon;
                            return (
                                <div key={s.num} className="relative rounded-2xl border border-gray-100 bg-[#f7f8fb] p-6">
                                    <div className="absolute -top-4 left-6 rounded-full bg-[#1a3a6a] px-3 py-1.5 text-xs font-extrabold text-white">
                                        {s.num}
                                    </div>
                                    <Icon className="h-8 w-8 text-[#b8860b]" />
                                    <h3 className="mt-4 font-bold text-gray-900">{s.title}</h3>
                                    <p className="mt-2 text-sm text-gray-600">{s.desc}</p>
                                </div>
                            );
                        })}
                    </div>
                </div>
            </section>

            {/* ═══════════ AVANTAGES + SÉCURITÉ ═══════════ */}
            <section id="avantages" className="grid w-full items-center gap-12 px-4 py-16 sm:px-8 lg:grid-cols-2 lg:px-12 lg:py-20">
                <div>
                    <div className="text-xs font-bold uppercase tracking-[0.25em] text-[#b8860b]">
                        Pourquoi FIDUCIA AFRIC ?
                    </div>
                    <h2 className="mt-3 text-3xl font-extrabold text-[#1a3a6a] lg:text-4xl">
                        Traçabilité, conformité et productivité
                    </h2>
                    <ul className="mt-8 space-y-4">
                        {avantages.map((a) => (
                            <li key={a} className="flex items-start gap-3">
                                <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-[#2d6a4f]" />
                                <span className="text-gray-700">{a}</span>
                            </li>
                        ))}
                    </ul>
                </div>

                <div className="rounded-3xl bg-gradient-to-br from-[#1a3a6a] to-[#0f2242] p-8 text-white shadow-2xl lg:p-10">
                    <ShieldCheck className="h-10 w-10 text-[#e6b422]" />
                    <h3 className="mt-4 text-2xl font-extrabold">Isolation multi-sociétés &amp; contrôle d’accès</h3>
                    <p className="mt-3 text-sm leading-relaxed text-blue-100/90">
                        Chaque utilisateur accède uniquement aux entreprises qui lui sont attribuées et aux modules autorisés
                        (lecture, création, édition, suppression). Le système journalise les actions sensibles et verrouille
                        les écritures comptables validées.
                    </p>
                    <div className="mt-8 grid grid-cols-3 gap-4 text-center">
                        <div className="rounded-xl bg-white/10 p-4">
                            <Lock className="mx-auto h-5 w-5 text-[#e6b422]" />
                            <div className="mt-2 text-xs font-semibold">Droits par module</div>
                        </div>
                        <div className="rounded-xl bg-white/10 p-4">
                            <Users className="mx-auto h-5 w-5 text-[#e6b422]" />
                            <div className="mt-2 text-xs font-semibold">Mandats cabinet</div>
                        </div>
                        <div className="rounded-xl bg-white/10 p-4">
                            <Building2 className="mx-auto h-5 w-5 text-[#e6b422]" />
                            <div className="mt-2 text-xs font-semibold">Dossiers isolés</div>
                        </div>
                    </div>
                </div>
            </section>

            {/* ═══════════ CTA FINAL ═══════════ */}
            <section className="w-full px-4 py-12 sm:px-8 lg:px-12">
                <div className="relative overflow-hidden rounded-3xl bg-gradient-to-r from-[#1a3a6a] to-[#b8860b] p-10 text-center text-white shadow-2xl lg:p-14">
                    <h2 className="text-3xl font-extrabold lg:text-4xl">Prêt à accéder à votre espace Fiducia ?</h2>
                    <p className="mx-auto mt-4 max-w-2xl text-blue-100">
                        Connectez-vous à votre société ou contactez notre équipe pour activer votre dossier entreprise ou cabinet.
                    </p>
                    <div className="mt-8 flex flex-wrap justify-center gap-3">
                        {auth.user ? (
                            <Link
                                href={route('dashboard')}
                                className="inline-flex items-center gap-2 rounded-xl bg-white px-8 py-3.5 font-extrabold text-[#1a3a6a] shadow-lg hover:bg-blue-50"
                            >
                                Ouvrir mon tableau de bord <ArrowRight className="h-5 w-5" />
                            </Link>
                        ) : (
                            <>
                                <a
                                    href="mailto:contact@fiducia-africa.com"
                                    className="inline-flex items-center gap-2 rounded-xl bg-white px-8 py-3.5 font-extrabold text-[#1a3a6a] shadow-lg hover:bg-blue-50"
                                >
                                    Demander un accès <ArrowRight className="h-5 w-5" />
                                </a>
                                <Link
                                    href={route('login')}
                                    className="inline-flex items-center gap-2 rounded-xl border-2 border-white/60 px-8 py-3.5 font-bold hover:bg-white/10"
                                >
                                    Se connecter
                                </Link>
                            </>
                        )}
                    </div>
                </div>
            </section>

            {/* ═══════════ FOOTER ═══════════ */}
            <footer className="bg-[#0f2242] text-blue-100/80">
                <div className="grid w-full gap-8 px-4 py-12 text-sm sm:px-8 md:grid-cols-4 lg:px-12">
                    <div>
                        <div className="text-lg font-extrabold text-white">
                            FIDUCIA <span className="text-[#e6b422]">AFRIC</span>
                        </div>
                        <p className="mt-3 leading-relaxed">
                            Conseils &amp; Finances — ERP intégré de comptabilité SYSCOHADA, paie CI/UEMOA, fiscalité et pilotage.
                        </p>
                    </div>
                    <div>
                        <div className="mb-3 font-bold text-white">Modules clés</div>
                        <ul className="space-y-2">
                            <li>Comptabilité Odoo v19 &amp; SYSCOHADA</li>
                            <li>Paie, RH &amp; Portail Employé</li>
                            <li>Fiscalité DGI &amp; Facturation FNE</li>
                            <li>Trésorerie 30/60/90j &amp; Assistant IA</li>
                        </ul>
                    </div>
                    <div>
                        <div className="mb-3 font-bold text-white">Accès rapides</div>
                        <ul className="space-y-2">
                            <li>
                                <Link href={route('login')} className="hover:text-white">Connexion espace client</Link>
                            </li>
                            <li>
                                <a href="#modules" className="hover:text-white">Découvrir les modules</a>
                            </li>
                            <li>
                                <a href="#apercu" className="hover:text-white">Aperçu du système</a>
                            </li>
                        </ul>
                    </div>
                    <div>
                        <div className="mb-3 font-bold text-white">Contact</div>
                        <ul className="space-y-2">
                            <li>Abidjan, Côte d’Ivoire</li>
                            <li>
                                <a href="tel:+2250797969475" className="hover:text-white">
                                    +225 07 9796 9475
                                </a>
                            </li>
                            <li>
                                <a href="mailto:contact@fiducia-africa.com" className="hover:text-white">
                                    contact@fiducia-africa.com
                                </a>
                            </li>
                            <li>Zone UEMOA · Support entreprise &amp; cabinet</li>
                        </ul>
                    </div>
                </div>
                <div className="border-t border-white/10 py-5 text-center text-xs uppercase tracking-[0.2em]">
                    — Votre performance, notre engagement —
                </div>
            </footer>
        </div>
    );
}
