import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowLeft, Download, FileSpreadsheet, Printer } from 'lucide-react';
import { useMoneyFormatter } from '@/lib/formatMoney';

interface AccountOpt {
  id: number;
  number: string;
  name: string;
}

interface JournalOpt {
  id: number;
  code: string;
  name: string;
}

interface LedgerMovement {
  id: number;
  entry_id: number;
  entry_date: string;
  journal_code: string;
  reference: string | null;
  description: string;
  status: string;
  debit: number;
  credit: number;
  running_balance: number;
}

interface LedgerAccount {
  account_id: number;
  account_number: string;
  account_name: string;
  opening_balance: number;
  total_debit: number;
  total_credit: number;
  closing_balance: number;
  movements: LedgerMovement[];
}

interface TrialBalanceRow {
  account_id: number;
  number: string;
  name: string;
  class_number: number;
  debit: number;
  credit: number;
  solde_debiteur: number;
  solde_crediteur: number;
}

interface ThirdPartyItem {
  id: number;
  entry_date: string;
  journal_code: string;
  reference: string | null;
  account_number: string;
  account_name: string;
  description: string;
  debit: number;
  credit: number;
  lettering_code: string | null;
}

interface Props {
  initialTab: string;
  companyName: string;
  currency: string;
  accounts: AccountOpt[];
  journals: JournalOpt[];
  filters: {
    account_id: string;
    journal_id: string;
    date_from: string;
    date_to: string;
    status: string;
    prefix: string;
  };
  liasse: {
    bilan: {
      actif_immobilise: number;
      actif_circulant: number;
      tresorerie_actif: number;
      total_actif: number;
      capitaux_propres: number;
      dettes_financieres: number;
      passif_circulant: number;
      tresorerie_passif: number;
      total_passif: number;
    };
    compte_resultat: {
      total_produits: number;
      total_charges: number;
      resultat_net: number;
    };
    tafire_flux: {
      flux_operationnel: number;
      flux_investissement: number;
      flux_financement: number;
      variation_tresorerie: number;
    };
    notes_annexes: {
      entreprise: string;
      devise: string;
      referentiel: string;
      date_generation: string;
    };
  } | null;
  trialBalance: TrialBalanceRow[];
  trialTotals: {
    debit: number;
    credit: number;
    solde_debiteur: number;
    solde_crediteur: number;
  };
  ledgerAccounts: LedgerAccount[];
  ledgerSummary: {
    total_debit: number;
    total_credit: number;
    closing_balance: number;
    movements_count: number;
    accounts_count: number;
  };
  thirdPartyItems: ThirdPartyItem[];
  agedBalance: {
    as_of: string;
    clients: { '0_30': number; '31_60': number; '61_90': number; over_90: number; total: number };
    suppliers: { '0_30': number; '31_60': number; '61_90': number; over_90: number; total: number };
  } | null;
}

type AnalyseTab = 'bilan' | 'resultat' | 'grand_livre' | 'balance' | 'tiers' | 'ratios';

