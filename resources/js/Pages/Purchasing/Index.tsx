import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import ViewSwitcher, { ViewMode } from '@/Components/ViewSwitcher';
import { useDisplayViewMode } from '@/lib/useDisplayViewMode';
import KanbanBoard from '@/Components/KanbanBoard';
import DataTable from '@/Components/DataTable';
import CustomFieldsEditor, { type CustomFieldDefinition } from '@/Components/CustomFieldsEditor';
import RecordActivityPanel from '@/Components/RecordActivityPanel';
import { Building2, ClipboardList, FileText, Wallet } from 'lucide-react';
import SummaryCard from '@/Components/SummaryCard';
import TabBar from '@/Components/TabBar';
import { downloadCsv } from '@/lib/export-csv';
import useModulePermissions from '@/Components/useModulePermissions';
import FormSections from '@/Components/FormSections';
import { calculateInvoiceTotal } from '@/lib/invoice-calculations';
import { useMoneyFormatter } from '@/lib/formatMoney';

interface Supplier { id:number; code:string; name:string; contact_name:string|null; email:string|null; phone:string|null; tax_number:string|null; account_number:string|null; is_active:boolean; custom_fields:Record<string,string|number|boolean|null>; }
interface Order { id:number; reference:string; supplier:{id:number;name:string}; order_date:string; expected_date:string|null; status:string; total_ttc:number; }
interface Invoice { id:number; reference:string; supplier_invoice_number:string|null; supplier:{id:number;name:string}; invoice_date:string; due_date:string|null; status:string; approval_status?:string; credit_note_of_id?:number|null; has_credit_note?:boolean; total_ttc:number; amount_paid:number; remaining:number; is_posted:boolean; accounting_entry_id:number|null; }
interface Payment { id:number; reference:string; supplier:{id:number;name:string}; invoice_id:number|null; invoice_reference:string; payment_date:string; payment_method:string; amount:number; is_posted:boolean; accounting_entry_id:number|null; }
interface Account { id:number; number:string; name:string; }
interface StockItem { id:number; code:string; name:string; unit:string; quantity_on_hand:number; barcode:string|null; }
interface Warehouse { id:number; code:string; name:string; }
interface Props { suppliers:Supplier[]; orders:Order[]; invoices:Invoice[]; payments:Payment[]; expenseAccounts:Account[]; stockItems:StockItem[]; warehouses:Warehouse[]; stats:any; initialTab:string; customFieldDefinitions:CustomFieldDefinition[]; canViewAccounting:boolean; canPostAccounting:boolean; }

type TabKey='suppliers'|'orders'|'invoices'|'payments';

const ORDER_STATUS: Record<string,{label:string;color:string}> = {
  draft:{label:'Brouillon',color:'bg-gray-100 text-gray-800'},
  sent:{label:'Envoyé',color:'bg-blue-100 text-blue-800'},
  received:{label:'Reçu',color:'bg-green-100 text-green-800'},
  cancelled:{label:'Annulé',color:'bg-red-100 text-red-800'},
};

const INVOICE_STATUS: Record<string,{label:string;color:string}> = {
  draft:{label:'Brouillon',color:'bg-gray-100 text-gray-800'},
  validated:{label:'Validée',color:'bg-blue-100 text-blue-800'},
  paid:{label:'Payée',color:'bg-green-100 text-green-800'},
  cancelled:{label:'Annulée',color:'bg-red-100 text-red-800'},
};

export default function Index(p:Props){
  const { formatMoney } = useMoneyFormatter();
  const [tab,setTab]=useState<TabKey>((p.initialTab as TabKey)||'suppliers');
  const [relatedSupplierSearch,setRelatedSupplierSearch]=useState('');
  const [relatedInvoiceSearch,setRelatedInvoiceSearch]=useState('');
  const openSupplier=(name:string)=>{setRelatedSupplierSearch(name);setTab('suppliers');};
  const openInvoice=(reference:string)=>{setRelatedInvoiceSearch(reference);setTab('invoices');};
  useEffect(()=>{const u=new URL(window.location.href);u.searchParams.set('tab',tab);window.history.replaceState({},'',u.toString());},[tab]);
  const tabs=[
    {key:'suppliers' as TabKey,label:'Fournisseurs'},
    {key:'orders' as TabKey,label:'Bons de commande'},
    {key:'invoices' as TabKey,label:'Factures'},
    {key:'payments' as TabKey,label:'Paiements'},
  ];
  return (
    <ErpLayout>
      <Head title="Achats"/>
      <div className="py-6"><div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="mb-6"><h1 className="text-2xl font-bold text-gray-900"> Module Achats</h1>
        <p className="text-sm text-gray-500 mt-1">Fournisseurs, Bons de commande, Factures, Paiements avec comptabilisation automatique</p></div>

        <div className="grid grid-cols-2 gap-4 mb-6 xl:grid-cols-4">
          <SummaryCard label="Fournisseurs" value={p.stats.suppliers_count} icon={Building2} />
          <SummaryCard label="Commandes" value={p.stats.orders_count} icon={ClipboardList} />
          <SummaryCard label="Factures" value={p.stats.invoices_count} icon={FileText} />
          <SummaryCard label="Impayés" value={formatMoney(p.stats.unpaid_total)} icon={Wallet} valueClassName="text-rose-700 dark:text-rose-400" />
        </div>


        <TabBar tabs={tabs} activeKey={tab} onChange={setTab} ariaLabel="Navigation des achats" />

        <div className="bg-white rounded-b-lg shadow-sm p-6">
          {tab==='suppliers'&&<SuppliersTab suppliers={p.suppliers} initialSearch={relatedSupplierSearch} customFieldDefinitions={p.customFieldDefinitions}/>}
          {tab==='orders'&&<OrdersTab orders={p.orders} suppliers={p.suppliers} onSupplierOpen={openSupplier}/>}
          {tab==='invoices'&&<InvoicesTab invoices={p.invoices} suppliers={p.suppliers} expenseAccounts={p.expenseAccounts} stockItems={p.stockItems} warehouses={p.warehouses} onSupplierOpen={openSupplier} initialSearch={relatedInvoiceSearch} canViewAccounting={p.canViewAccounting} canPostAccounting={p.canPostAccounting}/>}
          {tab==='payments'&&<PaymentsTab payments={p.payments} suppliers={p.suppliers} invoices={p.invoices} onSupplierOpen={openSupplier} onInvoiceOpen={openInvoice} canViewAccounting={p.canViewAccounting} canPostAccounting={p.canPostAccounting}/>}
        </div>
      </div></div>
    </ErpLayout>
  );
}

