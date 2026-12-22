import ErpLayout from '@/Layouts/ErpLayout';
import { Head, useForm } from '@inertiajs/react';
import FormSections from '@/Components/FormSections';
import { suggestTaxRegime, type TaxRegimeDefinition } from '@/lib/tax-regimes';

interface CabinetOption { id: number; name: string; }

export default function Create({ taxRegimes = [], cabinets = [] }: { taxRegimes?: TaxRegimeDefinition[]; cabinets?: CabinetOption[] }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        short_name: '',
        email: '',
        phone: '',
        address: '',
        rccm: '',
        tax_id: '',
        tax_regime: '',
        annual_turnover: '',
        tax_activity: 'other',
        has_approved_management_center: false,
        tax_service_center: 'cdi',
        currency: 'XOF',
        timezone: 'Africa/Abidjan',
        admin_name: '',
        admin_email: '',
        admin_password: '',
        admin_password_confirmation: '',
        management_mode: 'SELF_MANAGED',
        cabinet_id: '',
        cabinet_access_level: 'full',
    });

    const submit = (e: any) => {
        e.preventDefault();
        post('/super-admin/companies');
    };
    const suggestedRegime = data.currency === 'XOF' ? suggestTaxRegime(data.annual_turnover, taxRegimes) : null;

    return (
        <ErpLayout>
            <Head title="Nouvelle entreprise" />
            <div className="w-full px-4 py-8 sm:px-6 lg:px-8">
                <h1 className="mb-6 text-2xl font-bold"> Créer une nouvelle entreprise</h1>

                <FormSections sections={[{
                    title: 'Informations de l’entreprise',
                    description: 'Identité, coordonnées et profil fiscal de l’entreprise.',
                    content: (
                <form onSubmit={submit} className="space-y-6 rounded-lg bg-white p-6 shadow">
                    <div className="grid grid-cols-2 gap-4">
                        <div className="col-span-2">
                            <label className="block text-sm font-medium">Nom de l'entreprise *</label>
                            <input type="text" value={data.name} onChange={(e) => setData('name', e.target.value)} required className="mt-1 w-full rounded border px-3 py-2" />
                            {errors.name && <p className="text-sm text-red-600">{errors.name}</p>}
                        </div>
                        <div>
                            <label className="block text-sm font-medium">Mode de gestion *</label>
                            <select value={data.management_mode} onChange={(e) => setData('management_mode', e.target.value)} className="mt-1 w-full rounded border px-3 py-2">
                                <option value="SELF_MANAGED">Entreprise autonome</option>
                                <option value="CABINET_MANAGED">Gérée par le cabinet</option>
                                <option value="HYBRID">Hybride (droits explicites)</option>
                            </select>
                            {errors.management_mode && <p className="text-sm text-red-600">{errors.management_mode}</p>}
                        </div>
                        <div>
                            <label className="block text-sm font-medium">Cabinet associé</label>
                            <select value={data.cabinet_id} onChange={(e) => setData('cabinet_id', e.target.value)} className="mt-1 w-full rounded border px-3 py-2">
                                <option value="">Aucun cabinet</option>
                                {cabinets.map((cabinet) => <option key={cabinet.id} value={cabinet.id}>{cabinet.name}</option>)}
                            </select>
                            {errors.cabinet_id && <p className="text-sm text-red-600">{errors.cabinet_id}</p>}
                        </div>
                        {data.cabinet_id && (
                            <div>
                                <label className="block text-sm font-medium">Droits du cabinet</label>
                                <select value={data.cabinet_access_level} onChange={(e) => setData('cabinet_access_level', e.target.value)} className="mt-1 w-full rounded border px-3 py-2">
                                    <option value="read">Lecture seule</option>
                                    <option value="accounting">Comptabilité uniquement</option>
                                    <option value="full">Gestion complète</option>
                                </select>
                            </div>
                        )}
                        {data.management_mode === 'HYBRID' && !data.cabinet_id && (
                            <p className="col-span-2 text-sm text-red-600">Le mode hybride exige un cabinet associé et des droits définis.</p>
                        )}
                        <div>
                            <label className="block text-sm font-medium">Nom abrégé</label>
                            <input type="text" value={data.short_name} onChange={(e) => setData('short_name', e.target.value)} className="mt-1 w-full rounded border px-3 py-2" />
                        </div>
                        <div>
                            <label className="block text-sm font-medium">Devise *</label>
                            <select value={data.currency} onChange={(e) => setData('currency', e.target.value)} className="mt-1 w-full rounded border px-3 py-2">
                                <option value="XOF">XOF - Franc CFA</option>
                                <option value="EUR">EUR - Euro</option>
                                <option value="USD">USD - Dollar</option>
                                <option value="GBP">GBP - Livre</option>
                            </select>
                        </div>
                        <div>
                            <label className="block text-sm font-medium">Email</label>
                            <input type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} className="mt-1 w-full rounded border px-3 py-2" />
                        </div>
                        <div>
                            <label className="block text-sm font-medium">Téléphone</label>
                            <input type="text" value={data.phone} onChange={(e) => setData('phone', e.target.value)} className="mt-1 w-full rounded border px-3 py-2" />
                        </div>
                        <div>
                            <label className="block text-sm font-medium">RCCM</label>
                            <input type="text" value={data.rccm} onChange={(e) => setData('rccm', e.target.value)} className="mt-1 w-full rounded border px-3 py-2" />
                        </div>
                        <div>
                            <label className="block text-sm font-medium">N° Fiscal</label>
                            <input type="text" value={data.tax_id} onChange={(e) => setData('tax_id', e.target.value)} className="mt-1 w-full rounded border px-3 py-2" />
                        </div>
                        <div>
                            <label className="block text-sm font-medium">Régime d'imposition *</label>
                            <select required value={data.tax_regime} onChange={(e) => setData('tax_regime', e.target.value)} className="mt-1 w-full rounded border px-3 py-2">
                                <option value="">Sélectionner un régime</option>
                                {taxRegimes.map((regime) => <option key={regime.code} value={regime.code}>{regime.label}</option>)}
                            </select>
                            {errors.tax_regime && <p className="text-sm text-red-600">{errors.tax_regime}</p>}
                        </div>
                        <div>
                            <label className="block text-sm font-medium">Chiffre d'affaires annuel TTC (FCFA/XOF)</label>
                            <input type="number" min="0" step="0.01" value={data.annual_turnover} onChange={(e) => setData('annual_turnover', e.target.value)} className="mt-1 w-full rounded border px-3 py-2" />
                            {errors.annual_turnover && <p className="text-sm text-red-600">{errors.annual_turnover}</p>}
                        </div>
                        <div>
                            <label className="block text-sm font-medium">Activité principale</label>
                            <select value={data.tax_activity} onChange={(e) => setData('tax_activity', e.target.value)} className="mt-1 w-full rounded border px-3 py-2">
                                <option value="commerce">Commerce</option>
                                <option value="other">Services, industrie et autres activités</option>
                                <option value="telecommunications_tic">Télécommunications / TIC</option>
                            </select>
                        </div>
                        <div>
                            <label className="block text-sm font-medium">Centre des impôts</label>
                            <select value={data.tax_service_center} onChange={(e) => setData('tax_service_center', e.target.value)} className="mt-1 w-full rounded border px-3 py-2">
                                <option value="cdi">CDI</option>
                                <option value="dme">DME</option>
                                <option value="dge">DGE</option>
                            </select>
                        </div>
                        <label className="col-span-2 flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={data.has_approved_management_center} onChange={(e) => setData('has_approved_management_center', e.target.checked)} />
                            Adhérent à un centre de gestion agréé (CGA)
                        </label>
                        <p className="col-span-2 text-xs text-gray-500">
                            {data.currency !== 'XOF' ? 'Le CA doit être converti en XOF pour suggérer un régime. ' : ''}
                            {suggestedRegime ? `Régime suggéré selon le classeur : ${suggestedRegime.label}. ` : ''}
                            Suggestion indicative; le régime reste à sélectionner et à confirmer manuellement. Le chiffre d'affaires est saisi TTC en FCFA/XOF.
                        </p>
                        <div className="col-span-2">
                            <label className="block text-sm font-medium">Adresse</label>
                            <textarea value={data.address} onChange={(e) => setData('address', e.target.value)} rows={2} className="mt-1 w-full rounded border px-3 py-2"></textarea>
                        </div>
                    </div>

                    <div className="border-t pt-4">
                        <h3 className="mb-3 font-semibold"> Administrateur de l'entreprise</h3>
                        <div className="grid grid-cols-2 gap-4">
                            <div className="col-span-2">
                                <label className="block text-sm font-medium">Nom complet *</label>
                                <input type="text" value={data.admin_name} onChange={(e) => setData('admin_name', e.target.value)} required className="mt-1 w-full rounded border px-3 py-2" />
                                {errors.admin_name && <p className="text-sm text-red-600">{errors.admin_name}</p>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium">Email *</label>
                                <input type="email" value={data.admin_email} onChange={(e) => setData('admin_email', e.target.value)} required className="mt-1 w-full rounded border px-3 py-2" />
                                {errors.admin_email && <p className="text-sm text-red-600">{errors.admin_email}</p>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium">Mot de passe *</label>
                                <input type="password" value={data.admin_password} onChange={(e) => setData('admin_password', e.target.value)} required minLength={8} maxLength={255} autoComplete="new-password" className="mt-1 w-full rounded border px-3 py-2" />
                                {errors.admin_password && <p className="text-sm text-red-600">{errors.admin_password}</p>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium">Confirmer le mot de passe *</label>
                                <input type="password" value={data.admin_password_confirmation} onChange={(e) => setData('admin_password_confirmation', e.target.value)} required minLength={8} maxLength={255} autoComplete="new-password" className="mt-1 w-full rounded border px-3 py-2" />
                            </div>
                            <div className="col-span-2 rounded-md bg-blue-50 p-3 text-sm text-blue-800">
                                Ce mot de passe permet à l’administrateur de se connecter immédiatement. Communiquez-le uniquement par un canal sécurisé.
                            </div>
                        </div>
                    </div>

                    <div className="flex justify-end space-x-2">
                        <a href="/super-admin/companies" className="rounded border px-4 py-2">Annuler</a>
                        <button type="submit" disabled={processing} className="rounded bg-blue-600 px-4 py-2 text-white hover:bg-blue-700 disabled:opacity-50">
                            Créer l'entreprise
                        </button>
                    </div>
                </form>
                    ),
                }]} />
            </div>
        </ErpLayout>
    );
}
