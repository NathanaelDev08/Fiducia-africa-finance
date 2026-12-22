import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { CircleCheck, CircleX, Info, X } from 'lucide-react';
import { useTranslation } from '@/lib/i18n';

// ═══════════ GARDE DE CONFIRMATION AVANT SUPPRESSION ═══════════
// Enrichit TOUTES les boîtes de confirmation avec l'impact de l'action
const nativeConfirm = window.confirm.bind(window);
let patched = false;
function patchConfirm() {
    if (patched) return;
    patched = true;
    (window as any).confirm = (message?: string) => {
        const msg = String(message || '');
        const low = msg.toLowerCase();
        let impact = '';
        if (low.includes('supprim') || low.includes('delete') || low.includes('détruire')) {
            impact =
                '\n\nIMPACT DE CETTE ACTION :\n' +
                '• Suppression DÉFINITIVE — aucune annulation possible.\n' +
                '• Les données liées (calculs, historiques, rapports) seront affectées.\n' +
                '• Les documents PDF déjà générés ne pourront plus être régénérés.';
        }
        if (low.includes('bulletin') || low.includes('paie')) {
            impact += '\n• Impacte la paie : totaux, cotisations CNPS et écritures comptables liées.';
        }
        if (low.includes('facture')) {
            impact += '\n• Impacte la comptabilité : totaux, TVA et trésorerie liés.';
        }
        if (low.includes('entreprise') || low.includes('société') || low.includes('bloquer')) {
            impact += '\n• Tous les utilisateurs de cette entité perdront leur accès.';
        }
        if (low.includes('utilisateur')) {
            impact += '\n• Cet utilisateur ne pourra plus se connecter ni accéder aux données.';
        }
        return nativeConfirm(
            ' CONFIRMATION REQUISE\n\n' + msg + impact + '\n\nOK = confirmer l\'action · Annuler = abandonner'
        );
    };
}
patchConfirm();

interface Toast {
    id: number;
    type: 'success' | 'error' | 'info';
    text: string;
    activationUrl?: string;
    accessMessage?: string;
    createdUser?: {
        name: string;
        email: string;
        company: string | null;
        role: string;
        modules: string[];
        email_sent: boolean;
    };
    copyMessage?: string;
}

