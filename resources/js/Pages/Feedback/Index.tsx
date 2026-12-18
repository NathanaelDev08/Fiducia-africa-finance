import ErpLayout from '@/Layouts/ErpLayout';
import { Head, useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import FormSections from '@/Components/FormSections';

const CATEGORY_LABELS: Record<string, string> = {
    bug: 'Signaler un problème',
    suggestion: 'Proposer une amélioration',
    autre: 'Autre retour',
};

export default function Index({ categories }: { categories: string[] }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        category: categories[0] ?? 'bug',
        rating: '',
        message: '',
        page_url: '',
    });

    useEffect(() => {
        setData('page_url', window.location.pathname);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/feedback', {
            preserveScroll: true,
            onSuccess: () => reset('message', 'rating'),
        });
    };

    return (
        <ErpLayout>
            <Head title="Donner mon avis" />
            <div className="w-full px-4 py-8 sm:px-6 lg:px-8">
                <h1 className="mb-1 text-2xl font-bold">Donner mon avis</h1>
                <p className="mb-6 text-sm text-gray-500">
                    Décrivez l’action que vous avez faite, le résultat attendu et le résultat obtenu.
                    Plus votre message est précis, plus il sera facile de reproduire et corriger le problème.
                </p>

                <FormSections sections={[{
                    title: 'Votre retour',
                    description: 'Décrivez votre expérience afin que nous puissions vous répondre ou améliorer le service.',
                    content: (
                <form onSubmit={submit} className="space-y-6 rounded-lg bg-white p-6 shadow">
                    <div>
                        <label htmlFor="category" className="block text-sm font-medium">Catégorie *</label>
                        <select
                            id="category"
                            value={data.category}
                            onChange={(e) => setData('category', e.target.value)}
                            required
                            className="mt-1 w-full rounded border px-3 py-2"
                        >
                            {categories.map((category) => (
                                <option key={category} value={category}>
                                    {CATEGORY_LABELS[category] ?? category}
                                </option>
                            ))}
                        </select>
                        {errors.category && <p className="text-sm text-red-600">{errors.category}</p>}
                    </div>

                    <div>
                        <label htmlFor="rating" className="block text-sm font-medium">Note (facultatif)</label>
                        <select
                            id="rating"
                            value={data.rating}
                            onChange={(e) => setData('rating', e.target.value)}
                            className="mt-1 w-full rounded border px-3 py-2"
                        >
                            <option value="">Pas de note</option>
                            <option value="1">1 — Très insuffisant</option>
                            <option value="2">2 — Insuffisant</option>
                            <option value="3">3 — Correct</option>
                            <option value="4">4 — Bien</option>
                            <option value="5">5 — Excellent</option>
                        </select>
                        {errors.rating && <p className="text-sm text-red-600">{errors.rating}</p>}
                    </div>

                    <div>
                        <label htmlFor="message" className="block text-sm font-medium">Votre message *</label>
                        <textarea
                            id="message"
                            value={data.message}
                            onChange={(e) => setData('message', e.target.value)}
                            required
                            minLength={10}
                            maxLength={2000}
                            rows={6}
                            className="mt-1 w-full rounded border px-3 py-2"
                            placeholder="Ex. J’ai cliqué sur « Enregistrer », je m’attendais à voir la fiche créée, mais un message d’erreur est apparu."
                        />
                        <p className="mt-1 text-xs text-gray-500">{data.message.length} / 2000 caractères (10 minimum)</p>
                        {errors.message && <p className="text-sm text-red-600">{errors.message}</p>}
                    </div>

                    <div>
                        <label htmlFor="page_url" className="block text-sm font-medium">Page concernée</label>
                        <input
                            id="page_url"
                            type="text"
                            value={data.page_url}
                            readOnly
                            className="mt-1 w-full rounded border bg-gray-50 px-3 py-2 text-gray-600"
                        />
                        {errors.page_url && <p className="text-sm text-red-600">{errors.page_url}</p>}
                    </div>

                    <div className="flex justify-end border-t pt-4">
                        <button
                            type="submit"
                            disabled={processing}
                            className="rounded bg-blue-600 px-4 py-2 text-white hover:bg-blue-700 disabled:opacity-50"
                        >
                            Envoyer mon avis
                        </button>
                    </div>
                </form>
                    ),
                }]} />
            </div>
        </ErpLayout>
    );
}
