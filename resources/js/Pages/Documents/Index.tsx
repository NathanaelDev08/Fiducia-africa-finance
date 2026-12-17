import ErpLayout from '@/Layouts/ErpLayout';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import DataTable, { Column } from '@/Components/DataTable';
import TabBar from '@/Components/TabBar';
import { Eye, FileDown, Paperclip } from 'lucide-react';

interface Doc {
    id: number; type: string; label: string; reference: string;
    date: string | null; party: string; total: number; status: string;
    view: string | null; pdf: string | null; entity_type: string | null; can_upload: boolean;
    attachments: { id: number; name: string; size: number; uploaded_by: number | null; created_at: string }[];
}

interface Props { documents: Doc[]; company: any; }

const fmt = (v: number) => (Number(v) || 0).toLocaleString('fr-FR');
const fdate = (d: string | null) => {
    if (!d) return '—';
    try { return new Date(d).toLocaleDateString('fr-FR'); } catch (e) { return String(d); }
};

function exportSelectedDocuments(rows: Doc[]) {
    const escapeCsv = (value: string | number | null) => {
        const text = String(value ?? '');
        const safeText = /^[=+\-@]/.test(text) ? `'${text}` : text;
        return `"${safeText.replaceAll('"', '""')}"`;
    };
    const values = [
        ['Type', 'Référence', 'Date', 'Tiers', 'Montant TTC', 'Statut'],
        ...rows.map((document) => [
            document.label,
            document.reference,
            document.date,
            document.party,
            document.total,
            document.status,
        ]),
    ];
    const csv = values.map((row) => row.map(escapeCsv).join(';')).join('\r\n');
    const url = URL.createObjectURL(new Blob(['\uFEFF', csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'documents-selection.csv';
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 0);
}

const STATUS: Record<string, { label: string; cls: string }> = {
    paid: { label: 'Payée', cls: 'bg-green-100 text-green-800' },
    pending: { label: 'En attente', cls: 'bg-amber-100 text-amber-800' },
    draft: { label: 'Brouillon', cls: 'bg-gray-100 text-gray-800' },
    validated: { label: 'Validée', cls: 'bg-blue-100 text-blue-800' },
    sent: { label: 'Envoyé', cls: 'bg-blue-100 text-blue-800' },
    accepted: { label: 'Accepté', cls: 'bg-green-100 text-green-800' },
    received: { label: 'Reçu', cls: 'bg-green-100 text-green-800' },
    invoiced: { label: 'Facturé', cls: 'bg-purple-100 text-purple-800' },
    overdue: { label: 'En retard', cls: 'bg-red-100 text-red-800' },
    refused: { label: 'Refusé', cls: 'bg-red-100 text-red-800' },
    cancelled: { label: 'Annulée', cls: 'bg-red-100 text-red-800' },
    calculated: { label: 'Calculée', cls: 'bg-blue-100 text-blue-800' },
};

const TABS = [
    { key: 'all', label: 'Tous' },
    { key: 'facture_vente', label: 'Factures de vente' },
    { key: 'facture_achat', label: 'Factures d’achat' },
    { key: 'devis', label: 'Devis' },
    { key: 'commande', label: 'Commandes' },
    { key: 'recu_client', label: 'Reçus clients' },
    { key: 'recu_fournisseur', label: 'Reçus fournisseurs' },
];

export default function Index({ documents, company }: Props) {
    const [tab, setTab] = useState('all');

    const filtered = tab === 'all' ? documents : documents.filter((d) => d.type === tab);

    const columns: Column<Doc>[] = [
        { key: 'label', label: 'Type' },
        { key: 'reference', label: 'N°' },
        { key: 'date', label: 'Date', render: (d) => fdate(d.date) },
        { key: 'party', label: 'Tiers' },
        {
            key: 'total', label: 'Montant TTC', align: 'right',
            render: (d) => <span className="font-mono font-bold">{fmt(d.total)}</span>,
        },
        {
            key: 'status', label: 'Statut', align: 'center',
            render: (d) => {
                const st = STATUS[d.status] || { label: d.status, cls: 'bg-gray-100 text-gray-800' };
                return <span className={'px-2 py-0.5 rounded-full text-xs font-semibold ' + st.cls}>{st.label}</span>;
            },
        },
        {
            key: 'id', label: 'Documents', align: 'center', sortable: false,
            render: (d) => (
                <span className="whitespace-nowrap">
                    {d.view && <a href={route(d.view, d.id)} target="_blank" rel="noopener noreferrer" className="mr-2 text-sm text-blue-600 hover:text-blue-800" title="Aperçu dans le navigateur" aria-label="Aperçu dans le navigateur"><Eye className="inline h-4 w-4" /></a>}
                    {d.pdf && <a href={route(d.pdf, d.id)} className="text-sm text-red-600 hover:text-red-800" title="Télécharger le PDF" aria-label="Télécharger le PDF"><FileDown className="inline h-4 w-4" /></a>}
                </span>
            ),
        },
        {
            key: 'attachments', label: 'Justificatifs', sortable: false,
            render: (d) => <AttachmentCell doc={d} />,
        },
    ];

    return (
        <ErpLayout>
            <Head title="Documents" />
            <div className="py-6">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div className="mb-6">
                        <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">Documents</h1>
                        <p className="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            Factures, devis, commandes et reçus de {company?.name}. Filtrez par type ou recherchez une référence.
                        </p>
                    </div>

                    <TabBar tabs={TABS} activeKey={tab} onChange={setTab} ariaLabel="Types de documents" />

                    <DataTable
                        columns={columns}
                        data={filtered}
                        title="Liste des documents"
                        searchPlaceholder="Rechercher par numéro, tiers ou type"
                        emptyMessage="Aucun document ne correspond à ces critères."
                        initialPerPage={25}
                        defaultSort={{ key: 'date', dir: 'desc' }}
                        rowKey={(d) => d.type + '-' + d.id}
                        bulkActions={[{ label: 'Exporter la sélection (CSV)', onClick: exportSelectedDocuments }]}
                    />
                </div>
            </div>
        </ErpLayout>
    );
}

function AttachmentCell({ doc }: { doc: Doc }) {
    const [uploading, setUploading] = useState(false);

    const upload = (file?: File) => {
        if (!file || !doc.entity_type) return;
        setUploading(true);
        router.post(route('documents.attachments.store'), {
            entity_type: doc.entity_type,
            record_id: doc.id,
            file,
        }, { forceFormData: true, preserveScroll: true, onFinish: () => setUploading(false) });
    };

    return (
        <div className="min-w-40 space-y-1">
            {doc.attachments.map((attachment) => (
                <a key={attachment.id} href={route('documents.attachments.download', attachment.id)} className="block max-w-48 truncate text-xs text-blue-700 hover:underline" title={attachment.name}>
                    <Paperclip className="mr-1 inline h-3 w-3" />{attachment.name}
                </a>
            ))}
            {doc.can_upload && (
                <label className="inline-flex cursor-pointer items-center gap-1 text-xs font-medium text-indigo-700 hover:underline">
                    {uploading ? 'Envoi...' : '+ Ajouter'}
                    <input type="file" accept=".pdf,.png,.jpg,.jpeg,.doc,.docx,.xls,.xlsx" className="sr-only" disabled={uploading} onChange={(event) => {
                        upload(event.target.files?.[0]);
                        event.currentTarget.value = '';
                    }} />
                </label>
            )}
            {doc.attachments.length === 0 && !doc.can_upload && <span className="text-xs text-slate-400">Aucun</span>}
        </div>
    );
}
