import SettingsCrud from './SettingsCrud';
import CustomFieldsSection from './CustomFieldsSection';
import { useState } from 'react'; // Add this import
import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import ViewSwitcher, { ViewMode } from '@/Components/ViewSwitcher';
import { useDisplayViewMode } from '@/lib/useDisplayViewMode';
import KanbanBoard from '@/Components/KanbanBoard';
import TabBar from '@/Components/TabBar';
import FormSections from '@/Components/FormSections';
import { Activity, Banknote, Building2, Calculator, FileText, KeyRound, Landmark, LayoutGrid, Mail, Package, Pencil, Receipt, Settings as SettingsIcon, ShoppingCart, Shield, UserCheck, UserX, Users, Wallet } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { suggestTaxRegime, type TaxRegimeDefinition } from '@/lib/tax-regimes';
import { useTranslation } from '@/lib/i18n';

const moduleIcons: Record<string, LucideIcon> = {
    'Tableau de bord': Activity,
    'Ressources Humaines': Users,
    Paie: Banknote,
    Comptabilité: Calculator,
    'Ventes & Facturation': FileText,
    Achats: ShoppingCart,
    'Stock & Inventaire': Package,
    Trésorerie: Landmark,
    Caisse: Wallet,
    Fiscalité: Receipt,
    Immobilisations: Building2,
    Rapports: Activity,
    Paramétrage: SettingsIcon,
};

const modulePermissions = [
    { key: 'can_view', label: 'Voir' },
    { key: 'can_create', label: 'Créer' },
    { key: 'can_edit', label: 'Modifier' },
    { key: 'can_delete', label: 'Supprimer' },
];

const userRoleLabels: Record<string, string> = {
    admin: 'Administrateur d’entreprise',
    'admin-company': 'Administrateur d’entreprise',
    accountant: 'Comptable',
    'hr-manager': 'Responsable RH',
    'payroll-manager': 'Gestionnaire de paie',
    'payroll-approver': 'Validateur de paie',
    'tax-manager': 'Fiscaliste',
    commercial: 'Commercial',
    auditor: 'Auditeur',
    manager: 'Manager',
    employee: 'Employé',
};

export default function SettingsIndex(props: any) {
    const { t } = useTranslation();
    const {
        company, tab, menu,
        users = [], modules = [], taxes = [], contributions = [], pay_items = [],
        journals = [], charts = [], settings = {}, fiscalYears = [], supportRequests = [],
        regimeSuggestion = null, taxRegimeHistory = [],
        taxRegimes = [],
        dashboardPreferences = {},
        payrollRules = null,
        customFields = [],
    } = props;

    const changeTab = (t: string) => {
        router.get('/parametrage', { tab: t }, { preserveState: true, preserveScroll: true });
    };

    return (
        <ErpLayout>
            <Head title={t('Paramètres')} />
            <div className="bg-gray-100 dark:bg-gray-900">
                {/* En-tête */}
                <div className="bg-white border-b border-gray-200 dark:bg-gray-800 dark:border-gray-700">
                    <div className="px-4 py-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
                        <h1 className="text-2xl font-bold text-gray-800 dark:text-gray-100"> {t('Paramètres')}</h1>
                        <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {t("Configuration de l'entreprise")} <span className="font-semibold text-gray-900 dark:text-gray-100">{company?.name}</span>
                        </p>
                    </div>
                </div>

                <div className="px-4 py-6 mx-auto max-w-7xl sm:px-6 lg:px-8">
                    {/* ═══ ONGLETS HORIZONTAUX (fusionnés, pas de sidebar) ═══ */}
                    <div className="settings-tabs mb-6">
                        <TabBar
                            tabs={(menu || []).map((item: any) => ({
                                key: item.key,
                                label: t(item.label),
                                href: item.href,
                                title: t(item.description),
                            }))}
                            activeKey={tab}
                            onChange={changeTab}
                            ariaLabel={t('Sections des paramètres')}
                        />
                    </div>

                    {/* Contenu de l'onglet actif */}
                    {tab === 'company' && <CompanySection company={company} regimeSuggestion={regimeSuggestion} history={taxRegimeHistory} taxRegimes={taxRegimes} />}
                    {tab === 'users' && <UsersSection users={users} />}
                    {tab === 'taxes' && <TaxesSection taxes={taxes} />}
                    {tab === 'payroll' && <PayrollSection contributions={contributions} payItems={pay_items} rules={payrollRules} company={company} />}
                    {tab === 'accounting' && <AccountingSection journals={journals} charts={charts} fiscalYears={fiscalYears} />}
                    {tab === 'general' && <GeneralSection settings={settings} company={company} dashboardPreferences={dashboardPreferences} />}
                    {tab === 'custom-fields' && <CustomFieldsSection fields={customFields} />}
                    {['taxes','payroll','accounting','users'].includes(tab) && <SettingsCrud tab={tab} />}
                    {tab === 'user-management' && <UserManagementSection users={users} company={company} modules={modules} />}
                    {tab === 'support' && <SupportRequestsSection requests={supportRequests} />}
                </div>
            </div>
        </ErpLayout>
    );
}

/* ═══════════ SECTIONS ═══════════ */

