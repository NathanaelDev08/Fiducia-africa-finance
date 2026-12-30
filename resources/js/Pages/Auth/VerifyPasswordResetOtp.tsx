import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';
import { Eye, EyeOff } from 'lucide-react';

export default function VerifyPasswordResetOtp({
    email,
    status,
}: {
    email: string;
    status?: string;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        password: '',
        password_confirmation: '',
    });
    const [showPassword, setShowPassword] = useState(false);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        post(route('password.otp.reset'), {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <GuestLayout>
            <Head title="Vérifier le code de réinitialisation" />

            <div className="mb-4 text-sm text-gray-600">
                Saisissez le code à 6 chiffres envoyé à{' '}
                <strong className="text-gray-900">{email}</strong> ainsi que
                votre nouveau mot de passe.
            </div>

            {status && (
                <div role="status" className="mb-4 rounded-md bg-green-50 p-3 text-sm font-medium text-green-700">
                    {status}
                </div>
            )}

            <form onSubmit={submit} className="space-y-4">
                <div>
                    <InputLabel htmlFor="code" value="Code à 6 chiffres" />

                    <TextInput
                        id="code"
                        type="text"
                        name="code"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        maxLength={6}
                        value={data.code}
                        className="mt-1 block w-full text-center font-mono text-xl tracking-[0.4em]"
                        isFocused={true}
                        required
                        onChange={(e) =>
                            setData('code', e.target.value.replace(/\D/g, '').slice(0, 6))
                        }
                    />

                    <InputError message={errors.code} className="mt-2" />
                </div>

                <div>
                    <InputLabel htmlFor="password" value="Nouveau mot de passe" />

                    <div className="relative mt-1">
                        <TextInput
                            id="password"
                            type={showPassword ? 'text' : 'password'}
                            name="password"
                            value={data.password}
                            className="block w-full pr-10"
                            autoComplete="new-password"
                            required
                            onChange={(e) => setData('password', e.target.value)}
                        />
                        <button
                            type="button"
                            onClick={() => setShowPassword((prev) => !prev)}
                            aria-label={showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                            className="absolute inset-y-0 right-0 flex items-center px-3 text-gray-500 hover:text-gray-700"
                        >
                            {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                        </button>
                    </div>

                    <InputError message={errors.password} className="mt-2" />
                </div>

                <div>
                    <InputLabel htmlFor="password_confirmation" value="Confirmer le mot de passe" />

                    <TextInput
                        id="password_confirmation"
                        type={showPassword ? 'text' : 'password'}
                        name="password_confirmation"
                        value={data.password_confirmation}
                        className="mt-1 block w-full"
                        autoComplete="new-password"
                        required
                        onChange={(e) => setData('password_confirmation', e.target.value)}
                    />

                    <InputError message={errors.password_confirmation} className="mt-2" />
                </div>

                <div className="flex items-center justify-between gap-3 pt-2">
                    <Link
                        href={route('password.request')}
                        className="text-sm text-gray-600 underline hover:text-gray-900"
                    >
                        Demander un autre code
                    </Link>

                    <PrimaryButton disabled={processing || data.code.length !== 6}>
                        {processing ? 'Validation...' : 'Réinitialiser'}
                    </PrimaryButton>
                </div>
            </form>
        </GuestLayout>
    );
}
