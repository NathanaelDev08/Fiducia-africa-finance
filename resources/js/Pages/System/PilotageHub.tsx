import ErpLayout from '@/Layouts/ErpLayout';
import TabBar from '@/Components/TabBar';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { useMoneyFormatter } from '@/lib/formatMoney';

interface Props {
    initialTab: string;
    messages: Array<any>;
    rules: Array<any>;
    accounts: Array<{ id: number; number: string; name: string }>;
    journals: Array<{ id: number; code: string; name: string }>;
    scans: Array<any>;
    ocrEngines?: string[];
    parsedBankPreview: Array<any>;
}

type TabKey = 'messages' | 'import' | 'ocr';

export default function PilotageHub({ initialTab, messages, rules, accounts, journals, scans, ocrEngines = [], parsedBankPreview }: Props) {
    const { formatMoney } = useMoneyFormatter();
    const [tab, setTab] = useState<TabKey>((initialTab as TabKey) || 'messages');

    const msgForm = useForm<{ body: string; entity_type: string; is_document_request: boolean; attachment: File | null }>({
        body: '', entity_type: 'general', is_document_request: false, attachment: null,
    });
    const ruleForm = useForm({ name: '', keyword: '', target_account_id: '', journal_id: '', priority: '100' });
    const bankForm = useForm<{ file: File | null }>({ file: null });
    const ocrForm = useForm<{ file: File | null; raw_text: string }>({ file: null, raw_text: '' });

    const tabs = [
        { key: 'messages' as TabKey, label: 'Échanges Cabinet ↔ Client' },
        { key: 'import' as TabKey, label: 'Import OFX / CAMT & Règles' },
        { key: 'ocr' as TabKey, label: 'Assistant OCR & Anomalies' },
    ];

    return (
        <ErpLayout>
            <Head title="Échanges, Import & OCR" />
            <div className="mx-auto max-w-7xl space-y-6 py-4">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">Productivité Cabinet, Import intelligent &amp; Détection d’anomalies</h1>
                    <p className="mt-1 text-sm text-gray-500">Messagerie sécurisée, pièces manquantes, parseur bancaire OFX/CAMT/CSV avec règles auto et analyse OCR/doublons.</p>
                </div>

                <TabBar tabs={tabs} activeKey={tab} onChange={setTab} ariaLabel="Pilotage cabinet" />

                <div className="rounded-b-xl bg-white p-6 shadow-sm dark:bg-gray-800">
                    {tab === 'messages' && (
                        <div className="space-y-6">
                            <form onSubmit={(e) => { e.preventDefault(); msgForm.post(route('pilotage.messages.store'), { forceFormData: true, onSuccess: () => msgForm.reset('body', 'attachment') }); }} className="space-y-3 rounded-lg border p-4">
                                <textarea placeholder="Message ou demande de pièce justificative..." value={msgForm.data.body} onChange={(e) => msgForm.setData('body', e.target.value)} className="w-full rounded-md border-gray-300 text-sm" rows={3} required />
                                <div className="flex flex-wrap items-center gap-3">
                                    <select value={msgForm.data.entity_type} onChange={(e) => msgForm.setData('entity_type', e.target.value)} className="rounded-md border-gray-300 text-sm">
                                        <option value="general">Général</option>
                                        <option value="invoice">Facture</option>
                                        <option value="entry">Écriture</option>
                                        <option value="declaration">Déclaration fiscale</option>
                                    </select>
                                    <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={msgForm.data.is_document_request} onChange={(e) => msgForm.setData('is_document_request', e.target.checked)} /> Demande de pièce</label>
                                    <input type="file" onChange={(e) => msgForm.setData('attachment', e.target.files?.[0] || null)} className="text-xs" />
                                    <button type="submit" className="ml-auto rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white">Envoyer</button>
                                </div>
                            </form>

                            <div className="space-y-3">
                                {messages.map((m) => (
                                    <div key={m.id} className="rounded-lg border p-4 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="font-semibold">{m.author_name} <span className="ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs">{m.entity_type}</span></span>
                                            {m.is_document_request && !m.resolved_at && (
                                                <button type="button" onClick={() => router.post(route('pilotage.messages.resolve', m.id))} className="rounded bg-emerald-600 px-2.5 py-1 text-xs text-white">Marquer reçue</button>
                                            )}
                                            {m.resolved_at && <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Résolue</span>}
                                        </div>
                                        <p className="mt-2 text-gray-700 dark:text-gray-200">{m.body}</p>
                                        {m.attachment_name && <p className="mt-1 text-xs text-indigo-600">Pièce jointe : {m.attachment_name}</p>}
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {tab === 'import' && (
                        <div className="space-y-6">
                            <form onSubmit={(e) => { e.preventDefault(); ruleForm.post(route('pilotage.rules.store'), { onSuccess: () => ruleForm.reset('name', 'keyword') }); }} className="grid gap-3 rounded-lg border p-4 md:grid-cols-5">
                                <input placeholder="Nom règle" value={ruleForm.data.name} onChange={(e) => ruleForm.setData('name', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <input placeholder="Mot-clé (ex: Orange)" value={ruleForm.data.keyword} onChange={(e) => ruleForm.setData('keyword', e.target.value)} className="rounded-md border-gray-300 text-sm" required />
                                <select value={ruleForm.data.target_account_id} onChange={(e) => ruleForm.setData('target_account_id', e.target.value)} className="rounded-md border-gray-300 text-sm" required>
                                    <option value="">Compte cible</option>
                                    {accounts.map((a) => <option key={a.id} value={a.id}>{a.number} — {a.name}</option>)}
                                </select>
                                <select value={ruleForm.data.journal_id} onChange={(e) => ruleForm.setData('journal_id', e.target.value)} className="rounded-md border-gray-300 text-sm">
                                    <option value="">Journal (opt.)</option>
                                    {journals.map((j) => <option key={j.id} value={j.id}>{j.code} — {j.name}</option>)}
                                </select>
                                <button type="submit" className="rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white">Ajouter règle</button>
                            </form>

                            <form onSubmit={(e) => { e.preventDefault(); bankForm.post(route('pilotage.bank.preview'), { forceFormData: true }); }} className="flex flex-wrap items-center gap-3 rounded-lg bg-slate-50 p-4">
                                <input type="file" accept=".ofx,.xml,.csv,.txt" onChange={(e) => bankForm.setData('file', e.target.files?.[0] || null)} className="text-sm" required />
                                <button type="submit" className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white">Analyser fichier OFX / CAMT / CSV</button>
                            </form>

                            {parsedBankPreview.length > 0 && (
                                <table className="w-full text-sm">
                                    <thead className="bg-gray-50 text-xs uppercase text-gray-600">
                                        <tr><th className="p-2 text-left">Date</th><th className="p-2 text-left">Libellé</th><th className="p-2 text-right">Débit</th><th className="p-2 text-right">Crédit</th><th className="p-2 text-left">Compte suggéré</th></tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {parsedBankPreview.map((r, i) => (
                                            <tr key={i}><td className="p-2 font-mono text-xs">{r.date}</td><td className="p-2">{r.description}</td><td className="p-2 text-right font-mono">{r.debit > 0 ? formatMoney(r.debit) : '—'}</td><td className="p-2 text-right font-mono">{r.credit > 0 ? formatMoney(r.credit) : '—'}</td><td className="p-2 text-xs text-indigo-700">{r.suggested_account || '—'}</td></tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}

                            <div className="divide-y rounded-lg border">
                                {rules.map((r) => (
                                    <div key={r.id} className="flex flex-wrap items-center justify-between p-3 text-sm">
                                        <span><strong>{r.name}</strong> · mot-clé <code>{r.keyword}</code></span>
                                        <span className="font-mono text-xs text-indigo-700">→ {r.account_number} {r.account_name}</span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {tab === 'ocr' && (
                        <div className="space-y-6">
                            <p className="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-xs text-indigo-900">
                                <strong>OCR gratuit actif :</strong> {ocrEngines.length ? ocrEngines.join(' · ') : 'extraction texte/heuristique locale'} — les PDF et images scannés sont lus automatiquement dès le dépôt du fichier.
                            </p>
                            <form onSubmit={(e) => { e.preventDefault(); ocrForm.post(route('pilotage.ocr.analyze'), { forceFormData: true, onSuccess: () => ocrForm.reset('raw_text', 'file') }); }} className="space-y-3 rounded-lg border p-4">
                                <input type="file" accept=".pdf,.txt,.png,.jpg,.jpeg" onChange={(e) => ocrForm.setData('file', e.target.files?.[0] || null)} className="text-sm" />
                                <textarea placeholder="Texte extrait de la facture (ex: Fournisseur: Orange CI, FAC-2026-001, Date: 2026-12-15, HT: 100000, TVA: 18000, TTC: 118000)" value={ocrForm.data.raw_text} onChange={(e) => ocrForm.setData('raw_text', e.target.value)} className="w-full rounded-md border-gray-300 text-sm" rows={4} />
                                <button type="submit" className="rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white">Analyser &amp; détecter les anomalies</button>
                            </form>

                            <div className="divide-y rounded-lg border">
                                {scans.map((s) => (
                                    <div key={s.id} className="space-y-1 p-4 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="font-semibold">{s.original_filename} · Confiance {s.confidence} %</span>
                                            {s.duplicate_warning && <span className="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-bold text-red-800">Doublon potentiel</span>}
                                        </div>
                                        <p className="text-xs text-gray-600">Fournisseur : {s.extracted_supplier || '—'} · Réf. : {s.extracted_reference || '—'} · HT : {s.extracted_ht ?? '—'} · TVA : {s.extracted_tax ?? '—'} · TTC : {s.extracted_ttc ?? '—'}</p>
                                        {s.anomaly_flags?.map((flag: string, i: number) => (
                                            <p key={i} className="text-xs font-medium text-red-700">⚠ {flag}</p>
                                        ))}
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </ErpLayout>
    );
}
