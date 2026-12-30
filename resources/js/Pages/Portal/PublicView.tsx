import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatMoney } from '@/lib/formatMoney';

interface Props {
    token: string;
    entityType: 'client' | 'supplier';
    company: { id: number; name: string; currency: string };
    party: { id: number; name: string; code: string; email: string | null } | null;
    invoices: Array<{ id: number; reference: string; invoice_date: string; due_date: string | null; total_ttc: number; amount_paid: number; status: string }>;
    orders: Array<{ id: number; reference: string; order_date: string; total_ttc: number; status: string; signed_at: string | null }>;
}

export default function PublicView({ token, entityType, company, party, invoices, orders }: Props) {
    const [signerName, setSignerName] = useState('');

    return (
        <div className="min-h-[100dvh] bg-slate-50 px-4 py-10">
            <Head title={`Portail ${party?.name || ''} — ${company.name}`} />
            <div className="mx-auto max-w-4xl space-y-6">
                <header className="rounded-2xl bg-brand-navy p-6 text-white">
                    <p className="text-xs uppercase tracking-wider text-blue-200">Portail {entityType === 'client' ? 'Client' : 'Fournisseur'} sécurisé</p>
                    <h1 className="mt-1 text-2xl font-bold">{company.name}</h1>
                    <p className="mt-1 text-sm text-blue-100">{party?.code} — {party?.name}</p>
                </header>

                <section className="rounded-xl bg-white p-6 shadow-sm">
                    <h2 className="mb-4 text-lg font-bold text-gray-900">Factures</h2>
                    <div className="divide-y">
                        {invoices.length === 0 ? <p className="text-sm text-gray-500">Aucune facture.</p> : invoices.map((inv) => (
                            <div key={inv.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                <div>
                                    <p className="font-mono font-semibold">{inv.reference}</p>
                                    <p className="text-xs text-gray-500">{inv.invoice_date}{inv.due_date ? ` · Échéance ${inv.due_date}` : ''}</p>
                                </div>
                                <div className="text-right">
                                    <p className="font-mono font-bold">{formatMoney(inv.total_ttc, company.currency)}</p>
                                    <p className="text-xs text-gray-500">{inv.status}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                </section>

                {entityType === 'client' && orders.length > 0 && (
                    <section className="rounded-xl bg-white p-6 shadow-sm">
                        <h2 className="mb-4 text-lg font-bold text-gray-900">Devis</h2>
                        <div className="space-y-3">
                            {orders.map((ord) => (
                                <div key={ord.id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4 text-sm">
                                    <div>
                                        <p className="font-mono font-semibold">{ord.reference}</p>
                                        <p className="text-xs text-gray-500">{ord.order_date} · {formatMoney(ord.total_ttc, company.currency)}</p>
                                    </div>
                                    {ord.signed_at ? (
                                        <span className="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">Signé</span>
                                    ) : (
                                        <div className="flex gap-2">
                                            <input placeholder="Nom du signataire" value={signerName} onChange={(e) => setSignerName(e.target.value)} className="rounded-md border-gray-300 text-xs" />
                                            <button type="button" disabled={!signerName.trim()} onClick={() => router.post(route('portal.orders.sign', { token, orderId: ord.id }), { signature_name: signerName })} className="rounded-lg bg-brand-navy px-3 py-1.5 text-xs font-medium text-white disabled:opacity-50">Signer</button>
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </div>
    );
}