export default function Analyse({
  initialTab,
  companyName,
  accounts,
  journals,
  filters,
  liasse,
  trialBalance,
  trialTotals,
  ledgerAccounts,
  ledgerSummary,
  thirdPartyItems,
  agedBalance,
}: Props) {
  const { formatMoney } = useMoneyFormatter();
  const [activeTab, setActiveTab] = useState<AnalyseTab>((initialTab as AnalyseTab) || 'bilan');
  const [dateFrom, setDateFrom] = useState(filters.date_from);
  const [dateTo, setDateTo] = useState(filters.date_to);
  const [accountId, setAccountId] = useState(filters.account_id);
  const [journalId, setJournalId] = useState(filters.journal_id);
  const [status, setStatus] = useState(filters.status || 'posted');
  const [prefix, setPrefix] = useState(filters.prefix || '411');

  const applyFilters = (nextTab: AnalyseTab = activeTab, nextPrefix: string = prefix) => {
    router.get(
      route('accounting.analyse'),
      {
        tab: nextTab,
        date_from: dateFrom || undefined,
        date_to: dateTo || undefined,
        account_id: accountId || undefined,
        journal_id: journalId || undefined,
        status,
        prefix: nextPrefix,
      },
      { preserveState: true, preserveScroll: true },
    );
  };

  const tabs: Array<{ key: AnalyseTab; label: string }> = [
    { key: 'bilan', label: 'Bilan SYSCOHADA' },
    { key: 'resultat', label: 'Compte de résultat' },
    { key: 'grand_livre', label: 'Grand livre' },
    { key: 'balance', label: 'Balance générale' },
    { key: 'tiers', label: 'Livre des tiers' },
    { key: 'ratios', label: 'Ratios & Exports' },
  ];

  const bilan = liasse?.bilan;
  const cr = liasse?.compte_resultat;
  const tafire = liasse?.tafire_flux;

  const tresorerieNette = bilan ? bilan.tresorerie_actif - bilan.tresorerie_passif : 0;
  const bfr = bilan ? bilan.actif_circulant - bilan.passif_circulant : 0;
  const fondsRoulement = bilan ? bilan.capitaux_propres + bilan.dettes_financieres - bilan.actif_immobilise : 0;
  const margeNette = cr && cr.total_produits > 0 ? Math.round((cr.resultat_net / cr.total_produits) * 1000) / 10 : 0;

  return (
    <ErpLayout>
      <Head title="Analyse comptable SYSCOHADA" />
      <div className="py-6">
        <div className="mx-auto max-w-7xl space-y-5 px-4 sm:px-6 lg:px-8">
          <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
            <div>
              <Link
                href={route('accounting.index')}
                className="inline-flex items-center gap-1.5 text-xs font-medium text-indigo-700 hover:underline"
              >
                <ArrowLeft className="h-3.5 w-3.5" />
                Retour à la comptabilité
              </Link>
              <h1 className="mt-1 text-2xl font-bold text-gray-900">Analyse comptable &amp; États SYSCOHADA</h1>
              <p className="text-sm text-gray-500">
                Bilan SYSCOHADA, compte de résultat, grand livre, balance générale, livre des tiers et impressions
              </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <button
                type="button"
                onClick={() => window.print()}
                className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
              >
                <Printer className="h-4 w-4" />
                Imprimer cet état
              </button>
              <a
                href={route('syscohada.export.liasse-pdf')}
                className="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50"
              >
                <Download className="h-4 w-4" />
                Liasse PDF
              </a>
              <a
                href={route('syscohada.export.liasse-excel')}
                className="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50"
              >
                <FileSpreadsheet className="h-4 w-4" />
                Liasse Excel
              </a>
            </div>
          </div>

          {/* En-tête imprimable */}
          <div className="hidden border-b border-gray-300 pb-3 print:block">
            <div className="text-lg font-bold text-gray-900">{companyName}</div>
            <div className="text-sm text-gray-600">
              État comptable SYSCOHADA — {tabs.find((t) => t.key === activeTab)?.label} (édité le{' '}
              {new Date().toLocaleDateString('fr-FR')})
            </div>
          </div>

          {/* Sous-onglets */}
          <div className="flex flex-wrap gap-1.5 border-b border-gray-200 pb-2 print:hidden">
            {tabs.map((t) => (
              <button
                key={t.key}
                type="button"
                onClick={() => {
                  setActiveTab(t.key);
                }}
                className={`rounded-lg px-3.5 py-2 text-xs font-semibold transition ${
                  activeTab === t.key
                    ? 'bg-indigo-900 text-white'
                    : 'bg-white text-gray-700 hover:bg-gray-100 border border-gray-200'
                }`}
              >
                {t.label}
              </button>
            ))}
          </div>

          {/* Filtres communs */}
          <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm print:hidden">
            <div className="grid grid-cols-1 gap-3 md:grid-cols-6">
              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">Du</label>
                <input
                  type="date"
                  value={dateFrom}
                  onChange={(e) => setDateFrom(e.target.value)}
                  className="w-full rounded-md border-gray-300 text-xs"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">Au</label>
                <input
                  type="date"
                  value={dateTo}
                  onChange={(e) => setDateTo(e.target.value)}
                  className="w-full rounded-md border-gray-300 text-xs"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">Compte</label>
                <select
                  value={accountId}
                  onChange={(e) => setAccountId(e.target.value)}
                  className="w-full rounded-md border-gray-300 text-xs"
                >
                  <option value="">Tous les comptes</option>
                  {accounts.map((a) => (
                    <option key={a.id} value={a.id}>
                      {a.number} — {a.name}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">Journal</label>
                <select
                  value={journalId}
                  onChange={(e) => setJournalId(e.target.value)}
                  className="w-full rounded-md border-gray-300 text-xs"
                >
                  <option value="">Tous les journaux</option>
                  {journals.map((j) => (
                    <option key={j.id} value={j.id}>
                      {j.code} — {j.name}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">Statut pièces</label>
                <select
                  value={status}
                  onChange={(e) => setStatus(e.target.value)}
                  className="w-full rounded-md border-gray-300 text-xs"
                >
                  <option value="posted">Comptabilisées uniquement</option>
                  <option value="all">Toutes (hors annulées)</option>
                  <option value="draft">Brouillons uniquement</option>
                </select>
              </div>
              <div className="flex items-end">
                <button
                  type="button"
                  onClick={() => applyFilters(activeTab)}
                  className="w-full rounded-md bg-indigo-700 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                >
                  Actualiser l’analyse
                </button>
              </div>
            </div>
          </div>

          {/* 1. BILAN SYSCOHADA */}
          {activeTab === 'bilan' && bilan && (
            <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
              <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 className="mb-3 border-b pb-2 text-base font-bold text-indigo-900">ACTIF (SYSCOHADA)</h2>
                <table className="w-full text-sm">
                  <tbody className="divide-y">
                    <tr>
                      <td className="py-2.5">Actif immobilisé (Classe 2)</td>
                      <td className="py-2.5 text-right font-mono font-semibold">{formatMoney(bilan.actif_immobilise)}</td>
                    </tr>
                    <tr>
                      <td className="py-2.5">Actif circulant (Classes 3 &amp; 4 débiteurs)</td>
                      <td className="py-2.5 text-right font-mono font-semibold">{formatMoney(bilan.actif_circulant)}</td>
                    </tr>
                    <tr>
                      <td className="py-2.5">Trésorerie — Actif (Classe 5)</td>
                      <td className="py-2.5 text-right font-mono font-semibold">{formatMoney(bilan.tresorerie_actif)}</td>
                    </tr>
                    <tr className="bg-indigo-50 font-bold text-indigo-950">
                      <td className="p-2.5">TOTAL ACTIF</td>
                      <td className="p-2.5 text-right font-mono">{formatMoney(bilan.total_actif)}</td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 className="mb-3 border-b pb-2 text-base font-bold text-indigo-900">PASSIF (SYSCOHADA)</h2>
                <table className="w-full text-sm">
                  <tbody className="divide-y">
                    <tr>
                      <td className="py-2.5">Capitaux propres &amp; ressources assimilées (Cl. 10–15)</td>
                      <td className="py-2.5 text-right font-mono font-semibold">{formatMoney(bilan.capitaux_propres)}</td>
                    </tr>
                    <tr>
                      <td className="py-2.5">Dettes financières (Cl. 16–19)</td>
                      <td className="py-2.5 text-right font-mono font-semibold">{formatMoney(bilan.dettes_financieres)}</td>
                    </tr>
                    <tr>
                      <td className="py-2.5">Passif circulant (Cl. 4 créditeurs)</td>
                      <td className="py-2.5 text-right font-mono font-semibold">{formatMoney(bilan.passif_circulant)}</td>
                    </tr>
                    <tr>
                      <td className="py-2.5">Trésorerie — Passif (Cl. 56)</td>
                      <td className="py-2.5 text-right font-mono font-semibold">{formatMoney(bilan.tresorerie_passif)}</td>
                    </tr>
                    <tr className="bg-indigo-50 font-bold text-indigo-950">
                      <td className="p-2.5">TOTAL PASSIF</td>
                      <td className="p-2.5 text-right font-mono">{formatMoney(bilan.total_passif)}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          )}

          {/* 2. COMPTE DE RÉSULTAT */}
          {activeTab === 'resultat' && cr && tafire && (
            <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
              <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 className="mb-3 border-b pb-2 text-base font-bold text-indigo-900">
                  Compte de résultat SYSCOHADA
                </h2>
                <table className="w-full text-sm">
                  <tbody className="divide-y">
                    <tr>
                      <td className="py-2.5">Total des produits d’exploitation &amp; HAO (Classe 7)</td>
                      <td className="py-2.5 text-right font-mono font-semibold text-emerald-700">
                        {formatMoney(cr.total_produits)}
                      </td>
                    </tr>
                    <tr>
                      <td className="py-2.5">Total des charges d’exploitation &amp; HAO (Classe 6)</td>
                      <td className="py-2.5 text-right font-mono font-semibold text-rose-700">
                        {formatMoney(cr.total_charges)}
                      </td>
                    </tr>
                    <tr className="bg-indigo-50 font-bold text-indigo-950">
                      <td className="p-2.5">RÉSULTAT NET DE LA PÉRIODE</td>
                      <td className="p-2.5 text-right font-mono">{formatMoney(cr.resultat_net)}</td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 className="mb-3 border-b pb-2 text-base font-bold text-indigo-900">
                  Tableau des flux de trésorerie (TAFIRE)
                </h2>
                <table className="w-full text-sm">
                  <tbody className="divide-y">
                    <tr>
                      <td className="py-2.5">Flux de trésorerie opérationnel</td>
                      <td className="py-2.5 text-right font-mono">{formatMoney(tafire.flux_operationnel)}</td>
                    </tr>
                    <tr>
                      <td className="py-2.5">Flux d’investissement</td>
                      <td className="py-2.5 text-right font-mono">{formatMoney(tafire.flux_investissement)}</td>
                    </tr>
                    <tr>
                      <td className="py-2.5">Flux de financement</td>
                      <td className="py-2.5 text-right font-mono">{formatMoney(tafire.flux_financement)}</td>
                    </tr>
                    <tr className="bg-slate-50 font-bold">
                      <td className="p-2.5">Variation nette de trésorerie</td>
                      <td className="p-2.5 text-right font-mono">{formatMoney(tafire.variation_tresorerie)}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          )}

          {/* 3. GRAND LIVRE */}
          {activeTab === 'grand_livre' && (
            <div className="space-y-4">
              <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div className="flex flex-wrap gap-6 text-xs">
                  <span>Comptes mouvementés : <strong>{ledgerSummary.accounts_count}</strong></span>
                  <span>Écritures : <strong>{ledgerSummary.movements_count}</strong></span>
                  <span>Total Débit : <strong className="font-mono">{formatMoney(ledgerSummary.total_debit)}</strong></span>
                  <span>Total Crédit : <strong className="font-mono">{formatMoney(ledgerSummary.total_credit)}</strong></span>
                </div>
                <a
                  href={route('accounting.grand-livre', {
                    account_id: accountId || undefined,
                    journal_id: journalId || undefined,
                    date_from: dateFrom || undefined,
                    date_to: dateTo || undefined,
                    status,
                    export: 'csv',
                  })}
                  className="inline-flex items-center gap-1.5 rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 print:hidden"
                >
                  <Download className="h-3.5 w-3.5" />
                  Exporter Grand livre CSV
                </a>
              </div>

              {ledgerAccounts.length === 0 ? (
                <div className="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">
                  Aucun mouvement comptable trouvé pour ces critères.
                </div>
              ) : (
                ledgerAccounts.map((acc) => (
                  <div key={acc.account_id} className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    <div className="mb-2 flex flex-wrap items-center justify-between border-b pb-2">
                      <span className="font-mono text-sm font-bold text-indigo-900">
                        {acc.account_number} — {acc.account_name}
                      </span>
                      <span className="text-xs font-mono text-gray-600">
                        Débit {formatMoney(acc.total_debit)} · Crédit {formatMoney(acc.total_credit)} · Solde{' '}
                        <strong className="text-gray-900">{formatMoney(acc.closing_balance)}</strong>
                      </span>
                    </div>
                    <table className="w-full text-xs">
                      <thead className="bg-gray-50 text-gray-600">
                        <tr>
                          <th className="p-2 text-left">Date</th>
                          <th className="p-2 text-left">Journal</th>
                          <th className="p-2 text-left">Pièce</th>
                          <th className="p-2 text-left">Libellé</th>
                          <th className="p-2 text-right">Débit</th>
                          <th className="p-2 text-right">Crédit</th>
                          <th className="p-2 text-right">Solde progressif</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y">
                        {acc.movements.map((m) => (
                          <tr key={m.id}>
                            <td className="p-2">{m.entry_date}</td>
                            <td className="p-2 font-mono">{m.journal_code}</td>
                            <td className="p-2 font-mono">{m.reference || `EC-${m.entry_id}`}</td>
                            <td className="p-2">{m.description}</td>
                            <td className="p-2 text-right font-mono">{formatMoney(m.debit)}</td>
                            <td className="p-2 text-right font-mono">{formatMoney(m.credit)}</td>
                            <td className="p-2 text-right font-mono font-semibold">{formatMoney(m.running_balance)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                ))
              )}
            </div>
          )}

          {/* 4. BALANCE GÉNÉRALE */}
          {activeTab === 'balance' && (
            <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
              <h2 className="mb-3 text-base font-bold text-gray-900">Balance générale des comptes (6 colonnes)</h2>
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="border-b bg-gray-50 text-xs uppercase text-gray-600">
                    <tr>
                      <th className="p-2 text-left">N° Compte</th>
                      <th className="p-2 text-left">Intitulé</th>
                      <th className="p-2 text-right">Mvt Débit</th>
                      <th className="p-2 text-right">Mvt Crédit</th>
                      <th className="p-2 text-right">Solde Débiteur</th>
                      <th className="p-2 text-right">Solde Créditeur</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y">
                    {trialBalance.length === 0 ? (
                      <tr>
                        <td colSpan={6} className="p-8 text-center text-gray-500">
                          Aucun mouvement pour la balance générale.
                        </td>
                      </tr>
                    ) : (
                      trialBalance.map((row) => (
                        <tr key={row.account_id} className="hover:bg-gray-50">
                          <td className="p-2 font-mono text-xs font-semibold">{row.number}</td>
                          <td className="p-2">{row.name}</td>
                          <td className="p-2 text-right font-mono text-xs">{formatMoney(row.debit)}</td>
                          <td className="p-2 text-right font-mono text-xs">{formatMoney(row.credit)}</td>
                          <td className="p-2 text-right font-mono text-xs font-semibold text-indigo-900">
                            {row.solde_debiteur > 0 ? formatMoney(row.solde_debiteur) : '—'}
                          </td>
                          <td className="p-2 text-right font-mono text-xs font-semibold text-emerald-800">
                            {row.solde_crediteur > 0 ? formatMoney(row.solde_crediteur) : '—'}
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                  <tfoot className="border-t-2 border-gray-300 bg-indigo-50 font-bold text-indigo-950">
                    <tr>
                      <td colSpan={2} className="p-2.5">TOTAUX GÉNÉRAUX</td>
                      <td className="p-2.5 text-right font-mono">{formatMoney(trialTotals.debit)}</td>
                      <td className="p-2.5 text-right font-mono">{formatMoney(trialTotals.credit)}</td>
                      <td className="p-2.5 text-right font-mono">{formatMoney(trialTotals.solde_debiteur)}</td>
                      <td className="p-2.5 text-right font-mono">{formatMoney(trialTotals.solde_crediteur)}</td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </div>
          )}

          {/* 5. LIVRE DES TIERS */}
          {activeTab === 'tiers' && (
            <div className="space-y-5">
              <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm print:hidden">
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => {
                      setPrefix('411');
                      applyFilters('tiers', '411');
                    }}
                    className={`rounded-lg px-3 py-1.5 text-xs font-semibold ${
                      prefix === '411' ? 'bg-indigo-700 text-white' : 'border border-gray-300 bg-white text-gray-700'
                    }`}
                  >
                    Clients (411)
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setPrefix('401');
                      applyFilters('tiers', '401');
                    }}
                    className={`rounded-lg px-3 py-1.5 text-xs font-semibold ${
                      prefix === '401' ? 'bg-indigo-700 text-white' : 'border border-gray-300 bg-white text-gray-700'
                    }`}
                  >
                    Fournisseurs (401)
                  </button>
                </div>
                <Link
                  href={route('syscohada.index', { tab: 'lettrage', prefix })}
                  className="text-xs font-semibold text-indigo-700 hover:underline"
                >
                  Ouvrir l’atelier complet de lettrage →
                </Link>
              </div>

              {agedBalance && (
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                  <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    <h3 className="mb-2 text-sm font-bold text-gray-900">Balance âgée Clients</h3>
                    <div className="grid grid-cols-5 gap-2 text-center text-xs">
                      <div className="rounded bg-slate-50 p-2">0–30j<br /><strong>{formatMoney(agedBalance.clients['0_30'])}</strong></div>
                      <div className="rounded bg-slate-50 p-2">31–60j<br /><strong>{formatMoney(agedBalance.clients['31_60'])}</strong></div>
                      <div className="rounded bg-amber-50 p-2">61–90j<br /><strong>{formatMoney(agedBalance.clients['61_90'])}</strong></div>
                      <div className="rounded bg-rose-50 p-2">+90j<br /><strong>{formatMoney(agedBalance.clients.over_90)}</strong></div>
                      <div className="rounded bg-indigo-50 p-2">Total<br /><strong>{formatMoney(agedBalance.clients.total)}</strong></div>
                    </div>
                  </div>
                  <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    <h3 className="mb-2 text-sm font-bold text-gray-900">Balance âgée Fournisseurs</h3>
                    <div className="grid grid-cols-5 gap-2 text-center text-xs">
                      <div className="rounded bg-slate-50 p-2">0–30j<br /><strong>{formatMoney(agedBalance.suppliers['0_30'])}</strong></div>
                      <div className="rounded bg-slate-50 p-2">31–60j<br /><strong>{formatMoney(agedBalance.suppliers['31_60'])}</strong></div>
                      <div className="rounded bg-amber-50 p-2">61–90j<br /><strong>{formatMoney(agedBalance.suppliers['61_90'])}</strong></div>
                      <div className="rounded bg-rose-50 p-2">+90j<br /><strong>{formatMoney(agedBalance.suppliers.over_90)}</strong></div>
                      <div className="rounded bg-indigo-50 p-2">Total<br /><strong>{formatMoney(agedBalance.suppliers.total)}</strong></div>
                    </div>
                  </div>
                </div>
              )}

              <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 className="mb-3 text-base font-bold text-gray-900">
                  Livre des tiers ({prefix === '411' ? 'Clients 411' : 'Fournisseurs 401'})
                </h2>
                <div className="overflow-x-auto">
                  <table className="w-full text-xs">
                    <thead className="border-b bg-gray-50 uppercase text-gray-600">
                      <tr>
                        <th className="p-2 text-left">Date</th>
                        <th className="p-2 text-left">Journal</th>
                        <th className="p-2 text-left">Pièce</th>
                        <th className="p-2 text-left">Compte</th>
                        <th className="p-2 text-left">Libellé</th>
                        <th className="p-2 text-center">Lettrage</th>
                        <th className="p-2 text-right">Débit</th>
                        <th className="p-2 text-right">Crédit</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y">
                      {thirdPartyItems.length === 0 ? (
                        <tr>
                          <td colSpan={8} className="p-6 text-center text-gray-500">
                            Aucune écriture de tiers sur cette classe.
                          </td>
                        </tr>
                      ) : (
                        thirdPartyItems.map((it) => (
                          <tr key={it.id}>
                            <td className="p-2">{it.entry_date}</td>
                            <td className="p-2 font-mono">{it.journal_code}</td>
                            <td className="p-2 font-mono">{it.reference || '—'}</td>
                            <td className="p-2 font-mono">{it.account_number}</td>
                            <td className="p-2">{it.description}</td>
                            <td className="p-2 text-center font-mono font-semibold text-indigo-700">
                              {it.lettering_code || '—'}
                            </td>
                            <td className="p-2 text-right font-mono">{formatMoney(it.debit)}</td>
                            <td className="p-2 text-right font-mono">{formatMoney(it.credit)}</td>
                          </tr>
                        ))
                      )}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          )}

          {/* 6. RATIOS & EXPORTS */}
          {activeTab === 'ratios' && (
            <div className="space-y-5">
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                  <div className="text-xs text-gray-500">Trésorerie nette</div>
                  <div className="mt-1 font-mono text-xl font-bold text-indigo-950">{formatMoney(tresorerieNette)}</div>
                </div>
                <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                  <div className="text-xs text-gray-500">Fonds de roulement (FR)</div>
                  <div className="mt-1 font-mono text-xl font-bold text-indigo-950">{formatMoney(fondsRoulement)}</div>
                </div>
                <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                  <div className="text-xs text-gray-500">Besoin en fonds de roulement (BFR)</div>
                  <div className="mt-1 font-mono text-xl font-bold text-indigo-950">{formatMoney(bfr)}</div>
                </div>
                <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                  <div className="text-xs text-gray-500">Marge nette (%)</div>
                  <div className="mt-1 font-mono text-xl font-bold text-emerald-700">{margeNette} %</div>
                </div>
              </div>

              <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 className="mb-3 text-base font-bold text-gray-900">Exports comptables &amp; Audit</h2>
                <div className="flex flex-wrap gap-3">
                  <a
                    href={route('syscohada.export.fec', { date_from: dateFrom || undefined, date_to: dateTo || undefined })}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-4 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50"
                  >
                    <Download className="h-4 w-4" />
                    Exporter FEC (Audit)
                  </a>
                  <a
                    href={route('syscohada.export.liasse-pdf')}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-4 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50"
                  >
                    <Download className="h-4 w-4" />
                    Liasse SYSCOHADA PDF
                  </a>
                  <a
                    href={route('syscohada.export.liasse-excel')}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-4 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50"
                  >
                    <FileSpreadsheet className="h-4 w-4" />
                    Liasse SYSCOHADA Excel
                  </a>
                  <Link
                    href={route('syscohada.index')}
                    className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                  >
                    Ouvrir Conformité &amp; Clôture SYSCOHADA
                  </Link>
                </div>
              </div>
            </div>
          )}
        </div>
      </div>
    </ErpLayout>
  );
}
