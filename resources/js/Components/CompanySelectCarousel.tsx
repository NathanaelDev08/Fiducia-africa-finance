import { ChevronLeft, ChevronRight, Pause, Play } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Slide {
    id: string;
    badge: string;
    title: string;
    description: string;
    highlights: string[];
    renderIllustration: () => JSX.Element;
}

const SLIDES: Slide[] = [
    {
        id: 'isolation',
        badge: 'Sécurité Multi-Tenant',
        title: 'Chaque société dispose d’un coffre-fort isolé',
        description:
            'Lorsque vous ouvrez une société, toutes vos données (écritures, bulletins, stocks, clients et pièces) sont strictement cloisonnées sur son contexte actif.',
        highlights: ['Session active vérifiée', 'Mandats cabinet sécurisés', 'Audit complet des accès'],
        renderIllustration: () => (
            <svg viewBox="0 0 420 220" className="h-full w-full" aria-hidden="true">
                <defs>
                    <linearGradient id="navyCard" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0%" stopColor="#1a3a6a" />
                        <stop offset="100%" stopColor="#142c52" />
                    </linearGradient>
                    <linearGradient id="goldAccent" x1="0" y1="0" x2="1" y2="0">
                        <stop offset="0%" stopColor="#e6b422" />
                        <stop offset="100%" stopColor="#b8860b" />
                    </linearGradient>
                </defs>
                {/* Fond grille subtile */}
                <rect x="8" y="8" width="404" height="204" rx="16" fill="#f8fafc" stroke="#e2e8f0" />
                {/* 3 coffres sociétés isolés */}
                <rect x="26" y="34" width="112" height="148" rx="12" fill="url(#navyCard)" />
                <rect x="38" y="48" width="54" height="10" rx="5" fill="#e6b422" />
                <rect x="38" y="68" width="88" height="8" rx="4" fill="#ffffff" fillOpacity="0.25" />
                <rect x="38" y="84" width="70" height="8" rx="4" fill="#ffffff" fillOpacity="0.18" />
                <rect x="38" y="106" width="88" height="28" rx="6" fill="#ffffff" fillOpacity="0.12" />
                <circle cx="52" cy="120" r="5" fill="#34d399" />
                <rect x="64" y="116" width="50" height="7" rx="3.5" fill="#ffffff" fillOpacity="0.85" />
                <rect x="38" y="146" width="88" height="22" rx="6" fill="#34d399" fillOpacity="0.18" stroke="#34d399" strokeOpacity="0.5" />
                <text x="82" y="161" textAnchor="middle" fill="#a7f3d0" fontSize="9" fontWeight="700">
                    SESSION ACTIVE
                </text>

                {/* Flèches d'isolation */}
                <line x1="146" y1="108" x2="170" y2="108" stroke="#cbd5e1" strokeWidth="2" strokeDasharray="4 3" />
                <circle cx="158" cy="108" r="10" fill="#ffffff" stroke="#e2e8f0" />
                <path d="M155 108l2 2 4-4" stroke="#10b981" strokeWidth="2" fill="none" strokeLinecap="round" strokeLinejoin="round" />

                {/* Société B isolée */}
                <rect x="176" y="44" width="102" height="128" rx="12" fill="#ffffff" stroke="#cbd5e1" />
                <rect x="188" y="58" width="46" height="9" rx="4.5" fill="#1a3a6a" fillOpacity="0.2" />
                <rect x="188" y="76" width="78" height="7" rx="3.5" fill="#e2e8f0" />
                <rect x="188" y="90" width="64" height="7" rx="3.5" fill="#e2e8f0" />
                <rect x="188" y="114" width="78" height="42" rx="8" fill="#f1f5f9" />
                <circle cx="227" cy="135" r="11" fill="#e2e8f0" />
                <rect x="223" y="133" width="8" height="7" rx="1.5" fill="#64748b" />
                <path d="M224.5 133v-2a2.5 2.5 0 0 1 5 0v2" stroke="#64748b" strokeWidth="1.5" fill="none" />

                {/* Société C isolée */}
                <rect x="292" y="44" width="102" height="128" rx="12" fill="#ffffff" stroke="#cbd5e1" />
                <rect x="304" y="58" width="46" height="9" rx="4.5" fill="#e6b422" fillOpacity="0.35" />
                <rect x="304" y="76" width="78" height="7" rx="3.5" fill="#e2e8f0" />
                <rect x="304" y="90" width="58" height="7" rx="3.5" fill="#e2e8f0" />
                <rect x="304" y="114" width="78" height="42" rx="8" fill="#f1f5f9" />
                <circle cx="343" cy="135" r="11" fill="#e2e8f0" />
                <rect x="339" y="133" width="8" height="7" rx="1.5" fill="#64748b" />
                <path d="M340.5 133v-2a2.5 2.5 0 0 1 5 0v2" stroke="#64748b" strokeWidth="1.5" fill="none" />

                {/* Bandeau bas */}
                <rect x="26" y="190" width="368" height="12" rx="6" fill="url(#goldAccent)" fillOpacity="0.18" />
            </svg>
        ),
    },
    {
        id: 'accounting',
        badge: 'Comptabilité Odoo v19',
        title: 'Journaux dédiés & États SYSCOHADA',
        description:
            'Saisissez vos factures, règlements et OD directement dans chaque journal (VE, AC, BQ, CA, OD), puis éditez Bilan, Grand livre, Balance et FEC.',
        highlights: ['Pièces comptables par journal', 'Lettrage tiers 411 / 401', 'Liasse PDF & Excel'],
        renderIllustration: () => (
            <svg viewBox="0 0 420 220" className="h-full w-full" aria-hidden="true">
                <rect x="8" y="8" width="404" height="204" rx="16" fill="#f8fafc" stroke="#e2e8f0" />
                {/* Badges Journaux */}
                <rect x="24" y="24" width="56" height="26" rx="8" fill="#1a3a6a" />
                <text x="52" y="41" textAnchor="middle" fill="#ffffff" fontSize="10" fontWeight="700">VE</text>
                <rect x="88" y="24" width="56" height="26" rx="8" fill="#1a3a6a" fillOpacity="0.12" />
                <text x="116" y="41" textAnchor="middle" fill="#1a3a6a" fontSize="10" fontWeight="700">AC</text>
                <rect x="152" y="24" width="56" height="26" rx="8" fill="#1a3a6a" fillOpacity="0.12" />
                <text x="180" y="41" textAnchor="middle" fill="#1a3a6a" fontSize="10" fontWeight="700">BQ</text>
                <rect x="216" y="24" width="56" height="26" rx="8" fill="#1a3a6a" fillOpacity="0.12" />
                <text x="244" y="41" textAnchor="middle" fill="#1a3a6a" fontSize="10" fontWeight="700">CA</text>
                <rect x="280" y="24" width="56" height="26" rx="8" fill="#e6b422" fillOpacity="0.25" />
                <text x="308" y="41" textAnchor="middle" fill="#96690a" fontSize="10" fontWeight="700">OD</text>

                {/* Carte écriture équilibrée */}
                <rect x="24" y="64" width="234" height="132" rx="12" fill="#ffffff" stroke="#cbd5e1" />
                <rect x="38" y="78" width="90" height="8" rx="4" fill="#1a3a6a" />
                <rect x="200" y="76" width="44" height="14" rx="7" fill="#d1fae5" />
                <text x="222" y="86" textAnchor="middle" fill="#065f46" fontSize="8" fontWeight="700">ÉQUILIBRÉE</text>

                {/* Lignes Débit/Crédit */}
                <rect x="38" y="102" width="110" height="8" rx="4" fill="#e2e8f0" />
                <rect x="166" y="102" width="34" height="8" rx="4" fill="#1a3a6a" fillOpacity="0.7" />
                <rect x="210" y="102" width="34" height="8" rx="4" fill="#f1f5f9" />

                <rect x="38" y="122" width="102" height="8" rx="4" fill="#e2e8f0" />
                <rect x="166" y="122" width="34" height="8" rx="4" fill="#f1f5f9" />
                <rect x="210" y="122" width="34" height="8" rx="4" fill="#e6b422" />

                <rect x="38" y="142" width="84" height="8" rx="4" fill="#e2e8f0" />
                <rect x="166" y="142" width="34" height="8" rx="4" fill="#f1f5f9" />
                <rect x="210" y="142" width="34" height="8" rx="4" fill="#e6b422" fillOpacity="0.6" />

                <line x1="38" y1="164" x2="244" y2="164" stroke="#e2e8f0" />
                <rect x="166" y="172" width="34" height="9" rx="4.5" fill="#10b981" />
                <rect x="210" y="172" width="34" height="9" rx="4.5" fill="#10b981" />

                {/* Panneau Analyse SYSCOHADA */}
                <rect x="272" y="64" width="124" height="132" rx="12" fill="#1a3a6a" />
                <text x="286" y="84" fill="#e6b422" fontSize="9" fontWeight="700">ANALYSE</text>
                <rect x="286" y="96" width="96" height="18" rx="5" fill="#ffffff" fillOpacity="0.14" />
                <text x="294" y="108" fill="#ffffff" fontSize="8">Bilan SYSCOHADA</text>
                <rect x="286" y="120" width="96" height="18" rx="5" fill="#ffffff" fillOpacity="0.14" />
                <text x="294" y="132" fill="#ffffff" fontSize="8">Balance générale</text>
                <rect x="286" y="144" width="96" height="18" rx="5" fill="#ffffff" fillOpacity="0.14" />
                <text x="294" y="156" fill="#ffffff" fontSize="8">Grand livre &amp; Tiers</text>
                <rect x="286" y="168" width="96" height="18" rx="5" fill="#e6b422" />
                <text x="334" y="180" textAnchor="middle" fill="#142c52" fontSize="8" fontWeight="700">EXPORTER FEC</text>
            </svg>
        ),
    },
    {
        id: 'payroll',
        badge: 'Paie & RH CI / UEMOA',
        title: 'De la préparation au journal OD de paie',
        description:
            'Calculez les bulletins (ITS, CNPS, FDFP, heures sup, prêts), validez la période et retrouvez directement les écritures OD générées.',
        highlights: ['Bulletins PDF conformes', 'États CNPS & État 301', 'Lien direct écriture OD'],
        renderIllustration: () => (
            <svg viewBox="0 0 420 220" className="h-full w-full" aria-hidden="true">
                <rect x="8" y="8" width="404" height="204" rx="16" fill="#f8fafc" stroke="#e2e8f0" />
                {/* Étapes workflow paie */}
                <rect x="26" y="28" width="108" height="36" rx="10" fill="#ffffff" stroke="#cbd5e1" />
                <circle cx="44" cy="46" r="7" fill="#e6b422" fillOpacity="0.3" />
                <text x="58" y="49" fill="#1e293b" fontSize="9.5" fontWeight="700">1. Calculée</text>

                <path d="M140 46h14" stroke="#94a3b8" strokeWidth="2" strokeLinecap="round" />

                <rect x="160" y="28" width="108" height="36" rx="10" fill="#ffffff" stroke="#cbd5e1" />
                <circle cx="178" cy="46" r="7" fill="#3b82f6" fillOpacity="0.25" />
                <text x="192" y="49" fill="#1e293b" fontSize="9.5" fontWeight="700">2. Validée</text>

                <path d="M274 46h14" stroke="#94a3b8" strokeWidth="2" strokeLinecap="round" />

                <rect x="294" y="28" width="102" height="36" rx="10" fill="#1a3a6a" />
                <circle cx="310" cy="46" r="7" fill="#34d399" />
                <text x="322" y="49" fill="#ffffff" fontSize="9" fontWeight="700">3. OD Paie</text>

                {/* Bulletin + Charges sociales */}
                <rect x="26" y="82" width="186" height="112" rx="12" fill="#ffffff" stroke="#cbd5e1" />
                <text x="42" y="102" fill="#1a3a6a" fontSize="10" fontWeight="700">BULLETIN DE PAIE</text>
                <rect x="42" y="114" width="110" height="7" rx="3.5" fill="#e2e8f0" />
                <rect x="42" y="128" width="90" height="7" rx="3.5" fill="#e2e8f0" />
                <rect x="42" y="148" width="154" height="30" rx="8" fill="#e8edf5" />
                <text x="52" y="167" fill="#1a3a6a" fontSize="9" fontWeight="700">CNPS · ITS · FDFP · Net à payer</text>

                {/* Graphique masse salariale */}
                <rect x="226" y="82" width="170" height="112" rx="12" fill="#ffffff" stroke="#cbd5e1" />
                <text x="242" y="102" fill="#1e293b" fontSize="10" fontWeight="700">MASSE &amp; DÉCLARATIONS</text>
                <rect x="244" y="146" width="20" height="34" rx="4" fill="#1a3a6a" fillOpacity="0.3" />
                <rect x="274" y="132" width="20" height="48" rx="4" fill="#1a3a6a" fillOpacity="0.55" />
                <rect x="304" y="120" width="20" height="60" rx="4" fill="#1a3a6a" />
                <rect x="334" y="126" width="20" height="54" rx="4" fill="#e6b422" />
                <rect x="364" y="114" width="18" height="66" rx="4" fill="#10b981" />
            </svg>
        ),
    },
    {
        id: 'ai-treasury',
        badge: 'Pilotage & Assistant IA',
        title: 'Trésorerie 30/60/90j, OCR & Assistant IA',
        description:
            'Anticipez vos encaissements et décaissements, scannez vos factures fournisseurs et interrogez l’Assistant IA selon vos droits d’accès.',
        highlights: ['Prévisionnel dynamique', 'Scan OCR & anomalies', 'Alertes fiscales en direct'],
        renderIllustration: () => (
            <svg viewBox="0 0 420 220" className="h-full w-full" aria-hidden="true">
                <rect x="8" y="8" width="404" height="204" rx="16" fill="#f8fafc" stroke="#e2e8f0" />
                {/* Courbe trésorerie */}
                <rect x="24" y="26" width="224" height="168" rx="12" fill="#ffffff" stroke="#cbd5e1" />
                <text x="40" y="46" fill="#1a3a6a" fontSize="10" fontWeight="700">TRÉSORERIE 30 / 60 / 90 JOURS</text>
                <line x1="40" y1="158" x2="232" y2="158" stroke="#e2e8f0" />
                <line x1="40" y1="120" x2="232" y2="120" stroke="#f1f5f9" />
                <line x1="40" y1="84" x2="232" y2="84" stroke="#f1f5f9" />
                <path
                    d="M42 146 C 80 132, 110 140, 140 108 C 170 76, 198 92, 230 68"
                    fill="none"
                    stroke="#1a3a6a"
                    strokeWidth="3.5"
                    strokeLinecap="round"
                />
                <circle cx="140" cy="108" r="5" fill="#e6b422" stroke="#ffffff" strokeWidth="2" />
                <circle cx="230" cy="68" r="5" fill="#10b981" stroke="#ffffff" strokeWidth="2" />
                <rect x="40" y="168" width="54" height="14" rx="7" fill="#e8edf5" />
                <text x="67" y="178" textAnchor="middle" fill="#1a3a6a" fontSize="8" fontWeight="700">30j</text>
                <rect x="104" y="168" width="54" height="14" rx="7" fill="#fef3c7" />
                <text x="131" y="178" textAnchor="middle" fill="#96690a" fontSize="8" fontWeight="700">60j</text>
                <rect x="168" y="168" width="54" height="14" rx="7" fill="#d1fae5" />
                <text x="195" y="178" textAnchor="middle" fill="#065f46" fontSize="8" fontWeight="700">90j</text>

                {/* Chat Assistant IA */}
                <rect x="262" y="26" width="134" height="168" rx="12" fill="#1a3a6a" />
                <circle cx="282" cy="46" r="9" fill="#e6b422" />
                <text x="298" y="49" fill="#ffffff" fontSize="9.5" fontWeight="700">Assistant IA</text>
                <rect x="276" y="68" width="106" height="32" rx="8" fill="#ffffff" fillOpacity="0.14" />
                <rect x="284" y="76" width="84" height="6" rx="3" fill="#ffffff" fillOpacity="0.7" />
                <rect x="284" y="87" width="60" height="5" rx="2.5" fill="#ffffff" fillOpacity="0.45" />

                <rect x="276" y="110" width="106" height="44" rx="8" fill="#ffffff" />
                <rect x="284" y="120" width="70" height="6" rx="3" fill="#1a3a6a" />
                <rect x="284" y="132" width="88" height="6" rx="3" fill="#94a3b8" />
                <rect x="284" y="142" width="56" height="5" rx="2.5" fill="#10b981" />

                <rect x="276" y="164" width="106" height="18" rx="6" fill="#e6b422" />
                <text x="329" y="176" textAnchor="middle" fill="#142c52" fontSize="8" fontWeight="700">
                    DROITS VÉRIFIÉS
                </text>
            </svg>
        ),
    },
];

