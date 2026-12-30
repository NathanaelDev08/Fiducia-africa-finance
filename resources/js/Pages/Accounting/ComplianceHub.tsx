import ErpLayout from '@/Layouts/ErpLayout';
import TabBar from '@/Components/TabBar';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Download, FileSpreadsheet, FileText, Lock, CheckCircle2 } from 'lucide-react';
import { useMoneyFormatter } from '@/lib/formatMoney';

interface ThirdPartyItem {
    id: number;
    entry_date: string;
    reference: string | null;
    journal_code: string;
    account_number: string;
    account_name: string;
    description: string | null;
    debit: number;
    credit: number;
    lettering_code: string | null;
}

interface AgedBucket {
    '0_30': number;
    '31_60': number;
    '61_90': number;
    over_90: number;
    total: number;
    items: Array<{ id: number; reference: string; party: string; due_date: string; days_overdue: number; remaining: number; bucket: string }>;
}

interface Props {
    initialTab: string;
    prefix: '411' | '401';
    asOf: string;
    thirdPartyItems: ThirdPartyItem[];
    agedBalance: { as_of: string; clients: AgedBucket; suppliers: AgedBucket };
    fiscalYears: Array<{ id: number; name: string; start_date: string; end_date: string; status: string }>;
    liasse: {
        bilan: Record<string, number>;
        compte_resultat: { total_produits: number; total_charges: number; resultat_net: number };
        tafire_flux: { flux_operationnel: number; flux_investissement: number; flux_financement: number; variation_tresorerie: number };
        notes_annexes: { referentiel: string; devise: string; regime_fiscal: string; nombre_comptes_mouvementes: number; date_generation: string };
    };
    costCenters: Array<{ id: number; code: string; name: string; type: string; charges: number; produits: number; marge: number }>;
    journalItemsForAnalytic: Array<{ id: number; reference: string | null; account_number: string; description: string | null; debit: number; credit: number }>;
}

type TabKey = 'lettrage' | 'balance-agee' | 'cloture' | 'liasse' | 'analytique' | 'fec';

