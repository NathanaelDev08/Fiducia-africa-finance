import ErpLayout from '@/Layouts/ErpLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowUpRight, Bot, Play, Send, Sparkles, Trash2 } from 'lucide-react';
import { useMoneyFormatter } from '@/lib/formatMoney';
import ChatMarkdown from '@/Components/ChatMarkdown';
import type { ChatAction } from '@/Components/AiAssistantWidget';

interface Props {
    messages: Array<{
        id: number;
        role: 'user' | 'assistant';
        content: string;
        provider: string | null;
        actions?: ChatAction[];
        created_at: string;
    }>;
    aiStatus: { provider: string; model: string; remote_configured: boolean };
    ocrEngines: string[];
    companySnapshot: {
        cash: number;
        revenue: number;
        expenses: number;
        net_result: number;
        receivables: number;
        payables: number;
        overdue_taxes: number;
        unposted_payrolls: number;
        employees_active: number;
        ocr_anomalies: number;
    };
}

const SUGGESTIONS = [
    'Fais-moi un diagnostic financier complet de mon entreprise',
    'Quelles sont mes factures clients impayées ?',
    'Guide-moi sur le fonctionnement du système selon mes droits',
    'Quelles déclarations sociales et fiscales CI dois-je préparer ?',
];

export default function AiAssistant({ messages, aiStatus, ocrEngines, companySnapshot }: Props) {
    const { formatMoney } = useMoneyFormatter();
    const form = useForm({ message: '' });

    const submit = (text?: string) => {
        const value = (text ?? form.data.message).trim();
        if (!value) return;
        if (text) {
            router.post(route('ai.send'), { message: value }, { preserveScroll: true });
            return;
        }
        form.post(route('ai.send'), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    const runAction = (act: ChatAction) => {
        if (act.type === 'navigate' && act.href) {
            router.visit(act.href);
            return;
        }
        if (act.type === 'execute' && act.action) {
            router.post(route('ai.action'), { action: act.action, payload: (act.payload ?? {}) as Record<string, string | number | boolean> }, { preserveScroll: true });
        }
    };

    return (
        <ErpLayout>
            <Head title="Assistant IA Fiducia" />
            <div className="mx-auto grid max-w-7xl grid-cols-1 gap-6 py-4 lg:grid-cols-3">
                <div className="flex h-[min(78dvh,46rem)] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:col-span-2">
                    <header className="flex flex-wrap items-center justify-between gap-2 border-b bg-brand-navy px-5 py-4 text-white">
                        <div>
                            <h1 className="flex items-center gap-2 text-lg font-bold">
                                <Sparkles className="h-5 w-5 text-brand-gold" />
                                Assistant IA Financier &amp; SYSCOHADA
                            </h1>
                            <p className="text-xs text-blue-100">
                                Modèle actif : <strong>{aiStatus.remote_configured ? `${aiStatus.provider.toUpperCase()} (${aiStatus.model})` : 'Analyse locale connectée aux données réelles'}</strong>
                            </p>
                        </div>
                        {messages.length > 0 && (
                            <button
                                type="button"
                                onClick={() => router.delete(route('ai.clear'), { preserveScroll: true })}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-white/10 px-3 py-1.5 text-xs font-medium hover:bg-white/20"
                            >
                                <Trash2 className="h-3.5 w-3.5" /> Effacer
                            </button>
                        )}
                    </header>

                    <div className="flex-1 space-y-4 overflow-y-auto p-5">
                        {messages.length === 0 ? (
                            <div className="space-y-4 py-8 text-center">
                                <Bot className="mx-auto h-10 w-10 text-brand-navy/60" />
                                <p className="text-sm text-gray-600 dark:text-gray-300">
                                    Posez n’importe quelle question sur votre comptabilité, trésorerie, paie, fiscalité ou vos droits d’accès.
                                </p>
                                <div className="flex flex-wrap justify-center gap-2">
                                    {SUGGESTIONS.map((s) => (
                                        <button
                                            key={s}
                                            type="button"
                                            onClick={() => submit(s)}
                                            className="rounded-full border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700 hover:border-brand-navy hover:text-brand-navy dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200"
                                        >
                                            {s}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        ) : messages.map((m) => (
                            <div key={m.id} className={`flex flex-col ${m.role === 'user' ? 'items-end' : 'items-start'}`}>
                                <div className={`max-w-[85%] rounded-2xl px-4 py-3 text-sm ${
                                    m.role === 'user'
                                        ? 'whitespace-pre-wrap bg-brand-navy text-white'
                                        : 'bg-slate-100 text-slate-800 dark:bg-gray-700 dark:text-gray-100'
                                }`}>
                                    {m.role === 'user' ? m.content : <ChatMarkdown content={m.content} />}
                                    {m.provider && m.role === 'assistant' && (
                                        <div className="mt-2 text-[10px] opacity-60">Source : {m.provider}</div>
                                    )}
                                </div>
                                {m.role === 'assistant' && m.actions && m.actions.length > 0 && (
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        {m.actions.map((act, idx) => (
                                            <button
                                                key={idx}
                                                type="button"
                                                onClick={() => runAction(act)}
                                                className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
                                                    act.type === 'execute'
                                                        ? 'bg-brand-navy text-white hover:bg-brand-navy/90'
                                                        : 'border border-slate-300 bg-white text-slate-700 hover:border-brand-navy hover:text-brand-navy dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200'
                                                }`}
                                            >
                                                {act.type === 'execute' ? <Play className="h-3.5 w-3.5" /> : <ArrowUpRight className="h-3.5 w-3.5" />}
                                                {act.label}
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>

                    <form onSubmit={(e) => { e.preventDefault(); submit(); }} className="flex gap-2 border-t p-4 dark:border-gray-700">
                        <input
                            type="text"
                            value={form.data.message}
                            onChange={(e) => form.setData('message', e.target.value)}
                            placeholder="Écrivez votre question ou demandez une action..."
                            className="flex-1 rounded-xl border-slate-300 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                            disabled={form.processing}
                        />
                        <button
                            type="submit"
                            disabled={form.processing || !form.data.message.trim()}
                            className="inline-flex items-center gap-2 rounded-xl bg-brand-navy px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                        >
                            <Send className="h-4 w-4" /> Envoyer
                        </button>
                    </form>
                </div>

                <aside className="space-y-4">
                    <section className="rounded-2xl border bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <h2 className="mb-3 text-sm font-bold uppercase text-gray-500">Contexte live injecté à l’IA</h2>
                        <dl className="space-y-2 text-sm">
                            <div className="flex justify-between"><dt>Trésorerie (Cl. 5)</dt><dd className="font-mono font-semibold">{formatMoney(companySnapshot.cash)}</dd></div>
                            <div className="flex justify-between"><dt>Produits (Cl. 7)</dt><dd className="font-mono text-emerald-700">{formatMoney(companySnapshot.revenue)}</dd></div>
                            <div className="flex justify-between"><dt>Charges (Cl. 6)</dt><dd className="font-mono text-rose-700">{formatMoney(companySnapshot.expenses)}</dd></div>
                            <div className="flex justify-between border-t pt-2"><dt>Résultat net</dt><dd className="font-mono font-bold">{formatMoney(companySnapshot.net_result)}</dd></div>
                            <div className="flex justify-between"><dt>Créances clients</dt><dd className="font-mono">{formatMoney(companySnapshot.receivables)}</dd></div>
                            <div className="flex justify-between"><dt>Dettes fournisseurs</dt><dd className="font-mono">{formatMoney(companySnapshot.payables)}</dd></div>
                            <div className="flex justify-between"><dt>Fisc en retard</dt><dd className="font-mono font-bold text-red-700">{companySnapshot.overdue_taxes}</dd></div>
                            <div className="flex justify-between"><dt>Paies à comptabiliser</dt><dd className="font-mono font-bold text-amber-700">{companySnapshot.unposted_payrolls}</dd></div>
                            <div className="flex justify-between"><dt>Anomalies OCR</dt><dd className="font-mono font-bold">{companySnapshot.ocr_anomalies}</dd></div>
                        </dl>
                    </section>

                    <section className="rounded-2xl border bg-white p-5 text-xs shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <h2 className="mb-2 font-bold uppercase text-gray-500">Moteurs gratuits configurés</h2>
                        <p className="mb-2"><strong>OCR détectés :</strong> {ocrEngines.length ? ocrEngines.join(', ') : 'analyse texte/heuristique'}</p>
                        <p className="leading-5 text-gray-600 dark:text-gray-300">
                            Pour activer un LLM gratuit en direct sur Render, définissez <code>GEMINI_API_KEY</code> (Google AI Studio) ou <code>GROQ_API_KEY</code> (Groq free tier).
                        </p>
                    </section>
                </aside>
            </div>
        </ErpLayout>
    );
}
