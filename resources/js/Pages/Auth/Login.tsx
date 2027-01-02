import { FormEventHandler, KeyboardEvent, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, ArrowRight, Eye, EyeOff, LockKeyhole, ShieldCheck } from 'lucide-react';
import InstallAppButton from '@/Components/InstallAppButton';

export default function Login({ status }: { status?: string }) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const [showPassword, setShowPassword] = useState(false);
    const [capsLockOn, setCapsLockOn] = useState(false);
    const [sharedDevice, setSharedDevice] = useState(false);
    const [passwordTypedManually, setPasswordTypedManually] = useState(false);
    const isBlocked = new URLSearchParams(window.location.search).has('blocked');

    const handleCapsCheck = (event: KeyboardEvent<HTMLInputElement>) => {
        if (typeof event.getModifierState === 'function') {
            setCapsLockOn(event.getModifierState('CapsLock'));
        }
    };

    const toggleSharedDevice = (checked: boolean) => {
        setSharedDevice(checked);
        if (checked) {
            setData((prev) => ({ ...prev, password: '', remember: false }));
            setShowPassword(false);
            setPasswordTypedManually(false);
        }
    };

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

                <Link href="/" className="relative z-10 inline-flex w-fit items-center gap-3.5 rounded-2xl bg-white px-4 py-2.5 shadow-lg shadow-black/10 transition hover:shadow-xl">
                    <img src="/images/logo.png" alt="FIDUCIA AFRIC" className="h-12 w-auto object-contain" />
                    <span className="border-l border-slate-200 pl-3.5 text-xs font-semibold uppercase tracking-[0.18em] text-[#1a3a6a]">
                        Conseils &amp; Finances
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
                        Retrouvez votre comptabilité SYSCOHADA, votre paie CI/UEMOA, vos déclarations FNE/DGI et votre Assistant IA dans un espace unique.
                    </p>
                    <div className="mt-10 flex flex-wrap gap-3">
                        {['SYSCOHADA · Odoo v19', 'Paie CI / UEMOA', 'FNE / DGI', 'Trésorerie & IA'].map((module) => (
                            <span key={module} className="rounded-full border border-white/15 bg-white/10 px-4 py-2 text-sm text-white/90">
                                {module}
                            </span>
                        ))}
                    </div>
                </div>

                <p className="relative z-10 text-sm text-blue-100/60">
                    FIDUCIA AFRIC <span className="mx-2">·</span> Conseils et Finances · Zone UEMOA
                </p>
            </aside>

            <main className="flex min-h-[100dvh] flex-col px-5 py-7 sm:px-10 lg:px-12 lg:py-10">
                <div className="mx-auto flex w-full max-w-[32rem] flex-1 flex-col">
                    <div className="mb-6 flex items-center justify-between gap-3">
                        <Link href="/" className="inline-flex items-center gap-2.5 lg:hidden">
                            <img src="/images/logo.png" alt="FIDUCIA AFRIC" className="h-10 w-auto object-contain" />
                            <span className="text-xs font-semibold uppercase tracking-[0.16em] text-slate-600">
                                Conseils &amp; Finances
                            </span>
                        </Link>
                        <Link
                            href="/"
                            className="ml-auto inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900"
                        >
                            <ArrowLeft aria-hidden="true" className="h-3.5 w-3.5" />
                            Retour au site
                        </Link>
                    </div>

                    <div className="flex flex-1 items-center">
                        <section className="w-full">
                            <div className="mb-7">
                                <span className="mb-4 inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-[#1a3a6a]/[0.07] text-[#1a3a6a]">
                                    <LockKeyhole aria-hidden="true" className="h-6 w-6" />
                                </span>
                                <h1 className="text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
                                    Connexion
                                </h1>
                                <p className="mt-2.5 text-base leading-7 text-slate-600">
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

                            <form onSubmit={submit} autoComplete={sharedDevice ? 'off' : 'on'} className="space-y-5">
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
                                        autoComplete={sharedDevice ? 'off' : 'email'}
                                        autoFocus
                                        required
                                        aria-invalid={Boolean(errors.email)}
                                        aria-describedby={errors.email ? 'email-error' : undefined}
                                        className="h-12 w-full rounded-xl border border-slate-300 bg-white px-4 text-base text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#1a3a6a] focus:ring-4 focus:ring-[#1a3a6a]/10 [&:-webkit-autofill]:shadow-[inset_0_0_0_1000px_#ffffff] [&:-webkit-autofill]:[-webkit-text-fill-color:#0f172a]"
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
                                            onChange={(event) => {
                                                setPasswordTypedManually(true);
                                                setData('password', event.target.value);
                                            }}
                                            onKeyUp={handleCapsCheck}
                                            onKeyDown={handleCapsCheck}
                                            placeholder="Saisissez votre mot de passe"
                                            autoComplete={sharedDevice ? 'new-password' : 'current-password'}
                                            required
                                            aria-invalid={Boolean(errors.password)}
                                            aria-describedby={errors.password ? 'password-error' : undefined}
                                            className="h-12 w-full rounded-xl border border-slate-300 bg-white px-4 pr-12 text-base text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#1a3a6a] focus:ring-4 focus:ring-[#1a3a6a]/10 [&:-webkit-autofill]:shadow-[inset_0_0_0_1000px_#ffffff] [&:-webkit-autofill]:[-webkit-text-fill-color:#0f172a]"
                                        />
                                        {(passwordTypedManually || data.password === '') && (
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
                                        )}
                                    </div>
                                    {capsLockOn && (
                                        <p className="mt-1.5 inline-flex items-center gap-1.5 text-xs font-medium text-amber-700">
                                            <AlertTriangle className="h-3.5 w-3.5" />
                                            Touche Verr. Maj (Caps Lock) activée
                                        </p>
                                    )}
                                    {errors.password && (
                                        <p id="password-error" className="mt-2 text-sm font-medium text-red-600">
                                            {errors.password}
                                        </p>
                                    )}
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                                    <label htmlFor="remember" className="inline-flex cursor-pointer items-center gap-2.5 text-sm text-slate-600 select-none">
                                        <input
                                            id="remember"
                                            type="checkbox"
                                            checked={data.remember}
                                            disabled={sharedDevice}
                                            onChange={(event) => setData('remember', event.target.checked)}
                                            className="mr-2 h-4 w-4 rounded border-slate-300 text-[#1a3a6a] focus:ring-[#1a3a6a] disabled:opacity-50"
                                        />
                                        <span>Se souvenir de moi</span>
                                    </label>
                                    <Link
                                        href={route('password.request')}
                                        className="text-sm font-semibold text-[#1a3a6a] underline-offset-4 transition hover:text-[#142c52] hover:underline"
                                    >
                                        Mot de passe oublié ?
                                    </Link>
                                </div>

                                <div className="rounded-xl border border-slate-200 bg-slate-50/80 px-3.5 py-2.5">
                                    <label htmlFor="shared-device" className="flex cursor-pointer items-center gap-2.5 text-xs text-slate-600 select-none">
                                        <input
                                            id="shared-device"
                                            type="checkbox"
                                            checked={sharedDevice}
                                            onChange={(event) => toggleSharedDevice(event.target.checked)}
                                            className="mr-1.5 h-3.5 w-3.5 rounded border-slate-300 text-[#1a3a6a] focus:ring-[#1a3a6a]"
                                        />
                                        <span>Poste partagé : effacer le mot de passe et ne pas mémoriser ma session</span>
                                    </label>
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

                            <div className="mt-7 rounded-xl border border-slate-100 bg-slate-50/60 px-4 py-3 text-center text-xs leading-6 text-slate-600">
                                <p>Pas encore de compte ? Contactez notre équipe :</p>
                                <p className="mt-0.5 font-medium text-slate-800">
                                    <a href="tel:+2250797969475" className="hover:text-[#1a3a6a] hover:underline">+225 07 9796 9475</a>
                                    <span className="mx-2 text-slate-300">|</span>
                                    <a href="mailto:contact@fiducia-africa.com" className="hover:text-[#1a3a6a] hover:underline">contact@fiducia-africa.com</a>
                                </p>
                            </div>
                        </section>
                    </div>

                    <footer className="pt-8 text-center">
                        <p className="text-xs leading-5 text-slate-500">
                            FIDUCIA AFRIC <span className="mx-1.5">·</span> Comptabilité SYSCOHADA, Paie &amp; Fiscalité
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