// ═══════════ POP-UPS (TOASTS) APRÈS CHAQUE ACTION ═══════════
export default function SystemFeedback() {
    const { t: translate } = useTranslation();
    const [toasts, setToasts] = useState<Toast[]>([]);
    const flash: any = (usePage().props as any).flash || {};

    const copyActivationLink = async (id: number, url: string) => {
        if (!navigator.clipboard?.writeText) {
            setToasts((items) => items.map((item) => item.id === id
                ? { ...item, copyMessage: translate('Copiez le lien affiché ci-dessus manuellement.') }
                : item));
            return;
        }

        try {
            await navigator.clipboard.writeText(url);
            setToasts((items) => items.map((item) => item.id === id
                ? { ...item, copyMessage: translate('Lien copié.') }
                : item));
        } catch {
            setToasts((items) => items.map((item) => item.id === id
                ? { ...item, copyMessage: translate('Copie impossible; sélectionnez le lien et copiez-le manuellement.') }
                : item));
        }
    };

    const copyAccessMessage = async (id: number, message: string) => {
        try {
            await navigator.clipboard.writeText(message);
            setToasts((items) => items.map((item) => item.id === id
                ? { ...item, copyMessage: translate('Accès copiés.') }
                : item));
        } catch {
            setToasts((items) => items.map((item) => item.id === id
                ? { ...item, copyMessage: translate('Sélectionnez les informations puis copiez-les manuellement.') }
                : item));
        }
    };

    useEffect(() => {
        patchConfirm();
        const items: Toast[] = [];
        if (flash.created_user) items.push({
            id: Date.now() + 1,
            type: flash.created_user.email_sent ? 'success' : 'error',
            text: '',
            activationUrl: flash.created_user.activation_url,
            createdUser: flash.created_user,
        });
        else if (flash.success) items.push({
            id: Date.now() + 1,
            type: 'success',
            text: flash.success,
            activationUrl: flash.activation_url || undefined,
            accessMessage: flash.access_message || undefined,
        });
        if (!flash.created_user && flash.error) items.push({
            id: Date.now() + 2,
            type: 'error',
            text: flash.error,
            activationUrl: flash.activation_url || undefined,
        });
        if (!flash.created_user && flash.info) items.push({ id: Date.now() + 3, type: 'info', text: flash.info });
        if (items.length) {
            setToasts((t) => [...t, ...items]);
            items.filter((item) => !item.activationUrl && !item.accessMessage).forEach((item) =>
                setTimeout(() => setToasts((t) => t.filter((x) => x.id !== item.id)), 5000)
            );
        }
    }, [flash.success, flash.error, flash.info, flash.activation_url, flash.access_message, flash.created_user]);

    if (toasts.length === 0) return null;

    const styles: Record<string, string> = {
        success: 'bg-green-600 border-green-700',
        error: 'bg-red-600 border-red-700',
        info: 'bg-blue-600 border-blue-700',
    };
    const icons = {
        success: CircleCheck,
        error: CircleX,
        info: Info,
    };

    return (
        <div className="fixed top-5 right-5 z-[999] flex w-full max-w-md flex-col gap-3 pointer-events-none">
            {toasts.map((t) => {
                const Icon = icons[t.type];

                return (
                    <div
                        key={t.id}
                        className={`pointer-events-auto flex items-start gap-3 px-4 py-3 rounded-xl shadow-2xl border text-white text-sm font-medium animate-[slidein_.3s_ease] ${styles[t.type]}`}
                        style={{ animation: 'sf-slidein .3s ease' }}
                    >
                        <Icon className="h-5 w-5 shrink-0" aria-hidden="true" />
                        {t.accessMessage ? (
                            <div className="min-w-0 flex-1 space-y-2">
                                <p>{translate(t.text)}</p>
                                <textarea
                                    aria-label={translate('Accès à copier')}
                                    readOnly
                                    value={t.accessMessage}
                                    onFocus={(event) => event.currentTarget.select()}
                                    rows={6}
                                    className="w-full rounded-md border border-white/30 bg-black/10 px-2 py-1 text-xs text-white"
                                />
                                <div className="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => copyAccessMessage(t.id, t.accessMessage!)}
                                        className="rounded-md bg-white/15 px-3 py-1.5 text-xs font-semibold hover:bg-white/25"
                                    >
                                        Copier les accès
                                    </button>
                                    <a
                                        href={`https://wa.me/?text=${encodeURIComponent(t.accessMessage)}`}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="rounded-md bg-white/15 px-3 py-1.5 text-xs font-semibold hover:bg-white/25"
                                    >
                                        WhatsApp
                                    </a>
                                    {t.copyMessage && <span role="status" className="text-xs">{t.copyMessage}</span>}
                                </div>
                            </div>
                        ) : t.createdUser ? (
                            <div className="min-w-0 flex-1 space-y-3">
                                <div>
                                    <h2 className="text-base font-semibold">{translate('Compte créé')}</h2>
                                    <p className="mt-1 text-xs">
                                        {t.createdUser.email_sent
                                            ? translate('Invitation envoyée par e-mail.')
                                            : translate('E-mail non envoyé. Transmettez le lien d’activation manuellement.')}
                                    </p>
                                </div>
                                <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
                                    <dt className="font-semibold">{translate('Nom')}</dt>
                                    <dd>{t.createdUser.name}</dd>
                                    <dt className="font-semibold">{translate('E-mail')}</dt>
                                    <dd className="break-all">{t.createdUser.email}</dd>
                                    <dt className="font-semibold">{translate('Entreprise')}</dt>
                                    <dd>{t.createdUser.company || '—'}</dd>
                                    <dt className="font-semibold">{translate('Rôle')}</dt>
                                    <dd>{t.createdUser.role}</dd>
                                </dl>
                                <div>
                                    <p className="mb-1 text-xs font-semibold">{translate('Modules autorisés')}</p>
                                    <div className="flex flex-wrap gap-1">
                                        {t.createdUser.modules.map((module) => (
                                            <span key={module} className="rounded bg-white/15 px-2 py-0.5 text-xs">{module}</span>
                                        ))}
                                    </div>
                                </div>
                                {t.activationUrl && (
                                    <div className="space-y-2 border-t border-white/20 pt-2">
                                        <label className="block text-xs font-semibold">{translate('Lien à transmettre (valide 24 heures)')}</label>
                                        <input
                                            aria-label={translate('Lien d’activation à transmettre')}
                                            readOnly
                                            value={t.activationUrl}
                                            onFocus={(event) => event.currentTarget.select()}
                                            className="w-full rounded-md border border-white/30 bg-black/10 px-2 py-1 text-xs text-white"
                                        />
                                        <button
                                            type="button"
                                            onClick={() => copyActivationLink(t.id, t.activationUrl!)}
                                            className="rounded-md bg-white/15 px-3 py-1.5 text-xs font-semibold hover:bg-white/25"
                                        >
                                            {translate('Copier le lien')}
                                        </button>
                                        {t.copyMessage && <span role="status" className="ml-2 text-xs">{translate(t.copyMessage)}</span>}
                                        <p className="text-xs">{translate('L’utilisateur choisira son mot de passe après activation.')}</p>
                                    </div>
                                )}
                            </div>
                        ) : t.activationUrl ? (
                            <div className="min-w-0 flex-1 space-y-2">
                                <p>{translate(t.text)}</p>
                                <input
                                    aria-label={translate('Lien d’activation à transmettre')}
                                    readOnly
                                    value={t.activationUrl}
                                    onFocus={(event) => event.currentTarget.select()}
                                    className="w-full rounded-md border border-white/30 bg-black/10 px-2 py-1 text-xs text-white"
                                />
                                <div className="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => copyActivationLink(t.id, t.activationUrl!)}
                                        className="rounded-md bg-white/15 px-3 py-1.5 text-xs font-semibold hover:bg-white/25"
                                    >
                                        {translate('Copier le lien')}
                                    </button>
                                    {t.copyMessage && <span role="status" className="text-xs">{t.copyMessage}</span>}
                                </div>
                            </div>
                        ) : <span className="flex-1">{translate(t.text)}</span>}
                        <button
                            type="button"
                            aria-label={translate('Fermer la notification')}
                            onClick={() => setToasts((x) => x.filter((y) => y.id !== t.id))}
                            className="opacity-70 hover:opacity-100 text-base leading-none"
                        >
                            <X className="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>
                );
            })}
            <style>{'@keyframes sf-slidein{from{transform:translateX(60px);opacity:0}to{transform:translateX(0);opacity:1}}'}</style>
        </div>
    );
}
