import ApplicationLogo from '@/Components/ApplicationLogo';
import { Link } from '@inertiajs/react';
import { PropsWithChildren } from 'react';

export default function Guest({ children }: PropsWithChildren) {
    return (
        <div className="relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-slate-50 px-4 py-10 sm:px-6">
            <div aria-hidden="true" className="pointer-events-none absolute inset-x-0 top-0 h-72 bg-gradient-to-br from-brand-navy/10 via-white to-brand-gold/10" />
            <div className="relative z-10 mb-6 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm">
                <Link href="/" aria-label="FIDUCIA AFRICA — Accueil">
                    <ApplicationLogo className="h-16 w-16 fill-current text-brand-navy" />
                </Link>
            </div>

            <div className="relative z-10 w-full overflow-hidden rounded-2xl border border-slate-200 bg-white px-6 py-6 shadow-xl shadow-slate-900/5 sm:max-w-md sm:px-8">
                {children}
            </div>
        </div>
    );
}