/* ===== ONGLET FOURNISSEURS ===== */
function SuppliersTab({suppliers,initialSearch,customFieldDefinitions}:{suppliers:Supplier[];initialSearch:string;customFieldDefinitions:CustomFieldDefinition[]}){
  const {canCreate,canEdit,canDelete}=useModulePermissions('purchasing');
  const [modal,setModal]=useState<null|{mode:'create'}|{mode:'edit';item:Supplier}>(null);
  const [del,setDel]=useState<Supplier|null>(null);
  const [activitySupplier,setActivitySupplier]=useState<Supplier|null>(null);
  const customColumns=customFieldDefinitions.map(field=>({
    key:`custom_fields.${field.field_key}`,
    label:field.label,
    render:(supplier:Supplier)=>supplier.custom_fields?.[field.field_key]??'—',
  }));
  return (<div>
    <DataTable<Supplier>
      title="Fournisseurs"
      data={suppliers}
      initialSearch={initialSearch}
      rowKey={(supplier)=>supplier.id}
      viewScope="purchasing-suppliers"
      defaultSort={{key:'name',dir:'asc'}}
      columns={[
        {key:'code',label:'Code'},
        {key:'name',label:'Nom'},
        {key:'contact_name',label:'Contact',render:(supplier)=>supplier.contact_name||'—'},
        {key:'email',label:'Email / téléphone',render:(supplier)=>supplier.email||supplier.phone||'—'},
        {key:'tax_number',label:'N° fiscal',render:(supplier)=>supplier.tax_number||'—'},
        {key:'account_number',label:'Compte',render:(supplier)=>supplier.account_number||'—'},
        ...customColumns,
        {key:'actions',label:'Actions',sortable:false,align:'right',render:(supplier)=><>
          <button onClick={()=>setActivitySupplier(supplier)} className="mr-3 text-xs text-indigo-600 hover:underline">Activités</button>
          {canEdit&&<button onClick={()=>setModal({mode:'edit',item:supplier})} className="mr-3 text-xs text-blue-600 hover:underline">Modifier</button>}
          {canDelete&&<button onClick={()=>setDel(supplier)} className="text-xs text-red-600 hover:underline">Supprimer</button>}
        </>},
      ]}
      toolbar={canCreate&&<button onClick={()=>setModal({mode:'create'})} className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">+ Fournisseur</button>}
      bulkActions={[{label:'Exporter la sélection (CSV)',onClick:(rows)=>downloadCsv('fournisseurs-selection.csv',['Code','Nom','Contact','Email','Téléphone','N° fiscal','Compte',...customFieldDefinitions.map(field=>field.label)],rows.map(supplier=>[supplier.code,supplier.name,supplier.contact_name,supplier.email,supplier.phone,supplier.tax_number,supplier.account_number,...customFieldDefinitions.map(field=>supplier.custom_fields?.[field.field_key]??'')]))}]}
    />
    {modal&&<SupplierModal mode={modal.mode} item={modal.mode==='edit'?modal.item:undefined} customFieldDefinitions={customFieldDefinitions} onClose={()=>setModal(null)}/>}
    {activitySupplier&&<ModalShell title={`Activités — ${activitySupplier.name}`} size="lg" onClose={()=>setActivitySupplier(null)}>
      <RecordActivityPanel entityType="supplier" recordId={activitySupplier.id} recordLabel={activitySupplier.name}/>
    </ModalShell>}
    {del&&<ConfirmDelete label={del.name} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('purchasing.suppliers.destroy',del.id))}/>}
  </div>);
}