export default function CompanySelectCarousel() {
    const [index, setIndex] = useState(0);
    const [paused, setPaused] = useState(false);

    useEffect(() => {
        if (paused) return;
        const timer = window.setInterval(() => {
            setIndex((prev) => (prev + 1) % SLIDES.length);
        }, 5500);
        return () => window.clearInterval(timer);
    }, [paused]);

    const current = SLIDES[index];
    const goPrev = () => setIndex((prev) => (prev - 1 + SLIDES.length) % SLIDES.length);
    const goNext = () => setIndex((prev) => (prev + 1) % SLIDES.length);

    return (
        <section
            aria-label="Aperçu du système Fiducia Africa Finance"
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            className="flex flex-col justify-between overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
        >
            {/* En-tête du carrousel */}
            <div className="flex items-center justify-between border-b border-slate-100 bg-brand-navy px-5 py-3.5 text-white">
                <div className="flex items-center gap-2">
                    <span className="h-2 w-2 rounded-full bg-brand-gold-light" />
                    <span className="text-xs font-semibold uppercase tracking-wider text-brand-gold-light">
                        {current.badge}
                    </span>
                </div>
                <div className="flex items-center gap-1.5">
                    <button
                        type="button"
                        onClick={() => setPaused((p) => !p)}
                        aria-label={paused ? 'Reprendre le carrousel' : 'Mettre en pause le carrousel'}
                        className="rounded-lg p-1.5 text-white/80 transition hover:bg-white/10 hover:text-white"
                    >
                        {paused ? <Play className="h-3.5 w-3.5" /> : <Pause className="h-3.5 w-3.5" />}
                    </button>
                    <button
                        type="button"
                        onClick={goPrev}
                        aria-label="Diapositive précédente"
                        className="rounded-lg p-1.5 text-white/80 transition hover:bg-white/10 hover:text-white"
                    >
                        <ChevronLeft className="h-4 w-4" />
                    </button>
                    <button
                        type="button"
                        onClick={goNext}
                        aria-label="Diapositive suivante"
                        className="rounded-lg p-1.5 text-white/80 transition hover:bg-white/10 hover:text-white"
                    >
                        <ChevronRight className="h-4 w-4" />
                    </button>
                </div>
            </div>

            {/* Illustration SVG réelle du système */}
            <div className="bg-slate-50/70 p-4">
                <div className="aspect-[420/220] w-full overflow-hidden rounded-xl">
                    {current.renderIllustration()}
                </div>
            </div>

            {/* Texte explicatif */}
            <div className="flex flex-1 flex-col justify-between p-5">
                <div>
                    <h2 className="text-lg font-bold text-slate-900">{current.title}</h2>
                    <p className="mt-1.5 text-xs leading-relaxed text-slate-600">{current.description}</p>
                    <div className="mt-3 flex flex-wrap gap-1.5">
                        {current.highlights.map((item) => (
                            <span
                                key={item}
                                className="rounded-full border border-brand-navy/15 bg-brand-navy-light/60 px-2.5 py-0.5 text-[11px] font-medium text-brand-navy"
                            >
                                {item}
                            </span>
                        ))}
                    </div>
                </div>

                {/* Indicateurs */}
                <div className="mt-5 flex items-center justify-between border-t border-slate-100 pt-3">
                    <div className="flex items-center gap-1.5" role="tablist" aria-label="Diapositives">
                        {SLIDES.map((s, idx) => (
                            <button
                                key={s.id}
                                type="button"
                                role="tab"
                                aria-selected={idx === index}
                                aria-label={s.title}
                                onClick={() => setIndex(idx)}
                                className={`h-2 rounded-full transition-all ${
                                    idx === index ? 'w-7 bg-brand-navy' : 'w-2 bg-slate-300 hover:bg-slate-400'
                                }`}
                            />
                        ))}
                    </div>
                    <span className="font-mono text-[11px] text-slate-400">
                        {index + 1} / {SLIDES.length}
                    </span>
                </div>
            </div>
        </section>
    );
}
