import ErpLayout from '@/Layouts/ErpLayout';
import { Head, useForm } from '@inertiajs/react';
import FormSections from '@/Components/FormSections';
import { suggestTaxRegime, type TaxRegimeDefinition } from '@/lib/tax-regimes';

interface Company {
    id: number; name: string; short_name: string | null; email: string | null; phone: string | null;
    address: string | null; rccm: string | null; tax_id: string | null; tax_regime: string | null;
    annual_turnover: string | null; currency: string; timezone: string;
    tax_activity: string | null; has_approved_management_center: boolean; tax_service_center: string | null;
    cabinet_id: number | null; management_mode: string; cabinet_access?: Array<{ access_level: string }>;
}

interface CabinetOption { id: number; name: string; }

export default function Edit({ company, taxRegimes = [], cabinets = [] }: { company: Company; taxRegimes?: TaxRegimeDefinition[]; cabinets?: CabinetOption[] }) {
    const { data, setData, put, processing, errors } = useForm({
        name: company.name,
        short_name: company.short_name || '',
        email: company.email || '',
        phone: company.phone || '',
        address: company.address || '',
        rccm: company.rccm || '',
        tax_id: company.tax_id || '',
        tax_regime: company.tax_regime || '',
        annual_turnover: company.annual_turnover ?? '',
        tax_activity: company.tax_activity || 'other',
        has_approved_management_center: Boolean(company.has_approved_management_center),
        tax_service_center: company.tax_service_center || 'cdi',
        currency: company.currency,
        timezone: company.timezone,
        management_mode: company.management_mode || 'SELF_MANAGED',
        cabinet_id: company.cabinet_id ? String(company.cabinet_id) : '',
        cabinet_access_level: company.cabinet_access?.[0]?.access_level || 'full',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/super-admin/companies/${company.id}`);
    };
    const suggestedRegime = data.currency === 'XOF' ? suggestTaxRegime(data.annual_turnover, taxRegimes) : null;

    return (
        <ErpLayout>
            <Head title={`Éditer ${company.name}`} />
            <div className="w-full px-4 py-8 sm:px-6 lg:px-8">
                <h1 className="mb-6 text-2xl font-bold"> Éditer {company.name}</h1>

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
                            Suggestion indicative; le régime reste à confirmer manuellement. CA TTC en FCFA/XOF.
                        </p>
                        <div className="col-span-2">
                            <label className="block text-sm font-medium">Adresse</label>
                            <textarea value={data.address} onChange={(e) => setData('address', e.target.value)} rows={2} className="mt-1 w-full rounded border px-3 py-2"></textarea>
                        </div>
                        <div>
                            <label className="block text-sm font-medium">Fuseau horaire</label>
                            <input type="text" value={data.timezone} onChange={(e) => setData('timezone', e.target.value)} className="mt-1 w-full rounded border px-3 py-2" />
                        </div>
                    </div>

                    <div className="flex justify-end space-x-2">
                        <a href={`/super-admin/companies/${company.id}`} className="rounded border px-4 py-2">Annuler</a>
                        <button type="submit" disabled={processing} className="rounded bg-brand-navy px-4 py-2 text-white hover:bg-brand-navy-dark disabled:opacity-50">
                            Enregistrer
                        </button>
                    </div>
                </form>
                    ),
                }]} />
            </div>
        </ErpLayout>
    );
}
