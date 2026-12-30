import { FormEvent, useEffect, useRef, useState } from 'react';
import { ArrowUpRight, Bot, Maximize2, Play, Send, Sparkles, Trash2, X } from 'lucide-react';
import { Link, router } from '@inertiajs/react';
import ChatMarkdown from '@/Components/ChatMarkdown';

export interface ChatAction {
    label: string;
    type: 'navigate' | 'execute';
    href?: string;
    action?: string;
    payload?: Record<string, unknown>;
}

interface ChatMessage {
    id: number;
    role: 'user' | 'assistant';
    content: string;
    provider?: string | null;
    actions?: ChatAction[];
}

interface AiStatus {
    provider: string;
    model: string;
    remote_configured: boolean;
}

const QUICK_PROMPTS = [
    'Quelle est ma trésorerie actuelle ?',
    'Quelles sont mes factures clients impayées ?',
    'Quelles paies restent à comptabiliser ?',
    'Guide-moi selon mes droits',
];

function csrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export default function AiAssistantWidget() {
    const [open, setOpen] = useState(false);
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [status, setStatus] = useState<AiStatus | null>(null);
    const [input, setInput] = useState('');
    const [sending, setSending] = useState(false);
    const [loaded, setLoaded] = useState(false);
    const endRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open || loaded) return;
        fetch(route('ai.history'), { headers: { Accept: 'application/json' } })
            .then((res) => (res.ok ? res.json() : null))
            .then((data) => {
                if (data) {
                    setMessages(Array.isArray(data.messages) ? data.messages : []);
                    setStatus(data.status || null);
                }
                setLoaded(true);
            })
            .catch(() => setLoaded(true));
    }, [open, loaded]);

    useEffect(() => {
        if (open) {
            endRef.current?.scrollIntoView({ behavior: 'smooth' });
        }
    }, [messages.length, open]);

    const sendMessage = async (text: string) => {
        const trimmed = text.trim();
        if (!trimmed || sending) return;

        const tempId = Date.now();
        setMessages((prev) => [...prev, { id: tempId, role: 'user', content: trimmed }]);
        setInput('');
        setSending(true);

        try {
            const response = await fetch(route('ai.send'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ message: trimmed }),
            });
            const data = await response.json();
            if (response.ok && data.assistant_message) {
                setMessages((prev) => [
                    ...prev.filter((m) => m.id !== tempId),
                    data.user_message,
                    data.assistant_message,
                ]);
                if (data.status) setStatus(data.status);
            } else {
                setMessages((prev) => [
                    ...prev,
                    { id: Date.now() + 1, role: 'assistant', content: 'Désolé, une erreur est survenue lors de la génération de la réponse.' },
                ]);
            }
        } catch {
            setMessages((prev) => [
                ...prev,
                { id: Date.now() + 1, role: 'assistant', content: 'Connexion impossible avec l’assistant IA pour le moment.' },
            ]);
        } finally {
            setSending(false);
        }
    };

    const runAction = async (act: ChatAction) => {
        if (act.type === 'navigate' && act.href) {
            setOpen(false);
            router.visit(act.href);
            return;
        }
        if (act.type === 'execute' && act.action && !sending) {
            setSending(true);
            try {
                const response = await fetch(route('ai.action'), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-XSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify({ action: act.action, payload: act.payload ?? {} }),
                });
                const data = await response.json();
                if (data?.assistant_message) {
                    setMessages((prev) => [...prev, data.assistant_message]);
                }
            } finally {
                setSending(false);
            }
        }
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        void sendMessage(input);
    };

    const clearHistory = async () => {
        await fetch(route('ai.clear'), {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrfToken() },
        });
        setMessages([]);
    };

    const providerLabel = status?.remote_configured
        ? `${status.provider.toUpperCase()} · ${status.model}`
        : 'Analyse locale connectée';

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen((prev) => !prev)}
                aria-label="Ouvrir l’assistant IA Fiducia"
                title="Assistant IA Fiducia"
                className="fixed bottom-5 right-5 z-40 inline-flex h-12 items-center gap-2 rounded-full bg-brand-navy px-4 text-sm font-semibold text-white shadow-lg transition hover:scale-[1.03] hover:bg-brand-navy/95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-gold print:hidden"
            >
                <Sparkles className="h-4 w-4 text-brand-gold" aria-hidden="true" />
                <span className="hidden sm:inline">Assistant IA</span>
            </button>

            {open && (
                <div
                    role="dialog"
                    aria-label="Assistant IA Fiducia"
                    className="fixed bottom-20 right-5 z-50 flex h-[min(36rem,78dvh)] w-[min(27rem,calc(100vw-2.5rem))] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-gray-700 dark:bg-gray-800 print:hidden"
                >
                    <header className="flex items-center justify-between gap-2 bg-brand-navy px-4 py-3 text-white">
                        <div className="min-w-0">
                            <div className="flex items-center gap-2 text-sm font-bold">
                                <Bot className="h-4 w-4 text-brand-gold" />
                                Assistant IA Fiducia
                            </div>
                            <p className="truncate text-[11px] text-blue-100">{providerLabel}</p>
                        </div>
                        <div className="flex items-center gap-1">
                            <Link
                                href={route('ai.index')}
                                title="Ouvrir en plein écran"
                                className="rounded-lg p-1.5 text-blue-100 hover:bg-white/10 hover:text-white"
                            >
                                <Maximize2 className="h-4 w-4" />
                            </Link>
                            {messages.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => void clearHistory()}
                                    title="Effacer la conversation"
                                    className="rounded-lg p-1.5 text-blue-100 hover:bg-white/10 hover:text-white"
                                >
                                    <Trash2 className="h-4 w-4" />
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={() => setOpen(false)}
                                aria-label="Fermer l’assistant IA"
                                className="rounded-lg p-1.5 text-blue-100 hover:bg-white/10 hover:text-white"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                    </header>

                    <div className="flex-1 space-y-3 overflow-y-auto p-3 text-sm">
                        {messages.length === 0 && (
                            <div className="space-y-3 py-2">
                                <p className="rounded-xl bg-slate-100 p-3 text-xs leading-5 text-slate-700 dark:bg-gray-700 dark:text-gray-200">
                                    Bonjour ! Posez-moi vos questions sur vos données en direct, vos droits d’accès ou lancez une action guidée.
                                </p>
                                <div className="flex flex-wrap gap-1.5">
                                    {QUICK_PROMPTS.map((prompt) => (
                                        <button
                                            key={prompt}
                                            type="button"
                                            onClick={() => void sendMessage(prompt)}
                                            className="rounded-full border border-slate-200 bg-white px-2.5 py-1 text-left text-xs text-slate-700 hover:border-brand-navy hover:text-brand-navy dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200"
                                        >
                                            {prompt}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        )}

                        {messages.map((msg) => (
                            <div
                                key={msg.id}
                                className={`flex flex-col ${msg.role === 'user' ? 'items-end' : 'items-start'}`}
                            >
                                <div
                                    className={`max-w-[90%] rounded-2xl px-3.5 py-2.5 text-xs ${
                                        msg.role === 'user'
                                            ? 'whitespace-pre-wrap bg-brand-navy text-white'
                                            : 'bg-slate-100 text-slate-800 dark:bg-gray-700 dark:text-gray-100'
                                    }`}
                                >
                                    {msg.role === 'user' ? msg.content : <ChatMarkdown content={msg.content} />}
                                </div>
                                {msg.role === 'assistant' && msg.actions && msg.actions.length > 0 && (
                                    <div className="mt-1.5 flex max-w-[90%] flex-wrap gap-1.5">
                                        {msg.actions.map((act, idx) => (
                                            <button
                                                key={idx}
                                                type="button"
                                                disabled={sending}
                                                onClick={() => void runAction(act)}
                                                className={`inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-[11px] font-semibold transition ${
                                                    act.type === 'execute'
                                                        ? 'bg-brand-navy text-white hover:bg-brand-navy/90'
                                                        : 'border border-slate-300 bg-white text-slate-700 hover:border-brand-navy hover:text-brand-navy dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200'
                                                }`}
                                            >
                                                {act.type === 'execute' ? <Play className="h-3 w-3" /> : <ArrowUpRight className="h-3 w-3" />}
                                                {act.label}
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        ))}

                        {sending && (
                            <div className="flex justify-start">
                                <div className="rounded-2xl bg-slate-100 px-3.5 py-2 text-xs text-slate-500 dark:bg-gray-700 dark:text-gray-300">
                                    Analyse en cours...
                                </div>
                            </div>
                        )}
                        <div ref={endRef} />
                    </div>

                    <form onSubmit={handleSubmit} className="flex items-center gap-2 border-t border-slate-200 p-2.5 dark:border-gray-700">
                        <input
                            type="text"
                            value={input}
                            onChange={(e) => setInput(e.target.value)}
                            placeholder="Votre question ou action..."
                            className="flex-1 rounded-xl border-slate-300 text-xs focus:border-brand-navy focus:ring-brand-navy/20 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                            disabled={sending}
                        />
                        <button
                            type="submit"
                            disabled={sending || !input.trim()}
                            aria-label="Envoyer"
                            className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-navy text-white disabled:opacity-50"
                        >
                            <Send className="h-4 w-4" />
                        </button>
                    </form>
                </div>
            )}
        </>
    );
}
