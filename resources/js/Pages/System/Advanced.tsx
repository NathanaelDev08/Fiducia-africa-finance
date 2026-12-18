import ErpLayout from '@/Layouts/ErpLayout';
import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import FormSections from '@/Components/FormSections';

interface Props {
    forecast: {
        forecast_30: number;
        forecast_60: number;
        forecast_90: number;
        opening_cash: number;
        details: Record<string, number>;
    };
    refunds: Array<{ id:number; reference:string; amount:number; method:string; status:string; refunded_at?:string }>;
    approvalRules: Array<{ id:number; entity_type:string; department?:string; minimum_amount:number; approval_level:number; is_active:boolean }>;
    delegations: Array<{ id:number; delegator_id:number; delegate_id:number; starts_at:string; ends_at:string }>;
    notificationSettings: Array<{ channel:string; enabled:boolean; categories:string[] }>;
    creditNotes: Array<{ id:number; reference:string; total_ttc:number }>;
    quotations: Array<{ id:number; reference:string; status:string }>;
    users: Array<{ id:number; name:string; email:string }>;
    departments: Array<{ id:number; name:string }>;
    initialTab?: string;
}

const money = (value:number) => new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(value) + ' FCFA';

export default function Advanced({ forecast, refunds, approvalRules, delegations, notificationSettings, creditNotes, quotations, users, departments, initialTab = 'forecast' }: Props) {
    const [tab, setTab] = useState(initialTab);
    const [refundInvoice,setRefundInvoice]=useState('');
    const [refundAmount,setRefundAmount]=useState('');
    const [refundMethod,setRefundMethod]=useState<'cash'|'bank'>('bank');
    const [ruleEntity,setRuleEntity]=useState('sales_invoice');
    const [ruleDepartment,setRuleDepartment]=useState('');
    const [ruleAmount,setRuleAmount]=useState('');
    const [ruleLevel,setRuleLevel]=useState('1');
    const [ruleApprover,setRuleApprover]=useState('');
    const [delegateId,setDelegateId]=useState('');
    const [delegateStart,setDelegateStart]=useState('');
    const [delegateEnd,setDelegateEnd]=useState('');
    const [quotationId,setQuotationId]=useState('');
    const [signatureName,setSignatureName]=useState('');
    const canvasRef=useRef<HTMLCanvasElement>(null);
    const drawingRef=useRef(false);

    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas) return;
        const context = canvas.getContext('2d');
        if (!context) return;
        context.lineWidth = 2;
        context.lineCap = 'round';
        context.strokeStyle = '#0f172a';
    }, [tab]);

    const canvasPoint = (event: React.PointerEvent<HTMLCanvasElement>) => {
        const canvas = canvasRef.current;
        if (!canvas) return { x: 0, y: 0 };
        const rect = canvas.getBoundingClientRect();
        return { x: event.clientX - rect.left, y: event.clientY - rect.top };
    };
    const startSignature = (event: React.PointerEvent<HTMLCanvasElement>) => {
        const canvas = canvasRef.current;
        const context = canvas?.getContext('2d');
        if (!canvas || !context) return;
        drawingRef.current = true;
        canvas.setPointerCapture(event.pointerId);
        const point = canvasPoint(event);
        context.beginPath();
        context.moveTo(point.x, point.y);
    };
    const drawSignature = (event: React.PointerEvent<HTMLCanvasElement>) => {
        if (!drawingRef.current) return;
        const context = canvasRef.current?.getContext('2d');
        if (!context) return;
        const point = canvasPoint(event);
        context.lineTo(point.x, point.y);
        context.stroke();
    };
    const stopSignature = (event: React.PointerEvent<HTMLCanvasElement>) => {
        if (!drawingRef.current) return;
        drawingRef.current = false;
        canvasRef.current?.releasePointerCapture(event.pointerId);
    };
    const clearSignature = () => {
        const canvas = canvasRef.current;
        const context = canvas?.getContext('2d');
        if (canvas && context) context.clearRect(0, 0, canvas.width, canvas.height);
    };
    const tabs = [
        ['forecast', 'Prévisions'],
        ['refunds', 'Avoirs'],
        ['notifications', 'Notifications'],
        ['approvals', 'Approbations'],
        ['signature', 'Signature devis'],
    ] as const;

    return (
        <ErpLayout>
            <Head title="Fonctions avancées" />
            <div className="w-full px-4 py-6 sm:px-6 lg:px-8">
                <div className="mb-6">
                    <p className="text-xs font-semibold uppercase tracking-widest text-slate-400">ERP avancé</p>
                    <h1 className="mt-1 text-2xl font-bold text-slate-900">Opérations avancées</h1>
                </div>
                <nav className="mb-5 flex gap-2 overflow-x-auto border-b border-slate-200">
                    {tabs.map(([key, label]) => (
                        <button key={key} type="button" onClick={() => setTab(key)}
                            className={`shrink-0 border-b-2 px-4 py-3 text-sm font-semibold ${tab === key ? 'border-brand-navy text-brand-navy' : 'border-transparent text-slate-500'}`}>
                            {label}
                        </button>
                    ))}
                </nav>

                {tab === 'forecast' && (
                    <section>
                        <div className="mb-4 flex items-center justify-between">
                            <h2 className="font-semibold text-slate-800">Trésorerie projetée</h2>
                            <button type="button" onClick={() => router.post(route('advanced.forecast'))}
                                className="rounded-md bg-brand-navy px-3 py-2 text-sm font-semibold text-white">Recalculer</button>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-3">
                            {[['30 jours', forecast.forecast_30], ['60 jours', forecast.forecast_60], ['90 jours', forecast.forecast_90]].map(([label, value]) => (
                                <article key={String(label)} className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                                    <p className="text-sm text-slate-500">{label}</p>
                                    <p className={`mt-2 text-xl font-bold ${Number(value) < 0 ? 'text-red-600' : 'text-emerald-700'}`}>{money(Number(value))}</p>
                                </article>
                            ))}
                        </div>
                    </section>
                )}

                {tab === 'refunds' && (
                    <section>
                        <FormSections sections={[{
                            title: 'Créer un remboursement',
                            description: 'Associez le remboursement à un avoir client et précisez son montant et son mode de paiement.',
                            content: (
                        <form onSubmit={(event)=>{
                            event.preventDefault();
                            router.post(route('advanced.refunds.store'),{
                                sales_invoice_id:Number(refundInvoice),
                                amount:Number(refundAmount),
                                method:refundMethod,
                            });
                        }} className="mb-4 grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-4">
                            <select value={refundInvoice} onChange={(event)=>setRefundInvoice(event.target.value)} required className="rounded-md border-slate-300 text-sm">
                                <option value="">Avoir client</option>
                                {creditNotes.map((credit)=><option key={credit.id} value={credit.id}>{credit.reference} — {money(Number(credit.total_ttc))}</option>)}
                            </select>
                            <input type="number" min="0.01" step="0.01" value={refundAmount} onChange={(event)=>setRefundAmount(event.target.value)} required placeholder="Montant" className="rounded-md border-slate-300 text-sm"/>
                            <select value={refundMethod} onChange={(event)=>setRefundMethod(event.target.value as 'cash'|'bank')} className="rounded-md border-slate-300 text-sm">
                                <option value="bank">Banque</option><option value="cash">Espèces</option>
                            </select>
                            <button type="submit" className="rounded-md bg-brand-navy px-3 py-2 text-sm font-semibold text-white">Créer le remboursement</button>
                        </form>
                            ),
                        }]} />
                        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
                            <table className="w-full text-sm">
                                <thead className="bg-slate-50 text-left text-slate-500"><tr><th className="p-3">Référence</th><th>Montant</th><th>Moyen</th><th>Statut</th><th /></tr></thead>
                                <tbody>
                                    {refunds.map((refund) => (
                                        <tr key={refund.id} className="border-t">
                                            <td className="p-3 font-medium">{refund.reference}</td><td>{money(Number(refund.amount))}</td>
                                            <td>{refund.method === 'cash' ? 'Espèces' : 'Banque'}</td><td>{refund.status}</td>
                                            <td className="p-2 text-right">{refund.status === 'draft' && (
                                                <button type="button" onClick={() => router.post(route('advanced.refunds.post', refund.id))}
                                                    className="rounded border px-2 py-1 text-xs font-semibold">Effectuer</button>
                                            )}</td>
                                        </tr>
                                    ))}
                                    {refunds.length === 0 && <tr><td colSpan={5} className="p-8 text-center text-slate-500">Aucun remboursement.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}

                {tab === 'notifications' && (
                    <FormSections sections={[{
                        title: 'Préférences de notification',
                        description: 'Activez ou désactivez les canaux utilisés pour les notifications.',
                        content: (
                    <section className="grid gap-3 sm:grid-cols-3">
                        {['email', 'whatsapp', 'in_app'].map((channel) => {
                            const setting = notificationSettings.find((item) => item.channel === channel);
                            return (
                                <article key={channel} className="rounded-xl border border-slate-200 bg-white p-4">
                                    <p className="font-semibold capitalize">{channel === 'in_app' ? 'Dans l’application' : channel}</p>
                                    <button type="button"
                                        onClick={() => router.post(route('advanced.notifications.store'), { channel, enabled: !setting?.enabled, categories: setting?.categories ?? [] })}
                                        className={`mt-3 rounded-md px-3 py-2 text-sm font-semibold ${setting?.enabled ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700'}`}>
                                        {setting?.enabled ? 'Activé' : 'Désactivé'}
                                    </button>
                                </article>
                            );
                        })}
                    </section>
                        ),
                    }]} />
                )}

                {tab === 'approvals' && (
                    <section className="grid gap-4 lg:grid-cols-2">
                        <article className="rounded-xl border border-slate-200 bg-white p-4">
                            <h2 className="mb-3 font-semibold">Règles d’approbation</h2>
                            <FormSections sections={[{
                                title: 'Ajouter une règle',
                                description: 'Définissez le type d’opération, le seuil et le niveau d’approbation.',
                                content: (
                            <form onSubmit={(event)=>{
                                event.preventDefault();
                                router.post(route('advanced.approval-rules.store'),{
                                    entity_type:ruleEntity,
                                    department:ruleDepartment||null,
                                    minimum_amount:Number(ruleAmount||0),
                                    approval_level:Number(ruleLevel),
                                    approver_user_id:ruleApprover?Number(ruleApprover):null,
                                });
                            }} className="mb-3 grid gap-2 border-b pb-3 sm:grid-cols-2">
                                <select value={ruleEntity} onChange={(event)=>setRuleEntity(event.target.value)} className="rounded-md border-slate-300 text-sm">
                                    <option value="sales_invoice">Facture vente</option><option value="purchase_invoice">Facture achat</option><option value="pay_run">Paie</option><option value="payment">Paiement</option>
                                </select>
                                <select value={ruleDepartment} onChange={(event)=>setRuleDepartment(event.target.value)} className="rounded-md border-slate-300 text-sm">
                                    <option value="">Tous départements</option>{departments.map((department)=><option key={department.id} value={department.name}>{department.name}</option>)}
                                </select>
                                <input type="number" min="0" step="0.01" value={ruleAmount} onChange={(event)=>setRuleAmount(event.target.value)} placeholder="Seuil" className="rounded-md border-slate-300 text-sm"/>
                                <select value={ruleLevel} onChange={(event)=>setRuleLevel(event.target.value)} className="rounded-md border-slate-300 text-sm"><option value="1">Niveau 1</option><option value="2">Niveau 2</option><option value="3">Niveau 3</option></select>
                                <select value={ruleApprover} onChange={(event)=>setRuleApprover(event.target.value)} className="rounded-md border-slate-300 text-sm sm:col-span-2"><option value="">Approbateur suivant</option>{users.map((user)=><option key={user.id} value={user.id}>{user.name}</option>)}</select>
                                <button type="submit" className="rounded-md bg-brand-navy px-3 py-2 text-sm font-semibold text-white sm:col-span-2">Ajouter la règle</button>
                            </form>
                                ),
                            }]} />
                            {approvalRules.map((rule) => (
                                <div key={rule.id} className="border-t py-3 text-sm"><b>{rule.entity_type}</b> · seuil {money(Number(rule.minimum_amount))} · niveau {rule.approval_level}</div>
                            ))}
                            {approvalRules.length === 0 && <p className="text-sm text-slate-500">Aucune règle configurée.</p>}
                        </article>
                        <article className="rounded-xl border border-slate-200 bg-white p-4">
                            <h2 className="mb-3 font-semibold">Délégations temporaires</h2>
                            <FormSections sections={[{
                                title: 'Ajouter une délégation',
                                description: 'Choisissez un utilisateur et définissez la période de délégation.',
                                content: (
                            <form onSubmit={(event)=>{
                                event.preventDefault();
                                router.post(route('advanced.delegations.store'),{
                                    delegate_id:Number(delegateId),
                                    starts_at:delegateStart,
                                    ends_at:delegateEnd,
                                });
                            }} className="mb-3 grid gap-2 border-b pb-3">
                                <select value={delegateId} onChange={(event)=>setDelegateId(event.target.value)} required className="rounded-md border-slate-300 text-sm"><option value="">Déléguer à</option>{users.map((user)=><option key={user.id} value={user.id}>{user.name}</option>)}</select>
                                <div className="grid grid-cols-2 gap-2"><input type="datetime-local" value={delegateStart} onChange={(event)=>setDelegateStart(event.target.value)} required className="rounded-md border-slate-300 text-sm"/><input type="datetime-local" value={delegateEnd} onChange={(event)=>setDelegateEnd(event.target.value)} required className="rounded-md border-slate-300 text-sm"/></div>
                                <button type="submit" className="rounded-md bg-brand-navy px-3 py-2 text-sm font-semibold text-white">Ajouter la délégation</button>
                            </form>
                                ),
                            }]} />
                            {delegations.map((delegation) => (
                                <div key={delegation.id} className="border-t py-3 text-sm">
                                    Utilisateur {delegation.delegator_id} → {delegation.delegate_id}<br />
                                    <span className="text-slate-500">{delegation.starts_at} à {delegation.ends_at}</span>
                                </div>
                            ))}
                            {delegations.length === 0 && <p className="text-sm text-slate-500">Aucune délégation active.</p>}
                        </article>
                    </section>
                )}

                {tab === 'signature' && (
                    <FormSections sections={[{
                        title: 'Signature d’un devis',
                        description: 'Sélectionnez un devis, indiquez le signataire et dessinez sa signature.',
                        content: (
                    <section className="rounded-xl border border-slate-200 bg-white p-4">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <select value={quotationId} onChange={(event)=>setQuotationId(event.target.value)} required className="rounded-md border-slate-300 text-sm">
                                <option value="">Sélectionner un devis</option>
                                {quotations.map((quotation)=><option key={quotation.id} value={quotation.id}>{quotation.reference}</option>)}
                            </select>
                            <input value={signatureName} onChange={(event)=>setSignatureName(event.target.value)} required placeholder="Nom du signataire" className="rounded-md border-slate-300 text-sm"/>
                        </div>
                        <canvas ref={canvasRef} width={600} height={180}
                            onPointerDown={startSignature} onPointerMove={drawSignature} onPointerUp={stopSignature} onPointerLeave={stopSignature}
                            className="mt-3 w-full max-w-xl touch-none rounded-md border border-slate-300 bg-white"/>
                        <div className="mt-3 flex gap-2">
                            <button type="button" onClick={clearSignature} className="rounded-md border border-slate-300 px-3 py-2 text-sm">Effacer</button>
                            <button type="button" disabled={!quotationId||!signatureName} onClick={()=>{
                                const canvas=canvasRef.current;
                                if (!canvas) return;
                                router.post(route('advanced.quotations.sign',Number(quotationId)),{
                                    signature_name:signatureName,
                                    signature_data:canvas.toDataURL('image/png'),
                                });
                            }} className="rounded-md bg-brand-navy px-3 py-2 text-sm font-semibold text-white disabled:opacity-50">Signer le devis</button>
                        </div>
                    </section>
                        ),
                    }]} />
                )}
            </div>
        </ErpLayout>
    );
}
