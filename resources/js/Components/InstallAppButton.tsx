import { useEffect, useState } from 'react';
import { Download } from 'lucide-react';

interface InstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed'; platform: string }>;
}

interface Props {
    compact?: boolean;
}

let deferredPrompt: InstallPromptEvent | null = null;
const subscribers = new Set<() => void>();

function notifySubscribers() {
    subscribers.forEach((notify) => notify());
}

if (typeof window !== 'undefined') {
    window.addEventListener('beforeinstallprompt', (event: Event) => {
        event.preventDefault();
        deferredPrompt = event as InstallPromptEvent;
        notifySubscribers();
    });
    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        notifySubscribers();
    });
}

export default function InstallAppButton({ compact = false }: Props) {
    const [available, setAvailable] = useState(Boolean(deferredPrompt));

    useEffect(() => {
        const updateAvailability = () => setAvailable(Boolean(deferredPrompt));
        subscribers.add(updateAvailability);
        updateAvailability();

        return () => {
            subscribers.delete(updateAvailability);
        };
    }, []);

    const installApp = async () => {
        const prompt = deferredPrompt;
        if (!prompt) return;

        deferredPrompt = null;
        notifySubscribers();

        try {
            await prompt.prompt();
            await prompt.userChoice;
        } catch (error) {
            console.error('Unable to show the Fiducia Africa install prompt.', error);
        }
    };

    if (!available) return null;

    return (
        <button
            type="button"
            onClick={() => { void installApp(); }}
            aria-label="Installer l’application"
            title="Installer l’application"
            className="crud-action-button"
        >
            <Download aria-hidden="true" className="h-4 w-4" />
            <span className={compact ? 'hidden sm:inline' : ''}>Installer l’application</span>
        </button>
    );
}
