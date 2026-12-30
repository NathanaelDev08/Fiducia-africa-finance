import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import ViewSwitcher, { ViewMode } from '@/Components/ViewSwitcher';
import { useDisplayViewMode } from '@/lib/useDisplayViewMode';
import KanbanBoard from '@/Components/KanbanBoard';
import DataTable from '@/Components/DataTable';
import CustomFieldsEditor, { type CustomFieldDefinition } from '@/Components/CustomFieldsEditor';
import RecordActivityPanel from '@/Components/RecordActivityPanel';
import { Building2, ClipboardList, Eye, FileDown, FileText, Wallet } from 'lucide-react';
import SummaryCard from '@/Components/SummaryCard';
import TabBar from '@/Components/TabBar';
import { downloadCsv } from '@/lib/export-csv';
import useModulePermissions from '@/Components/useModulePermissions';
import FormSections from '@/Components/FormSections';
import { calculateInvoiceTotal } from '@/lib/invoice-calculations';
import { useMoneyFormatter } from '@/lib/formatMoney';

interface Client { id:number; code:string; name:string; contact_name:string|null; email:string|null; phone:string|null; tax_number:string|null; account_number:string|null; is_active:boolean; custom_fields:Record<string,string|number|boolean|null>; }
interface OrderItem { id:number; description:string; quantity:number; converted_quantity:number; unit_price:number; tax_rate:number; }
interface Order { id:number; reference:string; client:{id:number;name:string}; order_date:string; validity_date:string|null; status:string; total_ttc:number; items:OrderItem[]; }
interface InvoiceItem { id:number; description:string; quantity:number; unit_price:number; tax_rate:number; }
interface Invoice { id:number; reference:string; client:{id:number;name:string}; invoice_date:string; due_date:string|null; status:string; approval_status?:string; credit_note_of_id?:number|null; has_credit_note?:boolean; recurring_interval?:string|null; next_invoice_date?:string|null; sent_at?:string|null; viewed_at?:string|null; total_ttc:number; amount_paid:number; remaining:number; is_posted:boolean; accounting_entry_id:number|null; items?:InvoiceItem[]; }
interface Payment { id:number; reference:string; client:{id:number;name:string}; invoice_id:number|null; invoice_reference:string; payment_date:string; payment_method:string; amount:number; is_posted:boolean; accounting_entry_id:number|null; }
interface Account { id:number; number:string; name:string; }
interface StockItem { id:number; code:string; name:string; unit:string; quantity_on_hand:number; barcode:string|null; }
interface Warehouse { id:number; code:string; name:string; }
interface Props { clients:Client[]; orders:Order[]; invoices:Invoice[]; payments:Payment[]; revenueAccounts:Account[]; stockItems:StockItem[]; warehouses:Warehouse[]; stats:any; initialTab:string; customFieldDefinitions:CustomFieldDefinition[]; canViewAccounting:boolean; canPostAccounting:boolean; }

type TabKey='clients'|'orders'|'invoices'|'payments';
const ORDER_STATUS: Record<string,string> = { draft:'Brouillon', sent:'Envoyé', accepted:'Accepté', refused:'Refusé', invoiced:'Facturé' };
const INVOICE_STATUS: Record<string,{label:string;color:string}> = { draft:{label:'Brouillon',color:'bg-gray-100 text-gray-800'}, validated:{label:'Validée',color:'bg-blue-100 text-blue-800'}, paid:{label:'Payée',color:'bg-green-100 text-green-800'}, cancelled:{label:'Annulée',color:'bg-red-100 text-red-800'} };

export default function Index(p:Props){
  const { formatMoney } = useMoneyFormatter();
  const [tab,setTab]=useState<TabKey>((p.initialTab as TabKey)||'clients');
  const [relatedClientSearch,setRelatedClientSearch]=useState('');
  const [relatedInvoiceSearch,setRelatedInvoiceSearch]=useState('');
  const openClient=(name:string)=>{setRelatedClientSearch(name);setTab('clients');};
  const openInvoice=(reference:string)=>{setRelatedInvoiceSearch(reference);setTab('invoices');};
  useEffect(()=>{const u=new URL(window.location.href);u.searchParams.set('tab',tab);window.history.replaceState({},'',u.toString());},[tab]);
  const tabs=[
    {key:'clients' as TabKey,label:'Clients'},
    {key:'orders' as TabKey,label:'Devis'},
    {key:'invoices' as TabKey,label:'Factures'},
    {key:'payments' as TabKey,label:'Encaissements'},
  ];
  return (
    <ErpLayout>
      <Head title="Ventes"/>
      <div className="py-6"><div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="mb-6"><h1 className="text-2xl font-bold text-gray-900"> Module Ventes</h1>
        <p className="text-sm text-gray-500 mt-1">Clients, Devis, Factures, Encaissements avec comptabilisation automatique</p></div>
        <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
          <SummaryCard label="Clients" value={p.stats.clients_count} icon={Building2} />
          <SummaryCard label="Devis" value={p.stats.orders_count} icon={ClipboardList} />
          <SummaryCard label="Factures" value={p.stats.invoices_count} icon={FileText} />
          <SummaryCard label="À encaisser" value={formatMoney(p.stats.uncollected_total)} icon={Wallet} valueClassName="text-amber-700 dark:text-amber-400" />
        </div>
        <TabBar tabs={tabs} activeKey={tab} onChange={setTab} ariaLabel="Navigation des ventes" />
        <div className="bg-white rounded-b-lg shadow-sm p-6">
          {tab==='clients'&&<ClientsTab clients={p.clients} initialSearch={relatedClientSearch} customFieldDefinitions={p.customFieldDefinitions}/>}
          {tab==='orders'&&<OrdersTab orders={p.orders} clients={p.clients} onClientOpen={openClient}/>}
          {tab==='invoices'&&<InvoicesTab invoices={p.invoices} clients={p.clients} revenueAccounts={p.revenueAccounts} stockItems={p.stockItems} warehouses={p.warehouses} onClientOpen={openClient} initialSearch={relatedInvoiceSearch} canViewAccounting={p.canViewAccounting} canPostAccounting={p.canPostAccounting}/>}
          {tab==='payments'&&<PaymentsTab payments={p.payments} clients={p.clients} invoices={p.invoices} onClientOpen={openClient} onInvoiceOpen={openInvoice} canViewAccounting={p.canViewAccounting} canPostAccounting={p.canPostAccounting}/>}
        </div>
      </div></div>
    </ErpLayout>
  );
}

