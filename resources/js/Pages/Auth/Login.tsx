import { FormEventHandler, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, Eye, EyeOff, LockKeyhole, ShieldCheck } from 'lucide-react';
import InstallAppButton from '@/Components/InstallAppButton';

export default function Login({ status }: { status?: string }) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const [showPassword, setShowPassword] = useState(false);
    const isBlocked = new URLSearchParams(window.location.search).has('blocked');

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('login'));
    };

    return (
        <div className="min-h-[100dvh] bg-white lg:grid lg:grid-cols-[minmax(0,1.05fr)_minmax(440px,0.95fr)]">
            <Head title="Connexion" />

            <aside className="relative hidden min-h-[100dvh] flex-col justify-between overflow-hidden bg-[#10264a] px-12 py-10 text-white lg:flex xl:px-20">
                <div aria-hidden="true" className="pointer-events-none absolute -left-40 -top-40 h-[32rem] w-[32rem] rounded-full bg-[#b8860b]/20 blur-3xl" />
                <div aria-hidden="true" className="pointer-events-none absolute -bottom-48 -right-32 h-[36rem] w-[36rem] rounded-full bg-blue-400/15 blur-3xl" />
                <div aria-hidden="true" className="pointer-events-none absolute inset-0 opacity-[0.08] [background-image:linear-gradient(rgba(255,255,255,0.5)_1px,transparent_1px),linear-gradient(90deg,rgba(255,255,255,0.5)_1px,transparent_1px)] [background-size:48px_48px]" />

                <Link href="/" className="relative z-10 inline-flex w-fit items-center gap-4 rounded-2xl bg-white px-5 py-3 shadow-lg shadow-black/10">
                    <img src="/images/logo.png" alt="" className="h-14 w-auto object-contain" />
                    <span className="border-l border-slate-200 pl-4">
                        <span className="block text-lg font-bold tracking-wide text-[#1a3a6a]">
                            FIDUCIA <span className="text-[#b8860b]">AFRIC</span>
                        </span>
                        <span className="mt-0.5 block text-[0.65rem] font-medium uppercase tracking-[0.18em] text-slate-500">
                            Conseils et Finances
                        </span>
                    </span>
                </Link>

                <div className="relative z-10 max-w-2xl py-14">
                    <div className="mb-6 inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-4 py-2 text-sm font-medium text-blue-100">
                        <ShieldCheck aria-hidden="true" className="h-4 w-4 text-amber-300" />
                        Votre espace de gestion sécurisé
                    </div>
                    <h2 className="max-w-xl text-4xl font-semibold leading-tight tracking-tight xl:text-5xl">
                        Pilotez votre activité avec clarté et confiance.
                    </h2>
                    <p className="mt-6 max-w-lg text-lg leading-8 text-blue-100/80">
                        Retrouvez vos outils essentiels dans un espace unique, pensé pour simplifier la gestion de votre entreprise.
                    </p>
                    <div className="mt-10 flex flex-wrap gap-3">
                        {['Comptabilité', 'Paie', 'Fiscalité', 'Trésorerie'].map((module) => (
                            <span key={module} className="rounded-full border border-white/15 bg-white/10 px-4 py-2 text-sm text-white/90">
                                {module}
                            </span>
                        ))}
                    </div>
                </div>

                <p className="relative z-10 text-sm text-blue-100/60">
                    FIDUCIA AFRIC <span className="mx-2">·</span> Conseils et Finances
                </p>
            </aside>

            <main className="flex min-h-[100dvh] flex-col px-5 py-7 sm:px-10 lg:px-12 lg:py-10">
                <div className="mx-auto flex w-full max-w-[32rem] flex-1 flex-col">
                    <Link href="/" className="mb-8 inline-flex items-center gap-3 lg:hidden">
                        <img src="/images/logo.png" alt="" className="h-12 w-auto object-contain" />
                        <span>
                            <span className="block text-lg font-bold tracking-wide text-[#1a3a6a]">
                                FIDUCIA <span className="text-[#b8860b]">AFRIC</span>
                            </span>
                            <span className="block text-[0.65rem] font-medium uppercase tracking-[0.16em] text-slate-500">
                                Conseils et Finances
                            </span>
                        </span>
                    </Link>

                    <div className="flex flex-1 items-center">
                        <section className="w-full">
                            <div className="mb-8">
                                <span className="mb-4 inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-[#1a3a6a]/[0.07] text-[#1a3a6a]">
                                    <LockKeyhole aria-hidden="true" className="h-6 w-6" />
                                </span>
                                <h1 className="text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
                                    Connexion
                                </h1>
                                <p className="mt-3 text-base leading-7 text-slate-600">
                                    Accédez à votre espace FIDUCIA AFRIC.
                                </p>
                            </div>

                            {isBlocked && (
                                <div role="alert" className="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm leading-6 text-red-800">
                                    L’accès de votre entreprise au système a été suspendu. Contactez votre prestataire.
                                </div>
                            )}

                            {status && (
                                <p role="status" className="mb-5 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm leading-6 text-green-800">
                                    {status}
                                </p>
                            )}

                            <form onSubmit={submit} className="space-y-5">
                                <div>
                                    <label htmlFor="email" className="mb-2 block text-sm font-semibold text-slate-700">
                                        Adresse e-mail
                                    </label>
                                    <input
                                        id="email"
                                        type="email"
                                        name="email"
                                        value={data.email}
                                        onChange={(event) => setData('email', event.target.value)}
                                        placeholder="vous@entreprise.com"
                                        autoComplete="email"
                                        autoFocus
                                        required
                                        aria-invalid={Boolean(errors.email)}
                                        aria-describedby={errors.email ? 'email-error' : undefined}
                                        className="h-12 w-full rounded-xl border border-slate-300 bg-white px-4 text-base text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#1a3a6a] focus:ring-4 focus:ring-[#1a3a6a]/10"
                                    />
                                    {errors.email && (
                                        <p id="email-error" className="mt-2 text-sm font-medium text-red-600">
                                            {errors.email}
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label htmlFor="password" className="mb-2 block text-sm font-semibold text-slate-700">
                                        Mot de passe
                                    </label>
                                    <div className="relative">
                                        <input
                                            id="password"
                                            type={showPassword ? 'text' : 'password'}
                                            name="password"
                                            value={data.password}
                                            onChange={(event) => setData('password', event.target.value)}
                                            placeholder="Saisissez votre mot de passe"
                                            autoComplete="current-password"
                                            required
                                            aria-invalid={Boolean(errors.password)}
                                            aria-describedby={errors.password ? 'password-error' : undefined}
                                            className="h-12 w-full rounded-xl border border-slate-300 bg-white px-4 pr-12 text-base text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#1a3a6a] focus:ring-4 focus:ring-[#1a3a6a]/10"
                                        />
                                        <button
                                            type="button"
                                            onClick={() => setShowPassword((visible) => !visible)}
                                            aria-label={showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                                            aria-pressed={showPassword}
                                            className="absolute inset-y-0 right-0 inline-flex w-12 items-center justify-center rounded-r-xl text-slate-500 transition hover:text-[#1a3a6a] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-4px] focus-visible:outline-[#1a3a6a]"
                                        >
                                            {showPassword
                                                ? <EyeOff aria-hidden="true" className="h-5 w-5" />
                                                : <Eye aria-hidden="true" className="h-5 w-5" />}
                                        </button>
                                    </div>
                                    {errors.password && (
                                        <p id="password-error" className="mt-2 text-sm font-medium text-red-600">
                                            {errors.password}
                                        </p>
                                    )}
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                                    <label htmlFor="remember" className="inline-flex cursor-pointer items-center gap-2.5 text-sm text-slate-600">
                                        <input
                                            id="remember"
                                            type="checkbox"
                                            checked={data.remember}
                                            onChange={(event) => setData('remember', event.target.checked)}
                                            className="h-4 w-4 rounded border-slate-300 text-[#1a3a6a] focus:ring-[#1a3a6a]"
                                        />
                                        Se souvenir de moi
                                    </label>
                                    <Link
                                        href={route('password.request')}
                                        className="text-sm font-semibold text-[#1a3a6a] underline-offset-4 transition hover:text-[#142c52] hover:underline"
                                    >
                                        Mot de passe oublié ?
                                    </Link>
                                </div>

                                <button
                                    type="submit"
                                    disabled={processing}
                                    className="group inline-flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-[#1a3a6a] px-5 font-semibold text-white shadow-lg shadow-[#1a3a6a]/20 transition hover:bg-[#142c52] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1a3a6a] disabled:cursor-wait disabled:opacity-70"
                                >
                                    {processing ? 'Connexion en cours…' : 'Se connecter'}
                                    {!processing && <ArrowRight aria-hidden="true" className="h-4 w-4 transition-transform group-hover:translate-x-1" />}
                                </button>
                            </form>

                            <p className="mt-7 text-center text-sm leading-6 text-slate-600">
                                Pas encore de compte ? Contactez votre administrateur.
                            </p>
                        </section>
                    </div>

                    <footer className="pt-8 text-center">
                        <p className="text-xs leading-5 text-slate-500">
                            FIDUCIA AFRIC <span className="mx-1.5">·</span> Comptabilité, paie et fiscalité
                        </p>
                        <div className="mt-3 flex justify-center">
                            <InstallAppButton />
                        </div>
                    </footer>
                </div>
            </main>
        </div>
    );
}
