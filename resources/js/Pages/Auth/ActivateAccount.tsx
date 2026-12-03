import { FormEventHandler } from 'react';
import { Head, useForm } from '@inertiajs/react';

type Props = {
    userId: number;
    token: string;
    email: string;
};

export default function ActivateAccount({ userId, token, email }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        token,
        password: '',
        password_confirmation: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(`/activation/${userId}`);
    };

    return (
        <div className="flex min-h-[100dvh] items-center justify-center bg-gray-100 p-4">
            <Head title="Activer mon compte" />
            <form onSubmit={submit} className="w-full max-w-md space-y-4 rounded-xl bg-white p-8 shadow-lg">
                <h1 className="text-xl font-bold text-gray-900">Activer mon compte</h1>
                <p className="text-sm text-gray-600">Définissez un mot de passe pour {email}.</p>
                <div>
                    <label className="mb-1 block text-sm font-medium">Nouveau mot de passe</label>
                    <input
                        type="password"
                        autoComplete="new-password"
                        value={data.password}
                        onChange={(event) => setData('password', event.target.value)}
                        className="w-full rounded-md border-gray-300"
                        required
                    />
                    {errors.password && <p className="mt-1 text-sm text-red-600">{errors.password}</p>}
                </div>
                <div>
                    <label className="mb-1 block text-sm font-medium">Confirmer le mot de passe</label>
                    <input
                        type="password"
                        autoComplete="new-password"
                        value={data.password_confirmation}
                        onChange={(event) => setData('password_confirmation', event.target.value)}
                        className="w-full rounded-md border-gray-300"
                        required
                    />
                </div>
                <button
                    type="submit"
                    disabled={processing}
                    className="w-full rounded-md bg-gray-900 px-4 py-2 text-white disabled:opacity-50"
                >
                    {processing ? 'Activation...' : 'Activer le compte'}
                </button>
            </form>
        </div>
    );
}
