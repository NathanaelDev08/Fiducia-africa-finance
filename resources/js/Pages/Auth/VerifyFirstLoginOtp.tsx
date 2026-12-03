import { FormEventHandler } from 'react';
import { Head, router, useForm } from '@inertiajs/react';

type Props = {
    email: string;
    status?: string;
    error?: string;
};

export default function VerifyFirstLoginOtp({ email, status, error }: Props) {
    const { data, setData, post, processing, errors } = useForm({ code: '' });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/otp/verify');
    };

    return (
        <div className="flex min-h-[100dvh] items-center justify-center bg-gray-100 p-4">
            <Head title="Vérification de première connexion" />
            <div className="w-full max-w-md space-y-4 rounded-xl bg-white p-8 shadow-lg">
                <div>
                    <h1 className="text-xl font-bold text-gray-900">Vérifiez votre adresse e-mail</h1>
                    <p className="mt-2 text-sm text-gray-600">
                        Saisissez le code à 6 chiffres envoyé à <strong>{email}</strong>. Il est valable 10 minutes.
                    </p>
                </div>
                {status && <p role="status" className="rounded-md bg-green-50 p-3 text-sm text-green-800">{status}</p>}
                {error && <p role="alert" className="rounded-md bg-red-50 p-3 text-sm text-red-800">{error}</p>}
                <form onSubmit={submit} className="space-y-4">
                    <div>
                        <label htmlFor="code" className="mb-1 block text-sm font-medium">Code de vérification</label>
                        <input
                            id="code"
                            type="text"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            maxLength={6}
                            value={data.code}
                            onChange={(event) => setData('code', event.target.value.replace(/\D/g, '').slice(0, 6))}
                            className="w-full rounded-md border-gray-300 text-center text-xl tracking-[0.4em]"
                            required
                        />
                        {errors.code && <p className="mt-1 text-sm text-red-600">{errors.code}</p>}
                    </div>
                    <button
                        type="submit"
                        disabled={processing || data.code.length !== 6}
                        className="w-full rounded-md bg-gray-900 px-4 py-2 text-white disabled:opacity-50"
                    >
                        {processing ? 'Vérification...' : 'Vérifier et continuer'}
                    </button>
                </form>
                <button
                    type="button"
                    onClick={() => router.post('/otp/resend')}
                    className="w-full text-sm font-medium text-gray-700 underline"
                >
                    Renvoyer un code
                </button>
                <button
                    type="button"
                    onClick={() => router.post('/logout')}
                    className="w-full text-sm text-gray-500"
                >
                    Se déconnecter
                </button>
            </div>
        </div>
    );
}
