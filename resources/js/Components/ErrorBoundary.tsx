import { Component, ErrorInfo, ReactNode } from 'react';
import { AlertTriangle, Home, RefreshCw } from 'lucide-react';

interface Props {
    children: ReactNode;
}

interface State {
    hasError: boolean;
    message: string;
}

export default class ErrorBoundary extends Component<Props, State> {
    public state: State = {
        hasError: false,
        message: '',
    };

    public static getDerivedStateFromError(error: Error): State {
        return {
            hasError: true,
            message: error?.message || 'Une erreur inattendue est survenue dans l’interface.',
        };
    }

    public componentDidCatch(error: Error, errorInfo: ErrorInfo): void {
        if (import.meta.env.DEV) {
            // eslint-disable-next-line no-console
            console.error('ErrorBoundary caught:', error, errorInfo);
        }
    }

    private handleReload = () => {
        window.location.reload();
    };

    private handleGoHome = () => {
        window.location.href = '/';
    };

    public render() {
        if (!this.state.hasError) {
            return this.props.children;
        }

        return (
            <div className="flex min-h-[100dvh] items-center justify-center bg-slate-50 p-6 dark:bg-gray-900">
                <div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <div className="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                        <AlertTriangle className="h-6 w-6" aria-hidden="true" />
                    </div>
                    <h1 className="text-lg font-bold text-slate-900 dark:text-gray-100">
                        Oups, un problème d’affichage est survenu
                    </h1>
                    <p className="mt-2 text-sm text-slate-600 dark:text-gray-300">
                        La page a rencontré une erreur inattendue. Vous pouvez recharger la page ou revenir à l’accueil.
                    </p>
                    {this.state.message && (
                        <p className="mt-3 rounded-lg bg-slate-100 px-3 py-2 font-mono text-xs text-slate-600 dark:bg-gray-900 dark:text-gray-400">
                            {this.state.message}
                        </p>
                    )}
                    <div className="mt-6 flex flex-wrap items-center justify-center gap-3">
                        <button
                            type="button"
                            onClick={this.handleReload}
                            className="inline-flex items-center gap-2 rounded-lg bg-brand-navy px-4 py-2 text-sm font-medium text-white hover:bg-brand-navy/90"
                        >
                            <RefreshCw className="h-4 w-4" aria-hidden="true" />
                            Recharger
                        </button>
                        <button
                            type="button"
                            onClick={this.handleGoHome}
                            className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200"
                        >
                            <Home className="h-4 w-4" aria-hidden="true" />
                            Accueil
                        </button>
                    </div>
                </div>
            </div>
        );
    }
}