function SupplierModal({mode,item,customFieldDefinitions,onClose}:{mode:'create'|'edit';item?:Supplier;customFieldDefinitions:CustomFieldDefinition[];onClose:()=>void}){
  const [form,setForm]=useState({code:item?.code||'',name:item?.name||'',contact_name:item?.contact_name||'',email:item?.email||'',phone:item?.phone||'',address:'',tax_number:item?.tax_number||'',account_number:item?.account_number||'',custom_fields:item?.custom_fields||{}});
  const [errors,setErrors]=useState<any>({});
  const submit=(e:React.FormEvent)=>{e.preventDefault();
    const opts={onError:(er:any)=>setErrors(er),onSuccess:onClose};
    if(mode==='create')router.post(route('purchasing.suppliers.store'),form,opts);
    else router.put(route('purchasing.suppliers.update',item!.id),form,opts);};
  const set=(k:string,v:any)=>setForm(f=>({...f,[k]:v}));
  const setCustomField=(key:string,value:string|number|boolean)=>setForm(current=>({...current,custom_fields:{...current.custom_fields,[key]:value}}));
  return (<ModalShell title={mode==='create'?' Fournisseur':' Fournisseur'} onClose={onClose}>
    <form onSubmit={submit} className="space-y-4">
      <FormSections sections={[
        { title: 'Identité et contact', description: 'Informations principales du fournisseur', content: (
          <>
      <div className="grid grid-cols-2 gap-3">
        <Field label="Code *" error={errors.code}><input value={form.code} onChange={e=>set('code',e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></Field>
        <Field label="Nom *" error={errors.name}><input value={form.name} onChange={e=>set('name',e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></Field>
      </div>
      <Field label="Contact"><input value={form.contact_name} onChange={e=>set('contact_name',e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field>
      <div className="grid grid-cols-2 gap-3">
        <Field label="Email" error={errors.email}><input type="email" value={form.email} onChange={e=>set('email',e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field>
        <Field label="Téléphone"><input value={form.phone} onChange={e=>set('phone',e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field>
      </div>
          </>
        ) },
        { title: 'Informations fiscales', description: 'Identification fiscale et champs complémentaires', content: (
          <>
      <div className="grid grid-cols-2 gap-3">
        <Field label="N° fiscal (NCC)"><input value={form.tax_number} onChange={e=>set('tax_number',e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field>
        <Field label="Compte 401"><input value={form.account_number} onChange={e=>set('account_number',e.target.value)} placeholder="401XXXXX" className="w-full rounded-md border-gray-300 text-sm font-mono"/></Field>
      </div>
      <CustomFieldsEditor definitions={customFieldDefinitions} values={form.custom_fields} errors={errors} onChange={setCustomField}/>
          </>
        ) },
      ]}/>
      <ModalFooter onClose={onClose}/>
    </form></ModalShell>);
}

/* ===== ONGLET BONS DE COMMANDE ===== */
function OrdersTab({orders,suppliers,onSupplierOpen}:{orders:Order[];suppliers:Supplier[];onSupplierOpen:(name:string)=>void}){
  const { formatMoney } = useMoneyFormatter();
  const {canCreate,canEdit,canDelete}=useModulePermissions('purchasing');
  const [modal,setModal]=useState(false);
  const [del,setDel]=useState<Order|null>(null);
  return (<div>
    <DataTable<Order>
      title="Bons de commande"
      data={orders}
      rowKey={(order)=>order.id}
      viewScope="purchasing-orders"
      searchPlaceholder="Rechercher une commande..."
      defaultSort={{key:'order_date',dir:'desc'}}
      columns={[
        {key:'reference',label:'Référence'},
        {key:'supplier.name',label:'Fournisseur',render:(order)=><button type="button" onClick={()=>onSupplierOpen(order.supplier.name)} className="text-left font-medium text-indigo-700 hover:underline">{order.supplier.name}</button>},
        {key:'order_date',label:'Date'},
        {key:'total_ttc',label:'Total TTC',align:'right',render:(order)=>formatMoney(order.total_ttc)},
        {key:'status',label:'Statut',align:'center',sortable:false,render:(order)=>canEdit?<select value={order.status} onChange={e=>router.put(route('purchasing.orders.status',order.id),{status:e.target.value})} className="rounded-md border-gray-300 text-xs py-1">
          {Object.entries(ORDER_STATUS).map(([key,status])=><option key={key} value={key}>{status.label}</option>)}
        </select>:ORDER_STATUS[order.status]?.label||order.status},
        {key:'actions',label:'Actions',sortable:false,align:'right',render:(order)=>canDelete&&order.status==='draft'&&<button onClick={()=>setDel(order)} className="text-xs text-red-600 hover:underline">Supprimer</button>},
      ]}
      toolbar={canCreate&&<button onClick={()=>setModal(true)} className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">+ Bon de commande</button>}
      bulkActions={[{label:'Exporter la sélection (CSV)',onClick:(rows)=>downloadCsv('commandes-fournisseurs-selection.csv',['Référence','Fournisseur','Date','Date prévue','Statut','Total TTC'],rows.map(order=>[order.reference,order.supplier.name,order.order_date,order.expected_date,order.status,order.total_ttc]))}]}
    />
    {modal&&<OrderModal suppliers={suppliers} onClose={()=>setModal(false)}/>}
    {del&&<ConfirmDelete label={del.reference} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('purchasing.orders.destroy',del.id))}/>}
  </div>);
}

function OrderModal({suppliers,onClose}:{suppliers:Supplier[];onClose:()=>void}){
  const { formatMoney } = useMoneyFormatter();
  const [supplierId,setSupplierId]=useState('');
  const [expected,setExpected]=useState('');
  const [items,setItems]=useState([{description:'',quantity:1,unit_price:0,tax_rate:18}]);
  const [errors,setErrors]=useState<any>({});
  const addItem=()=>setItems([...items,{description:'',quantity:1,unit_price:0,tax_rate:18}]);
  const removeItem=(i:number)=>setItems(items.filter((_,idx)=>idx!==i));
  const updateItem=(i:number,k:string,v:any)=>setItems(items.map((it,idx)=>idx===i?{...it,[k]:v}:it));
  const total=calculateInvoiceTotal(items);
  const submit=(e:React.FormEvent)=>{e.preventDefault();
    router.post(route('purchasing.orders.store'),{supplier_id:supplierId,expected_date:expected||null,items},{onError:(er:any)=>setErrors(er),onSuccess:onClose});};
  return (<ModalShell title=" Bon de commande" onClose={onClose} size="lg">
    <form onSubmit={submit} className="space-y-3">
      <FormSections sections={[
        { title: 'Fournisseur et réception', description: 'Fournisseur et date prévisionnelle de réception', content: (
      <div className="grid grid-cols-2 gap-3">
        <Field label="Fournisseur *" error={errors.supplier_id}>
          <select value={supplierId} onChange={e=>setSupplierId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required>
            <option value="">—</option>{suppliers.map(s=><option key={s.id} value={s.id}>{s.code} - {s.name}</option>)}
          </select></Field>
        <Field label="Date prévue"><input type="date" value={expected} onChange={e=>setExpected(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field>
      </div>
          ) },
          { title: 'Articles commandés', description: 'Lignes de commande et total estimé', content: (
            <>
      <div>
        <div className="flex justify-between items-center mb-2">
          <label className="block text-sm font-medium text-gray-700">Lignes *</label>
          <button type="button" onClick={addItem} className="crud-action-button">+ Ligne</button>
        </div>
        <div className="space-y-2 max-h-64 overflow-y-auto">
          {items.map((it,i)=>(
            <div key={i} className="grid grid-cols-12 gap-2 items-center p-2 bg-gray-50 rounded">
              <input value={it.description} onChange={e=>updateItem(i,'description',e.target.value)} placeholder="Description" className="col-span-5 rounded-md border-gray-300 text-sm" required/>
              <input type="number" step="0.01" min="0" value={it.quantity} onChange={e=>updateItem(i,'quantity',+e.target.value)} placeholder="Qté" className="col-span-2 rounded-md border-gray-300 text-sm" required/>
              <input type="number" step="0.01" min="0" value={it.unit_price} onChange={e=>updateItem(i,'unit_price',+e.target.value)} placeholder="PU" className="col-span-2 rounded-md border-gray-300 text-sm" required/>
              <select value={it.tax_rate} onChange={e=>updateItem(i,'tax_rate',+e.target.value)} className="col-span-2 rounded-md border-gray-300 text-sm">
                <option value="0">0%</option><option value="9">9%</option><option value="18">18%</option>
              </select>
              <button type="button" onClick={()=>removeItem(i)} aria-label="Retirer cette ligne" className="col-span-1 text-red-600 hover:text-red-800">×</button>
            </div>))}
        </div>
      </div>
      <div className="text-right font-bold text-lg border-t pt-2">Total TTC : {formatMoney(total)}</div>
          </>
        ) },
      ]}/>
      <ModalFooter onClose={onClose}/>
    </form></ModalShell>);
}

/* ===== ONGLET FACTURES ===== */
function InvoicesTab({invoices,suppliers,expenseAccounts,stockItems,warehouses,onSupplierOpen,initialSearch,canViewAccounting,canPostAccounting}:{invoices:Invoice[];suppliers:Supplier[];expenseAccounts:Account[];stockItems:StockItem[];warehouses:Warehouse[];onSupplierOpen:(name:string)=>void;initialSearch:string;canViewAccounting:boolean;canPostAccounting:boolean}){
  const { formatMoney } = useMoneyFormatter();
  const {canCreate,canEdit,canDelete}=useModulePermissions('purchasing');
  const [modal,setModal]=useState(false);
  const [del,setDel]=useState<Invoice|null>(null);
  const [view,setView]=useDisplayViewMode();
  const [kanbanSelectedIds,setKanbanSelectedIds]=useState<Set<number>>(new Set());
  const kanbanSelectedInvoices=invoices.filter(invoice=>kanbanSelectedIds.has(invoice.id));
  return (<div>
    <div className="flex justify-between items-center mb-4">
      <ViewSwitcher value={view} onChange={setView}/>
      {canCreate&&<button onClick={()=>setModal(true)} className="bg-indigo-600 hover:bg-indigo-700 text-white text-sm py-2 px-4 rounded-md">+ Facture</button>}
    </div>
    {view==='kanban'&&<div className="mb-3 flex items-center justify-between gap-3">
      <span className="text-sm text-gray-600" aria-live="polite">{kanbanSelectedInvoices.length} sélectionnée(s)</span>
      <button type="button" disabled={!kanbanSelectedInvoices.length} onClick={()=>downloadCsv('factures-fournisseurs-selection.csv',['Référence','N° facture fournisseur','Fournisseur','Date','Statut','Total TTC','Payé','Reste'],kanbanSelectedInvoices.map(invoice=>[invoice.reference,invoice.supplier_invoice_number,invoice.supplier.name,invoice.invoice_date,invoice.status,invoice.total_ttc,invoice.amount_paid,invoice.remaining]))} className="rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50">Exporter la sélection (CSV)</button>
    </div>}
    {view==='list'?(
    <DataTable<Invoice>
      title="Factures fournisseurs"
      data={invoices}
      initialSearch={initialSearch}
      rowKey={(invoice)=>invoice.id}
      viewScope="purchasing-invoices"
      searchPlaceholder="Rechercher une facture..."
      defaultSort={{key:'invoice_date',dir:'desc'}}
      columns={[
        {key:'reference',label:'Référence',render:(invoice)=><span>{invoice.credit_note_of_id?'Avoir · ':''}{invoice.reference}</span>},
        {key:'supplier_invoice_number',label:'N° fournisseur',render:(invoice)=>invoice.supplier_invoice_number||'—'},
        {key:'supplier.name',label:'Fournisseur',render:(invoice)=><button type="button" onClick={()=>onSupplierOpen(invoice.supplier.name)} className="text-left font-medium text-indigo-700 hover:underline">{invoice.supplier.name}</button>},
        {key:'invoice_date',label:'Date'},
        {key:'total_ttc',label:'Total TTC',align:'right',render:(invoice)=>formatMoney(invoice.total_ttc)},
        {key:'amount_paid',label:'Payé',align:'right',render:(invoice)=>formatMoney(invoice.amount_paid)},
        {key:'remaining',label:'Reste',align:'right',render:(invoice)=>formatMoney(invoice.remaining)},
        {key:'status',label:'Statut',align:'center',render:(invoice)=>{const status=INVOICE_STATUS[invoice.status]||INVOICE_STATUS.draft;return <span className={'rounded-full px-2 py-1 text-xs font-semibold '+status.color}>{status.label}</span>}},
        {key:'actions',label:'Actions',sortable:false,align:'right',render:(invoice)=><div className="whitespace-nowrap">
          {canViewAccounting&&invoice.accounting_entry_id&&<Link href={route('accounting.index',{tab:'ecritures',entry_id:invoice.accounting_entry_id})} className="mr-2 text-xs text-indigo-600 hover:underline">Écriture</Link>}
          <Link href={route('modules.trace',{entityType:'purchase_invoice',recordId:invoice.id})} className="mr-2 text-xs text-slate-600 hover:underline">Traçabilité</Link>
          {canEdit&&invoice.status==='draft'&&invoice.approval_status==='draft'&&<button onClick={()=>router.post(route('purchasing.invoices.submit',invoice.id))} className="mr-2 text-xs text-blue-600 hover:underline">Soumettre</button>}
          {canEdit&&invoice.approval_status==='pending'&&<button onClick={()=>router.post(route('purchasing.invoices.approve',invoice.id))} className="mr-2 text-xs text-green-600 hover:underline">Approuver</button>}
          {canEdit&&invoice.approval_status==='pending'&&<button onClick={()=>router.post(route('purchasing.invoices.reject',invoice.id))} className="mr-2 text-xs text-amber-600 hover:underline">Rejeter</button>}
          {canEdit&&invoice.is_posted&&!invoice.credit_note_of_id&&!invoice.has_credit_note&&invoice.amount_paid===0&&<button onClick={()=>router.post(route('purchasing.invoices.credit-note',invoice.id))} className="mr-2 text-xs text-indigo-600 hover:underline">Avoir</button>}
          {canEdit&&invoice.status!=='cancelled'&&invoice.amount_paid===0&&(invoice.credit_note_of_id||!invoice.has_credit_note)&&<button onClick={()=>router.post(route('purchasing.invoices.cancel',invoice.id))} className="mr-2 text-xs text-red-600 hover:underline" title="Annuler et contrepasser l’écriture si elle est comptabilisée">Annuler</button>}
          {canEdit&&canPostAccounting&&!invoice.is_posted&&invoice.status==='draft'&&<button onClick={()=>router.post(route('purchasing.invoices.post',invoice.id))} className="mr-2 text-xs text-purple-600 hover:underline" title="Comptabiliser">Comptabiliser</button>}
          {canDelete&&!invoice.is_posted&&invoice.status==='draft'&&<button onClick={()=>setDel(invoice)} className="text-xs text-red-600 hover:underline">Supprimer</button>}
        </div>},
      ]}
      emptyMessage="Aucune facture."
      bulkActions={[{label:'Exporter la sélection (CSV)',onClick:(rows)=>downloadCsv('factures-fournisseurs-selection.csv',['Référence','N° facture fournisseur','Fournisseur','Date','Statut','Total TTC','Payé','Reste'],rows.map(invoice=>[invoice.reference,invoice.supplier_invoice_number,invoice.supplier.name,invoice.invoice_date,invoice.status,invoice.total_ttc,invoice.amount_paid,invoice.remaining]))}]}
    />
    ):(
    <KanbanBoard
      data={invoices}
      rowKey={(i)=>i.id}
      groupBy={(i)=>i.status}
      columns={Object.entries(INVOICE_STATUS).map(([k,v])=>({key:k,label:v.label,colorClass:v.color}))}
      emptyMessage="Aucune facture."
      renderCard={(i)=>(
        <div className="rounded-lg border border-gray-200 bg-white p-3 shadow-sm">
          <div className="flex items-center justify-between">
            <span className="font-mono text-xs font-semibold">{i.reference}</span>
            <input type="checkbox" aria-label={`Sélectionner ${i.reference}`} checked={kanbanSelectedIds.has(i.id)} onChange={event=>{const checked=event.target.checked;setKanbanSelectedIds(current=>{const next=new Set(current);checked?next.add(i.id):next.delete(i.id);return next;});}}/>
          </div>
          <button type="button" onClick={()=>onSupplierOpen(i.supplier.name)} className="mt-1 text-left font-medium text-indigo-700 hover:underline">{i.supplier.name}</button>
          {i.supplier_invoice_number&&<div className="text-xs text-gray-500">N° four. {i.supplier_invoice_number}</div>}
          <div className="mt-1 text-xs text-gray-500">{new Date(i.invoice_date).toLocaleDateString('fr-FR')}</div>
          <div className="mt-2 font-mono text-sm font-semibold">{formatMoney(i.total_ttc)}</div>
          <div className="mt-1 flex items-center justify-between text-xs">
            <span className="text-green-700">Payé {formatMoney(i.amount_paid)}</span>
            <span className="font-semibold text-red-700">Reste {formatMoney(i.remaining)}</span>
          </div>
          <div className="mt-3 flex gap-3 border-t border-gray-100 pt-2 text-xs">
            {canViewAccounting&&i.accounting_entry_id&&<Link href={route('accounting.index',{tab:'ecritures',entry_id:i.accounting_entry_id})} className="text-indigo-600 hover:underline">Écriture comptable</Link>}
            {canEdit&&canPostAccounting&&!i.is_posted&&i.status==='draft'&&<button onClick={()=>router.post(route('purchasing.invoices.post',i.id))} className="text-purple-600 hover:underline" title="Comptabiliser"> Comptabiliser</button>}
            {canDelete&&!i.is_posted&&i.status==='draft'&&<button onClick={()=>setDel(i)} className="text-red-600 hover:underline"> Supprimer</button>}
          </div>
        </div>
      )}
    />
    )}
    {modal&&<InvoiceModal suppliers={suppliers} expenseAccounts={expenseAccounts} stockItems={stockItems} warehouses={warehouses} onClose={()=>setModal(false)}/>}
    {del&&<ConfirmDelete label={del.reference} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('purchasing.invoices.destroy',del.id))}/>}
  </div>);
}

function InvoiceModal({suppliers,expenseAccounts,stockItems,warehouses,onClose}:{suppliers:Supplier[];expenseAccounts:Account[];stockItems:StockItem[];warehouses:Warehouse[];onClose:()=>void}){
  const { formatMoney } = useMoneyFormatter();
  const [supplierId,setSupplierId]=useState('');
  const [supplierInvNum,setSupplierInvNum]=useState('');
  const [invoiceDate,setInvoiceDate]=useState(new Date().toISOString().slice(0,10));
  const [dueDate,setDueDate]=useState('');
  const [items,setItems]=useState([{description:'',account_id:'',stock_item_id:'',warehouse_id:'',lot_number:'',quantity:1,unit_price:0,tax_rate:18}]);
  const [errors,setErrors]=useState<any>({});
  const addItem=()=>setItems([...items,{description:'',account_id:'',stock_item_id:'',warehouse_id:'',lot_number:'',quantity:1,unit_price:0,tax_rate:18}]);
  const removeItem=(i:number)=>setItems(items.filter((_,idx)=>idx!==i));
  const updateItem=(i:number,k:string,v:any)=>setItems(items.map((it,idx)=>idx===i?{...it,[k]:v}:it));
  const total=calculateInvoiceTotal(items);
  const submit=(e:React.FormEvent)=>{e.preventDefault();
    router.post(route('purchasing.invoices.store'),{supplier_id:supplierId,supplier_invoice_number:supplierInvNum,invoice_date:invoiceDate,due_date:dueDate||null,items:items.map(it=>({...it,account_id:it.account_id||null,stock_item_id:it.stock_item_id||null,description:it.stock_item_id?(stockItems.find(stock=>stock.id===+it.stock_item_id)?.name||it.description):it.description}))},{onError:(er:any)=>setErrors(er),onSuccess:onClose});};
  return (<ModalShell title=" Facture fournisseur" onClose={onClose} size="lg">
    <form onSubmit={submit} className="space-y-3">
      <FormSections sections={[
        { title: 'Fournisseur et dates', description: 'Informations de la facture fournisseur', content: (
          <>
      <div className="grid grid-cols-2 gap-3">
        <Field label="Fournisseur *" error={errors.supplier_id}>
          <select value={supplierId} onChange={e=>setSupplierId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required>
            <option value="">—</option>{suppliers.map(s=><option key={s.id} value={s.id}>{s.code} - {s.name}</option>)}
          </select></Field>
        <Field label="N° facture fournisseur"><input value={supplierInvNum} onChange={e=>setSupplierInvNum(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" placeholder="N° sur la facture"/></Field>
      </div>
      <div className="grid grid-cols-2 gap-3">
        <Field label="Date facture *" error={errors.invoice_date}><input type="date" value={invoiceDate} onChange={e=>setInvoiceDate(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></Field>
        <Field label="Échéance"><input type="date" value={dueDate} onChange={e=>setDueDate(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field>
      </div>
          </>
        ) },
        { title: 'Lignes de facture', description: 'Articles reçus, lots, comptes et montants', content: (
          <>
      <div>
        <div className="flex justify-between items-center mb-2">
          <label className="block text-sm font-medium text-gray-700">Lignes *</label>
          <button type="button" onClick={addItem} className="crud-action-button">+ Ligne</button>
        </div>
        <div className="space-y-2 max-h-64 overflow-y-auto">
          {items.map((it,i)=>(
            <div key={i} className="grid grid-cols-12 gap-2 items-center p-2 bg-gray-50 rounded">
              <select value={it.stock_item_id||''} onChange={e=>{const stock=stockItems.find(item=>item.id===+e.target.value);updateItem(i,'stock_item_id',e.target.value);if(stock)updateItem(i,'description',stock.name);}} className="col-span-2 rounded-md border-gray-300 text-xs"><option value="">Article libre</option>{stockItems.map(stock=><option key={stock.id} value={stock.id}>{stock.code} · {stock.name}</option>)}</select>
              <input value={it.description} onChange={e=>updateItem(i,'description',e.target.value)} placeholder="Description" className="col-span-2 rounded-md border-gray-300 text-sm" required/>
              <select value={it.account_id} onChange={e=>updateItem(i,'account_id',e.target.value)} className="col-span-2 rounded-md border-gray-300 text-xs">
                <option value="">Compte par défaut</option>{expenseAccounts.map(a=><option key={a.id} value={a.id}>{a.number} - {a.name}</option>)}
              </select>
              <input type="number" step="0.01" min="0" value={it.quantity} onChange={e=>updateItem(i,'quantity',+e.target.value)} placeholder="Qté" className="col-span-1 rounded-md border-gray-300 text-sm" required/>
              <input type="number" step="0.01" min="0" value={it.unit_price} onChange={e=>updateItem(i,'unit_price',+e.target.value)} placeholder="PU" className="col-span-2 rounded-md border-gray-300 text-sm" required/>
              <select value={it.tax_rate} onChange={e=>updateItem(i,'tax_rate',+e.target.value)} className="col-span-2 rounded-md border-gray-300 text-sm">
                <option value="0">0%</option><option value="9">9%</option><option value="18">18%</option>
              </select>
              <button type="button" onClick={()=>removeItem(i)} aria-label="Retirer cette ligne" className="col-span-1 text-red-600 hover:text-red-800">×</button>
              {it.stock_item_id&&<div className="col-span-12 flex flex-wrap gap-2">
                <select value={it.warehouse_id||''} onChange={e=>updateItem(i,'warehouse_id',e.target.value||null)} aria-label="Entrepôt de réception" className="min-w-48 flex-1 rounded-md border-gray-300 text-xs">
                  <option value="">Entrepôt par défaut de l’article</option>{warehouses.map(warehouse=><option key={warehouse.id} value={warehouse.id}>{warehouse.code} · {warehouse.name}</option>)}
                </select>
                <input value={it.lot_number} onChange={e=>updateItem(i,'lot_number',e.target.value)} aria-label="Numéro de lot" placeholder="N° lot fournisseur" className="min-w-40 flex-1 rounded-md border-gray-300 text-xs"/>
              </div>}
            </div>))}
        </div>
      </div>
      <div className="text-right font-bold text-lg border-t pt-2">Total TTC : {formatMoney(total)}</div>
          </>
        ) },
      ]}/>
      <ModalFooter onClose={onClose}/>
    </form></ModalShell>);
}

/* ===== ONGLET PAIEMENTS ===== */
function PaymentsTab({payments,suppliers,invoices,onSupplierOpen,onInvoiceOpen,canViewAccounting,canPostAccounting}:{payments:Payment[];suppliers:Supplier[];invoices:Invoice[];onSupplierOpen:(name:string)=>void;onInvoiceOpen:(reference:string)=>void;canViewAccounting:boolean;canPostAccounting:boolean}){
  const { formatMoney } = useMoneyFormatter();
  const {canCreate,canEdit,canDelete}=useModulePermissions('purchasing');
  const [modal,setModal]=useState(false);
  const [del,setDel]=useState<Payment|null>(null);
  const unpaidInvoices=invoices.filter(i=>i.remaining>0);
  return (<div>
    <DataTable<Payment>
      title="Paiements fournisseurs"
      data={payments}
      rowKey={(payment)=>payment.id}
      viewScope="purchasing-payments"
      searchPlaceholder="Rechercher un paiement..."
      defaultSort={{key:'payment_date',dir:'desc'}}
      columns={[
        {key:'reference',label:'Référence'},
        {key:'supplier.name',label:'Fournisseur',render:(payment)=><button type="button" onClick={()=>onSupplierOpen(payment.supplier.name)} className="text-left font-medium text-indigo-700 hover:underline">{payment.supplier.name}</button>},
        {key:'invoice_reference',label:'Facture liée',render:(payment)=>payment.invoice_id?<button type="button" onClick={()=>onInvoiceOpen(payment.invoice_reference)} className="text-indigo-700 hover:underline">{payment.invoice_reference}</button>:payment.invoice_reference},
        {key:'payment_date',label:'Date'},
        {key:'payment_method',label:'Mode',render:(payment)=>payment.payment_method==='bank'?'Virement':payment.payment_method==='cash'?'Espèces':payment.payment_method==='check'?'Chèque':'Mobile Money'},
        {key:'amount',label:'Montant',align:'right',render:(payment)=>formatMoney(payment.amount)},
        {key:'is_posted',label:'État',align:'center',render:(payment)=>payment.is_posted?'Comptabilisé':'Brouillon'},
        {key:'actions',label:'Actions',sortable:false,align:'right',render:(payment)=><div className="whitespace-nowrap">
        {canViewAccounting&&payment.accounting_entry_id&&<Link href={route('accounting.index',{tab:'ecritures',entry_id:payment.accounting_entry_id})} className="mr-2 text-xs text-indigo-600 hover:underline">Écriture</Link>}
        <Link href={route('modules.trace',{entityType:'supplier_payment',recordId:payment.id})} className="mr-2 text-xs text-slate-600 hover:underline">Traçabilité</Link>
        {!payment.is_posted&&<>
          {canEdit&&canPostAccounting&&<button onClick={()=>router.post(route('purchasing.payments.post',payment.id))} className="mr-2 text-xs text-purple-600 hover:underline" title="Comptabiliser">Comptabiliser</button>}
          {canDelete&&<button onClick={()=>setDel(payment)} className="text-xs text-red-600 hover:underline">Supprimer</button>}
        </>}</div>},
      ]}
      toolbar={canCreate&&<button onClick={()=>setModal(true)} className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">+ Paiement</button>}
      bulkActions={[{label:'Exporter la sélection (CSV)',onClick:(rows)=>downloadCsv('paiements-fournisseurs-selection.csv',['Référence','Fournisseur','Facture','Date','Mode','État','Montant'],rows.map(payment=>[payment.reference,payment.supplier.name,payment.invoice_reference,payment.payment_date,payment.payment_method,payment.is_posted?'Comptabilisé':'Brouillon',payment.amount]))}]}
    />
    {modal&&<PaymentModal suppliers={suppliers} unpaidInvoices={unpaidInvoices} onClose={()=>setModal(false)}/>}
    {del&&<ConfirmDelete label={del.reference} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('purchasing.payments.destroy',del.id))}/>}
  </div>);
}

function PaymentModal({suppliers,unpaidInvoices,onClose}:{suppliers:Supplier[];unpaidInvoices:Invoice[];onClose:()=>void}){
  const { formatMoney } = useMoneyFormatter();
  const [supplierId,setSupplierId]=useState('');
  const [invoiceId,setInvoiceId]=useState('');
  const [paymentDate,setPaymentDate]=useState(new Date().toISOString().slice(0,10));
  const [method,setMethod]=useState('bank');
  const [amount,setAmount]=useState(0);
  const [errors,setErrors]=useState<any>({});
  const selectedInvoice=unpaidInvoices.find(i=>i.id===+invoiceId);
  useEffect(()=>{if(selectedInvoice){setSupplierId(String(selectedInvoice.supplier.id));setAmount(selectedInvoice.remaining);}},[invoiceId]);
  const supplierInvoices=unpaidInvoices.filter(i=>!supplierId||i.supplier.id===+supplierId);
  const submit=(e:React.FormEvent)=>{e.preventDefault();
    router.post(route('purchasing.payments.store'),{supplier_id:supplierId,purchase_invoice_id:invoiceId||null,payment_date:paymentDate,payment_method:method,amount},{onError:(er:any)=>setErrors(er),onSuccess:onClose});};
  return (<ModalShell title=" Paiement fournisseur" onClose={onClose}>
    <form onSubmit={submit} className="space-y-3">
      <FormSections sections={[
        { title: 'Facture et fournisseur', content: (
          <div className="space-y-3">
      <Field label="Facture à lettrer (optionnel)">
        <select value={invoiceId} onChange={e=>setInvoiceId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm">
          <option value="">— Paiement sans facture —</option>
          {supplierInvoices.map(i=><option key={i.id} value={i.id}>{i.reference} - {i.supplier.name} (reste {formatMoney(i.remaining)})</option>)}
        </select>
      </Field>
      {!invoiceId&&<Field label="Fournisseur *" error={errors.supplier_id}>
        <select value={supplierId} onChange={e=>setSupplierId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required>
          <option value="">—</option>{suppliers.map(s=><option key={s.id} value={s.id}>{s.code} - {s.name}</option>)}
        </select></Field>}
          </div>
        ) },
        { title: 'Détails du paiement', content: (
          <div className="space-y-3">
      <div className="grid grid-cols-2 gap-3">
        <Field label="Date *" error={errors.payment_date}><input type="date" value={paymentDate} onChange={e=>setPaymentDate(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></Field>
        <Field label="Mode">
          <select value={method} onChange={e=>setMethod(e.target.value)} className="w-full rounded-md border-gray-300 text-sm">
            <option value="bank">Virement bancaire</option><option value="cash">Espèces</option><option value="check">Chèque</option>
          </select></Field>
      </div>
      <Field label="Montant *" error={errors.amount}>
        <input type="number" step="0.01" min="0" value={amount} onChange={e=>setAmount(+e.target.value)} className="w-full rounded-md border-gray-300 text-sm font-mono" required/>
        {selectedInvoice&&<p className="text-xs text-gray-500 mt-1">Reste à payer : {formatMoney(selectedInvoice.remaining)}</p>}
      </Field>
          </div>
        ) },
      ]}/>
      <ModalFooter onClose={onClose}/>
    </form></ModalShell>);
}

/* ===== GÉNÉRIQUES ===== */
function ModalShell({title,children,onClose}:{title:string;children:React.ReactNode;onClose:()=>void;size?:'md'|'lg'}){
  return (<div className="fixed inset-0 z-50 overflow-y-auto bg-black/50 p-2 sm:p-4" onClick={onClose}>
    <div className="min-h-[calc(100dvh-1rem)] w-full max-w-none rounded-lg bg-white shadow-2xl sm:min-h-[calc(100dvh-2rem)] sm:rounded-xl" onClick={e=>e.stopPropagation()}>
      <div className="p-5 border-b sticky top-0 bg-white z-10"><h2 className="text-lg font-bold text-gray-900">{title}</h2></div>
      <div className="p-5">{children}</div></div></div>);
}
function Field({label,error,children}:{label:string;error?:string;children:React.ReactNode}){
  return (<div><label className="block text-sm font-medium text-gray-700 mb-1">{label}</label>{children}{error&&<p className="text-xs text-red-600 mt-1">{error}</p>}</div>);
}
function ModalFooter({onClose}:{onClose:()=>void}){
  return (<div className="flex justify-end gap-3 pt-2 mt-4 border-t">
    <button type="button" onClick={onClose} className="px-4 py-2 text-sm bg-white border border-gray-300 rounded-md">Annuler</button>
    <button type="submit" className="px-4 py-2 text-sm text-white bg-indigo-600 rounded-md hover:bg-indigo-700">Enregistrer</button></div>);
}
function ConfirmDelete({label,onClose,onConfirm}:{label:string;onClose:()=>void;onConfirm:()=>void}){
  return (<div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
    <div className="bg-white rounded-lg shadow-2xl max-w-md w-full">
      <div className="p-6"><h2 className="text-lg font-bold text-red-700"> Supprimer ?</h2>
      <p className="mt-2 text-sm text-gray-600">Confirmer la suppression de <strong>{label}</strong> ?</p></div>
      <div className="p-5 border-t bg-gray-50 flex justify-end gap-3 rounded-b-lg">
        <button onClick={onClose} className="px-4 py-2 text-sm bg-white border border-gray-300 rounded-md">Annuler</button>
        <button onClick={onConfirm} className="px-4 py-2 text-sm text-white bg-red-600 rounded-md">Supprimer</button></div>
    </div></div>);
}
