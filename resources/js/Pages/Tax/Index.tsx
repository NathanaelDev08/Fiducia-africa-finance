import ErpLayout from '@/Layouts/ErpLayout';
import { Head, router } from '@inertiajs/react';
import { FormEvent, ReactNode, useEffect, useState } from 'react';
import { AlertTriangle, Download, Eye, FilePlus2, FilePenLine, Pencil, Plus, Trash2 } from 'lucide-react';
import ViewSwitcher, { ViewMode } from '@/Components/ViewSwitcher';
import { useDisplayViewMode } from '@/lib/useDisplayViewMode';
import KanbanBoard from '@/Components/KanbanBoard';
import TabBar from '@/Components/TabBar';
import useModulePermissions from '@/Components/useModulePermissions';
import FormSections from '@/Components/FormSections';

interface TaxRow { id: number; code: string; name: string; type: string; is_active: boolean; rate: number | null; effective_from: string | null; rates_count: number; }
interface DeclarationRow {
    id: number; type: string | null; tax_name: string; year: number | null; month: number | null; period?: string;
    base_amount: number; tax_amount: number | null; status: string; its_data: Record<string, string | number | null>;
    regime_code?: string | null; is_provisional?: boolean; declaration_data?: { profile?: Record<string, any> };
    documents?: { id: number; file_name: string; version: number; created_at: string }[];
}
interface DeadlineRow { id: number; name: string; deadline_date: string | null; status: string; is_provisional?: boolean; source?: string | null; }
interface ItsFormField { key: string; label: string; type: 'text' | 'number'; defaultValue?: string | number | null; }
interface ItsFormRow { label: string; fields: ItsFormField[]; }
interface ItsFormSection { title: string; rows: ItsFormRow[]; }
interface TaxProfile {
    regime: string; regime_label: string; annual_turnover: string | null; currency: string; activity: string; has_cga: boolean;
    service_center: string; suggestion: { code: string; label: string } | null; obligations: { name: string; periodicity: string; due: string }[];
}

interface Props {
    taxes: TaxRow[]; declarations: DeclarationRow[]; deadlines: DeadlineRow[]; initialTab: string;
    itsFormSections: ItsFormSection[]; taxProfile: TaxProfile; taxNotice: string;
}

type TabKey = 'taxes' | 'declarations' | 'echeances';

const typeLabels: Record<string, string> = {
    vat: 'TVA', withholding: 'Retenue à la source', income_tax: 'Impôt sur le revenu', ts: 'Taxe sur salaires', other: 'Autre',
};

const statusCfg: Record<string, { label: string; cls: string }> = {
    pending: { label: 'À déclarer', cls: 'bg-amber-100 text-amber-800' },
    filed: { label: 'Déposée', cls: 'bg-blue-100 text-blue-800' },
    paid: { label: 'Payée', cls: 'bg-green-100 text-green-800' },
    late: { label: 'En retard', cls: 'bg-red-100 text-red-800' },
    done: { label: 'Faite', cls: 'bg-green-100 text-green-800' },
};

const fmt = (v: number) => (v || 0).toLocaleString('fr-FR');

export default function Index({ taxes, declarations, deadlines, initialTab, itsFormSections, taxProfile, taxNotice }: Props) {
    const [activeTab, setActiveTab] = useState<TabKey>((initialTab as TabKey) || 'taxes');

    useEffect(() => {
        const url = new URL(window.location.href);
        url.searchParams.set('tab', activeTab);
        window.history.replaceState({}, '', url.toString());
    }, [activeTab]);

    const tabs: { key: TabKey; label: string }[] = [
        { key: 'taxes', label: 'Taxes & taux' },
        { key: 'declarations', label: 'Déclarations' },
        { key: 'echeances', label: 'Échéances' },
    ];

    return (
        <ErpLayout>
            <Head title="Fiscalité" />
            <div className="py-6">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div className="mb-6">
                        <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100"> Fiscalité</h1>
                        <p className="text-sm text-gray-500 dark:text-gray-400 mt-1">Taxes, déclarations et échéances fiscales de l'entreprise active</p>
                    </div>


                    <TabBar tabs={tabs} activeKey={activeTab} onChange={setActiveTab} ariaLabel="Navigation fiscale" />

                    <div className="bg-white dark:bg-gray-800 rounded-b-lg shadow-sm p-6">
                        {activeTab === 'taxes' && <TaxesTab taxes={taxes} />}
                        {activeTab === 'declarations' && <DeclarationsTab declarations={declarations} itsFormSections={itsFormSections} taxProfile={taxProfile} taxNotice={taxNotice} />}
                        {activeTab === 'echeances' && <EcheancesTab deadlines={deadlines} />}
                    </div>
                </div>
            </div>
        </ErpLayout>
    );
}

