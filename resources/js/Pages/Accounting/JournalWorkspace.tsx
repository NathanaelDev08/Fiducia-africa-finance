import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ArrowLeft, CheckCircle2, FileText, Landmark, Plus, Receipt, Trash2, Wallet } from 'lucide-react';
import { useMoneyFormatter } from '@/lib/formatMoney';

interface Account {
  id: number;
  number: string;
  name: string;
  class_number: number;
  type: string;
}

interface TaxOption {
  id: number;
  code: string;
  name: string;
  scope: string;
  rate: number;
  sales_account_id: number | null;
  purchase_account_id: number | null;
}

interface Partner {
  id: number;
  name: string;
}

interface PaymentMethod {
  id: number;
  code: string;
  name: string;
  type: string;
  journal_id: number | null;
  account_id: number | null;
}

interface EntryLine {
  id: number;
  account_number: string | null;
  account_name: string | null;
  description: string | null;
  debit: number;
  credit: number;
}

interface JournalEntryRow {
  id: number;
  entry_date: string;
  reference: string | null;
  description: string;
  status: string;
  total_debit: number;
  total_credit: number;
  lines: EntryLine[];
}

interface Props {
  journal: {
    id: number;
    code: string;
    name: string;
    type: string;
    default_account_id: number | null;
    next_number_pattern: string | null;
  };
  entries: {
    data: JournalEntryRow[];
    current_page: number;
    last_page: number;
    total: number;
  };
  accounts: Account[];
  taxes: TaxOption[];
  clients: Partner[];
  suppliers: Partner[];
  paymentMethods: PaymentMethod[];
  canCreateAccounting: boolean;
}

type InvoiceLineDraft = {
  description: string;
  account_id: string;
  quantity: string;
  unit_price: string;
  tax_id: string;
};

type OdLineDraft = {
  account_id: string;
  description: string;
  debit: string;
  credit: string;
};

const JOURNAL_TYPE_LABEL: Record<string, string> = {
  sale: 'Journal des Ventes (Facturation client)',
  purchase: 'Journal des Achats (Factures fournisseurs)',
  bank: 'Journal de Banque (Encaissements & décaissements)',
  cash: 'Journal de Caisse (Mouvements espèces)',
  payroll: 'Journal de Paie (Salaires & charges)',
  misc: 'Opérations Diverses (OD)',
  general: 'Opérations Générales (OD)',
  od: 'Opérations Diverses (OD)',
};

