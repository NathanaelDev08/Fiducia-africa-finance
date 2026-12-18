import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';

interface Node {
    key: string;
    type: string;
    id: number;
    label: string;
    href?: string;
    status?: string | null;
}

interface LinkEdge {
    source: string;
    target: string;
    label: string;
}

interface Props {
    trace: {
        root: { type: string; id: number };
        nodes: Node[];
        links: LinkEdge[];
    };
    roots?: Array<{ entityType:string; recordId:number; label:string; status:string }>;
}

const typeLabels: Record<string, string> = {
    sales_invoice: 'Vente',
    purchase_invoice: 'Achat',
    customer_payment: 'Encaissement',
    supplier_payment: 'Paiement',
    pay_run: 'Paie',
    payroll_payment: 'Règlement',
    asset_depreciation: 'Immobilisation',
    cash_register: 'Caisse',
    cash_transaction: 'Transaction',
    bank_statement: 'Banque',
    journal_entry: 'Comptabilité',
    journal_item: 'Écriture bancaire',
    stock_movement: 'Stock',
    stock_item: 'Article',
    client: 'Client',
    supplier: 'Fournisseur',
    sales_order: 'Devis',
    tax_declaration: 'Fiscalité',
};

export default function ModuleTrace({ trace, roots = [] }: Props) {
    const nodeByKey = Object.fromEntries(trace.nodes.map((node) => [node.key, node]));

    return (
        <ErpLayout>
            <Head title="Traçabilité inter-modules" />
            <div className="mx-auto max-w-6xl p-4 sm:p-6">
                <p className="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">Chaîne opérationnelle</p>
                <h1 className="mt-1 text-2xl font-bold text-slate-900">Traçabilité inter-modules</h1>
                {trace.root === null && roots.length > 0 && (
                    <section className="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {roots.map((root) => (
                            <Link key={`${root.entityType}-${root.recordId}`} href={route('modules.trace', { entityType: root.entityType, recordId: root.recordId })}
                                className="rounded-xl border border-slate-200 bg-white p-4 font-semibold text-brand-navy shadow-sm hover:border-brand-navy">
                                {root.label}<span className="mt-1 block text-xs font-normal text-slate-500">{root.status}</span>
                            </Link>
                        ))}
                    </section>
                )}

                <div className="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {trace.nodes.map((node) => (
                        <article key={node.key} className={`rounded-xl border p-4 shadow-sm ${node.key === `${trace.root.type}:${trace.root.id}` ? 'border-brand-navy bg-brand-navy/5' : 'border-slate-200 bg-white'}`}>
                            <p className="text-xs font-semibold uppercase tracking-wide text-slate-400">{typeLabels[node.type] ?? node.type}</p>
                            {node.href ? (
                                <Link href={node.href} className="mt-1 block font-semibold text-brand-navy hover:underline">{node.label}</Link>
                            ) : (
                                <p className="mt-1 font-semibold text-slate-800">{node.label}</p>
                            )}
                            {node.status && <p className="mt-2 text-xs text-slate-500">Statut : {node.status}</p>}
                        </article>
                    ))}
                </div>

                {trace.links.length > 0 && (
                    <section className="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div className="border-b border-slate-200 px-4 py-3">
                            <h2 className="font-semibold text-slate-800">Relations opérationnelles</h2>
                        </div>
                        <div className="divide-y divide-slate-100">
                            {trace.links.map((edge, index) => {
                                const source = nodeByKey[edge.source];
                                const target = nodeByKey[edge.target];
                                return (
                                    <div key={`${edge.source}-${edge.target}-${index}`} className="flex flex-wrap items-center gap-2 px-4 py-3 text-sm">
                                        <span className="font-medium text-slate-700">{source?.label ?? edge.source}</span>
                                        <ArrowRight aria-hidden="true" className="h-4 w-4 text-slate-400" />
                                        <span className="rounded-full bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-600">{edge.label}</span>
                                        <ArrowRight aria-hidden="true" className="h-4 w-4 text-slate-400" />
                                        <span className="font-medium text-slate-700">{target?.label ?? edge.target}</span>
                                    </div>
                                );
                            })}
                        </div>
                    </section>
                )}
            </div>
        </ErpLayout>
    );
}