export default function ComplianceHub({ initialTab, prefix, asOf, thirdPartyItems, agedBalance, fiscalYears, liasse, costCenters, journalItemsForAnalytic }: Props) {
    const { formatMoney } = useMoneyFormatter();
    const [tab, setTab] = useState<TabKey>((initialTab as TabKey) || 'lettrage');
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [letterCode, setLetterCode] = useState('');
    const [fecFrom, setFecFrom] = useState('');
    const [fecTo, setFecTo] = useState('');

    const centerForm = useForm({ code: '', name: '', type: 'center' });
    const allocForm = useForm({ journal_item_id: '', cost_center_id: '', percentage: '100' });

    const tabs = [
        { key: 'lettrage' as TabKey, label: 'Lettrage 411/401' },
        { key: 'balance-agee' as TabKey, label: 'Balance âgée' },
        { key: 'cloture' as TabKey, label: 'Clôture & AN' },
        { key: 'liasse' as TabKey, label: 'Liasse SYSCOHADA' },
        { key: 'analytique' as TabKey, label: 'Analytique' },
        { key: 'fec' as TabKey, label: 'Export FEC' },
    ];

    const toggleId = (id: number) =>
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));

    const selectedSum = thirdPartyItems
        .filter((i) => selectedIds.includes(i.id))
        .reduce((acc, i) => ({ d: acc.d + i.debit, c: acc.c + i.credit }), { d: 0, c: 0 });

    const applyLettering = () => {
        router.post(route('syscohada.letter'), { item_ids: selectedIds, code: letterCode || null }, {
            onSuccess: () => { setSelectedIds([]); setLetterCode(''); },
        });
    };

    const fecUrl = route('syscohada.export.fec', {
        ...(fecFrom ? { date_from: fecFrom } : {}),
        ...(fecTo ? { date_to: fecTo } : {}),
    });

    return (
        <ErpLayout>
            <Head title="Conformité SYSCOHADA" />
            <div className="mx-auto max-w-7xl space-y-6 py-4">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">Comptabilité &amp; Conformité SYSCOHADA</h1>
                    <p className="mt-1 text-sm text-gray-500">Lettrage tiers, balance âgée, clôture d’exercice, liasse financière, analytique et export FEC.</p>
                </div>

                <TabBar tabs={tabs} activeKey={tab} onChange={setTab} ariaLabel="Modules SYSCOHADA" />

                <div className="rounded-b-xl bg-white p-6 shadow-sm dark:bg-gray-800">
                    {tab === 'lettrage' && (
                        <div className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex gap-2">
                                    {(['411', '401'] as const).map((p) => (
                                        <button
                                            key={p}
                                            type="button"
                                            onClick={() => router.get(route('syscohada.index'), { tab: 'lettrage', prefix: p })}
                                            className={`rounded-lg px-3 py-1.5 text-sm font-medium ${prefix === p ? 'bg-brand-navy text-white' : 'border border-gray-300 text-gray-700'}`}
                                        >
                                            {p === '411' ? 'Clients (411)' : 'Fournisseurs (401)'}
                                        </button>
                                    ))}
                                </div>
                                <div className="flex flex-wrap items-center gap-2 text-xs">
                                    <span className="font-mono">Débit: {formatMoney(selectedSum.d)}</span>
                                    <span className="font-mono">Crédit: {formatMoney(selectedSum.c)}</span>
                                    <span className={`font-mono font-semibold ${Math.abs(selectedSum.d - selectedSum.c) <= 0.01 ? 'text-emerald-700' : 'text-amber-700'}`}>
                                        Écart: {formatMoney(selectedSum.d - selectedSum.c)}
                                    </span>
                                    <input
                                        type="text"
                                        placeholder="Code (auto si vide)"
                                        value={letterCode}
                                        onChange={(e) => setLetterCode(e.target.value)}
                                        className="w-36 rounded-md border-gray-300 text-xs"
                                    />
                                    <button
                                        type="button"
                                        disabled={selectedIds.length < 2}
                                        onClick={applyLettering}
                                        className="rounded-lg bg-brand-navy px-3 py-1.5 text-xs font-medium text-white disabled:opacity-50"
                                    >
                                        Lettrer ({selectedIds.length})
                                    </button>
                                </div>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-gray-50 text-xs uppercase text-gray-600">
                                        <tr><th className="p-2" /><th className="p-2 text-left">Date</th><th className="p-2 text-left">Compte</th><th className="p-2 text-left">Réf.</th><th className="p-2 text-left">Libellé</th><th className="p-2 text-right">Débit</th><th className="p-2 text-right">Crédit</th><th className="p-2 text-center">Code</th></tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {thirdPartyItems.length === 0 ? (
                                            <tr><td colSpan={8} className="p-6 text-center text-gray-500">Aucune écriture validée sur les comptes {prefix}*.</td></tr>
                                        ) : thirdPartyItems.map((item) => (
                                            <tr key={item.id} className="hover:bg-gray-50">
                                                <td className="p-2"><input type="checkbox" checked={selectedIds.includes(item.id)} onChange={() => toggleId(item.id)} /></td>
                                                <td className="p-2 font-mono text-xs">{item.entry_date}</td>
                                                <td className="p-2 font-mono text-xs">{item.account_number}</td>
                                                <td className="p-2 font-mono text-xs">{item.reference || '—'}</td>
                                                <td className="p-2">{item.description || '—'}</td>
                                                <td className="p-2 text-right font-mono">{item.debit > 0 ? formatMoney(item.debit) : '—'}</td>
                                                <td className="p-2 text-right font-mono">{item.credit > 0 ? formatMoney(item.credit) : '—'}</td>
                                                <td className="p-2 text-center">
                                                    {item.lettering_code ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => router.post(route('syscohada.unletter'), { code: item.lettering_code })}
                                                            title="Cliquer pour délettrer"
                                                            className="rounded-full bg-indigo-100 px-2 py-0.5 font-mono text-xs font-semibold text-indigo-800 hover:bg-red-100 hover:text-red-800"
                                                        >
                                                            {item.lettering_code} ×
                                                        </button>
                                                    ) : '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {tab === 'balance-agee' && (
                        <div className="space-y-6">
                            <p className="text-sm text-gray-500">Situation au {agedBalance.as_of}</p>
                            {([['Créances Clients (411)', agedBalance.clients], ['Dettes Fournisseurs (401)', agedBalance.suppliers]] as const).map(([title, bucket]) => (
                                <section key={title} className="space-y-3">
                                    <h2 className="text-base font-bold text-gray-900 dark:text-gray-100">{title}</h2>
                                    <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
                                        {[['0–30 j', bucket['0_30']], ['31–60 j', bucket['31_60']], ['61–90 j', bucket['61_90']], ['+90 j', bucket.over_90], ['Total', bucket.total]].map(([lbl, val]) => (
                                            <div key={lbl as string} className="rounded-lg border p-3">
                                                <p className="text-xs uppercase text-gray-500">{lbl}</p>
                                                <p className="mt-1 font-mono font-bold">{formatMoney(val as number)}</p>
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            ))}
                        </div>
                    )}

                    {tab === 'cloture' && (
                        <div className="space-y-4">
                            <p className="text-sm text-gray-600">Vérifie l’équilibre de la balance, affecte le résultat net (compte 131 bénéfice / 139 perte) et génère le journal d’à-nouveaux <code>AN</code>.</p>
                            <div className="divide-y rounded-lg border">
                                {fiscalYears.length === 0 ? (
                                    <p className="p-6 text-center text-sm text-gray-500">Aucun exercice comptable créé.</p>
                                ) : fiscalYears.map((fy) => (
                                    <div key={fy.id} className="flex flex-wrap items-center justify-between gap-3 p-4">
                                        <div>
                                            <p className="font-semibold">{fy.name}</p>
                                            <p className="text-xs text-gray-500">{fy.start_date} → {fy.end_date}</p>
                                        </div>
                                        {fy.status === 'closed' ? (
                                            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">
                                                <CheckCircle2 className="h-3.5 w-3.5" /> Clôturé
                                            </span>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    if (confirm(`Clôturer définitivement l'exercice ${fy.name} et générer les à-nouveaux ?`)) {
                                                        router.post(route('syscohada.close-year', fy.id), { generate_opening: true });
                                                    }
                                                }}
                                                className="inline-flex items-center gap-1.5 rounded-lg bg-brand-navy px-3.5 py-2 text-xs font-medium text-white hover:bg-brand-navy/90"
                                            >
                                                <Lock className="h-3.5 w-3.5" /> Clôturer &amp; générer AN
                                            </button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {tab === 'liasse' && (
                        <div className="space-y-5">
                            <div className="flex flex-wrap gap-2">
                                <a href={route('syscohada.export.liasse-pdf')} className="inline-flex items-center gap-2 rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white">
                                    <FileText className="h-4 w-4" /> Exporter Liasse PDF
                                </a>
                                <a href={route('syscohada.export.liasse-excel')} className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                    <FileSpreadsheet className="h-4 w-4" /> Exporter Excel (.xlsx)
                                </a>
                            </div>
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                                <div className="rounded-xl border p-4">
                                    <h3 className="mb-2 font-bold text-brand-navy">Bilan par masses</h3>
                                    <p className="text-sm">Total Actif : <strong className="font-mono">{formatMoney(liasse.bilan.total_actif)}</strong></p>
                                    <p className="text-sm">Total Passif : <strong className="font-mono">{formatMoney(liasse.bilan.total_passif)}</strong></p>
                                    <p className="mt-1 text-xs text-gray-500">Capitaux propres : {formatMoney(liasse.bilan.capitaux_propres)}</p>
                                </div>
                                <div className="rounded-xl border p-4">
                                    <h3 className="mb-2 font-bold text-brand-navy">Compte de résultat</h3>
                                    <p className="text-sm">Produits : <strong className="font-mono text-emerald-700">{formatMoney(liasse.compte_resultat.total_produits)}</strong></p>
                                    <p className="text-sm">Charges : <strong className="font-mono text-rose-700">{formatMoney(liasse.compte_resultat.total_charges)}</strong></p>
                                    <p className="mt-1 text-sm">Résultat net : <strong className="font-mono">{formatMoney(liasse.compte_resultat.resultat_net)}</strong></p>
                                </div>
                                <div className="rounded-xl border p-4">
                                    <h3 className="mb-2 font-bold text-brand-navy">TAFIRE / Flux de trésorerie</h3>
                                    <p className="text-sm">Opérationnel : <strong className="font-mono">{formatMoney(liasse.tafire_flux.flux_operationnel)}</strong></p>
                                    <p className="text-sm">Investissement : <strong className="font-mono">{formatMoney(liasse.tafire_flux.flux_investissement)}</strong></p>
                                    <p className="text-sm">Financement : <strong className="font-mono">{formatMoney(liasse.tafire_flux.flux_financement)}</strong></p>
                                    <p className="mt-1 text-sm font-semibold">Variation : <span className="font-mono">{formatMoney(liasse.tafire_flux.variation_tresorerie)}</span></p>
                                </div>
                            </div>
                        </div>
                    )}

                    {tab === 'analytique' && (
                        <div className="space-y-6">
                            <form onSubmit={(e) => { e.preventDefault(); centerForm.post(route('syscohada.cost-centers.store'), { onSuccess: () => centerForm.reset() }); }} className="grid gap-3 rounded-lg border p-4 md:grid-cols-4">
                                <input placeholder="Code (ex: AG-ABJ)" value={centerForm.data.code} onChange={(e) => centerForm.setData('code', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <input placeholder="Libellé de l’axe" value={centerForm.data.name} onChange={(e) => centerForm.setData('name', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <select value={centerForm.data.type} onChange={(e) => centerForm.setData('type', e.target.value)} className="rounded-md border-gray-300 text-sm">
                                    <option value="center">Centre de coût</option>
                                    <option value="project">Projet</option>
                                    <option value="branch">Agence / PDV</option>
                                </select>
                                <button type="submit" disabled={centerForm.processing} className="rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white">Ajouter l’axe</button>
                            </form>

                            <table className="w-full text-sm">
                                <thead className="bg-gray-50 text-xs uppercase text-gray-600">
                                    <tr><th className="p-2 text-left">Code</th><th className="p-2 text-left">Axe</th><th className="p-2 text-left">Type</th><th className="p-2 text-right">Produits</th><th className="p-2 text-right">Charges</th><th className="p-2 text-right">Marge</th></tr>
                                </thead>
                                <tbody className="divide-y">
                                    {costCenters.map((cc) => (
                                        <tr key={cc.id}>
                                            <td className="p-2 font-mono text-xs">{cc.code}</td>
                                            <td className="p-2">{cc.name}</td>
                                            <td className="p-2 text-xs">{cc.type}</td>
                                            <td className="p-2 text-right font-mono text-emerald-700">{formatMoney(cc.produits)}</td>
                                            <td className="p-2 text-right font-mono text-rose-700">{formatMoney(cc.charges)}</td>
                                            <td className="p-2 text-right font-mono font-bold">{formatMoney(cc.marge)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>

                            {costCenters.length > 0 && journalItemsForAnalytic.length > 0 && (
                                <form onSubmit={(e) => { e.preventDefault(); allocForm.post(route('syscohada.analytic.allocate')); }} className="grid gap-3 rounded-lg border p-4 md:grid-cols-4">
                                    <select value={allocForm.data.journal_item_id} onChange={(e) => allocForm.setData('journal_item_id', e.target.value)} className="rounded-md border-gray-300 text-sm" required>
                                        <option value="">Ligne comptable (Cl. 6/7)</option>
                                        {journalItemsForAnalytic.map((it) => (
                                            <option key={it.id} value={it.id}>{it.account_number} · {it.reference || `#${it.id}`}</option>
                                        ))}
                                    </select>
                                    <select value={allocForm.data.cost_center_id} onChange={(e) => allocForm.setData('cost_center_id', e.target.value)} className="rounded-md border-gray-300 text-sm" required>
                                        <option value="">Axe analytique</option>
                                        {costCenters.map((cc) => <option key={cc.id} value={cc.id}>{cc.code} — {cc.name}</option>)}
                                    </select>
                                    <input type="number" min="1" max="100" step="0.01" value={allocForm.data.percentage} onChange={(e) => allocForm.setData('percentage', e.target.value)} className="rounded-md border-gray-300 text-sm" placeholder="% ventilation" required />
                                    <button type="submit" className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white">Ventiler</button>
                                </form>
                            )}
                        </div>
                    )}

                    {tab === 'fec' && (
                        <div className="space-y-4">
                            <p className="text-sm text-gray-600">Export normalisé <strong>FEC</strong> (18 colonnes, séparateur <code>|</code>, écritures validées uniquement) prêt pour les commissaires aux comptes et contrôles fiscaux.</p>
                            <div className="flex flex-wrap items-end gap-3">
                                <div><label className="block text-xs uppercase text-gray-500">Du</label><input type="date" value={fecFrom} onChange={(e) => setFecFrom(e.target.value)} className="rounded-md border-gray-300 text-sm" /></div>
                                <div><label className="block text-xs uppercase text-gray-500">Au</label><input type="date" value={fecTo} onChange={(e) => setFecTo(e.target.value)} className="rounded-md border-gray-300 text-sm" /></div>
                                <a href={fecUrl} className="inline-flex items-center gap-2 rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white">
                                    <Download className="h-4 w-4" /> Télécharger le FEC (.txt)
                                </a>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </ErpLayout>
    );
}