export default function JournalWorkspace({
  journal,
  entries,
  accounts,
  taxes,
  clients,
  suppliers,
  paymentMethods,
  canCreateAccounting,
}: Props) {
  const { formatMoney } = useMoneyFormatter();
  const isInvoiceJournal = journal.type === 'sale' || journal.type === 'purchase';
  const isTreasuryJournal = journal.type === 'bank' || journal.type === 'cash';

  const defaultMode: 'invoice' | 'payment' | 'od' = isInvoiceJournal
    ? 'invoice'
    : isTreasuryJournal
      ? 'payment'
      : 'od';

  const [mode, setMode] = useState<'invoice' | 'payment' | 'od'>(defaultMode);
  const [entryDate, setEntryDate] = useState(new Date().toISOString().slice(0, 10));
  const [dueDate, setDueDate] = useState(new Date().toISOString().slice(0, 10));
  const [reference, setReference] = useState('');
  const [description, setDescription] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [expandedEntryId, setExpandedEntryId] = useState<number | null>(null);

  // Invoice state (sale / purchase)
  const defaultPartnerAccount = useMemo(() => {
    const prefix = journal.type === 'sale' ? '411' : '401';
    return String(accounts.find((a) => a.number.startsWith(prefix))?.id ?? '');
  }, [accounts, journal.type]);

  const defaultLineAccount = useMemo(() => {
    const prefix = journal.type === 'sale' ? '70' : '60';
    return String(accounts.find((a) => a.number.startsWith(prefix))?.id ?? accounts[0]?.id ?? '');
  }, [accounts, journal.type]);

  const relevantTaxes = useMemo(
    () =>
      taxes.filter((t) =>
        journal.type === 'sale'
          ? t.scope === 'sales' || t.scope === 'both'
          : t.scope === 'purchase' || t.scope === 'both',
      ),
    [taxes, journal.type],
  );

  const [partnerName, setPartnerName] = useState('');
  const [partnerAccountId, setPartnerAccountId] = useState(defaultPartnerAccount);
  const [invoiceLines, setInvoiceLines] = useState<InvoiceLineDraft[]>([
    {
      description: journal.type === 'sale' ? 'Prestation / Vente de marchandises' : 'Achat de fournitures / prestation',
      account_id: defaultLineAccount,
      quantity: '1',
      unit_price: '',
      tax_id: relevantTaxes[0] ? String(relevantTaxes[0].id) : '',
    },
  ]);

  // Treasury payment state (bank / cash)
  const defaultTreasuryAccount = useMemo(() => {
    if (journal.default_account_id) return String(journal.default_account_id);
    const prefix = journal.type === 'cash' ? '57' : '52';
    return String(accounts.find((a) => a.number.startsWith(prefix))?.id ?? '');
  }, [accounts, journal.default_account_id, journal.type]);

  const [operationType, setOperationType] = useState<'in' | 'out' | 'transfer'>('in');
  const [paymentMethodId, setPaymentMethodId] = useState(
    String(paymentMethods.find((pm) => pm.journal_id === journal.id)?.id ?? ''),
  );
  const [treasuryAccountId, setTreasuryAccountId] = useState(defaultTreasuryAccount);
  const [counterpartAccountId, setCounterpartAccountId] = useState(defaultPartnerAccount || String(accounts[0]?.id ?? ''));
  const [paymentAmount, setPaymentAmount] = useState('');

  // OD / Payroll multi-line state
  const [odLines, setOdLines] = useState<OdLineDraft[]>([
    { account_id: '', description: '', debit: '', credit: '' },
    { account_id: '', description: '', debit: '', credit: '' },
  ]);

  const invoiceTotals = useMemo(() => {
    let ht = 0;
    let taxTotal = 0;
    for (const line of invoiceLines) {
      const q = Number(line.quantity || 0);
      const pu = Number(line.unit_price || 0);
      const lineHt = Math.max(0, q * pu);
      ht += lineHt;
      const tax = relevantTaxes.find((t) => String(t.id) === line.tax_id);
      if (tax) {
        taxTotal += lineHt * (tax.rate / 100);
      }
    }
    return {
      ht: Math.round(ht * 100) / 100,
      tax: Math.round(taxTotal * 100) / 100,
      ttc: Math.round((ht + taxTotal) * 100) / 100,
    };
  }, [invoiceLines, relevantTaxes]);

  const odTotals = useMemo(() => {
    const debit = odLines.reduce((s, l) => s + (Number(l.debit) || 0), 0);
    const credit = odLines.reduce((s, l) => s + (Number(l.credit) || 0), 0);
    return {
      debit: Math.round(debit * 100) / 100,
      credit: Math.round(credit * 100) / 100,
      balanced: Math.abs(debit - credit) < 0.01 && debit > 0,
    };
  }, [odLines]);

  const submitPiece = (validateImmediately: boolean) => {
    setSubmitting(true);
    const common = {
      mode,
      entry_date: entryDate,
      reference: reference.trim() || null,
      description: description.trim() || null,
      validate_immediately: validateImmediately,
    };

    const payload =
      mode === 'invoice'
        ? {
            ...common,
            partner_name: partnerName,
            partner_account_id: Number(partnerAccountId),
            due_date: dueDate,
            lines: invoiceLines.map((l) => ({
              description: l.description,
              account_id: Number(l.account_id),
              quantity: Number(l.quantity || 1),
              unit_price: Number(l.unit_price || 0),
              tax_id: l.tax_id ? Number(l.tax_id) : null,
            })),
          }
        : mode === 'payment'
          ? {
              ...common,
              operation_type: operationType,
              payment_method_id: paymentMethodId ? Number(paymentMethodId) : null,
              treasury_account_id: Number(treasuryAccountId),
              counterpart_account_id: Number(counterpartAccountId),
              partner_name: partnerName,
              amount: Number(paymentAmount || 0),
            }
          : {
              ...common,
              lines: odLines.map((l) => ({
                account_id: Number(l.account_id),
                description: l.description,
                debit: Number(l.debit || 0),
                credit: Number(l.credit || 0),
              })),
            };

    router.post(route('accounting.journals.store-piece', journal.id), payload, {
      preserveScroll: true,
      onSuccess: () => {
        setReference('');
        setDescription('');
        setPaymentAmount('');
      },
      onFinish: () => setSubmitting(false),
    });
  };

  const partnerSuggestions = journal.type === 'sale' ? clients : suppliers;

  return (
    <ErpLayout>
      <Head title={`Journal ${journal.code} — ${journal.name}`} />
      <div className="py-6">
        <div className="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <Link
                href={route('accounting.index', { tab: 'journals' })}
                className="inline-flex items-center gap-1.5 text-xs font-medium text-indigo-700 hover:underline"
              >
                <ArrowLeft className="h-3.5 w-3.5" />
                Retour aux journaux comptables
              </Link>
              <div className="mt-1 flex items-center gap-2.5">
                <span className="rounded-md bg-indigo-900 px-2.5 py-1 font-mono text-xs font-bold text-white">
                  {journal.code}
                </span>
                <h1 className="text-2xl font-bold text-gray-900">{journal.name}</h1>
              </div>
              <p className="mt-1 text-sm text-gray-500">
                {JOURNAL_TYPE_LABEL[journal.type] || `Journal (${journal.type})`} · {entries.total} pièce(s)
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              {isInvoiceJournal && (
                <>
                  <button
                    type="button"
                    onClick={() => setMode('invoice')}
                    className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold ${
                      mode === 'invoice'
                        ? 'bg-indigo-700 text-white'
                        : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50'
                    }`}
                  >
                    <Receipt className="h-3.5 w-3.5" />
                    Formulaire Facture
                  </button>
                  <button
                    type="button"
                    onClick={() => setMode('od')}
                    className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold ${
                      mode === 'od'
                        ? 'bg-indigo-700 text-white'
                        : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50'
                    }`}
                  >
                    <FileText className="h-3.5 w-3.5" />
                    Pièce comptable libre
                  </button>
                </>
              )}
              {isTreasuryJournal && (
                <>
                  <button
                    type="button"
                    onClick={() => setMode('payment')}
                    className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold ${
                      mode === 'payment'
                        ? 'bg-indigo-700 text-white'
                        : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50'
                    }`}
                  >
                    {journal.type === 'bank' ? <Landmark className="h-3.5 w-3.5" /> : <Wallet className="h-3.5 w-3.5" />}
                    Saisie {journal.type === 'bank' ? 'Bancaire' : 'Caisse'}
                  </button>
                  <button
                    type="button"
                    onClick={() => setMode('od')}
                    className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold ${
                      mode === 'od'
                        ? 'bg-indigo-700 text-white'
                        : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50'
                    }`}
                  >
                    <FileText className="h-3.5 w-3.5" />
                    Pièce multi-lignes
                  </button>
                </>
              )}
            </div>
          </div>

          {canCreateAccounting && (
            <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
              <div className="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
                <h2 className="text-base font-semibold text-gray-900">
                  {mode === 'invoice'
                    ? journal.type === 'sale'
                      ? 'Nouvelle facture client (Génération automatique des écritures)'
                      : 'Nouvelle facture fournisseur (Génération automatique des écritures)'
                    : mode === 'payment'
                      ? `Nouveau mouvement de ${journal.type === 'bank' ? 'banque' : 'caisse'}`
                      : `Nouvelle pièce comptable — ${journal.code}`}
                </h2>
                <span className="text-xs text-gray-500">
                  Numérotation auto si référence vide : {journal.next_number_pattern || `${journal.code}-AAAA-000001`}
                </span>
              </div>

              <div className="grid grid-cols-1 gap-4 md:grid-cols-4">
                <div>
                  <label className="mb-1 block text-xs font-medium text-gray-700">Date comptable *</label>
                  <input
                    type="date"
                    value={entryDate}
                    onChange={(e) => setEntryDate(e.target.value)}
                    className="w-full rounded-md border-gray-300 text-sm"
                  />
                </div>
                {mode === 'invoice' && (
                  <div>
                    <label className="mb-1 block text-xs font-medium text-gray-700">Date d’échéance</label>
                    <input
                      type="date"
                      value={dueDate}
                      onChange={(e) => setDueDate(e.target.value)}
                      className="w-full rounded-md border-gray-300 text-sm"
                    />
                  </div>
                )}
                <div>
                  <label className="mb-1 block text-xs font-medium text-gray-700">N° Pièce / Référence</label>
                  <input
                    type="text"
                    value={reference}
                    onChange={(e) => setReference(e.target.value)}
                    placeholder="Auto-généré si vide"
                    className="w-full rounded-md border-gray-300 text-sm"
                  />
                </div>
                <div className={mode === 'invoice' ? '' : 'md:col-span-2'}>
                  <label className="mb-1 block text-xs font-medium text-gray-700">Libellé de la pièce</label>
                  <input
                    type="text"
                    value={description}
                    onChange={(e) => setDescription(e.target.value)}
                    placeholder="Objet de la pièce comptable"
                    className="w-full rounded-md border-gray-300 text-sm"
                  />
                </div>
              </div>

              {mode === 'invoice' && (
                <div className="mt-4 space-y-4">
                  <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                      <label className="mb-1 block text-xs font-medium text-gray-700">
                        {journal.type === 'sale' ? 'Client *' : 'Fournisseur *'}
                      </label>
                      <input
                        type="text"
                        list="journal-partners-list"
                        value={partnerName}
                        onChange={(e) => setPartnerName(e.target.value)}
                        placeholder={journal.type === 'sale' ? 'Nom du client...' : 'Nom du fournisseur...'}
                        className="w-full rounded-md border-gray-300 text-sm"
                      />
                      <datalist id="journal-partners-list">
                        {partnerSuggestions.map((p) => (
                          <option key={p.id} value={p.name} />
                        ))}
                      </datalist>
                    </div>
                    <div>
                      <label className="mb-1 block text-xs font-medium text-gray-700">
                        Compte de tiers ({journal.type === 'sale' ? '411 Client' : '401 Fournisseur'}) *
                      </label>
                      <select
                        value={partnerAccountId}
                        onChange={(e) => setPartnerAccountId(e.target.value)}
                        className="w-full rounded-md border-gray-300 text-sm"
                      >
                        <option value="">Sélectionner un compte...</option>
                        {accounts.map((a) => (
                          <option key={a.id} value={a.id}>
                            {a.number} — {a.name}
                          </option>
                        ))}
                      </select>
                    </div>
                  </div>

                  <div className="overflow-x-auto rounded-lg border border-gray-200">
                    <table className="w-full text-sm">
                      <thead className="border-b bg-gray-50 text-xs uppercase text-gray-600">
                        <tr>
                          <th className="p-2 text-left">Description</th>
                          <th className="p-2 text-left">Compte ({journal.type === 'sale' ? '70x' : '60x/2x'})</th>
                          <th className="p-2 text-right">Qté</th>
                          <th className="p-2 text-right">Prix U. HT</th>
                          <th className="p-2 text-left">Taxe</th>
                          <th className="p-2 text-right">Total HT</th>
                          <th className="p-2 text-center">Suppr.</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y">
                        {invoiceLines.map((line, idx) => {
                          const ht = (Number(line.quantity || 0) * Number(line.unit_price || 0)) || 0;
                          return (
                            <tr key={idx}>
                              <td className="p-2">
                                <input
                                  type="text"
                                  value={line.description}
                                  onChange={(e) => {
                                    const next = [...invoiceLines];
                                    next[idx].description = e.target.value;
                                    setInvoiceLines(next);
                                  }}
                                  className="w-full rounded border-gray-300 text-xs"
                                />
                              </td>
                              <td className="p-2">
                                <select
                                  value={line.account_id}
                                  onChange={(e) => {
                                    const next = [...invoiceLines];
                                    next[idx].account_id = e.target.value;
                                    setInvoiceLines(next);
                                  }}
                                  className="w-full rounded border-gray-300 text-xs"
                                >
                                  {accounts.map((a) => (
                                    <option key={a.id} value={a.id}>
                                      {a.number} — {a.name}
                                    </option>
                                  ))}
                                </select>
                              </td>
                              <td className="p-2">
                                <input
                                  type="number"
                                  min="0.01"
                                  step="0.01"
                                  value={line.quantity}
                                  onChange={(e) => {
                                    const next = [...invoiceLines];
                                    next[idx].quantity = e.target.value;
                                    setInvoiceLines(next);
                                  }}
                                  className="w-20 rounded border-gray-300 text-right text-xs"
                                />
                              </td>
                              <td className="p-2">
                                <input
                                  type="number"
                                  min="0.01"
                                  step="0.01"
                                  value={line.unit_price}
                                  onChange={(e) => {
                                    const next = [...invoiceLines];
                                    next[idx].unit_price = e.target.value;
                                    setInvoiceLines(next);
                                  }}
                                  placeholder="0"
                                  className="w-28 rounded border-gray-300 text-right text-xs"
                                />
                              </td>
                              <td className="p-2">
                                <select
                                  value={line.tax_id}
                                  onChange={(e) => {
                                    const next = [...invoiceLines];
                                    next[idx].tax_id = e.target.value;
                                    setInvoiceLines(next);
                                  }}
                                  className="w-full rounded border-gray-300 text-xs"
                                >
                                  <option value="">Aucune taxe</option>
                                  {relevantTaxes.map((t) => (
                                    <option key={t.id} value={t.id}>
                                      {t.code} ({t.rate}%)
                                    </option>
                                  ))}
                                </select>
                              </td>
                              <td className="p-2 text-right font-mono text-xs">{formatMoney(ht)}</td>
                              <td className="p-2 text-center">
                                {invoiceLines.length > 1 && (
                                  <button
                                    type="button"
                                    onClick={() => setInvoiceLines(invoiceLines.filter((_, i) => i !== idx))}
                                    className="text-red-600 hover:text-red-800"
                                  >
                                    <Trash2 className="h-3.5 w-3.5" />
                                  </button>
                                )}
                              </td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>

                  <div className="flex flex-wrap items-center justify-between gap-4">
                    <button
                      type="button"
                      onClick={() =>
                        setInvoiceLines([
                          ...invoiceLines,
                          {
                            description: '',
                            account_id: defaultLineAccount,
                            quantity: '1',
                            unit_price: '',
                            tax_id: relevantTaxes[0] ? String(relevantTaxes[0].id) : '',
                          },
                        ])
                      }
                      className="inline-flex items-center gap-1 rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50"
                    >
                      <Plus className="h-3.5 w-3.5" />
                      Ajouter une ligne
                    </button>

                    <div className="flex flex-wrap gap-5 rounded-lg bg-slate-50 px-4 py-2 text-xs">
                      <span>Total HT : <strong>{formatMoney(invoiceTotals.ht)}</strong></span>
                      <span>Taxes : <strong>{formatMoney(invoiceTotals.tax)}</strong></span>
                      <span className="text-indigo-900">Net TTC : <strong>{formatMoney(invoiceTotals.ttc)}</strong></span>
                    </div>
                  </div>
                </div>
              )}

              {mode === 'payment' && (
                <div className="mt-4 grid grid-cols-1 gap-4 md:grid-cols-3">
                  <div>
                    <label className="mb-1 block text-xs font-medium text-gray-700">Type d’opération *</label>
                    <select
                      value={operationType}
                      onChange={(e) => setOperationType(e.target.value as 'in' | 'out' | 'transfer')}
                      className="w-full rounded-md border-gray-300 text-sm"
                    >
                      <option value="in">Encaissement (Entrée)</option>
                      <option value="out">Décaissement (Sortie)</option>
                      <option value="transfer">Virement interne (585)</option>
                    </select>
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-gray-700">Mode de paiement</label>
                    <select
                      value={paymentMethodId}
                      onChange={(e) => setPaymentMethodId(e.target.value)}
                      className="w-full rounded-md border-gray-300 text-sm"
                    >
                      <option value="">Standard</option>
                      {paymentMethods.map((pm) => (
                        <option key={pm.id} value={pm.id}>
                          {pm.name} ({pm.code})
                        </option>
                      ))}
                    </select>
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-gray-700">Montant *</label>
                    <input
                      type="number"
                      min="0.01"
                      step="0.01"
                      value={paymentAmount}
                      onChange={(e) => setPaymentAmount(e.target.value)}
                      placeholder="0.00"
                      className="w-full rounded-md border-gray-300 text-sm font-mono"
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-gray-700">Compte de trésorerie (52x / 57x) *</label>
                    <select
                      value={treasuryAccountId}
                      onChange={(e) => setTreasuryAccountId(e.target.value)}
                      className="w-full rounded-md border-gray-300 text-sm"
                    >
                      <option value="">Sélectionner...</option>
                      {accounts.map((a) => (
                        <option key={a.id} value={a.id}>
                          {a.number} — {a.name}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-gray-700">Compte de contrepartie (Tiers / Charge / Produit) *</label>
                    <select
                      value={counterpartAccountId}
                      onChange={(e) => setCounterpartAccountId(e.target.value)}
                      className="w-full rounded-md border-gray-300 text-sm"
                    >
                      <option value="">Sélectionner...</option>
                      {accounts.map((a) => (
                        <option key={a.id} value={a.id}>
                          {a.number} — {a.name}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-gray-700">Tiers / Bénéficiaire</label>
                    <input
                      type="text"
                      value={partnerName}
                      onChange={(e) => setPartnerName(e.target.value)}
                      placeholder="Client, fournisseur, employé..."
                      className="w-full rounded-md border-gray-300 text-sm"
                    />
                  </div>
                </div>
              )}

              {mode === 'od' && (
                <div className="mt-4 space-y-3">
                  <div className="overflow-x-auto rounded-lg border border-gray-200">
                    <table className="w-full text-sm">
                      <thead className="border-b bg-gray-50 text-xs uppercase text-gray-600">
                        <tr>
                          <th className="p-2 text-left">Compte *</th>
                          <th className="p-2 text-left">Libellé ligne</th>
                          <th className="p-2 text-right">Débit</th>
                          <th className="p-2 text-right">Crédit</th>
                          <th className="p-2 text-center">Suppr.</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y">
                        {odLines.map((line, idx) => (
                          <tr key={idx}>
                            <td className="p-2">
                              <select
                                value={line.account_id}
                                onChange={(e) => {
                                  const next = [...odLines];
                                  next[idx].account_id = e.target.value;
                                  setOdLines(next);
                                }}
                                className="w-full rounded border-gray-300 text-xs"
                              >
                                <option value="">Sélectionner un compte...</option>
                                {accounts.map((a) => (
                                  <option key={a.id} value={a.id}>
                                    {a.number} — {a.name}
                                  </option>
                                ))}
                              </select>
                            </td>
                            <td className="p-2">
                              <input
                                type="text"
                                value={line.description}
                                onChange={(e) => {
                                  const next = [...odLines];
                                  next[idx].description = e.target.value;
                                  setOdLines(next);
                                }}
                                className="w-full rounded border-gray-300 text-xs"
                              />
                            </td>
                            <td className="p-2">
                              <input
                                type="number"
                                min="0"
                                step="0.01"
                                value={line.debit}
                                onChange={(e) => {
                                  const next = [...odLines];
                                  next[idx].debit = e.target.value;
                                  if (Number(e.target.value) > 0) next[idx].credit = '';
                                  setOdLines(next);
                                }}
                                className="w-28 rounded border-gray-300 text-right font-mono text-xs"
                              />
                            </td>
                            <td className="p-2">
                              <input
                                type="number"
                                min="0"
                                step="0.01"
                                value={line.credit}
                                onChange={(e) => {
                                  const next = [...odLines];
                                  next[idx].credit = e.target.value;
                                  if (Number(e.target.value) > 0) next[idx].debit = '';
                                  setOdLines(next);
                                }}
                                className="w-28 rounded border-gray-300 text-right font-mono text-xs"
                              />
                            </td>
                            <td className="p-2 text-center">
                              {odLines.length > 2 && (
                                <button
                                  type="button"
                                  onClick={() => setOdLines(odLines.filter((_, i) => i !== idx))}
                                  className="text-red-600 hover:text-red-800"
                                >
                                  <Trash2 className="h-3.5 w-3.5" />
                                </button>
                              )}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <button
                      type="button"
                      onClick={() => setOdLines([...odLines, { account_id: '', description: '', debit: '', credit: '' }])}
                      className="inline-flex items-center gap-1 rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50"
                    >
                      <Plus className="h-3.5 w-3.5" />
                      Ajouter une ligne
                    </button>
                    <div className="flex items-center gap-4 text-xs">
                      <span>Débit : <strong className="font-mono">{formatMoney(odTotals.debit)}</strong></span>
                      <span>Crédit : <strong className="font-mono">{formatMoney(odTotals.credit)}</strong></span>
                      <span className={odTotals.balanced ? 'font-semibold text-emerald-700' : 'font-semibold text-amber-700'}>
                        {odTotals.balanced ? 'Équilibrée' : 'Non équilibrée'}
                      </span>
                    </div>
                  </div>
                </div>
              )}

              <div className="mt-5 flex flex-wrap justify-end gap-3 border-t border-gray-100 pt-4">
                <button
                  type="button"
                  disabled={submitting}
                  onClick={() => submitPiece(false)}
                  className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-60"
                >
                  Enregistrer en brouillon
                </button>
                <button
                  type="button"
                  disabled={submitting}
                  onClick={() => submitPiece(true)}
                  className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800 disabled:opacity-60"
                >
                  <CheckCircle2 className="h-4 w-4" />
                  Comptabiliser (Valider)
                </button>
              </div>
            </div>
          )}

          {/* Liste des pièces du journal */}
          <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 className="mb-3 text-base font-semibold text-gray-900">
              Pièces comptables du journal {journal.code}
            </h2>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="border-b bg-gray-50 text-xs uppercase text-gray-600">
                  <tr>
                    <th className="p-2 text-left">Date</th>
                    <th className="p-2 text-left">Référence</th>
                    <th className="p-2 text-left">Libellé</th>
                    <th className="p-2 text-right">Débit</th>
                    <th className="p-2 text-right">Crédit</th>
                    <th className="p-2 text-center">Statut</th>
                    <th className="p-2 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y">
                  {entries.data.length === 0 ? (
                    <tr>
                      <td colSpan={7} className="p-8 text-center text-gray-500">
                        Aucune pièce comptable saisie dans ce journal pour le moment.
                      </td>
                    </tr>
                  ) : (
                    entries.data.map((e) => (
                      <>
                        <tr key={e.id} className="hover:bg-gray-50">
                          <td className="p-2 text-xs">{new Date(e.entry_date).toLocaleDateString('fr-FR')}</td>
                          <td className="p-2 font-mono text-xs font-semibold text-indigo-800">{e.reference || `EC-${e.id}`}</td>
                          <td className="p-2">{e.description}</td>
                          <td className="p-2 text-right font-mono">{formatMoney(e.total_debit)}</td>
                          <td className="p-2 text-right font-mono">{formatMoney(e.total_credit)}</td>
                          <td className="p-2 text-center">
                            {e.status === 'draft' && (
                              <span className="rounded-full bg-yellow-100 px-2 py-0.5 text-xs font-semibold text-yellow-800">
                                Brouillon
                              </span>
                            )}
                            {e.status === 'posted' && (
                              <span className="rounded-full bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-800">
                                Comptabilisée
                              </span>
                            )}
                            {e.status === 'cancelled' && (
                              <span className="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600">
                                Contre-passée
                              </span>
                            )}
                          </td>
                          <td className="p-2 text-right whitespace-nowrap text-xs">
                            <button
                              type="button"
                              onClick={() => setExpandedEntryId(expandedEntryId === e.id ? null : e.id)}
                              className="mr-3 text-indigo-600 hover:underline"
                            >
                              {expandedEntryId === e.id ? 'Masquer lignes' : `Détail (${e.lines.length})`}
                            </button>
                            {canCreateAccounting && e.status === 'draft' && (
                              <button
                                type="button"
                                onClick={() => router.post(route('accounting.ecritures.validate', e.id))}
                                className="text-green-600 hover:underline"
                              >
                                Comptabiliser
                              </button>
                            )}
                          </td>
                        </tr>
                        {expandedEntryId === e.id && (
                          <tr key={`${e.id}-lines`} className="bg-slate-50">
                            <td colSpan={7} className="p-3">
                              <table className="w-full text-xs">
                                <thead>
                                  <tr className="text-left text-gray-500">
                                    <th className="py-1">Compte</th>
                                    <th className="py-1">Libellé</th>
                                    <th className="py-1 text-right">Débit</th>
                                    <th className="py-1 text-right">Crédit</th>
                                  </tr>
                                </thead>
                                <tbody>
                                  {e.lines.map((l) => (
                                    <tr key={l.id} className="border-t border-slate-200/70">
                                      <td className="py-1 font-mono">
                                        {l.account_number} — {l.account_name}
                                      </td>
                                      <td className="py-1">{l.description || '—'}</td>
                                      <td className="py-1 text-right font-mono">{formatMoney(l.debit)}</td>
                                      <td className="py-1 text-right font-mono">{formatMoney(l.credit)}</td>
                                    </tr>
                                  ))}
                                </tbody>
                              </table>
                            </td>
                          </tr>
                        )}
                      </>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </ErpLayout>
  );
}