/* ═══════════ ONGLET TAXES ═══════════ */
const taxTypeColors: Record<string, string> = {
    vat: 'bg-indigo-100 text-indigo-800',
    withholding: 'bg-purple-100 text-purple-800',
    income_tax: 'bg-blue-100 text-blue-800',
    ts: 'bg-teal-100 text-teal-800',
    other: 'bg-gray-100 text-gray-800',
};

function TaxesTab({ taxes }: { taxes: TaxRow[] }) {
    const { canCreate, canEdit, canDelete } = useModulePermissions('tax');
    const [modal, setModal] = useState<null | { mode: 'create' } | { mode: 'edit'; tax: TaxRow }>(null);
    const [rateModal, setRateModal] = useState<TaxRow | null>(null);
    const [view, setView] = useDisplayViewMode();

    const remove = (t: TaxRow) => {
        if (window.confirm(`Supprimer la taxe ${t.code} ?`)) router.delete(route('tax.taxes.destroy', t.id));
    };

    return (
        <div>
            <div className="flex items-center justify-between mb-4">
                <ViewSwitcher value={view} onChange={setView} />
                {canCreate && <button onClick={() => setModal({ mode: 'create' })} className="bg-indigo-600 hover:bg-indigo-700 text-white text-sm py-2 px-4 rounded-md flex items-center gap-1">
                    <Plus className="h-4 w-4" /> Ajouter une taxe
                </button>}
            </div>
            {view === 'list' ? (
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="bg-gray-50 dark:bg-gray-700 border-b">
                            <tr>
                                <th className="p-3 text-left text-xs text-gray-600 dark:text-gray-300 uppercase">Code</th>
                                <th className="p-3 text-left text-xs text-gray-600 dark:text-gray-300 uppercase">Nom</th>
                                <th className="p-3 text-left text-xs text-gray-600 dark:text-gray-300 uppercase">Type</th>
                                <th className="p-3 text-right text-xs text-gray-600 dark:text-gray-300 uppercase">Taux actuel</th>
                                <th className="p-3 text-left text-xs text-gray-600 dark:text-gray-300 uppercase">Date d'effet</th>
                                <th className="p-3 text-center text-xs text-gray-600 dark:text-gray-300 uppercase">Historique</th>
                                <th className="p-3 text-right text-xs text-gray-600 dark:text-gray-300 uppercase">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                            {taxes.length === 0 && <tr><td colSpan={7} className="p-6 text-center text-gray-400">Aucune taxe</td></tr>}
                            {taxes.map((t) => (
                                <tr key={t.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                    <td className="p-3 font-mono font-semibold">{t.code}</td>
                                    <td className="p-3">{t.name}</td>
                                    <td className="p-3"><span className="px-2 py-0.5 rounded-full text-xs bg-indigo-50 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300">{typeLabels[t.type] || t.type}</span></td>
                                    <td className="p-3 text-right font-mono font-bold">{t.rate !== null ? t.rate.toLocaleString('fr-FR') + ' %' : '—'}</td>
                                    <td className="p-3">{t.effective_from || '—'}</td>
                                    <td className="p-3 text-center"><span className="text-xs text-gray-500">{t.rates_count} taux</span></td>
                                    <td className="p-3 text-right whitespace-nowrap">
                                        {canCreate && <button onClick={() => setRateModal(t)} className="crud-action-button mr-3" title="Nouveau taux">+ Taux</button>}
                                        {canEdit && <button onClick={() => setModal({ mode: 'edit', tax: t })} className="text-indigo-600 hover:text-indigo-800 mr-3" title="Modifier"><Pencil className="h-4 w-4 inline" /></button>}
                                        {canDelete && <button onClick={() => remove(t)} className="text-red-600 hover:text-red-800" title="Supprimer"><Trash2 className="h-4 w-4 inline" /></button>}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <KanbanBoard
                    data={taxes}
                    rowKey={(t) => t.id}
                    groupBy={(t) => t.type}
                    columns={[
                        { key: 'vat', label: 'TVA', colorClass: taxTypeColors.vat },
                        { key: 'withholding', label: 'Retenue à la source', colorClass: taxTypeColors.withholding },
                        { key: 'income_tax', label: 'Impôt sur le revenu', colorClass: taxTypeColors.income_tax },
                        { key: 'ts', label: 'Taxe sur salaires', colorClass: taxTypeColors.ts },
                        { key: 'other', label: 'Autre', colorClass: taxTypeColors.other },
                    ]}
                    emptyMessage="Aucune taxe"
                    renderCard={(t) => (
                        <div className="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-3 shadow-sm">
                            <div className="flex items-center justify-between">
                                <span className="font-mono font-semibold text-sm">{t.code}</span>
                                <span className={`px-2 py-0.5 rounded-full text-xs ${taxTypeColors[t.type] || taxTypeColors.other}`}>{typeLabels[t.type] || t.type}</span>
                            </div>
                            <div className="mt-1 text-sm text-gray-900 dark:text-gray-100">{t.name}</div>
                            <div className="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                Taux actuel : <span className="font-mono font-bold">{t.rate !== null ? t.rate.toLocaleString('fr-FR') + ' %' : '—'}</span>
                            </div>
                            <div className="text-xs text-gray-500 dark:text-gray-400">Date d'effet : {t.effective_from || '—'} · {t.rates_count} taux</div>
                            <div className="mt-3 flex gap-3 border-t border-gray-100 dark:border-gray-700 pt-2 text-xs">
                                {canCreate && <button onClick={() => setRateModal(t)} className="crud-action-button">+ Taux</button>}
                                {canEdit && <button onClick={() => setModal({ mode: 'edit', tax: t })} className="text-indigo-600 hover:text-indigo-800 font-medium">Modifier</button>}
                                {canDelete && <button onClick={() => remove(t)} className="text-red-600 hover:text-red-800 font-medium">Supprimer</button>}
                            </div>
                        </div>
                    )}
                />
            )}
            <p className="text-xs text-gray-500 mt-3">Les taux sont versionnés avec dates d'effet (conformité moteur de règles) : un changement de taux ne modifie jamais les anciens calculs.</p>

            {modal && <TaxModal mode={modal.mode} tax={modal.mode === 'edit' ? modal.tax : undefined} onClose={() => setModal(null)} />}
            {rateModal && <RateModal tax={rateModal} onClose={() => setRateModal(null)} />}
        </div>
    );
}

function TaxModal({ mode, tax, onClose }: { mode: 'create' | 'edit'; tax?: TaxRow; onClose: () => void }) {
    const [form, setForm] = useState({
        code: tax?.code || '',
        name: tax?.name || '',
        type: tax?.type || 'vat',
        rate: tax?.rate ?? 18,
        effective_from: new Date().toISOString().split('T')[0],
    });

    const set = (k: string, v: any) => setForm((f) => ({ ...f, [k]: v }));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (mode === 'create') router.post(route('tax.taxes.store'), form, { onSuccess: onClose });
        else router.put(route('tax.taxes.update', tax!.id), { name: form.name, type: form.type, is_active: true }, { onSuccess: onClose });
    };

    return (
        <Modal title={mode === 'create' ? ' Ajouter une taxe' : ' Modifier la taxe'} onClose={onClose}>
            <form onSubmit={submit} className="space-y-3">
                <FormSections sections={[
                    { title: 'Identification de la taxe', content: (
                        <div className="space-y-3">
                {mode === 'create' && (
                    <Field label="Code *">
                        <input value={form.code} onChange={(e) => set('code', e.target.value)} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm" placeholder="TVA" required />
                    </Field>
                )}
                <Field label="Nom *">
                    <input value={form.name} onChange={(e) => set('name', e.target.value)} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm" required />
                </Field>
                    </div>
                ) },
                { title: 'Type, taux et date d’effet', content: (
                    <div className="space-y-3">
                <div className="grid grid-cols-2 gap-3">
                    <Field label="Type *">
                        <select value={form.type} onChange={(e) => set('type', e.target.value)} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm">
                            <option value="vat">TVA</option>
                            <option value="withholding">Retenue à la source</option>
                            <option value="income_tax">Impôt sur le revenu</option>
                            <option value="ts">Taxe sur salaires</option>
                            <option value="other">Autre</option>
                        </select>
                    </Field>
                    {mode === 'create' && (
                        <Field label="Taux initial (%)">
                            <input type="number" step="0.01" min="0" max="100" value={form.rate} onChange={(e) => set('rate', parseFloat(e.target.value) || 0)} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm" />
                        </Field>
                    )}
                </div>
                {mode === 'create' && (
                    <Field label="Date d'effet">
                        <input type="date" value={form.effective_from} onChange={(e) => set('effective_from', e.target.value)} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm" />
                    </Field>
                )}
                        </div>
                    ) },
                ]}/>
                <div className="flex justify-end gap-2 pt-2">
                    <button type="button" onClick={onClose} className="px-4 py-2 text-sm rounded-md border border-gray-300 dark:border-gray-600">Annuler</button>
                    <button type="submit" className="px-4 py-2 text-sm rounded-md bg-indigo-600 hover:bg-indigo-700 text-white">Enregistrer</button>
                </div>
            </form>
        </Modal>
    );
}

function RateModal({ tax, onClose }: { tax: TaxRow; onClose: () => void }) {
    const [form, setForm] = useState({ rate: tax.rate ?? 0, effective_from: new Date().toISOString().split('T')[0] });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.post(route('tax.rates.store', tax.id), form, { onSuccess: onClose });
    };

    return (
        <Modal title={' Nouveau taux : ' + tax.name} onClose={onClose}>
            <form onSubmit={submit} className="space-y-3">
                <FormSections sections={[
                    { title: 'Nouveau taux', content: (
                        <div className="space-y-3">
                <Field label="Nouveau taux (%) *">
                    <input type="number" step="0.01" min="0" max="100" value={form.rate} onChange={(e) => setForm((f) => ({ ...f, rate: parseFloat(e.target.value) || 0 }))} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm" required />
                </Field>
                <Field label="Date d'effet *">
                    <input type="date" value={form.effective_from} onChange={(e) => setForm((f) => ({ ...f, effective_from: e.target.value }))} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm" required />
                </Field>
                        </div>
                    ) },
                ]}/>
                <div className="flex justify-end gap-2 pt-2">
                    <button type="button" onClick={onClose} className="px-4 py-2 text-sm rounded-md border border-gray-300 dark:border-gray-600">Annuler</button>
                    <button type="submit" className="px-4 py-2 text-sm rounded-md bg-green-600 hover:bg-green-700 text-white">Ajouter le taux</button>
                </div>
            </form>
        </Modal>
    );
}

/* ═══════════ ONGLET DÉCLARATIONS ═══════════ */
function DeclarationsTab({ declarations, itsFormSections, taxProfile, taxNotice }: {
    declarations: DeclarationRow[];
    itsFormSections: ItsFormSection[];
    taxProfile: TaxProfile;
    taxNotice: string;
}) {
    const { canCreate, canEdit } = useModulePermissions('tax');
    const [period, setPeriod] = useState(new Date().toISOString().slice(0, 7));
    const [year, setYear] = useState(new Date().getFullYear());
    const [confirmXofTurnover, setConfirmXofTurnover] = useState(false);
    const [itsModal, setItsModal] = useState<DeclarationRow | null>(null);
    const [regimeModal, setRegimeModal] = useState<DeclarationRow | null>(null);

    const generate = (e: FormEvent) => {
        e.preventDefault();
        const [y, m] = period.split('-').map(Number);
        router.post(route('tax.declarations.generate'), { year: y, month: m });
    };

    const generateRegimeDraft = (e: FormEvent) => {
        e.preventDefault();
        router.post(route('tax.declarations.regime.generate'), {
            year,
            ...(taxProfile.currency !== 'XOF' && confirmXofTurnover ? { confirm_xof_turnover: true } : {}),
        });
    };

    const setStatus = (declaration: DeclarationRow, status: string) => {
        let confirmProvisional = false;
        if (declaration.is_provisional && ['filed', 'paid'].includes(status)) {
            if (!window.confirm('Cette fiche utilise des paramètres provisoires du classeur. Avez-vous vérifié les montants et échéances auprès de la DGI ou du centre des impôts ?')) return;
            confirmProvisional = true;
        }
        router.put(route('tax.declarations.status', declaration.id), {
            status,
            ...(confirmProvisional ? { confirm_provisional: true } : {}),
        });
    };

    const periodLabel = (d: DeclarationRow) => d.period || (d.month && d.year ? String(d.month).padStart(2, '0') + '/' + d.year : '—');

    return (
        <div>
            {canCreate && <form onSubmit={generate} className="mb-5 rounded-lg bg-gray-50 p-4 dark:bg-gray-700/50">
                <FormSections sections={[
                    { title: 'Période de déclaration', description: 'Choisissez le mois pour générer les déclarations mensuelles.', content: (
                        <Field label="Période à déclarer">
                            <input type="month" value={period} onChange={(e) => setPeriod(e.target.value)} className="rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200" />
                        </Field>
                    ) },
                ]}/>
                <button type="submit" className="flex items-center gap-1 rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">
                    <FilePlus2 className="h-4 w-4" /> Générer les déclarations mensuelles
                </button>
                <p className="w-full text-xs text-gray-500">Calculs basés sur les ventes et la paie disponibles.</p>
            </form>}

            <section className="mb-5 rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-950">
                <div className="flex items-start gap-2">
                    <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0" />
                    <div className="w-full">
                        <h3 className="font-semibold">Préparation selon le régime fiscal</h3>
                        <p className="mt-1 text-sm">{taxNotice}</p>
                        <p className="mt-1 text-sm">
                            Régime sélectionné : <strong>{taxProfile.regime_label || taxProfile.regime}</strong>
                            {taxProfile.suggestion && taxProfile.suggestion.code !== taxProfile.regime
                                ? ` · suggestion selon le CA : ${taxProfile.suggestion.label} (à confirmer)`
                                : ''}
                        </p>
                        {taxProfile.currency !== 'XOF' && (
                            <label className="mt-2 flex items-center gap-2 text-sm font-medium">
                                <input type="checkbox" checked={confirmXofTurnover} onChange={(event) => setConfirmXofTurnover(event.target.checked)} />
                                Je confirme que le chiffre d'affaires du profil est converti en FCFA/XOF (devise comptable : {taxProfile.currency}).
                            </label>
                        )}
                        {canCreate && <form onSubmit={generateRegimeDraft} className="mt-3 space-y-3">
                            <FormSections sections={[
                                { title: 'Fiche de préparation fiscale', description: 'Indiquez l’exercice concerné par la préparation selon le régime sélectionné.', content: (
                                    <Field label="Exercice fiscal">
                                        <input type="number" min="2000" max="2100" value={year} onChange={(event) => setYear(Number(event.target.value))} className="rounded-md border-amber-400 text-sm" />
                                    </Field>
                                ) },
                            ]}/>
                            <button type="submit" disabled={taxProfile.currency !== 'XOF' && !confirmXofTurnover} className="rounded-md bg-amber-800 px-4 py-2 text-sm text-white hover:bg-amber-900 disabled:cursor-not-allowed disabled:opacity-50">
                                Créer une fiche de préparation
                            </button>
                        </form>}
                    </div>
                </div>
            </section>

            <section className="mb-5 rounded-lg border border-indigo-200 bg-indigo-50 p-4 text-indigo-950">
                <h3 className="font-semibold">Impôts et déclarations du régime sélectionné</h3>
                <p className="mt-1 text-xs text-indigo-800">
                    Les obligations ci-dessous suivent le régime configuré pour l’entreprise. Leur périodicité et leur applicabilité restent à confirmer auprès du centre des impôts.
                </p>
                {taxProfile.obligations?.length > 0 ? (
                    <ul className="mt-3 grid gap-2 sm:grid-cols-2">
                        {taxProfile.obligations.map((obligation) => (
                            <li key={obligation.name} className="rounded-md border border-indigo-100 bg-white p-3 text-sm">
                                <strong>{obligation.name}</strong>
                                <div className="mt-1 text-xs text-indigo-800">{obligation.periodicity} — {obligation.due}</div>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="mt-3 text-sm">Aucune obligation de régime n’est configurée pour ce profil.</p>
                )}
            </section>

            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="border-b bg-gray-50 dark:bg-gray-700">
                        <tr>
                            <th className="p-3 text-left text-xs uppercase text-gray-600 dark:text-gray-300">Période</th>
                            <th className="p-3 text-left text-xs uppercase text-gray-600 dark:text-gray-300">Déclaration</th>
                            <th className="p-3 text-right text-xs uppercase text-gray-600 dark:text-gray-300">Base</th>
                            <th className="p-3 text-right text-xs uppercase text-gray-600 dark:text-gray-300">Montant dû</th>
                            <th className="p-3 text-center text-xs uppercase text-gray-600 dark:text-gray-300">Statut</th>
                            <th className="p-3 text-right text-xs uppercase text-gray-600 dark:text-gray-300">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                        {declarations.length === 0 && <tr><td colSpan={6} className="p-6 text-center text-gray-400">Aucune déclaration</td></tr>}
                        {declarations.map((d) => {
                            const cfg = statusCfg[d.status] || statusCfg.pending;
                            return (
                                <tr key={d.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                    <td className="p-3 font-mono font-semibold">{periodLabel(d)}</td>
                                    <td className="p-3">
                                        {d.tax_name}
                                        {d.is_provisional && <span className="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800">Provisoire</span>}
                                    </td>
                                    <td className="p-3 text-right font-mono">{fmt(d.base_amount)}</td>
                                    <td className="p-3 text-right font-mono font-bold">{d.tax_amount === null ? 'À compléter' : fmt(d.tax_amount)}</td>
                                    <td className="p-3 text-center"><span className={'rounded-full px-2 py-1 text-xs font-semibold ' + cfg.cls}>{cfg.label}</span></td>
                                    <td className="whitespace-nowrap p-3 text-right">
                                        {(['ts', 'payroll', 'tax_on_salaries'].includes(d.type || '') || /its|salaire/i.test(d.tax_name)) && (
                                            <>
                                                {canEdit && <button onClick={() => setItsModal(d)} className="mr-2 inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-800">
                                                    <FilePenLine className="h-3.5 w-3.5" /> Saisir ITS
                                                </button>}
                                                <a href={route('tax.declarations.its.view', d.id)} target="_blank" rel="noreferrer" className="mr-2 inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-800">
                                                    <Eye className="h-3.5 w-3.5" /> Voir PDF
                                                </a>
                                                <a href={route('tax.declarations.its.print', d.id)} className="mr-2 inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-800">
                                                    <Download className="h-3.5 w-3.5" /> Télécharger
                                                </a>
                                            </>
                                        )}
                                        {d.type === 'regime_tax' && (
                                            <>
                                                {canEdit && d.status === 'pending' && (
                                                    <button onClick={() => setRegimeModal(d)} className="mr-2 inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-800">
                                                        <Pencil className="h-3.5 w-3.5" /> Simuler / modifier
                                                    </button>
                                                )}
                                                <a href={route('tax.declarations.regime.pdf', d.id)} className="mr-2 inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-800">
                                                    <Download className="h-3.5 w-3.5" /> PDF et archiver
                                                </a>
                                                {d.documents?.map((document) => (
                                                    <a key={document.id} href={route('tax.declarations.documents.download', document.id)} className="mr-2 text-xs text-gray-500 underline">
                                                        v{document.version}
                                                    </a>
                                                ))}
                                            </>
                                        )}
                                        {canEdit && d.status === 'pending' && <button onClick={() => setStatus(d, 'filed')} className="mr-2 text-xs font-medium text-blue-600 hover:text-blue-800">Déposer</button>}
                                        {canEdit && d.status === 'filed' && <button onClick={() => setStatus(d, 'paid')} className="mr-2 text-xs font-medium text-green-600 hover:text-green-800">Payer</button>}
                                        {canEdit && (d.status === 'pending' || d.status === 'filed') && <button onClick={() => setStatus(d, 'late')} className="text-xs font-medium text-red-600 hover:text-red-800">Retard</button>}
                                        {d.status === 'paid' && <span className="text-xs text-gray-400">Soldée</span>}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            {itsModal && <ItsDeclarationModal declaration={itsModal} sections={itsFormSections} onClose={() => setItsModal(null)} />}
            {regimeModal && <RegimeDeclarationModal declaration={regimeModal} onClose={() => setRegimeModal(null)} />}
        </div>
    );
}

function RegimeDeclarationModal({ declaration, onClose }: { declaration: DeclarationRow; onClose: () => void }) {
    const profile = declaration.declaration_data?.profile || {};
    const [data, setData] = useState({
        turnover: String(profile.turnover ?? declaration.base_amount ?? ''),
        taxable_profit: profile.taxable_profit == null ? '' : String(profile.taxable_profit),
        activity: String(profile.activity ?? 'other'),
        has_cga: Boolean(profile.has_cga),
        notes: String(profile.notes ?? ''),
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.put(route('tax.declarations.regime.update', declaration.id), data, { onSuccess: onClose });
    };

    return (
        <Modal title={`Modifier la fiche fiscale — ${declaration.period}`} onClose={onClose}>
            <form onSubmit={submit} className="space-y-4">
                <FormSections sections={[
                    { title: 'Données financières', content: (
                        <div className="space-y-3">
                <Field label="Chiffre d'affaires annuel TTC (FCFA/XOF)">
                    <input type="number" min="0" step="0.01" value={data.turnover} onChange={(e) => setData({ ...data, turnover: e.target.value })} required className="w-full rounded-md border-gray-300 text-sm" />
                </Field>
                <Field label="Bénéfice imposable (FCFA) — requis pour RSI/RNI">
                    <input type="number" min="0" step="0.01" value={data.taxable_profit} onChange={(e) => setData({ ...data, taxable_profit: e.target.value })} className="w-full rounded-md border-gray-300 text-sm" />
                </Field>
                        </div>
                    ) },
                    { title: 'Activité et éléments complémentaires', content: (
                        <div className="space-y-3">
                <Field label="Activité principale">
                    <select value={data.activity} onChange={(e) => setData({ ...data, activity: e.target.value })} className="w-full rounded-md border-gray-300 text-sm">
                        <option value="commerce">Commerce</option>
                        <option value="other">Services, industrie et autres activités</option>
                        <option value="telecommunications_tic">Télécommunications / TIC</option>
                    </select>
                </Field>
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={data.has_cga} onChange={(e) => setData({ ...data, has_cga: e.target.checked })} />
                    Adhérent à un centre de gestion agréé (CGA)
                </label>
                <Field label="Notes et éléments à vérifier">
                    <textarea value={data.notes} onChange={(e) => setData({ ...data, notes: e.target.value })} rows={3} className="w-full rounded-md border-gray-300 text-sm" />
                </Field>
                        </div>
                    ) },
                ]}/>
                <div className="flex justify-end gap-2 border-t pt-3">
                    <button type="button" onClick={onClose} className="rounded-md border px-4 py-2 text-sm">Annuler</button>
                    <button type="submit" className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white">Enregistrer et recalculer</button>
                </div>
            </form>
        </Modal>
    );
}

function ItsDeclarationModal({ declaration, sections, onClose }: { declaration: DeclarationRow; sections: ItsFormSection[]; onClose: () => void }) {
    const [values, setValues] = useState<Record<string, string>>(() => {
        const defaults = sections.flatMap((section) => section.rows.flatMap((row) => row.fields))
            .filter((field) => field.defaultValue !== undefined)
            .map((field) => [field.key, String(field.defaultValue ?? '')]);
        const saved = Object.entries(declaration.its_data || {}).map(([key, value]) => [key, value === null ? '' : String(value)]);
        return Object.fromEntries([...defaults, ...saved]);
    });
    const [dirtyFields, setDirtyFields] = useState<Set<string>>(new Set());
    const updateField = (key: string, value: string) => {
        setValues((current) => ({ ...current, [key]: value }));
        setDirtyFields((current) => new Set(current).add(key));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const data = Object.fromEntries(Array.from(dirtyFields).map((key) => [key, values[key] || null]));
        router.put(route('tax.declarations.its.update', declaration.id), data, { onSuccess: onClose });
    };

    return (
        <Modal title={`Déclaration ITS — ${declaration.month ? String(declaration.month).padStart(2, '0') : ''}/${declaration.year || ''}`} onClose={onClose}>
            <form onSubmit={submit} className="space-y-5">
                <p className="text-sm text-gray-500 dark:text-gray-400">
                    Les champs laissés vides restent vides sur le PDF. Les montants connus de la paie sont repris automatiquement tant qu’ils ne sont pas remplacés.
                </p>
                <div className="max-h-[65vh] overflow-y-auto pr-2">
                    <FormSections sections={sections.map((section) => ({
                        title: section.title,
                        content: (
                            <div className="space-y-3">
                                {section.rows.map((row) => (
                                    <fieldset key={row.label} className="rounded-md border border-gray-200 p-3 dark:border-gray-700">
                                        <legend className="px-1 text-xs font-medium text-gray-700 dark:text-gray-300">{row.label}</legend>
                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            {row.fields.map((field) => (
                                                <Field key={field.key} label={field.label}>
                                                    <input
                                                        type={field.type}
                                                        step={field.type === 'number' ? 'any' : undefined}
                                                        min={field.type === 'number' ? '0' : undefined}
                                                        value={values[field.key] || ''}
                                                        onChange={(event) => updateField(field.key, event.target.value)}
                                                        className="w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200"
                                                    />
                                                </Field>
                                            ))}
                                        </div>
                                    </fieldset>
                                ))}
                            </div>
                        ),
                    }))}/>
                </div>
                <div className="flex justify-end gap-2 border-t border-gray-200 pt-3 dark:border-gray-700">
                    <button type="button" onClick={onClose} className="rounded-md border border-gray-300 px-4 py-2 text-sm dark:border-gray-600">Annuler</button>
                    <button type="submit" className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">Enregistrer la saisie</button>
                </div>
            </form>
        </Modal>
    );
}

/* ═══════════ ONGLET ÉCHÉANCES ═══════════ */
function EcheancesTab({ deadlines }: { deadlines: DeadlineRow[] }) {
    const { canCreate, canEdit } = useModulePermissions('tax');
    const [modal, setModal] = useState(false);
    const [form, setForm] = useState({ name: '', deadline_date: new Date().toISOString().split('T')[0] });
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const alertFor = (deadline: DeadlineRow) => {
        if (!deadline.deadline_date || deadline.status === 'done') return null;
        const dueDate = new Date(`${deadline.deadline_date}T00:00:00`);
        const days = Math.ceil((dueDate.getTime() - today.getTime()) / 86_400_000);
        if (days < 0) return 'Échéance passée';
        if (days <= 7) return 'À traiter sous 7 jours';
        return null;
    };
    const alerts = deadlines.filter((deadline) => alertFor(deadline));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.post(route('tax.deadlines.store'), form, { onSuccess: () => { setModal(false); setForm({ name: '', deadline_date: new Date().toISOString().split('T')[0] }); } });
    };

    const toggle = (d: DeadlineRow) => router.put(route('tax.deadlines.update', d.id), { status: d.status === 'done' ? 'pending' : 'done' });
    const generateRegimeDeadlines = () => router.post(route('tax.deadlines.generate'));

    return (
        <div>
            {alerts.length > 0 && (
                <div className="mb-4 flex items-center gap-2 rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-800">
                    <AlertTriangle className="h-4 w-4 shrink-0" />
                    {alerts.length} échéance(s) passée(s) ou à traiter dans les 7 jours.
                </div>
            )}
            <div className="mb-4 flex justify-between gap-3">
                {canCreate && <button onClick={generateRegimeDeadlines} className="rounded-md border border-amber-400 px-4 py-2 text-sm text-amber-900 hover:bg-amber-50">
                    Générer les échéances du régime
                </button>}
                {canCreate && <button onClick={() => setModal(true)} className="bg-indigo-600 hover:bg-indigo-700 text-white text-sm py-2 px-4 rounded-md flex items-center gap-1">
                    <Plus className="h-4 w-4" /> Ajouter une échéance
                </button>}
            </div>
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="bg-gray-50 dark:bg-gray-700 border-b">
                        <tr>
                            <th className="p-3 text-left text-xs text-gray-600 dark:text-gray-300 uppercase">Échéance</th>
                            <th className="p-3 text-left text-xs text-gray-600 dark:text-gray-300 uppercase">Date limite</th>
                            <th className="p-3 text-center text-xs text-gray-600 dark:text-gray-300 uppercase">Statut</th>
                            <th className="p-3 text-right text-xs text-gray-600 dark:text-gray-300 uppercase">Action</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                        {deadlines.length === 0 && <tr><td colSpan={4} className="p-6 text-center text-gray-400">Aucune échéance</td></tr>}
                        {deadlines.map((d) => {
                            const cfg = statusCfg[d.status] || statusCfg.pending;
                            return (
                                <tr key={d.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                    <td className="p-3 font-medium">
                                        {d.name}
                                        {d.is_provisional && <span className="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800">À confirmer</span>}
                                        {alertFor(d) && <span className="ml-2 rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-800">{alertFor(d)}</span>}
                                    </td>
                                    <td className="p-3">{d.deadline_date || '—'}</td>
                                    <td className="p-3 text-center"><span className={'px-2 py-1 rounded-full text-xs font-semibold ' + cfg.cls}>{cfg.label}</span></td>
                                    <td className="p-3 text-right">
                                        {canEdit && <button onClick={() => toggle(d)} className="text-xs font-medium text-indigo-600 hover:text-indigo-800">
                                            {d.status === 'done' ? '↩ Rouvrir' : ' Marquer faite'}
                                        </button>}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>

            {modal && (
                <Modal title=" Nouvelle échéance" onClose={() => setModal(false)}>
                    <form onSubmit={submit} className="space-y-3">
                        <FormSections sections={[
                            { title: 'Informations de l’échéance', content: (
                                <div className="space-y-3">
                        <Field label="Nom *">
                            <input value={form.name} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm" placeholder="Déclaration TVA mensuelle" required />
                        </Field>
                        <Field label="Date limite *">
                            <input type="date" value={form.deadline_date} onChange={(e) => setForm((f) => ({ ...f, deadline_date: e.target.value }))} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm" required />
                        </Field>
                                </div>
                            ) },
                        ]}/>
                        <div className="flex justify-end gap-2 pt-2">
                            <button type="button" onClick={() => setModal(false)} className="px-4 py-2 text-sm rounded-md border border-gray-300 dark:border-gray-600">Annuler</button>
                            <button type="submit" className="px-4 py-2 text-sm rounded-md bg-indigo-600 hover:bg-indigo-700 text-white">Ajouter</button>
                        </div>
                    </form>
                </Modal>
            )}
        </div>
    );
}

/* ═══════════ COMPOSANTS COMMUNS ═══════════ */
function Modal({ title, onClose, children }: { title: string; onClose: () => void; children: ReactNode }) {
    return (
        <div className="fixed inset-0 z-50 overflow-y-auto bg-black/50 p-2 sm:p-4" onClick={onClose}>
            <div className="min-h-[calc(100dvh-1rem)] w-full max-w-none rounded-lg bg-white shadow-2xl dark:bg-gray-800 sm:min-h-[calc(100dvh-2rem)] sm:rounded-xl" onClick={(e) => e.stopPropagation()}>
                <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h3 className="font-bold text-gray-900 dark:text-gray-100">{title}</h3>
                    <button type="button" onClick={onClose} aria-label="Fermer" className="text-gray-400 hover:text-gray-600">×</button>
                </div>
                <div className="p-5">{children}</div>
            </div>
        </div>
    );
}

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{label}</label>
            {children}
        </div>
    );
}