function CompanySection({ company, regimeSuggestion, history, taxRegimes }: {
    company: any; regimeSuggestion: any; history: any[]; taxRegimes: TaxRegimeDefinition[];
}) {
    const { data, setData, put, processing, errors } = useForm({
        name: company?.name || '',
        short_name: company?.short_name || '',
        email: company?.email || '',
        phone: company?.phone || '',
        address: company?.address || '',
        rccm: company?.rccm || '',
        tax_id: company?.tax_id || '',
        tax_regime: company?.tax_regime || '',
        annual_turnover: company?.annual_turnover ?? '',
        tax_activity: company?.tax_activity || 'other',
        has_approved_management_center: Boolean(company?.has_approved_management_center),
        tax_service_center: company?.tax_service_center || 'cdi',
    });
    const suggestedRegime = company?.currency === 'XOF'
        ? suggestTaxRegime(data.annual_turnover, taxRegimes) || regimeSuggestion
        : null;

    const submit = (e: any) => {
        e.preventDefault();
        put('/parametrage/company/' + company.id);
    };

    return (
        <div className="space-y-6">
            <div className="bg-white rounded-lg shadow">
                <div className="flex items-center gap-3 px-6 py-4 border-b border-gray-200">
                    <span className="text-2xl"></span>
                    <div>
                        <h2 className="text-lg font-semibold text-gray-800">Informations de l'entreprise</h2>
                        <p className="text-sm text-gray-500">Identité légale et coordonnées</p>
                    </div>
                </div>
                <FormSections sections={[{
                    title: 'Identité et profil fiscal',
                    description: 'Coordonnées et informations légales de l’entreprise.',
                    content: (
                <form onSubmit={submit} className="p-6">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div className="md:col-span-2">
                            <label className="block mb-1 text-sm font-medium text-gray-700">Raison sociale *</label>
                            <input type="text" value={data.name} onChange={(e) => setData('name', e.target.value)} required
                                className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900" />
                            {errors.name && <p className="mt-1 text-sm text-red-600">{errors.name}</p>}
                        </div>
                        <div>
                            <label className="block mb-1 text-sm font-medium text-gray-700">Nom abrégé</label>
                            <input type="text" value={data.short_name} onChange={(e) => setData('short_name', e.target.value)}
                                className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900" />
                        </div>
                        <div>
                            <label className="block mb-1 text-sm font-medium text-gray-700">Email</label>
                            <input type="email" value={data.email} onChange={(e) => setData('email', e.target.value)}
                                className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900" />
                        </div>
                        <div>
                            <label className="block mb-1 text-sm font-medium text-gray-700">Téléphone</label>
                            <input type="text" value={data.phone} onChange={(e) => setData('phone', e.target.value)}
                                className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900" />
                        </div>
                        <div>
                            <label className="block mb-1 text-sm font-medium text-gray-700">RCCM</label>
                            <input type="text" value={data.rccm} onChange={(e) => setData('rccm', e.target.value)}
                                className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900" />
                        </div>
                        <div>
                            <label className="block mb-1 text-sm font-medium text-gray-700">N° Identification fiscale</label>
                            <input type="text" value={data.tax_id} onChange={(e) => setData('tax_id', e.target.value)}
                                className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900" />
                        </div>
                        <div>
                            <label className="block mb-1 text-sm font-medium text-gray-700">Régime d'imposition *</label>
                            <select value={data.tax_regime} onChange={(e) => setData('tax_regime', e.target.value)} required
                                className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900">
                                <option value="">Sélectionner un régime</option>
                                {taxRegimes.map((regime) => <option key={regime.code} value={regime.code}>{regime.label}</option>)}
                            </select>
                            {errors.tax_regime && <p className="mt-1 text-sm text-red-600">{errors.tax_regime}</p>}
                        </div>
                        <div>
                            <label className="block mb-1 text-sm font-medium text-gray-700">Chiffre d'affaires annuel TTC (FCFA/XOF)</label>
                            <input type="number" min="0" step="0.01" value={data.annual_turnover} onChange={(e) => setData('annual_turnover', e.target.value)}
                                className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900" />
                            {errors.annual_turnover && <p className="mt-1 text-sm text-red-600">{errors.annual_turnover}</p>}
                        </div>
                        <div>
                            <label className="block mb-1 text-sm font-medium text-gray-700">Activité principale</label>
                            <select value={data.tax_activity} onChange={(e) => setData('tax_activity', e.target.value)}
                                className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900">
                                <option value="commerce">Commerce</option>
                                <option value="other">Services, industrie et autres activités</option>
                                <option value="telecommunications_tic">Télécommunications / TIC</option>
                            </select>
                        </div>
                        <div>
                            <label className="block mb-1 text-sm font-medium text-gray-700">Centre des impôts</label>
                            <select value={data.tax_service_center} onChange={(e) => setData('tax_service_center', e.target.value)}
                                className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900">
                                <option value="cdi">CDI</option>
                                <option value="dme">DME</option>
                                <option value="dge">DGE</option>
                            </select>
                        </div>
                        <label className="flex items-center gap-2 text-sm text-gray-700 md:col-span-2">
                            <input type="checkbox" checked={data.has_approved_management_center} onChange={(e) => setData('has_approved_management_center', e.target.checked)} />
                            Adhérent à un centre de gestion agréé (CGA)
                        </label>
                        <p className="text-xs text-gray-500 md:col-span-2">
                            {company?.currency !== 'XOF' ? 'La devise comptable diffère de XOF; convertir le CA en FCFA/XOF avant toute suggestion ou simulation. ' : ''}
                            {suggestedRegime ? `Régime suggéré selon le classeur : ${suggestedRegime.label}. ` : ''}
                            Suggestion indicative; le régime reste à sélectionner et à confirmer manuellement. Saisir le CA TTC en FCFA/XOF, même si la devise comptable est différente.
                        </p>
                        <div className="md:col-span-2">
                            <label className="block mb-1 text-sm font-medium text-gray-700">Adresse complète</label>
                            <textarea value={data.address} onChange={(e) => setData('address', e.target.value)} rows={3}
                                className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900" />
                        </div>

                        <div className="p-6 bg-white rounded-lg shadow">
                            <h3 className="mb-3 font-semibold text-gray-800">Historique du profil fiscal</h3>
                            {history.length === 0 ? <p className="text-sm text-gray-500">Aucun changement enregistré.</p> : (
                                <ol className="space-y-3">
                                    {history.map((entry: any) => (
                                        <li key={entry.id} className="border-l-2 border-indigo-300 pl-3 text-sm">
                                            <p className="font-medium">{entry.source === 'creation' ? 'Profil initial' : 'Profil modifié'} · {new Date(entry.effective_at).toLocaleString('fr-FR')}</p>
                                            <p className="text-gray-500">
                                                {entry.old_profile?.tax_regime || '—'} → {entry.new_profile?.tax_regime || '—'}
                                                {' · CA TTC : '}
                                                {entry.old_profile?.annual_turnover ?? '—'} → {entry.new_profile?.annual_turnover ?? '—'} XOF
                                                {entry.actor?.name ? ` · ${entry.actor.name}` : ''}
                                            </p>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </div>
                    </div>
                    <div className="flex justify-end gap-2 mt-6">
                        <button type="reset" className="px-4 py-2 text-gray-700 border border-gray-300 rounded-md hover:bg-gray-50">Annuler</button>
                        <button type="submit" disabled={processing}
                            className="px-4 py-2 text-white bg-gray-900 rounded-md hover:bg-gray-800 disabled:opacity-50">
                             Enregistrer
                        </button>
                    </div>
                </form>
                    ),
                }]} />
            </div>

            <div className="p-6 bg-white rounded-lg shadow">
                <h3 className="mb-3 font-semibold text-gray-800"> Informations système</h3>
                <div className="grid grid-cols-2 gap-4 text-sm">
                    <div><span className="text-gray-500">Devise :</span> <strong>{company?.currency}</strong></div>
                    <div><span className="text-gray-500">Fuseau horaire :</span> <strong>{company?.timezone}</strong></div>
                    <div><span className="text-gray-500">Statut :</span> <span className="font-medium text-green-600">Active</span></div>
                </div>
            </div>
        </div>
    );
}

function UsersSection({ users }: any) {
    const roleLabels: any = {
        'admin': 'Administrateur',
        'accountant': 'Comptable',
        'hr-manager': 'Resp. RH',
        'manager': 'Manager',
        'employee': 'Employé',
    };

    return (
        <div className="bg-white rounded-lg shadow">
            <div className="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <div className="flex items-center gap-3">
                    <span className="text-2xl"></span>
                    <div>
                        <h2 className="text-lg font-semibold text-gray-800">Utilisateurs ({users.length})</h2>
                        <p className="text-sm text-gray-500">Comptes ayant accès à cette entreprise</p>
                    </div>
                </div>
                <span className="px-3 py-1 text-sm text-white bg-gray-900 rounded-full">{users.length} compte(s)</span>
            </div>
            <div className="overflow-x-auto">
                <table className="w-full">
                    <thead className="border-b bg-gray-50">
                        <tr>
                            <th className="px-6 py-3 text-xs font-medium text-left text-gray-500 uppercase">Utilisateur</th>
                            <th className="px-6 py-3 text-xs font-medium text-left text-gray-500 uppercase">Rôle</th>
                            <th className="px-6 py-3 text-xs font-medium text-left text-gray-500 uppercase">Statut</th>
                            <th className="px-6 py-3 text-xs font-medium text-left text-gray-500 uppercase">Dernière activité</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-200">
                        {users.map((user: any) => (
                            <tr key={user.id} className="hover:bg-gray-50">
                                <td className="px-6 py-4">
                                    <div className="flex items-center gap-3">
                                        <div className="flex items-center justify-center w-10 h-10 font-semibold text-white bg-gray-900 rounded-full">
                                            {user.name ? user.name.charAt(0) : '?'}
                                        </div>
                                        <div>
                                            <div className="font-medium text-gray-900">{user.name}</div>
                                            <div className="text-sm text-gray-500">{user.email}</div>
                                        </div>
                                    </div>
                                </td>
                                <td className="px-6 py-4">
                                    <span className="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-800">
                                        {roleLabels[user.pivot?.role] || user.pivot?.role || 'Employé'}
                                    </span>
                                </td>
                                <td className="px-6 py-4">
                                    <span className={'rounded-full px-2.5 py-1 text-xs font-medium ' + (user.pivot?.is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800')}>
                                        {user.pivot?.is_active ? '● Actif' : '● Inactif'}
                                    </span>
                                </td>
                                <td className="px-6 py-4 text-sm text-gray-500">
                                    {user.last_seen_at ? new Date(user.last_seen_at).toLocaleDateString('fr-FR') : 'Jamais connecté'}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

function SupportRequestsSection({ requests }: any) {
    const statusLabels: Record<string, string> = {
        pending: 'En attente',
        approved: 'Approuvée',
        active: 'Session active',
        denied: 'Refusée',
        expired: 'Expirée',
        ended: 'Terminée',
        revoked: 'Révoquée',
    };

    return (
        <section className="space-y-4">
            <div className="rounded-xl bg-white p-5 shadow-sm">
                <h2 className="text-lg font-semibold text-gray-900">Assistance à distance</h2>
                <p className="mt-1 text-sm text-gray-600">
                    Une session donne au support un accès complet au tenant pendant 4 heures maximum. Vous pouvez la révoquer à tout moment. Les accès et actions sont journalisés.
                </p>
            </div>
            <div className="space-y-4">
                {requests.map((request: any) => (
                    <article key={request.id} className="rounded-xl bg-white p-5 shadow-sm">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div className="font-semibold text-gray-900">{request.support_user?.name || 'Support FIDUCIA'}</div>
                                <div className="text-sm text-gray-500">{request.support_user?.email}</div>
                                <p className="mt-2 text-sm text-gray-700">{request.reason}</p>
                                <div className="mt-2 text-xs text-gray-500">
                                    Demandée le {new Date(request.requested_at).toLocaleString('fr-FR')}
                                    {request.approved_by && ` · Décision de ${request.approved_by.name}`}
                                    {request.expires_at && ` · Expiration ${new Date(request.expires_at).toLocaleString('fr-FR')}`}
                                </div>
                            </div>
                            <div className="flex items-center gap-2">
                                <span className="rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-700">
                                    {statusLabels[request.status] || request.status}
                                </span>
                                {request.status === 'pending' && (
                                    <>
                                        <button onClick={() => router.post(`/parametrage/support-requests/${request.id}/approve`)} className="rounded-md bg-green-700 px-3 py-2 text-sm text-white hover:bg-green-800">Approuver</button>
                                        <button onClick={() => router.post(`/parametrage/support-requests/${request.id}/deny`)} className="rounded-md border px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">Refuser</button>
                                    </>
                                )}
                                {['approved', 'active'].includes(request.status) && (
                                    <button onClick={() => router.post(`/parametrage/support-requests/${request.id}/revoke`)} className="rounded-md bg-red-700 px-3 py-2 text-sm text-white hover:bg-red-800">Révoquer</button>
                                )}
                            </div>
                        </div>
                        {request.audits?.length > 0 && (
                            <details className="mt-4 border-t pt-3">
                                <summary className="cursor-pointer text-sm font-medium text-gray-700">Journal d’audit ({request.audits.length})</summary>
                                <ul className="mt-2 space-y-1 text-xs text-gray-500">
                                    {request.audits.map((audit: any) => (
                                        <li key={audit.id}>
                                            {new Date(audit.created_at).toLocaleString('fr-FR')} · {audit.actor?.name || 'Système'} · {audit.action}
                                            {audit.route_name && ` · ${audit.http_method} ${audit.route_name}`}
                                            {audit.response_status && ` · HTTP ${audit.response_status}`}
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        )}
                    </article>
                ))}
                {requests.length === 0 && <div className="rounded-xl bg-white p-8 text-center text-sm text-gray-500 shadow-sm">Aucune demande d’assistance.</div>}
            </div>
        </section>
    );
}

function TaxesSection({ taxes }: any) {
    const typeLabels: any = { vat: 'TVA', other: 'Autre' };

    return (
        <div className="bg-white rounded-lg shadow">
            <div className="flex items-center gap-3 px-6 py-4 border-b border-gray-200">
                <span className="text-2xl"></span>
                <div>
                    <h2 className="text-lg font-semibold text-gray-800">Fiscalité ({taxes.length})</h2>
                    <p className="text-sm text-gray-500">Taxes et impôts applicables</p>
                </div>
            </div>
            <div className="grid grid-cols-1 gap-4 p-6 md:grid-cols-2 lg:grid-cols-3">
                {taxes.map((tax: any) => (
                    <div key={tax.id} className="p-4 transition border border-gray-200 rounded-lg hover:shadow-md">
                        <div className="flex items-center justify-between mb-2">
                            <span className="font-semibold text-gray-800">{tax.name}</span>
                            <span className="rounded bg-gray-900 px-2 py-0.5 font-mono text-xs text-white">{tax.code}</span>
                        </div>
                        <div className="space-y-1 text-sm text-gray-600">
                            <div>Type : <strong>{typeLabels[tax.type] || tax.type}</strong></div>
                            <div>Statut : <span className={tax.is_active ? 'text-green-600' : 'text-red-600'}>{tax.is_active ? 'Actif' : 'Inactif'}</span></div>
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}

function PayrollSection({ contributions, payItems, rules, company }: any) {
    const form = useForm<any>({ payroll_rules: rules });
    const updateGroup = (group: string, key: string, value: any) => {
        const current = form.data.payroll_rules;
        form.setData('payroll_rules', { ...current, [group]: { ...current[group], [key]: value } });
    };
    const updateScalar = (key: string, value: any) => {
        form.setData('payroll_rules', { ...form.data.payroll_rules, [key]: value });
    };
    const updateBracket = (index: number, key: string, value: number | null) => {
        const brackets = [...form.data.payroll_rules.its.brackets];
        brackets[index] = { ...brackets[index], [key]: value };
        updateGroup('its', 'brackets', brackets);
    };
    const setNumber = (value: string) => value === '' ? 0 : Number(value);
    const accountingLabels: Record<string, string> = {
        salary_expense: 'Salaires imposables',
        bonus_expense: 'Gratifications et primes exceptionnelles',
        non_taxable_allowance_expense: 'Indemnités non imposables',
        cnps_expense: 'Charges patronales CNPS',
        cmu_expense: 'Charge patronale CMU',
        employer_contribution_expense: 'Contribution employeur',
        apprenticeship_expense: "Taxe d’apprentissage",
        continuing_training_expense: 'Formation professionnelle continue',
        net_salary_payable: 'Salaires nets dus',
        its_payable: 'ITS à reverser',
        employer_contribution_payable: 'Contribution employeur à reverser',
        fdfp_payable: 'FDFP à reverser',
        cnps_payable: 'CNPS à reverser',
        cmu_payable: 'CMU à reverser',
        employee_advance_recovery: 'Remboursements d’avances',
        insurance_payable: 'Assurances retenues',
        cash: 'Paiement en espèces',
        bank: 'Paiement par banque',
    };
    const numberField = (label: string, value: number, onChange: (value: string) => void, step = '0.01') => (
        <label className="block text-sm text-gray-700">
            <span className="mb-1 block">{label}</span>
            <input type="number" min="0" step={step} value={value} onChange={(event) => onChange(event.target.value)}
                className="w-full rounded-md border-gray-300 text-sm" />
        </label>
    );

    return (
        <div className="space-y-6">
            <FormSections sections={[{
                title: 'Règles de paie du classeur',
                description: 'Configurez les paramètres de calcul, cotisations et comptes comptables.',
                content: (
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(route('settings.crud.payroll-rules.update', company.id), { preserveScroll: true });
                }}
                className="space-y-6 rounded-lg border border-amber-200 bg-white p-6 shadow"
            >
                <div>
                    <h2 className="text-lg font-semibold text-gray-800">Règles de paie du classeur</h2>
                    <p className="mt-1 text-sm text-amber-800">{rules.notice} Source : {rules.source}.</p>
                    <ul className="mt-2 list-disc space-y-1 pl-5 text-xs text-gray-600">
                        {rules.warnings.map((warning: string) => <li key={warning}>{warning}</li>)}
                    </ul>
                </div>
                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="space-y-3">
                        <h3 className="font-semibold text-gray-800">Temps de travail et cotisations</h3>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {numberField('Heures mensuelles de référence', rules.monthly_work_hours, (value) => updateScalar('monthly_work_hours', setNumber(value)))}
                            {numberField('Jours ouvrables par mois', rules.work_days_per_month, (value) => updateScalar('work_days_per_month', setNumber(value)))}
                            {numberField('CNPS retraite — part salarié (%)', rules.cnps.employee_retirement_rate, (value) => updateGroup('cnps', 'employee_retirement_rate', setNumber(value)))}
                            {numberField('CNPS retraite — part employeur (%)', rules.cnps.employer_retirement_rate, (value) => updateGroup('cnps', 'employer_retirement_rate', setNumber(value)))}
                            {numberField('Plafond CNPS retraite (FCFA)', rules.cnps.retirement_ceiling, (value) => updateGroup('cnps', 'retirement_ceiling', setNumber(value)), '1')}
                            {numberField('Prestations familiales (%)', rules.cnps.family_benefits_rate, (value) => updateGroup('cnps', 'family_benefits_rate', setNumber(value)))}
                            {numberField('Accident du travail (%)', rules.cnps.work_accident_rate, (value) => updateGroup('cnps', 'work_accident_rate', setNumber(value)))}
                            {numberField('Plafond prestations familiales / AT (FCFA)', rules.cnps.family_and_accident_ceiling, (value) => updateGroup('cnps', 'family_and_accident_ceiling', setNumber(value)), '1')}
                            {numberField('CMU mensuelle par salarié affilié (FCFA)', rules.cmu.monthly_per_affiliated_employee, (value) => updateGroup('cmu', 'monthly_per_affiliated_employee', setNumber(value)), '1')}
                            {numberField('Part salarié CMU (%)', rules.cmu.employee_share_percent, (value) => updateGroup('cmu', 'employee_share_percent', setNumber(value)))}
                            {numberField('Taxe d’apprentissage (%)', rules.fdfp.apprenticeship_rate, (value) => updateGroup('fdfp', 'apprenticeship_rate', setNumber(value)))}
                            {numberField('Formation professionnelle continue (%)', rules.fdfp.continuing_training_rate, (value) => updateGroup('fdfp', 'continuing_training_rate', setNumber(value)))}
                        </div>
                    </section>
                    <section className="space-y-3">
                        <h3 className="font-semibold text-gray-800">ITS, RICF et plafonds d’exonération</h3>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs">
                                <thead><tr className="text-left text-gray-500"><th className="pb-2">Borne inférieure</th><th className="pb-2">Borne supérieure</th><th className="pb-2">Taux de la tranche (%)</th></tr></thead>
                                <tbody>
                                    {rules.its.brackets.map((bracket: any, index: number) => (
                                        <tr key={index}>
                                            <td className="pr-2 pb-2"><input aria-label={`Borne inférieure tranche ${index + 1}`} type="number" min="0" step="1" value={bracket.lower} onChange={(event) => updateBracket(index, 'lower', setNumber(event.target.value))} className="w-full rounded border-gray-300 text-xs" /></td>
                                            <td className="pr-2 pb-2"><input aria-label={`Borne supérieure tranche ${index + 1}`} type="number" min="0" step="1" value={bracket.upper ?? ''} onChange={(event) => updateBracket(index, 'upper', event.target.value === '' ? null : setNumber(event.target.value))} className="w-full rounded border-gray-300 text-xs" /></td>
                                            <td className="pb-2"><input aria-label={`Taux tranche ${index + 1}`} type="number" min="0" max="100" step="0.01" value={bracket.marginal_rate} onChange={(event) => updateBracket(index, 'marginal_rate', setNumber(event.target.value))} className="w-full rounded border-gray-300 text-xs" /></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <p className="text-xs text-gray-500">Le taux de la tranche est appliqué au revenu imposable total de cette tranche, conformément au classeur fourni.</p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {numberField('RICF par demi-part supplémentaire (FCFA)', rules.its.ricf_per_half_part, (value) => updateGroup('its', 'ricf_per_half_part', setNumber(value)), '1')}
                            {numberField('Nombre maximal de parts', rules.its.maximum_tax_parts, (value) => updateGroup('its', 'maximum_tax_parts', setNumber(value)), '0.5')}
                            {numberField('Arrondi ITS (décimales)', rules.its.rounding_decimals, (value) => updateGroup('its', 'rounding_decimals', setNumber(value)), '1')}
                            {numberField('Taux informatif affiché sur le bulletin (%)', rules.its.display_rate_percent ?? 0, (value) => updateGroup('its', 'display_rate_percent', setNumber(value)))}
                            {numberField('Plafond transport non imposable (FCFA)', rules.transport_tax_free_ceiling, (value) => updateScalar('transport_tax_free_ceiling', setNumber(value)), '1')}
                        </div>
                        <label className="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" checked={rules.its.deduct_employee_cnps} onChange={(event) => updateGroup('its', 'deduct_employee_cnps', event.target.checked)} />
                            Déduire la CNPS salariale de la base ITS
                        </label>
                        <label className="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" checked={rules.representation_is_taxable} onChange={(event) => updateScalar('representation_is_taxable', event.target.checked)} />
                            Rendre l’indemnité de représentation imposable
                        </label>
                    </section>
                    <section className="space-y-3">
                        <h3 className="font-semibold text-gray-800">Primes, contribution employeur et heures supplémentaires</h3>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {numberField('Contribution employeur — personnel local (%)', rules.employer_contribution.local_rate, (value) => updateGroup('employer_contribution', 'local_rate', setNumber(value)))}
                            {numberField('Contribution employeur — expatriés (%)', rules.employer_contribution.expatriate_rate, (value) => updateGroup('employer_contribution', 'expatriate_rate', setNumber(value)))}
                            {numberField('Ancienneté minimale (années)', rules.seniority.minimum_completed_years, (value) => updateGroup('seniority', 'minimum_completed_years', setNumber(value)), '1')}
                            {numberField('Prime par année d’ancienneté (%)', rules.seniority.rate_per_year, (value) => updateGroup('seniority', 'rate_per_year', setNumber(value)))}
                            {numberField('Plafond prime d’ancienneté (%)', rules.seniority.maximum_rate, (value) => updateGroup('seniority', 'maximum_rate', setNumber(value)))}
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {rules.overtime_rates.map((rate: number, index: number) => numberField(`Majoration heures supplémentaires — tranche ${index + 1} (%)`, rate, (value) => updateScalar('overtime_rates', rules.overtime_rates.map((item: number, i: number) => i === index ? setNumber(value) : item))))}
                        </div>
                    </section>
                    <section className="space-y-3">
                        <h3 className="font-semibold text-gray-800">Comptes SYSCOHADA du journal de paie</h3>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {Object.entries(accountingLabels).map(([key, label]) => (
                                <label key={key} className="block text-sm text-gray-700">
                                    <span className="mb-1 block">{label}</span>
                                    <input value={rules.accounting[key]} onChange={(event) => updateGroup('accounting', key, event.target.value)} inputMode="numeric" pattern="[0-9]{3,20}" required className="w-full rounded-md border-gray-300 text-sm" />
                                </label>
                            ))}
                        </div>
                    </section>
                </div>
                <div className="flex items-center justify-between border-t pt-4">
                    <p className="text-xs text-gray-500">Les réglages s’appliqueront aux prochains calculs. Une paie validée conservera son instantané de règles.</p>
                    <button disabled={form.processing} className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white disabled:opacity-50">
                        {form.processing ? 'Enregistrement…' : 'Enregistrer les règles'}
                    </button>
                </div>
                {form.errors.payroll_rules && <p className="text-sm text-red-600">{form.errors.payroll_rules}</p>}
            </form>
                ),
            }]} />
            <div className="bg-white rounded-lg shadow">
                <div className="flex items-center gap-3 px-6 py-4 border-b border-gray-200">
                    <span className="text-2xl"></span>
                    <div>
                        <h2 className="text-lg font-semibold text-gray-800">Cotisations sociales</h2>
                        <p className="text-sm text-gray-500">CNPS et autres organismes</p>
                    </div>
                </div>
                <div className="p-6">
                    <table className="w-full">
                        <thead className="border-b bg-gray-50">
                            <tr>
                                <th className="px-4 py-2 text-xs font-medium text-left text-gray-500 uppercase">Cotisation</th>
                                <th className="px-4 py-2 text-xs font-medium text-left text-gray-500 uppercase">Organisme</th>
                                <th className="px-4 py-2 text-xs font-medium text-left text-gray-500 uppercase">Statut</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-200">
                            {contributions.map((c: any) => (
                                <tr key={c.id}>
                                    <td className="px-4 py-3 font-medium text-gray-900">{c.name}</td>
                                    <td className="px-4 py-3 text-sm text-gray-600">{c.organism}</td>
                                    <td className="px-4 py-3">
                                        <span className={'rounded-full px-2 py-0.5 text-xs ' + (c.is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800')}>
                                            {c.is_active ? 'Actif' : 'Inactif'}
                                        </span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            <div className="bg-white rounded-lg shadow">
                <div className="px-6 py-4 border-b border-gray-200">
                    <h3 className="font-semibold text-gray-800">Rubriques de paie ({payItems.length})</h3>
                </div>
                <div className="grid grid-cols-1 gap-3 p-6 md:grid-cols-2">
                    {payItems.map((item: any) => (
                        <div key={item.id} className="flex items-center gap-3 p-3 border border-gray-200 rounded">
                            <span className={'h-2 w-2 rounded-full ' + (item.type === 'earning' ? 'bg-green-500' : 'bg-red-500')}></span>
                            <span className="flex-1 text-sm font-medium text-gray-800">{item.name}</span>
                            <span className="font-mono text-xs text-gray-500">{item.code}</span>
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}

function AccountingSection({ journals, charts, fiscalYears = [] }: any) {
    const [showFyForm, setShowFyForm] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        start_date: '',
        end_date: '',
    });

    const submitFiscalYear = (e: any) => {
        e.preventDefault();
        post('/accounting/fiscal-years', {
            onSuccess: () => { setShowFyForm(false); reset(); },
        });
    };

    const closeFiscalYear = (fy: any) => {
        if (confirm(`Clôturer l'exercice "${fy.name}" ? Cette action verrouille toutes ses périodes.`)) {
            router.post(`/accounting/fiscal-years/${fy.id}/close`);
        }
    };

    const typeColors: any = {
        sale: 'bg-green-100 text-green-800',
        sales: 'bg-green-100 text-green-800',
        purchase: 'bg-orange-100 text-orange-800',
        bank: 'bg-blue-100 text-blue-800',
        cash: 'bg-yellow-100 text-yellow-800',
        payroll: 'bg-purple-100 text-purple-800',
        misc: 'bg-gray-100 text-gray-800',
    };

    return (
        <div className="space-y-6">
            <div className="bg-white rounded-lg shadow">
                <div className="flex items-center gap-3 px-6 py-4 border-b border-gray-200">
                    <span className="text-2xl"></span>
                    <div>
                        <h2 className="text-lg font-semibold text-gray-800">Journaux comptables ({journals.length})</h2>
                        <p className="text-sm text-gray-500">Journaux disponibles pour la saisie</p>
                    </div>
                </div>
                <div className="grid grid-cols-1 gap-4 p-6 md:grid-cols-2 lg:grid-cols-3">
                    {journals.map((j: any) => (
                        <div key={j.id} className="p-4 border border-gray-200 rounded-lg">
                            <div className="flex items-center justify-between mb-2">
                                <span className="rounded bg-gray-900 px-2 py-0.5 font-mono text-xs text-white">{j.code}</span>
                                <span className={'rounded-full px-2 py-0.5 text-xs ' + (typeColors[j.type] || 'bg-gray-100')}>{j.type}</span>
                            </div>
                            <div className="font-medium text-gray-800">{j.name}</div>
                        </div>
                    ))}
                </div>
            </div>

            <div className="p-6 bg-white rounded-lg shadow">
                <h3 className="mb-3 font-semibold text-gray-800"> Plans comptables</h3>
                <div className="space-y-3">
                    {charts.map((chart: any) => (
                        <div key={chart.id} className="flex items-center justify-between p-4 border border-gray-200 rounded">
                            <div>
                                <div className="font-medium text-gray-900">{chart.name}</div>
                                <div className="text-sm text-gray-500">{chart.standard} - {chart.version}</div>
                            </div>
                            <span className="px-3 py-1 text-xs font-medium text-green-800 bg-green-100 rounded-full">
                                {chart.is_default ? ' Par défaut' : 'Actif'}
                            </span>
                        </div>
                    ))}
                </div>
            </div>

            <div className="bg-white rounded-lg shadow">
                <div className="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                    <div className="flex items-center gap-3">
                        <span className="text-2xl"></span>
                        <div>
                            <h2 className="text-lg font-semibold text-gray-800">Exercices comptables ({fiscalYears.length})</h2>
                            <p className="text-sm text-gray-500">Créez un nouvel exercice pour démarrer une nouvelle année comptable</p>
                        </div>
                    </div>
                    <button type="button" onClick={() => setShowFyForm(!showFyForm)} className="px-4 py-2 text-sm font-medium text-white bg-gray-900 rounded-md hover:bg-gray-800">
                        {showFyForm ? 'Fermer' : '+ Nouvel exercice'}
                    </button>
                </div>

                {showFyForm && (
                    <FormSections sections={[{
                        title: 'Nouvel exercice comptable',
                        description: 'Définissez son nom et ses dates de début et de fin.',
                        content: (
                    <form onSubmit={submitFiscalYear} className="p-6 grid grid-cols-1 md:grid-cols-4 gap-4 border-b border-gray-200">
                        <div className="md:col-span-2">
                            <label className="block mb-1 text-sm font-medium text-gray-700">Nom *</label>
                            <input type="text" value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="Exercice 2027" required
                                className="w-full border-gray-300 rounded-md shadow-sm text-sm" />
                            {errors.name && <p className="mt-1 text-xs text-red-600">{errors.name}</p>}
                        </div>
                        <div>
                            <label className="block mb-1 text-sm font-medium text-gray-700">Début *</label>
                            <input type="date" value={data.start_date} onChange={(e) => setData('start_date', e.target.value)} required
                                className="w-full border-gray-300 rounded-md shadow-sm text-sm" />
                            {errors.start_date && <p className="mt-1 text-xs text-red-600">{errors.start_date}</p>}
                        </div>
                        <div>
                            <label className="block mb-1 text-sm font-medium text-gray-700">Fin *</label>
                            <input type="date" value={data.end_date} onChange={(e) => setData('end_date', e.target.value)} required
                                className="w-full border-gray-300 rounded-md shadow-sm text-sm" />
                            {errors.end_date && <p className="mt-1 text-xs text-red-600">{errors.end_date}</p>}
                        </div>
                        <div className="md:col-span-4 flex justify-end">
                            <button type="submit" disabled={processing} className="px-4 py-2 text-sm font-medium text-white bg-gray-900 rounded-md disabled:opacity-50">
                                {processing ? 'Création...' : 'Créer l\'exercice (12 périodes mensuelles générées automatiquement)'}
                            </button>
                        </div>
                    </form>
                        ),
                    }]} />
                )}

                <div className="overflow-x-auto">
                    <table className="w-full">
                        <thead className="text-xs text-left text-gray-500 uppercase border-b bg-gray-50">
                            <tr>
                                <th className="px-4 py-3">Exercice</th>
                                <th className="px-4 py-3">Période</th>
                                <th className="px-4 py-3">Périodes mensuelles</th>
                                <th className="px-4 py-3">Statut</th>
                                <th className="px-4 py-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-200">
                            {fiscalYears.length === 0 ? (
                                <tr><td colSpan={5} className="px-4 py-8 text-center text-gray-500">Aucun exercice. Créez-en un avec « + Nouvel exercice ».</td></tr>
                            ) : fiscalYears.map((fy: any) => (
                                <tr key={fy.id} className="hover:bg-gray-50">
                                    <td className="px-4 py-3 font-medium text-gray-900">{fy.name}</td>
                                    <td className="px-4 py-3 text-sm text-gray-600">
                                        {new Date(fy.start_date).toLocaleDateString('fr-FR')} → {new Date(fy.end_date).toLocaleDateString('fr-FR')}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-gray-600">{fy.periods_count}</td>
                                    <td className="px-4 py-3">
                                        <span className={'rounded-full px-2 py-0.5 text-xs font-medium ' + (fy.status === 'open' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800')}>
                                            {fy.status === 'open' ? 'Ouvert' : 'Clôturé'}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3">
                                        {fy.status === 'open' ? (
                                            <button type="button" onClick={() => closeFiscalYear(fy)} className="text-sm text-orange-600 hover:underline">Clôturer</button>
                                        ) : (
                                            <span className="text-xs text-gray-400">Verrouillé</span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}

function GeneralSection({ settings, company, dashboardPreferences }: any) {
    const { t } = useTranslation();
    const { data, setData, put, processing } = useForm({
        language: settings?.language?.value || 'fr',
        timezone: settings?.timezone?.value || 'Africa/Abidjan',
        invoice_payment_days: settings?.invoice_payment_days?.value || '30',
    });
    const initialHomeView = dashboardPreferences?.home_view === 'launcher' ? 'launcher' : 'dashboard';
    const [savedHomeView, setSavedHomeView] = useState<'dashboard' | 'launcher'>(initialHomeView);
    const [homeView, setHomeView] = useState<'dashboard' | 'launcher'>(initialHomeView);
    const [savingHomeView, setSavingHomeView] = useState(false);

    const submit = (e: any) => {
        e.preventDefault();
        put('/parametrage/general/' + company.id);
    };

    return (
        <div className="space-y-6">
            <div className="bg-white rounded-lg shadow dark:bg-gray-800">
                <div className="flex items-center gap-3 px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                    <span className="text-2xl"></span>
                    <div>
                        <h2 className="text-lg font-semibold text-gray-800 dark:text-gray-100">{t('Préférences système')}</h2>
                        <p className="text-sm text-gray-500 dark:text-gray-400">{t('Paramètres généraux de fonctionnement')}</p>
                    </div>
                </div>
                <FormSections sections={[{
                    title: t('Préférences système'),
                    description: t('Configurez la langue, le fuseau horaire et le délai de paiement par défaut.'),
                    content: (
                <form onSubmit={submit} className="p-6 space-y-4">
                    <div>
                        <label className="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300"> {t("Langue de l'interface")}</label>
                        <select value={data.language} onChange={(e) => setData('language', e.target.value)}
                            className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100">
                            <option value="fr"> {t('Français')}</option>
                            <option value="en"> English</option>
                        </select>
                    </div>
                    <div>
                        <label className="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300"> {t('Fuseau horaire')}</label>
                        <select value={data.timezone} onChange={(e) => setData('timezone', e.target.value)}
                            className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100">
                            <option value="Africa/Abidjan">Africa/Abidjan (GMT+0)</option>
                            <option value="Africa/Dakar">Africa/Dakar (GMT+0)</option>
                            <option value="Africa/Lagos">Africa/Lagos (GMT+1)</option>
                            <option value="Europe/Paris">Europe/Paris (GMT+1)</option>
                        </select>
                    </div>
                    <div>
                        <label className="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300"> {t('Délai de paiement factures (jours)')}</label>
                        <input type="number" value={data.invoice_payment_days}
                            onChange={(e) => setData('invoice_payment_days', e.target.value)}
                            min="0" max="90"
                            className="w-full border-gray-300 rounded-md shadow-sm focus:border-gray-900 focus:ring-gray-900 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100" />
                    </div>
                    <div className="flex justify-end pt-4">
                        <button type="submit" disabled={processing}
                            className="px-4 py-2 text-white bg-gray-900 rounded-md hover:bg-gray-800 disabled:opacity-50">
                             {t('Enregistrer')}
                        </button>
                    </div>
                </form>
                    ),
                }]} />
            </div>

            <div className="overflow-hidden rounded-lg bg-white shadow dark:bg-gray-800">
                <div className="border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                    <h2 className="text-lg font-semibold text-gray-800 dark:text-gray-100">{t('Affichage de l’accueil')}</h2>
                    <p className="mt-1 text-sm text-gray-500">
                        Choisissez votre page d’accueil. Ce réglage est personnel à votre compte dans cette entreprise.
                    </p>
                </div>
                <FormSections sections={[{
                    title: 'Affichage de l’accueil',
                    description: 'Choisissez votre page d’accueil par défaut.',
                    content: (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        setSavingHomeView(true);
                        router.patch(route('dashboard.preferences'), { home_view: homeView }, {
                            preserveScroll: true,
                            onSuccess: () => {
                                setSavedHomeView(homeView);
                            },
                            onFinish: () => setSavingHomeView(false),
                        });
                    }}
                    className="space-y-5 p-6"
                >
                    <fieldset className="grid gap-3 sm:grid-cols-2">
                        <legend className="sr-only">Mode d’affichage de la page d’accueil</legend>
                        <label className={`flex cursor-pointer gap-3 rounded-xl border p-4 transition-colors ${
                            homeView === 'dashboard' ? 'border-indigo-500 bg-indigo-50/60' : 'border-gray-200 hover:bg-gray-50'
                        }`}>
                            <input
                                type="radio"
                                name="home_view"
                                value="dashboard"
                                checked={homeView === 'dashboard'}
                                onChange={() => setHomeView('dashboard')}
                                className="mt-1 text-indigo-600 focus:ring-indigo-500"
                            />
                            <span>
                                <span className="block font-semibold text-gray-800">Tableau de bord classique</span>
                                <span className="mt-1 block text-sm text-gray-500">Conserver l’accueil actuel avec vos indicateurs et activités récentes.</span>
                            </span>
                        </label>
                        <label className={`flex cursor-pointer gap-3 rounded-xl border p-4 transition-colors ${
                            homeView === 'launcher' ? 'border-indigo-500 bg-indigo-50/60' : 'border-gray-200 hover:bg-gray-50'
                        }`}>
                            <input
                                type="radio"
                                name="home_view"
                                value="launcher"
                                checked={homeView === 'launcher'}
                                onChange={() => setHomeView('launcher')}
                                className="mt-1 text-indigo-600 focus:ring-indigo-500"
                            />
                            <span>
                                <span className="block font-semibold text-gray-800">Lanceur d’applications</span>
                                <span className="mt-1 block text-sm text-gray-500">Ouvrir une grille visuelle pour accéder rapidement aux modules.</span>
                            </span>
                        </label>
                    </fieldset>
                    <div className="flex justify-end">
                        <button
                            type="submit"
                            disabled={savingHomeView || homeView === savedHomeView}
                            className="rounded-md bg-gray-900 px-4 py-2 text-white hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {savingHomeView ? 'Enregistrement…' : 'Enregistrer mon affichage'}
                        </button>
                    </div>
                </form>
                    ),
                }]} />
            </div>
        </div>
    );
}

function UserManagementSection({ users, company, modules }: any) {
    const [showForm, setShowForm] = useState(false);
    const [editingUserId, setEditingUserId] = useState<number | null>(null);
    const [formMode, setFormMode] = useState<'create' | 'existing'>('create');
    const [existingUserEmail, setExistingUserEmail] = useState('');
    const [existingAccountError, setExistingAccountError] = useState<string | null>(null);
    const [existingAccountSubmitting, setExistingAccountSubmitting] = useState(false);
    const [view, setView] = useDisplayViewMode();
    const { data, setData, post, put, processing, errors } = useForm({
        name: '',
        email: '',
        role: 'employee',
        modules: [] as number[],
        module_permissions: [] as any[],
    });

    const modulePermissionsFor = (user: any): Record<string, any> => {
        const membershipPermissions = user.pivot?.permissions;
        if (membershipPermissions && Object.prototype.hasOwnProperty.call(membershipPermissions, 'modules')) {
            return membershipPermissions.modules || {};
        }

        return Object.fromEntries((user.modules || []).map((module: any) => [module.code, {
            can_view: Boolean(module.pivot?.can_view),
            can_create: Boolean(module.pivot?.can_create),
            can_edit: Boolean(module.pivot?.can_edit),
            can_delete: Boolean(module.pivot?.can_delete),
        }]));
    };

    const selectedCompanyModules = (user: any) => {
        const grants = modulePermissionsFor(user);
        return modules.filter((module: any) => Object.prototype.hasOwnProperty.call(grants, module.code));
    };

    const toggleModule = (module: any) => {
        const exists = data.module_permissions.some((item: any) => item.module_id === module.id);
        const nextPermissions = exists
            ? data.module_permissions.filter((item: any) => item.module_id !== module.id)
            : [...data.module_permissions, { module_id: module.id, can_view: true, can_create: false, can_edit: false, can_delete: false }];

        setData({
            ...data,
            modules: nextPermissions.map((item: any) => item.module_id),
            module_permissions: nextPermissions,
        });
    };

    const togglePermission = (moduleId: number, permission: string, checked: boolean) => {
        const nextPermissions = data.module_permissions.map((item: any) =>
            item.module_id === moduleId ? { ...item, [permission]: checked } : item
        );
        setData('module_permissions', nextPermissions);
    };

    const startEditing = (user: any) => {
        const grants = modulePermissionsFor(user);
        const permissions = modules
            .filter((module: any) => Object.prototype.hasOwnProperty.call(grants, module.code))
            .map((module: any) => ({
            module_id: module.id,
            can_view: Boolean(grants[module.code]?.can_view),
            can_create: Boolean(grants[module.code]?.can_create),
            can_edit: Boolean(grants[module.code]?.can_edit),
            can_delete: Boolean(grants[module.code]?.can_delete),
        }));

        setData({
            name: user.name,
            email: user.email,
            role: ['accountant', 'hr-manager', 'payroll-manager', 'tax-manager', 'commercial', 'auditor', 'manager', 'employee'].includes(user.pivot?.role)
                ? user.pivot.role
                : 'manager',
            modules: permissions.map((permission: any) => permission.module_id),
            module_permissions: permissions,
        });
        setFormMode('create');
        setExistingUserEmail('');
        setExistingAccountError(null);
        setExistingAccountSubmitting(false);
        setEditingUserId(user.id);
        setShowForm(true);
    };

    const selectAllModuleActions = () => {
        const permissions = modules.map((module: any) => ({
            module_id: module.id,
            can_view: true,
            can_create: true,
            can_edit: true,
            can_delete: true,
        }));
        setData({
            ...data,
            modules: permissions.map((permission: any) => permission.module_id),
            module_permissions: permissions,
        });
    };

    const closeForm = () => {
        setShowForm(false);
        setEditingUserId(null);
        setFormMode('create');
        setExistingUserEmail('');
        setExistingAccountError(null);
        setExistingAccountSubmitting(false);
        setData({
            name: '',
            email: '',
            role: 'employee',
            modules: [],
            module_permissions: [],
        });
    };

    const submit = (e: any) => {
        e.preventDefault();
        if (formMode === 'existing') {
            const scopedModules = Object.fromEntries(data.module_permissions.flatMap((permission: any) => {
                const module = modules.find((item: any) => item.id === permission.module_id);
                if (!module) return [];

                const { module_id: _moduleId, ...grants } = permission;
                return [[module.code, grants]];
            }));

            setExistingAccountSubmitting(true);
            router.post(`/companies/${company.id}/members`, {
                email: existingUserEmail,
                role: data.role,
                permissions: { modules: scopedModules },
            }, {
                onSuccess: closeForm,
                onError: (formErrors) => setExistingAccountError(
                    formErrors.email || formErrors.permissions || 'Vérifiez les informations saisies.',
                ),
                onFinish: () => setExistingAccountSubmitting(false),
            });
            return;
        }

        if (editingUserId !== null) {
            put(`/parametrage/users/${editingUserId}`, {
                onSuccess: closeForm,
            });
            return;
        }

        post('/parametrage/users', {
            onSuccess: closeForm,
        });
    };

    const toggleForm = () => {
        if (showForm) {
            closeForm();
            return;
        }

        setEditingUserId(null);
        setFormMode('create');
        setShowForm(true);
    };

    const openExistingAccountForm = () => {
        setEditingUserId(null);
        setFormMode('existing');
        setExistingUserEmail('');
        setExistingAccountError(null);
        setExistingAccountSubmitting(false);
        setData({
            name: '',
            email: '',
            role: 'employee',
            modules: [],
            module_permissions: [],
        });
        setShowForm(true);
    };

    return (
        <div className="space-y-6">
            <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div className="flex flex-col gap-4 border-b border-slate-200 px-5 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div className="flex items-center gap-3">
                        <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#1a3a6a]">
                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" className="h-5 w-5">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m16-11a4 4 0 0 1 0 8m4 3v-2a4 4 0 0 0-3-3.87M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
                            </svg>
                        </span>
                        <div>
                            <h2 className="text-lg font-semibold text-slate-900">Gestion des utilisateurs ({users.length})</h2>
                            <p className="mt-0.5 text-sm text-slate-500">Créer des comptes et attribuer les modules</p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <ViewSwitcher value={view} onChange={setView} />
                        <button
                            type="button"
                            onClick={toggleForm}
                            aria-expanded={showForm}
                            className="inline-flex items-center gap-2 rounded-lg bg-[#1a3a6a] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#142d52] focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-2"
                        >
                            {showForm ? (
                                'Fermer'
                            ) : (
                                <>
                                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" className="h-4 w-4">
                                        <path d="M10 4v12M4 10h12" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" />
                                    </svg>
                                    Nouvel utilisateur
                                </>
                            )}
                        </button>
                        <button
                            type="button"
                            onClick={openExistingAccountForm}
                            aria-expanded={showForm && formMode === 'existing'}
                            className="rounded-lg border border-[#1a3a6a] bg-white px-4 py-2.5 text-sm font-semibold text-[#1a3a6a] transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-2"
                        >
                            Associer un compte existant
                        </button>
                    </div>
                </div>

                {showForm && (
                    <FormSections sections={[{
                        title: formMode === 'existing'
                            ? 'Associer un compte Fiducia existant'
                            : editingUserId ? 'Modifier le compte utilisateur' : 'Créer un compte utilisateur',
                        description: formMode === 'existing'
                            ? 'Le compte conserve son identifiant et son mot de passe. Les droits attribués ici ne valent que pour cette société.'
                            : 'Renseignez les informations du compte et choisissez ses accès.',
                        content: (
                    <form onSubmit={submit} className="space-y-7 border-b border-slate-200 bg-slate-50 p-5 sm:p-7">
                        <div className="flex flex-col gap-3 border-b border-slate-200 pb-5 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h3 className="text-base font-semibold text-slate-900">
                                    {formMode === 'existing' ? 'Associer le compte à cette société' : editingUserId ? 'Modifier les accès dans cette société' : 'Créer un compte utilisateur'}
                                </h3>
                                <p className="mt-1 text-sm text-slate-500">
                                    {formMode === 'existing'
                                        ? 'Saisissez l’e-mail du compte existant; aucun nouveau mot de passe ne sera créé.'
                                        : 'Renseignez les informations du compte et choisissez ses accès.'}
                                </p>
                            </div>
                            <button type="button" onClick={selectAllModuleActions} className="rounded-lg border border-blue-200 bg-white px-3 py-2 text-sm font-semibold text-[#1a3a6a] transition hover:bg-blue-50">
                                Tous les modules et actions
                            </button>
                        </div>

                        <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            {formMode === 'existing' ? (
                                <div className="sm:col-span-2">
                                    <label htmlFor="existing-user-email" className="mb-1.5 block text-sm font-semibold text-slate-700">E-mail du compte existant <span className="text-rose-600">*</span></label>
                                    <input id="existing-user-email" type="email" value={existingUserEmail} onChange={(e) => { setExistingUserEmail(e.target.value); setExistingAccountError(null); }} required autoComplete="off" className="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm transition placeholder:text-slate-400 focus:border-[#1a3a6a] focus:outline-none focus:ring-2 focus:ring-blue-100" />
                                    {existingAccountError && <p className="mt-1 text-sm text-rose-700">{existingAccountError}</p>}
                                </div>
                            ) : <>
                            <div>
                                <label htmlFor="managed-user-name" className="mb-1.5 block text-sm font-semibold text-slate-700">Nom complet <span className="text-rose-600">*</span></label>
                                <input id="managed-user-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required autoComplete="name" className="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm transition placeholder:text-slate-400 focus:border-[#1a3a6a] focus:outline-none focus:ring-2 focus:ring-blue-100" />
                            </div>
                            {editingUserId ? (
                                <div>
                                    <label htmlFor="managed-user-email" className="mb-1.5 block text-sm font-semibold text-slate-700">Adresse e-mail</label>
                                    <input id="managed-user-email" value={data.email} readOnly className="w-full cursor-not-allowed rounded-lg border border-slate-200 bg-slate-100 px-3.5 py-2.5 text-sm text-slate-600 shadow-sm" />
                                </div>
                            ) : <div>
                                <label htmlFor="managed-user-email" className="mb-1.5 block text-sm font-semibold text-slate-700">Adresse e-mail <span className="text-rose-600">*</span></label>
                                <input id="managed-user-email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} required autoComplete="email" className="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm transition placeholder:text-slate-400 focus:border-[#1a3a6a] focus:outline-none focus:ring-2 focus:ring-blue-100" />
                            </div>}
                            </>}
                            <div>
                                <label htmlFor="managed-user-role" className="mb-1.5 block text-sm font-semibold text-slate-700">Rôle <span className="text-rose-600">*</span></label>
                                <select id="managed-user-role" value={data.role} onChange={(e) => setData('role', e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm transition focus:border-[#1a3a6a] focus:outline-none focus:ring-2 focus:ring-blue-100">
                                    <option value="accountant">Comptable</option>
                                    <option value="payroll-manager">Gestionnaire de Paie</option>
                                    <option value="tax-manager">Fiscaliste</option>
                                    <option value="hr-manager">Resp. RH</option>
                                    <option value="commercial">Commercial</option>
                                    <option value="auditor">Auditeur</option>
                                    <option value="manager">Manager</option>
                                    <option value="employee">Employé</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <div className="mb-3 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                                <div>
                                    <h4 className="text-sm font-semibold text-slate-900">Modules autorisés <span className="text-rose-600">*</span></h4>
                                    <p className="mt-1 text-sm text-slate-500">Sélectionnez les modules et les actions permises pour ce compte.</p>
                                </div>
                                <span className="w-fit rounded-full bg-white px-3 py-1 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-200">
                                    {data.module_permissions.length} sélectionné{data.module_permissions.length === 1 ? '' : 's'}
                                </span>
                            </div>
                            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                                {modules.map((m: any) => {
                                    const selected = data.module_permissions.some((item: any) => item.module_id === m.id);
                                    const permissions = data.module_permissions.find((item: any) => item.module_id === m.id) || { can_view: true, can_create: false, can_edit: false, can_delete: false };
                                    const ModuleIcon = moduleIcons[m.name] || LayoutGrid;

                                    return (
                                        <div
                                            key={m.id}
                                            className={`rounded-2xl border p-4 transition-all duration-200 sm:p-5 ${
                                                selected
                                                    ? 'border-blue-300 bg-gradient-to-br from-blue-50 to-white shadow-sm ring-1 ring-blue-100'
                                                    : 'border-slate-200 bg-white hover:border-slate-300 hover:shadow-sm'
                                            }`}
                                        >
                                            <div className="flex items-center justify-between gap-3">
                                                <div className="flex min-w-0 items-center gap-3">
                                                    <span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ${
                                                        selected ? 'bg-[#1a3a6a] text-white' : 'bg-slate-100 text-slate-600'
                                                    }`}>
                                                        <ModuleIcon aria-hidden="true" className="h-5 w-5" />
                                                    </span>
                                                    <div className="min-w-0">
                                                        <h5 className="truncate text-sm font-semibold text-slate-900">{m.name}</h5>
                                                        <p className="mt-0.5 text-sm text-slate-500">
                                                            {selected ? 'Accès activé' : 'Module non sélectionné'}
                                                        </p>
                                                    </div>
                                                </div>
                                                <div className="flex shrink-0 items-center gap-2">
                                                    <span className={`hidden rounded-full px-2.5 py-1 text-xs font-semibold sm:inline-flex ${
                                                        selected ? 'bg-blue-100 text-[#1a3a6a]' : 'bg-slate-100 text-slate-500'
                                                    }`}>
                                                        {selected ? 'Actif' : 'Inactif'}
                                                    </span>
                                                    <label className="flex cursor-pointer items-center">
                                                        <input
                                                            type="checkbox"
                                                            checked={selected}
                                                            onChange={() => toggleModule(m)}
                                                            aria-label={`${selected ? 'Désactiver' : 'Activer'} le module ${m.name}`}
                                                            className="h-5 w-5 rounded border-slate-300 accent-[#1a3a6a] focus:ring-2 focus:ring-blue-200"
                                                        />
                                                    </label>
                                                </div>
                                            </div>
                                            {selected && (
                                                <div className="mt-4 border-t border-slate-200/80 pt-4">
                                                    <p className="mb-2.5 text-xs font-semibold uppercase tracking-wide text-slate-500">Actions autorisées</p>
                                                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                                        {modulePermissions.map(({ key: perm, label }) => (
                                                            <label
                                                                key={perm}
                                                                className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium transition-colors ${
                                                                    permissions[perm]
                                                                        ? 'border-blue-200 bg-blue-50 text-[#1a3a6a] ring-1 ring-inset ring-blue-100'
                                                                        : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50'
                                                                }`}
                                                            >
                                                                <input type="checkbox" checked={Boolean(permissions[perm])} onChange={(e) => togglePermission(m.id, perm, e.target.checked)} className="h-4 w-4 shrink-0 rounded border-slate-300 accent-[#1a3a6a] focus:ring-2 focus:ring-blue-200" />
                                                                <span>{label}</span>
                                                            </label>
                                                        ))}
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                            {errors.modules && <p className="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">{errors.modules}</p>}
                        </div>

                        <div className="flex gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" className="mt-0.5 h-5 w-5 shrink-0 text-[#1a3a6a]">
                                <path d="M10 13.25v-3.5m0-3h.01M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" />
                            </svg>
                            <p className="leading-6">
                                {formMode === 'existing'
                                    ? 'Le compte utilise toujours le même e-mail et le même mot de passe dans toutes ses sociétés. Les modules cochés ici ne sont activés que dans la société sélectionnée.'
                                    : editingUserId
                                        ? 'Le rôle Super Admin ne peut pas être attribué depuis cette interface. Les modifications remplacent uniquement les accès de l’utilisateur à cette entreprise et réactivent son affiliation.'
                                    : 'Un lien d’activation sera envoyé par e-mail. Si l’envoi échoue, un lien de secours à copier sera affiché; il expire après 24 heures. Un code e-mail sera demandé lors de la première connexion.'}
                            </p>
                        </div>

                        <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:justify-end">
                            <button type="button" onClick={closeForm} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-slate-300 focus:ring-offset-2">Annuler</button>
                            <button disabled={processing || existingAccountSubmitting} className="inline-flex items-center justify-center gap-2 rounded-lg bg-[#1a3a6a] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#142d52] focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
                                {(processing || existingAccountSubmitting) && (
                                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" className="h-4 w-4 animate-spin">
                                        <circle cx="12" cy="12" r="9" stroke="currentColor" strokeOpacity="0.25" strokeWidth="3" />
                                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" strokeWidth="3" strokeLinecap="round" />
                                    </svg>
                                )}
                                {formMode === 'existing'
                                    ? 'Associer le compte'
                                    : editingUserId ? 'Enregistrer les modifications' : "Créer + envoyer l'email"}
                            </button>
                        </div>
                    </form>
                        ),
                    }]} />
                )}

                {view === 'list' ? (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[1040px] text-sm">
                            <thead className="border-b border-slate-200 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="w-[220px] px-5 py-3.5">Utilisateur</th>
                                    <th className="w-[180px] px-4 py-3.5">Rôle</th>
                                    <th className="w-[180px] px-4 py-3.5">Entreprise</th>
                                    <th className="px-4 py-3.5">Modules autorisés</th>
                                    <th className="w-[170px] px-4 py-3.5">État du compte</th>
                                    <th className="w-[220px] px-5 py-3.5">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {users.map((u: any) => {
                                    const accessEnabled = Boolean(u.pivot?.is_active);
                                    const accountEnabled = Boolean(u.account_is_active);
                                    const invitationPending = !u.email_verified_at;
                                    const status = !accessEnabled || !accountEnabled
                                        ? { label: 'Désactivé', style: 'bg-rose-50 text-rose-700 ring-rose-200', dot: 'bg-rose-500' }
                                        : invitationPending
                                            ? { label: 'Invitation en attente', style: 'bg-amber-50 text-amber-800 ring-amber-200', dot: 'bg-amber-500' }
                                            : { label: 'Actif', style: 'bg-emerald-50 text-emerald-700 ring-emerald-200', dot: 'bg-emerald-500' };

                                    return (
                                        <tr key={u.id} className="align-top transition-colors hover:bg-slate-50/80">
                                            <td className="px-5 py-4">
                                                <div className="font-semibold text-slate-900">{u.name}</div>
                                                <div className="mt-1 break-all text-sm text-slate-500">{u.email}</div>
                                            </td>
                                            <td className="px-4 py-4">
                                                <span className="inline-flex max-w-full items-center gap-1.5 rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-medium text-slate-700">
                                                    <Shield aria-hidden="true" className="h-3.5 w-3.5 shrink-0 text-slate-500" />
                                                    <span>{userRoleLabels[u.pivot?.role] ?? u.pivot?.role ?? '—'}</span>
                                                </span>
                                            </td>
                                            <td className="px-4 py-4 text-sm leading-5 text-slate-700">{company?.name || '—'}</td>
                                            <td className="px-4 py-4">
                                                <div className="flex max-w-[360px] flex-wrap gap-1.5">
                                                    {selectedCompanyModules(u).map((m: any) => (
                                                        <span key={m.id} className="rounded-md border border-blue-100 bg-blue-50 px-2 py-1 text-xs font-medium text-blue-800">
                                                            {m.name}
                                                        </span>
                                                    ))}
                                                    {selectedCompanyModules(u).length === 0 && <span className="text-sm text-slate-400">Aucun module attribué</span>}
                                                </div>
                                            </td>
                                            <td className="px-4 py-4">
                                                <span className={`inline-flex items-center gap-2 whitespace-nowrap rounded-full px-2.5 py-1.5 text-xs font-semibold ring-1 ring-inset ${status.style}`}>
                                                    <span className={`h-1.5 w-1.5 rounded-full ${status.dot}`} />
                                                    {status.label}
                                                </span>
                                            </td>
                                            <td className="px-5 py-3.5">
                                                <div className="flex min-w-[190px] flex-col items-start gap-1">
                                                    <button type="button" onClick={() => startEditing(u)} className="inline-flex items-center gap-2 rounded-md px-2 py-1 text-sm font-medium text-[#1a3a6a] transition hover:bg-blue-50">
                                                        <Pencil aria-hidden="true" className="h-3.5 w-3.5" />
                                                        Modifier les accès
                                                    </button>
                                                    {u.email_verified_at
                                                        ? <button type="button" onClick={() => router.post('/parametrage/users/' + u.id + '/reset-password')} className="inline-flex items-center gap-2 rounded-md px-2 py-1 text-sm font-medium text-orange-700 transition hover:bg-orange-50">
                                                            <KeyRound aria-hidden="true" className="h-3.5 w-3.5" />
                                                            Réinitialiser le mot de passe
                                                        </button>
                                                        : <button type="button" onClick={() => router.post('/parametrage/users/' + u.id + '/resend-activation')} className="inline-flex items-center gap-2 rounded-md px-2 py-1 text-sm font-medium text-orange-700 transition hover:bg-orange-50">
                                                            <Mail aria-hidden="true" className="h-3.5 w-3.5" />
                                                            Renvoyer l’invitation
                                                        </button>}
                                                    <button type="button" onClick={() => router.post('/parametrage/users/' + u.id + '/toggle')} className={`inline-flex items-center gap-2 rounded-md px-2 py-1 text-sm font-medium transition ${accessEnabled ? 'text-rose-700 hover:bg-rose-50' : 'text-emerald-700 hover:bg-emerald-50'}`}>
                                                        {accessEnabled
                                                            ? <><UserX aria-hidden="true" className="h-3.5 w-3.5" /> Suspendre l’accès entreprise</>
                                                            : <><UserCheck aria-hidden="true" className="h-3.5 w-3.5" /> Réactiver l’accès entreprise</>}
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                                {users.length === 0 && (
                                    <tr><td colSpan={6} className="px-4 py-12 text-center">
                                        <Users aria-hidden="true" className="mx-auto mb-2 h-8 w-8 text-slate-300" />
                                        <p className="font-medium text-slate-700">Aucun utilisateur pour le moment</p>
                                        <p className="mt-1 text-sm text-slate-500">Créez un compte pour lui attribuer un rôle et des modules.</p>
                                    </td></tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="p-4">
                        <KanbanBoard
                            data={users}
                            rowKey={(u: any) => u.id}
                            groupBy={(u: any) => (u.pivot?.is_active && u.account_is_active ? 'active' : 'inactive')}
                            columns={[
                                { key: 'active', label: '● Actifs', colorClass: 'bg-green-100 text-green-800' },
                                { key: 'inactive', label: '● Inactifs', colorClass: 'bg-red-100 text-red-800' },
                            ]}
                            emptyMessage="Aucun utilisateur"
                            renderCard={(u: any) => (
                                <div className="rounded-lg border border-gray-200 bg-white p-3 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                                    <div className="font-medium text-gray-900 dark:text-gray-100">{u.name}</div>
                                    <div className="text-xs text-gray-500 dark:text-gray-400">{u.email}</div>
                                    <div className="mt-2 text-xs text-gray-500 dark:text-gray-400">{company?.name || '—'}</div>
                                    <div className="mt-2 flex flex-wrap gap-1">
                                        {selectedCompanyModules(u).map((m: any) => (
                                            <span key={m.id} className="rounded bg-gray-100 px-2 py-0.5 text-xs dark:bg-gray-700">{m.name}</span>
                                        ))}
                                        {selectedCompanyModules(u).length === 0 && <span className="text-xs text-gray-400">Aucun module</span>}
                                    </div>
                                    <div className="mt-3 flex gap-3 border-t border-gray-100 pt-2 text-xs dark:border-gray-700">
                                        <button type="button" onClick={() => startEditing(u)} className="text-[#1a3a6a] hover:underline">Modifier les accès</button>
                                        {u.email_verified_at
                                            ? <button type="button" onClick={() => router.post('/parametrage/users/' + u.id + '/reset-password')} className="text-orange-600 hover:underline">Réinitialiser le mot de passe</button>
                                            : <button type="button" onClick={() => router.post('/parametrage/users/' + u.id + '/resend-activation')} className="text-orange-600 hover:underline">Renvoyer l’invitation</button>}
                                        <button type="button" onClick={() => router.post('/parametrage/users/' + u.id + '/toggle')} className="text-blue-600 hover:underline">
                                            {u.pivot?.is_active ? 'Désactiver' : 'Activer'}
                                        </button>
                                    </div>
                                </div>
                            )}
                        />
                    </div>
                )}
            </div>
        </div>
    );
}