function ClientsTab({clients,initialSearch,customFieldDefinitions}:{clients:Client[];initialSearch:string;customFieldDefinitions:CustomFieldDefinition[]}){
  const {canCreate,canEdit,canDelete}=useModulePermissions('sales');
  const [modal,setModal]=useState<null|{mode:'create'}|{mode:'edit';item:Client}>(null);
  const [del,setDel]=useState<Client|null>(null);
  const [activityClient,setActivityClient]=useState<Client|null>(null);
  const customColumns=customFieldDefinitions.map(field=>({
    key:`custom_fields.${field.field_key}`,
    label:field.label,
    render:(client:Client)=>client.custom_fields?.[field.field_key]??'—',
  }));
  return (<div>
    <DataTable<Client>
      title="Clients"
      data={clients}
      initialSearch={initialSearch}
      rowKey={(client)=>client.id}
      viewScope="sales-clients"
      defaultSort={{key:'name',dir:'asc'}}
      columns={[
        {key:'code',label:'Code'},
        {key:'name',label:'Nom'},
        {key:'contact_name',label:'Contact',render:(client)=>client.contact_name||'—'},
        {key:'email',label:'Email / téléphone',render:(client)=>client.email||client.phone||'—'},
        {key:'account_number',label:'Compte',render:(client)=>client.account_number||'—'},
        ...customColumns,
        {key:'actions',label:'Actions',sortable:false,align:'right',render:(client)=><>
          <button onClick={()=>setActivityClient(client)} className="mr-3 text-xs text-indigo-600 hover:underline">Activités</button>
          {canEdit&&<button onClick={()=>setModal({mode:'edit',item:client})} className="mr-3 text-xs text-blue-600 hover:underline">Modifier</button>}
          {canDelete&&<button onClick={()=>setDel(client)} className="text-xs text-red-600 hover:underline">Supprimer</button>}
        </>},
      ]}
      toolbar={canCreate&&<button onClick={()=>setModal({mode:'create'})} className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">+ Client</button>}
      bulkActions={[{label:'Exporter la sélection (CSV)',onClick:(rows)=>downloadCsv('clients-selection.csv',['Code','Nom','Contact','Email','Téléphone','N° fiscal','Compte',...customFieldDefinitions.map(field=>field.label)],rows.map(client=>[client.code,client.name,client.contact_name,client.email,client.phone,client.tax_number,client.account_number,...customFieldDefinitions.map(field=>client.custom_fields?.[field.field_key]??'')]))}]}
    />
    {modal&&<ClientModal mode={modal.mode} item={modal.mode==='edit'?modal.item:undefined} customFieldDefinitions={customFieldDefinitions} onClose={()=>setModal(null)}/>}
    {activityClient&&<ModalShell title={`Activités — ${activityClient.name}`} size="lg" onClose={()=>setActivityClient(null)}>
      <RecordActivityPanel entityType="client" recordId={activityClient.id} recordLabel={activityClient.name}/>
    </ModalShell>}
    {del&&<ConfirmDelete label={del.name} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('sales.clients.destroy',del.id))}/>}
  </div>);
}
function ClientModal({mode,item,customFieldDefinitions,onClose}:{mode:'create'|'edit';item?:Client;customFieldDefinitions:CustomFieldDefinition[];onClose:()=>void}){
  const [form,setForm]=useState({code:item?.code||'',name:item?.name||'',contact_name:item?.contact_name||'',email:item?.email||'',phone:item?.phone||'',tax_number:item?.tax_number||'',account_number:item?.account_number||'',custom_fields:item?.custom_fields||{}});
  const [errors,setErrors]=useState<any>({});
  const submit=(e:React.FormEvent)=>{e.preventDefault();const o={onError:(er:any)=>setErrors(er),onSuccess:onClose};
    if(mode==='create')router.post(route('sales.clients.store'),form,o);else router.put(route('sales.clients.update',item!.id),form,o);};
  const set=(k:string,v:any)=>setForm(f=>({...f,[k]:v}));
  const setCustomField=(key:string,value:string|number|boolean)=>setForm(current=>({...current,custom_fields:{...current.custom_fields,[key]:value}}));
  return (<ModalShell title={mode==='create'?' Client':' Client'} onClose={onClose}><form onSubmit={submit} className="space-y-4">
    <FormSections sections={[
      { title: 'Identité et contact', description: 'Informations principales du client', content: (
        <>
    <div className="grid grid-cols-2 gap-3"><Field label="Code *" error={errors.code}><input value={form.code} onChange={e=>set('code',e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></Field>
    <Field label="Nom *" error={errors.name}><input value={form.name} onChange={e=>set('name',e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></Field></div>
    <Field label="Contact"><input value={form.contact_name} onChange={e=>set('contact_name',e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field>
    <div className="grid grid-cols-2 gap-3"><Field label="Email"><input type="email" value={form.email} onChange={e=>set('email',e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field>
    <Field label="Téléphone"><input value={form.phone} onChange={e=>set('phone',e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field></div>
        </>
      ) },
      { title: 'Informations fiscales', description: 'Identification fiscale et champs complémentaires', content: (
        <>
    <div className="grid grid-cols-2 gap-3"><Field label="N° fiscal"><input value={form.tax_number} onChange={e=>set('tax_number',e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field>
    <Field label="Compte 411"><input value={form.account_number} onChange={e=>set('account_number',e.target.value)} placeholder="411XXXXX" className="w-full rounded-md border-gray-300 text-sm font-mono"/></Field></div>
    <CustomFieldsEditor definitions={customFieldDefinitions} values={form.custom_fields} errors={errors} onChange={setCustomField}/>
        </>
      ) },
    ]}/>
    <ModalFooter onClose={onClose}/></form></ModalShell>);
}

function OrdersTab({orders,clients,onClientOpen}:{orders:Order[];clients:Client[];onClientOpen:(name:string)=>void}){
  const { formatMoney } = useMoneyFormatter();
  const {canCreate,canEdit,canDelete}=useModulePermissions('sales');
  const [modal,setModal]=useState(false);const [del,setDel]=useState<Order|null>(null);
  const [convert,setConvert]=useState<Order|null>(null);
  return (<div>
    <DataTable<Order>
      title="Devis"
      data={orders}
      rowKey={(order)=>order.id}
      viewScope="sales-orders"
      searchPlaceholder="Rechercher un devis..."
      defaultSort={{key:'order_date',dir:'desc'}}
      columns={[
        {key:'reference',label:'Référence'},
        {key:'client.name',label:'Client',render:(order)=><button type="button" onClick={()=>onClientOpen(order.client.name)} className="text-left font-medium text-indigo-700 hover:underline">{order.client.name}</button>},
        {key:'order_date',label:'Date'},
        {key:'total_ttc',label:'Total TTC',align:'right',render:(order)=>formatMoney(order.total_ttc)},
        {key:'status',label:'Statut',align:'center',sortable:false,render:(order)=>canEdit?<select value={order.status} onChange={e=>router.put(route('sales.orders.status',order.id),{status:e.target.value})} className="rounded-md border-gray-300 text-xs py-1">
          {Object.entries(ORDER_STATUS).map(([key,label])=><option key={key} value={key}>{label}</option>)}
        </select>:ORDER_STATUS[order.status]||order.status},
        {key:'actions',label:'Actions',sortable:false,align:'right',render:(order)=><div className="whitespace-nowrap">
            <a href={route('documents.order.view',order.id)} target="_blank" rel="noopener noreferrer" title="Aperçu du devis" aria-label="Aperçu du devis" className="mr-2 text-blue-700 hover:text-blue-900">
              <Eye className="inline h-4 w-4" />
            </a>
            <a href={route('documents.order.pdf',order.id)} title="Télécharger le devis en PDF" aria-label="Télécharger le devis en PDF" className="mr-2 text-gray-700 hover:text-gray-900">
              <FileDown className="inline h-4 w-4" />
            </a>
            {canEdit&&(order.status==='accepted'||order.status==='sent')&&<button onClick={()=>setConvert(order)} className="mr-2 text-xs text-indigo-600 hover:underline">Transformer en facture</button>}
            {canDelete&&order.status==='draft'&&<button onClick={()=>setDel(order)} className="text-red-600 hover:underline text-xs">Supprimer</button>}
        </div>},
      ]}
      toolbar={canCreate&&<button onClick={()=>setModal(true)} className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">+ Devis</button>}
      bulkActions={[{label:'Exporter la sélection (CSV)',onClick:(rows)=>downloadCsv('devis-selection.csv',['Référence','Client','Date','Validité','Statut','Total TTC'],rows.map(order=>[order.reference,order.client.name,order.order_date,order.validity_date,order.status,order.total_ttc]))}]}
    />
    {modal&&<OrderModal clients={clients} onClose={()=>setModal(false)}/>}
    {convert&&<OrderConversionModal order={convert} onClose={()=>setConvert(null)}/>}
    {del&&<ConfirmDelete label={del.reference} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('sales.orders.destroy',del.id))}/>}
  </div>);
}
function OrderConversionModal({order,onClose}:{order:Order;onClose:()=>void}){
  const [quantities,setQuantities]=useState<Record<number,number>>(() => Object.fromEntries(
    order.items.map((item) => [item.id, Math.max(0, item.quantity-item.converted_quantity)])
  ));
  const [errors,setErrors]=useState<any>({});
  return (
    <ModalShell title={`Conversion partielle — ${order.reference}`} onClose={onClose} size="lg">
      <form onSubmit={(event)=>{
        event.preventDefault();
        router.post(route('sales.orders.convert',order.id),{
          items:order.items.map((item)=>({id:item.id,quantity:Number(quantities[item.id]||0)})).filter((item)=>item.quantity>0),
        },{onError:(error:any)=>setErrors(error),onSuccess:onClose});
      }} className="space-y-3">
        <FormSections sections={[
          { title: 'Quantités à facturer', description: 'Indiquez les quantités à convertir pour chaque ligne du devis.', content: (
            <div className="space-y-3">
        {order.items.map((item)=>{
          const remaining=Math.max(0,item.quantity-item.converted_quantity);
          return (
            <Field key={item.id} label={`${item.description} — reste ${remaining}`}>
              <input type="number" min="0" max={remaining} step="0.001" value={quantities[item.id]??0}
                onChange={(event)=>setQuantities((current)=>({...current,[item.id]:Number(event.target.value)}))}
                className="w-full rounded-md border-gray-300 text-sm"/>
            </Field>
          );
        })}
        {errors.items&&<p className="text-xs text-red-600">{errors.items}</p>}
            </div>
          ) },
        ]}/>
        <ModalFooter onClose={onClose}/>
      </form>
    </ModalShell>
  );
}

function OrderModal({clients,onClose}:{clients:Client[];onClose:()=>void}){
  const { formatMoney } = useMoneyFormatter();
  const [clientId,setClientId]=useState('');const [validity,setValidity]=useState('');
  const [items,setItems]=useState([{description:'',quantity:1,unit_price:0,tax_rate:18}]);
  const [errors,setErrors]=useState<any>({});
  const addItem=()=>setItems([...items,{description:'',quantity:1,unit_price:0,tax_rate:18}]);
  const removeItem=(i:number)=>setItems(items.filter((_,idx)=>idx!==i));
  const updateItem=(i:number,k:string,v:any)=>setItems(items.map((it,idx)=>idx===i?{...it,[k]:v}:it));
  const total=calculateInvoiceTotal(items);
  const submit=(e:React.FormEvent)=>{e.preventDefault();router.post(route('sales.orders.store'),{client_id:clientId,validity_date:validity||null,items},{onError:(er:any)=>setErrors(er),onSuccess:onClose});};
  return (<ModalShell title=" Devis" onClose={onClose} size="lg"><form onSubmit={submit} className="space-y-3">
    <FormSections sections={[
      { title: 'Client et validité', description: 'Choisissez le client et la période de validité du devis', content: (
    <div className="grid grid-cols-2 gap-3">
      <Field label="Client *" error={errors.client_id}><select value={clientId} onChange={e=>setClientId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required><option value="">—</option>{clients.map(c=><option key={c.id} value={c.id}>{c.code} - {c.name}</option>)}</select></Field>
      <Field label="Validité"><input type="date" value={validity} onChange={e=>setValidity(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field></div>
      ) },
      { title: 'Articles du devis', description: 'Composez les lignes et vérifiez le total TTC', content: (
        <>
          <ItemsEditor items={items} addItem={addItem} removeItem={removeItem} updateItem={updateItem}/>
          <div className="mt-4 border-t pt-2 text-right text-lg font-bold">Total TTC : {formatMoney(total)}</div>
        </>
      ) },
    ]}/>
    <ModalFooter onClose={onClose}/></form></ModalShell>);
}

function InvoicesTab({invoices,clients,revenueAccounts,stockItems,warehouses,onClientOpen,initialSearch,canViewAccounting,canPostAccounting}:{invoices:Invoice[];clients:Client[];revenueAccounts:Account[];stockItems:StockItem[];warehouses:Warehouse[];onClientOpen:(name:string)=>void;initialSearch:string;canViewAccounting:boolean;canPostAccounting:boolean}){
  const { formatMoney } = useMoneyFormatter();
  const {canCreate,canEdit,canDelete}=useModulePermissions('sales');
  const [modal,setModal]=useState(false);const [del,setDel]=useState<Invoice|null>(null);
  const [credit,setCredit]=useState<Invoice|null>(null);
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
      <button type="button" disabled={!kanbanSelectedInvoices.length} onClick={()=>downloadCsv('factures-clients-selection.csv',['Référence','Client','Date','Statut','Total TTC','Payé','Reste'],kanbanSelectedInvoices.map(invoice=>[invoice.reference,invoice.client.name,invoice.invoice_date,invoice.status,invoice.total_ttc,invoice.amount_paid,invoice.remaining]))} className="rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50">Exporter la sélection (CSV)</button>
    </div>}
    {view==='list'?(
    <DataTable<Invoice>
      title="Factures clients"
      data={invoices}
      initialSearch={initialSearch}
      rowKey={(invoice)=>invoice.id}
      viewScope="sales-invoices"
      searchPlaceholder="Rechercher une facture..."
      defaultSort={{key:'invoice_date',dir:'desc'}}
      columns={[
        {key:'reference',label:'Référence',render:(invoice)=><span>{invoice.credit_note_of_id?'Avoir · ':''}{invoice.reference}</span>},
        {key:'client.name',label:'Client',render:(invoice)=><button type="button" onClick={()=>onClientOpen(invoice.client.name)} className="text-left font-medium text-indigo-700 hover:underline">{invoice.client.name}</button>},
        {key:'invoice_date',label:'Date'},
        {key:'total_ttc',label:'Total TTC',align:'right',render:(invoice)=>formatMoney(invoice.total_ttc)},
        {key:'amount_paid',label:'Payé',align:'right',render:(invoice)=>formatMoney(invoice.amount_paid)},
        {key:'remaining',label:'Reste',align:'right',render:(invoice)=>formatMoney(invoice.remaining)},
        {key:'status',label:'Statut',align:'center',render:(invoice)=>{const status=INVOICE_STATUS[invoice.status]||INVOICE_STATUS.draft;return <span className={'rounded-full px-2 py-1 text-xs font-semibold '+status.color}>{status.label}</span>}},
        {key:'actions',label:'Actions',sortable:false,align:'right',render:(invoice)=><div className="whitespace-nowrap">
            {canViewAccounting&&invoice.accounting_entry_id&&<Link href={route('accounting.index',{tab:'ecritures',entry_id:invoice.accounting_entry_id})} className="mr-2 text-xs text-indigo-600 hover:underline">Écriture</Link>}
                <Link href={route('modules.trace',{entityType:'sales_invoice',recordId:invoice.id})} className="mr-2 text-xs text-slate-600 hover:underline">Traçabilité</Link>
            <a href={route('documents.invoice.view',invoice.id)} target="_blank" rel="noopener noreferrer" title="Aperçu de la facture" aria-label="Aperçu de la facture" className="mr-2 text-blue-700 hover:text-blue-900">
              <Eye className="inline h-4 w-4" />
            </a>
            <a href={route('documents.invoice.pdf',invoice.id)} title="Télécharger la facture en PDF" aria-label="Télécharger la facture en PDF" className="mr-2 text-gray-700 hover:text-gray-900">
              <FileDown className="inline h-4 w-4" />
            </a>
            {canEdit&&invoice.status==='draft'&&invoice.approval_status==='draft'&&<button onClick={()=>router.post(route('sales.invoices.submit',invoice.id))} className="mr-2 text-xs text-blue-600 hover:underline">Soumettre</button>}
            {canEdit&&invoice.approval_status==='pending'&&<button onClick={()=>router.post(route('sales.invoices.approve',invoice.id))} className="mr-2 text-xs text-green-600 hover:underline">Approuver</button>}
            {canEdit&&invoice.approval_status==='pending'&&<button onClick={()=>router.post(route('sales.invoices.reject',invoice.id))} className="mr-2 text-xs text-amber-600 hover:underline">Rejeter</button>}
            {canEdit&&invoice.is_posted&&!invoice.credit_note_of_id&&!invoice.has_credit_note&&invoice.amount_paid===0&&<button onClick={()=>setCredit(invoice)} className="mr-2 text-xs text-indigo-600 hover:underline">Avoir</button>}
            {canEdit&&invoice.status!=='cancelled'&&invoice.amount_paid===0&&(invoice.credit_note_of_id||!invoice.has_credit_note)&&<button onClick={()=>router.post(route('sales.invoices.cancel',invoice.id))} className="mr-2 text-xs text-red-600 hover:underline" title="Annuler et contrepasser l’écriture si elle est comptabilisée">Annuler</button>}
            {canEdit&&canPostAccounting&&!invoice.is_posted&&invoice.status==='draft'&&<button onClick={()=>router.post(route('sales.invoices.post',invoice.id))} className="mr-2 text-xs text-purple-600 hover:underline" title="Comptabiliser">Comptabiliser</button>}
            {canDelete&&!invoice.is_posted&&invoice.status==='draft'&&<button onClick={()=>setDel(invoice)} className="text-xs text-red-600 hover:underline">Supprimer</button>}
        </div>},
      ]}
      emptyMessage="Aucune facture."
      bulkActions={[{label:'Exporter la sélection (CSV)',onClick:(rows)=>downloadCsv('factures-clients-selection.csv',['Référence','Client','Date','Statut','Total TTC','Payé','Reste'],rows.map(invoice=>[invoice.reference,invoice.client.name,invoice.invoice_date,invoice.status,invoice.total_ttc,invoice.amount_paid,invoice.remaining]))}]}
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
          <button type="button" onClick={()=>onClientOpen(i.client.name)} className="mt-1 text-left font-medium text-indigo-700 hover:underline">{i.client.name}</button>
          <div className="mt-1 text-xs text-gray-500">{new Date(i.invoice_date).toLocaleDateString('fr-FR')}</div>
          <div className="mt-2 font-mono text-sm font-semibold">{formatMoney(i.total_ttc)}</div>
          <div className="mt-1 flex items-center justify-between text-xs">
            <span className="text-green-700">Payé {formatMoney(i.amount_paid)}</span>
            <span className="font-semibold text-orange-700">Reste {formatMoney(i.remaining)}</span>
          </div>
          <div className="mt-3 flex gap-3 border-t border-gray-100 pt-2 text-xs">
            {canViewAccounting&&i.accounting_entry_id&&<Link href={route('accounting.index',{tab:'ecritures',entry_id:i.accounting_entry_id})} className="text-indigo-600 hover:underline">Écriture comptable</Link>}
            {canEdit&&canPostAccounting&&!i.is_posted&&i.status==='draft'&&<button onClick={()=>router.post(route('sales.invoices.post',i.id))} className="text-purple-600 hover:underline" title="Comptabiliser"> Comptabiliser</button>}
            {canDelete&&!i.is_posted&&i.status==='draft'&&<button onClick={()=>setDel(i)} className="text-red-600 hover:underline"> Supprimer</button>}
          </div>
        </div>
      )}
    />
    )}
    {modal&&<InvoiceModal clients={clients} revenueAccounts={revenueAccounts} stockItems={stockItems} warehouses={warehouses} onClose={()=>setModal(false)}/>}
    {credit&&<CreditNoteModal invoice={credit} onClose={()=>setCredit(null)}/>}
    {del&&<ConfirmDelete label={del.reference} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('sales.invoices.destroy',del.id))}/>}
  </div>);
}
function CreditNoteModal({invoice,onClose}:{invoice:Invoice;onClose:()=>void}){
  const [quantities,setQuantities]=useState<Record<number,number>>(() => Object.fromEntries(
    (invoice.items ?? []).map((item)=>[item.id, item.quantity])
  ));
  const [errors,setErrors]=useState<any>({});
  return (
    <ModalShell title={`Avoir partiel — ${invoice.reference}`} onClose={onClose} size="lg">
      <form onSubmit={(event)=>{
        event.preventDefault();
        router.post(route('sales.invoices.credit-note',invoice.id),{
          items:(invoice.items ?? []).map((item)=>({id:item.id,quantity:Number(quantities[item.id]||0)})).filter((item)=>item.quantity>0),
        },{onError:(error:any)=>setErrors(error),onSuccess:onClose});
      }} className="space-y-3">
        <FormSections sections={[
          { title: 'Lignes de l’avoir', description: 'Sélectionnez les quantités à créditer pour chaque ligne de facture.', content: (
            <div className="space-y-3">
        {(invoice.items ?? []).map((item)=>(
          <Field key={item.id} label={`${item.description} — facture ${item.quantity}`}>
            <input type="number" min="0" max={item.quantity} step="0.001" value={quantities[item.id]??0}
              onChange={(event)=>setQuantities((current)=>({...current,[item.id]:Number(event.target.value)}))}
              className="w-full rounded-md border-gray-300 text-sm"/>
          </Field>
        ))}
        {errors.items&&<p className="text-xs text-red-600">{errors.items}</p>}
            </div>
          ) },
        ]}/>
        <ModalFooter onClose={onClose}/>
      </form>
    </ModalShell>
  );
}

function InvoiceModal({clients,revenueAccounts,stockItems,warehouses,onClose}:{clients:Client[];revenueAccounts:Account[];stockItems:StockItem[];warehouses:Warehouse[];onClose:()=>void}){
  const { formatMoney } = useMoneyFormatter();
  const [clientId,setClientId]=useState('');const [invoiceDate,setInvoiceDate]=useState(new Date().toISOString().slice(0,10));const [dueDate,setDueDate]=useState('');
  const [recurringInterval,setRecurringInterval]=useState('');
  const [nextInvoiceDate,setNextInvoiceDate]=useState('');
  const [items,setItems]=useState([{description:'',account_id:'',stock_item_id:'',warehouse_id:'',quantity:1,unit_price:0,tax_rate:18}]);
  const [errors,setErrors]=useState<any>({});
  const addItem=()=>setItems([...items,{description:'',account_id:'',stock_item_id:'',warehouse_id:'',quantity:1,unit_price:0,tax_rate:18}]);
  const removeItem=(i:number)=>setItems(items.filter((_,idx)=>idx!==i));
  const updateItem=(i:number,k:string,v:any)=>setItems(items.map((it,idx)=>idx===i?{...it,[k]:v}:it));
  const total=calculateInvoiceTotal(items);
  const submit=(e:React.FormEvent)=>{e.preventDefault();router.post(route('sales.invoices.store'),{client_id:clientId,invoice_date:invoiceDate,due_date:dueDate||null,recurring_interval:recurringInterval||null,next_invoice_date:nextInvoiceDate||null,items:items.map(it=>({...it,account_id:it.account_id||null,stock_item_id:it.stock_item_id||null,description:it.stock_item_id?(stockItems.find(stock=>stock.id===+it.stock_item_id)?.name||it.description):it.description}))},{onError:(er:any)=>setErrors(er),onSuccess:onClose});};
  return (<ModalShell title=" Facture de vente" onClose={onClose} size="lg"><form onSubmit={submit} className="space-y-3">
    <FormSections sections={[
      { title: 'Client et échéance', description: 'Client, dates de facturation et options récurrentes', content: (
        <>
    <div className="grid grid-cols-3 gap-3">
      <Field label="Client *" error={errors.client_id}><select value={clientId} onChange={e=>setClientId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required><option value="">—</option>{clients.map(c=><option key={c.id} value={c.id}>{c.code} - {c.name}</option>)}</select></Field>
      <Field label="Date *" error={errors.invoice_date}><input type="date" value={invoiceDate} onChange={e=>setInvoiceDate(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></Field>
      <Field label="Échéance"><input type="date" value={dueDate} onChange={e=>setDueDate(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></Field></div>
    <div className="grid grid-cols-2 gap-3">
      <Field label="Récurrence"><select value={recurringInterval} onChange={e=>setRecurringInterval(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"><option value="">Aucune</option><option value="monthly">Mensuelle</option><option value="quarterly">Trimestrielle</option><option value="yearly">Annuelle</option></select></Field>
      <Field label="Prochaine génération"><input type="date" value={nextInvoiceDate} onChange={e=>setNextInvoiceDate(e.target.value)} disabled={!recurringInterval} className="w-full rounded-md border-gray-300 text-sm disabled:bg-gray-100"/></Field>
    </div>
        </>
      ) },
      { title: 'Lignes de facture', description: 'Articles, comptes et montants facturés', content: (
        <>
          <ItemsEditor items={items} addItem={addItem} removeItem={removeItem} updateItem={updateItem} accounts={revenueAccounts} stockItems={stockItems} warehouses={warehouses} accountLabel="Compte produit"/>
          <div className="mt-4 border-t pt-2 text-right text-lg font-bold">Total TTC : {formatMoney(total)}</div>
        </>
      ) },
    ]}/>
    <ModalFooter onClose={onClose}/></form></ModalShell>);
}

function PaymentsTab({payments,clients,invoices,onClientOpen,onInvoiceOpen,canViewAccounting,canPostAccounting}:{payments:Payment[];clients:Client[];invoices:Invoice[];onClientOpen:(name:string)=>void;onInvoiceOpen:(reference:string)=>void;canViewAccounting:boolean;canPostAccounting:boolean}){
  const { formatMoney } = useMoneyFormatter();
  const {canCreate,canEdit,canDelete}=useModulePermissions('sales');
  const [modal,setModal]=useState(false);const [del,setDel]=useState<Payment|null>(null);
  const unpaid=invoices.filter(i=>i.remaining>0);
  return (<div>
    <DataTable<Payment>
      title="Encaissements"
      data={payments}
      rowKey={(payment)=>payment.id}
      viewScope="sales-payments"
      searchPlaceholder="Rechercher un encaissement..."
      defaultSort={{key:'payment_date',dir:'desc'}}
      columns={[
        {key:'reference',label:'Référence'},
        {key:'client.name',label:'Client',render:(payment)=><button type="button" onClick={()=>onClientOpen(payment.client.name)} className="text-left font-medium text-indigo-700 hover:underline">{payment.client.name}</button>},
        {key:'invoice_reference',label:'Facture',render:(payment)=>payment.invoice_id?<button type="button" onClick={()=>onInvoiceOpen(payment.invoice_reference)} className="text-indigo-700 hover:underline">{payment.invoice_reference}</button>:payment.invoice_reference},
        {key:'payment_date',label:'Date'},
        {key:'payment_method',label:'Mode'},
        {key:'amount',label:'Montant',align:'right',render:(payment)=>formatMoney(payment.amount)},
        {key:'is_posted',label:'État',align:'center',render:(payment)=>payment.is_posted?'Comptabilisé':'Brouillon'},
        {key:'actions',label:'Actions',sortable:false,align:'right',render:(payment)=><div className="whitespace-nowrap">
        {canViewAccounting&&payment.accounting_entry_id&&<Link href={route('accounting.index',{tab:'ecritures',entry_id:payment.accounting_entry_id})} className="mr-2 text-xs text-indigo-600 hover:underline">Écriture</Link>}
         <Link href={route('modules.trace',{entityType:'customer_payment',recordId:payment.id})} className="mr-2 text-xs text-slate-600 hover:underline">Traçabilité</Link>
        {!payment.is_posted&&<>
          {canEdit&&canPostAccounting&&<button onClick={()=>router.post(route('sales.payments.post',payment.id))} className="mr-2 text-xs text-purple-600 hover:underline">Comptabiliser</button>}
          {canDelete&&<button onClick={()=>setDel(payment)} className="text-xs text-red-600 hover:underline">Supprimer</button>}
        </>}</div>},
      ]}
      toolbar={canCreate&&<button onClick={()=>setModal(true)} className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">+ Encaissement</button>}
      bulkActions={[{label:'Exporter la sélection (CSV)',onClick:(rows)=>downloadCsv('encaissements-selection.csv',['Référence','Client','Facture','Date','Mode','État','Montant'],rows.map(payment=>[payment.reference,payment.client.name,payment.invoice_reference,payment.payment_date,payment.payment_method,payment.is_posted?'Comptabilisé':'Brouillon',payment.amount]))}]}
    />
    {modal&&<PaymentModal clients={clients} unpaid={unpaid} onClose={()=>setModal(false)}/>}
    {del&&<ConfirmDelete label={del.reference} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('sales.payments.destroy',del.id))}/>}
  </div>);
}
function PaymentModal({clients,unpaid,onClose}:{clients:Client[];unpaid:Invoice[];onClose:()=>void}){
  const { formatMoney } = useMoneyFormatter();
  const [clientId,setClientId]=useState('');const [invoiceId,setInvoiceId]=useState('');
  const [paymentDate,setPaymentDate]=useState(new Date().toISOString().slice(0,10));const [method,setMethod]=useState('bank');const [amount,setAmount]=useState(0);
  const [errors,setErrors]=useState<any>({});
  const sel=unpaid.find(i=>i.id===+invoiceId);
  useEffect(()=>{if(sel){setClientId(String(sel.client.id));setAmount(sel.remaining);}},[invoiceId]);
  const clientInvoices=unpaid.filter(i=>!clientId||i.client.id===+clientId);
  const submit=(e:React.FormEvent)=>{e.preventDefault();router.post(route('sales.payments.store'),{client_id:clientId,sales_invoice_id:invoiceId||null,payment_date:paymentDate,payment_method:method,amount},{onError:(er:any)=>setErrors(er),onSuccess:onClose});};
  return (<ModalShell title=" Encaissement" onClose={onClose}><form onSubmit={submit} className="space-y-3">
    <FormSections sections={[
      { title: 'Facture et client', content: (
        <div className="space-y-3">
    <Field label="Facture à lettrer"><select value={invoiceId} onChange={e=>setInvoiceId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"><option value="">— Sans facture —</option>{clientInvoices.map(i=><option key={i.id} value={i.id}>{i.reference} - {i.client.name} (reste {formatMoney(i.remaining)})</option>)}</select></Field>
    {!invoiceId&&<Field label="Client *" error={errors.client_id}><select value={clientId} onChange={e=>setClientId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required><option value="">—</option>{clients.map(c=><option key={c.id} value={c.id}>{c.code} - {c.name}</option>)}</select></Field>}
        </div>
      ) },
      { title: 'Détails du règlement', content: (
        <div className="space-y-3">
    <div className="grid grid-cols-2 gap-3">
      <Field label="Date *" error={errors.payment_date}><input type="date" value={paymentDate} onChange={e=>setPaymentDate(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></Field>
      <Field label="Mode"><select value={method} onChange={e=>setMethod(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"><option value="bank">Virement</option><option value="cash">Espèces</option><option value="check">Chèque</option><option value="mobile">Mobile Money</option></select></Field></div>
    <Field label="Montant *" error={errors.amount}><input type="number" step="0.01" min="0" value={amount} onChange={e=>setAmount(+e.target.value)} className="w-full rounded-md border-gray-300 text-sm font-mono" required/>{sel&&<p className="text-xs text-gray-500 mt-1">Reste à payer : {formatMoney(sel.remaining)}</p>}</Field>
        </div>
      ) },
    ]}/>
    <ModalFooter onClose={onClose}/></form></ModalShell>);
}

/* Éditeur de lignes partagé (devis + factures) */
function ItemsEditor({items,addItem,removeItem,updateItem,accounts,stockItems,warehouses,accountLabel}:{items:any[];addItem:()=>void;removeItem:(i:number)=>void;updateItem:(i:number,k:string,v:any)=>void;accounts?:Account[];stockItems?:StockItem[];warehouses?:Warehouse[];accountLabel?:string}){
  return (<div>
    <div className="flex justify-between items-center mb-2">
      <label className="block text-sm font-medium text-gray-700">Lignes *</label>
      <button type="button" onClick={addItem} className="crud-action-button">+ Ligne</button></div>
    <div className="space-y-2 max-h-64 overflow-y-auto">
      {items.map((it,i)=>(
        <div key={i} className="grid grid-cols-12 gap-2 items-center p-2 bg-gray-50 rounded">
          {stockItems&&<select value={it.stock_item_id||''} onChange={e=>{const stock=stockItems.find(item=>item.id===+e.target.value);updateItem(i,'stock_item_id',e.target.value);if(stock){updateItem(i,'description',stock.name);}}} className="col-span-2 rounded-md border-gray-300 text-xs"><option value="">Article libre</option>{stockItems.map(stock=><option key={stock.id} value={stock.id}>{stock.code} · {stock.name}</option>)}</select>}
          <input value={it.description} onChange={e=>updateItem(i,'description',e.target.value)} placeholder="Description" className={(accounts?'col-span-2':'col-span-5')+' rounded-md border-gray-300 text-sm'} required/>
          {accounts&&<select value={it.account_id} onChange={e=>updateItem(i,'account_id',e.target.value)} className="col-span-2 rounded-md border-gray-300 text-xs"><option value="">{accountLabel||'Compte'}</option>{accounts.map(a=><option key={a.id} value={a.id}>{a.number} - {a.name}</option>)}</select>}
          <input type="number" step="0.01" min="0" value={it.quantity} onChange={e=>updateItem(i,'quantity',+e.target.value)} placeholder="Qté" className={(accounts?'col-span-1':'col-span-2')+' rounded-md border-gray-300 text-sm'} required/>
          <input type="number" step="0.01" min="0" value={it.unit_price} onChange={e=>updateItem(i,'unit_price',+e.target.value)} placeholder="PU" className="col-span-2 rounded-md border-gray-300 text-sm" required/>
          <select value={it.tax_rate} onChange={e=>updateItem(i,'tax_rate',+e.target.value)} className="col-span-2 rounded-md border-gray-300 text-sm"><option value="0">0%</option><option value="9">9%</option><option value="18">18%</option></select>
          <button type="button" onClick={()=>removeItem(i)} aria-label="Retirer cette ligne" className="col-span-1 text-red-600 hover:text-red-800">×</button>
          {warehouses&&warehouses.length>0&&it.stock_item_id&&<select value={it.warehouse_id||''} onChange={e=>updateItem(i,'warehouse_id',e.target.value||null)} aria-label="Entrepôt de sortie" className="col-span-12 rounded-md border-gray-300 text-xs">
            <option value="">Tous les entrepôts (FIFO)</option>{warehouses.map(warehouse=><option key={warehouse.id} value={warehouse.id}>{warehouse.code} · {warehouse.name}</option>)}
          </select>}
        </div>))}
    </div>
  </div>);
}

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
