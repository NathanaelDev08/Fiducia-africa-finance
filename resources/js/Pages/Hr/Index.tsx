import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useState, useEffect, Fragment } from 'react';
import { CalendarDays, Download, FileText, Plus, RotateCcw, Search, Trash2, Users, UserRoundCheck, UserRoundX } from 'lucide-react';
import SummaryCard from '@/Components/SummaryCard';
import TabBar from '@/Components/TabBar';
import useModulePermissions from '@/Components/useModulePermissions';
import FormSections from '@/Components/FormSections';
import { notifyPayrollDataUpdated } from '@/lib/payroll-data-sync';

interface Employee { id:number; matricule:string; full_name:string; email:string|null; phone:string|null; sex:string|null; hire_date:string; status:string; department:{id:number;name:string}|null; position:{id:number;name:string}|null; }
interface Department { id:number; code:string; name:string; is_active:boolean; positions_count:number; employees_count:number; }
interface Position { id:number; code:string; name:string; is_active:boolean; department:{id:number;name:string}|null; employees_count:number; employees:{id:number;matricule:string;full_name:string}[]; }
interface ContractType { id:number; code:string; name:string; is_active:boolean; }
interface Contract { id:number; contract_number:string|null; employee:{id:number;first_name:string;last_name:string;full_name:string;matricule:string;sex:string|null;birth_date:string|null;birth_place:string|null;nationality:string|null;id_card_number:string|null;cnps_number:string|null;phone:string|null;email:string|null;address:string|null;dependents_count:number;children_count:number;marital_status:string|null;tax_parts:number|null;position_id:number|null}; contract_type:string; contract_type_id:number|null; start_date:string; end_date:string|null; base_salary:number; net_salary:number|null; salaire_categoriel:number|null; sursalaire:number|null; has_cmu:boolean; has_cnps:boolean; status:string; }
interface Leave { id:number; employee:{id:number;full_name:string;matricule:string}; leave_type:string; start_date:string; end_date:string; days_count:number; status:string; }
interface Doc { id:number; employee:{id:number;full_name:string;matricule:string}; document_type:string; name:string; file_path:string|null; file_url:string|null; expires_at:string|null; status:string; }
interface AllEmployee { id:number; first_name:string;last_name:string; full_name:string; matricule:string;sex:string|null;birth_date:string|null;birth_place:string|null;nationality:string|null;id_card_number:string|null;cnps_number:string|null;phone:string|null;email:string|null;address:string|null; dependents_count:number; children_count:number; marital_status:string|null; tax_parts:number|null; position_id:number|null; position_name:string|null; }
interface LeaveBalance { id:number; matricule:string; full_name:string; balance:number; threshold_reached:boolean; }
interface Props { employees:Employee[]; departments:Department[]; positions:Position[]; contractTypes:ContractType[]; contracts?:Contract[]; leaves?:Leave[]; documents?:Doc[]; allEmployees:AllEmployee[]; allDepartments:{id:number;name:string}[]; stats:any; initialTab:string; cnpsEmployeeRate:number; leaveBalances?:LeaveBalance[]; }

type TabKey='employes'|'contrats'|'conges'|'documents'|'departements'|'postes'|'types';

const EMP_STATUS: Record<string,{label:string;color:string}> = { active:{label:'Actif',color:'bg-green-100 text-green-800'}, inactive:{label:'Inactif',color:'bg-gray-100 text-gray-800'}, suspended:{label:'Suspendu',color:'bg-yellow-100 text-yellow-800'}, terminated:{label:'Terminé',color:'bg-red-100 text-red-800'} };
const LEAVE_TYPE: Record<string,string> = { annual:'Congé annuel', sick:'Maladie', maternity:'Maternité', unpaid:'Sans solde' };
const formatMoney=(v:number)=>(v||0).toLocaleString('fr-FR')+' FCFA';

export default function Index(p:Props){
  const contracts = p.contracts || [];
  const leaves = p.leaves || [];
  const documents = p.documents || [];
  const [tab,setTab]=useState<TabKey>((p.initialTab as TabKey)||'employes');
  useEffect(()=>{const u=new URL(window.location.href);u.searchParams.set('tab',tab);window.history.replaceState({},'',u.toString());},[tab]);
  const tabs=[
    {key:'employes' as TabKey,label:'Employés'},
    {key:'contrats' as TabKey,label:'Contrats'},
    {key:'conges' as TabKey,label:'Congés'},
    {key:'documents' as TabKey,label:'Documents'},
    {key:'departements' as TabKey,label:'Départements'},
    {key:'postes' as TabKey,label:'Postes'},
    {key:'types' as TabKey,label:'Types'},
  ];
  return (
    <ErpLayout>
      <Head title="Ressources Humaines"/>
      <div className="py-8"><div className="mx-auto w-full max-w-screen-2xl px-4 sm:px-6 lg:px-8">
        <div className="mb-7"><h1 className="text-3xl font-bold tracking-tight text-slate-900">Ressources Humaines</h1>
        <p className="mt-2 max-w-3xl text-sm text-slate-600 sm:text-base">Gérez les employés, les contrats, les congés et les documents de votre entreprise.</p></div>
        <TabBar tabs={tabs} activeKey={tab} onChange={setTab} ariaLabel="Navigation des ressources humaines" />
        <div className="rounded-b-2xl border border-t-0 border-slate-200 bg-white p-4 shadow-sm sm:p-6 lg:p-8">
          {tab==='employes'&&<EmployesTab {...p}/>}
          {tab==='contrats'&&<ContratsTab contracts={contracts} allEmployees={p.allEmployees} contractTypes={p.contractTypes} positions={p.positions} cnpsEmployeeRate={p.cnpsEmployeeRate}/>}
          {tab==='conges'&&<CongesTab leaves={leaves} allEmployees={p.allEmployees} leaveBalances={p.leaveBalances}/>}
          {tab==='documents'&&<DocumentsTab documents={documents} allEmployees={p.allEmployees}/>}
          {tab==='departements'&&<DepartementsTab data={p.departments}/>}
          {tab==='postes'&&<PostesTab data={p.positions} allDepartments={p.allDepartments}/>}
          {tab==='types'&&<TypesTab data={p.contractTypes}/>}
        </div>
      </div></div>
    </ErpLayout>
  );
}

/* ===== EMPLOYÉS ===== */
function EmployesTab({employees,stats,allDepartments}:any){
  const {canCreate,canEdit,canDelete}=useModulePermissions('hr');
  const [search,setSearch]=useState('');const [status,setStatus]=useState('');
  const [modal,setModal]=useState<null|{mode:'create'}|{mode:'edit';item:Employee}>(null);
  const [del,setDel]=useState<Employee|null>(null);
  const filtered=employees.filter((e:Employee)=>(!search||e.full_name.toLowerCase().includes(search.toLowerCase())||e.matricule.toLowerCase().includes(search.toLowerCase()))&&(!status||e.status===status));
  return (<div>
    <div className="grid grid-cols-1 gap-4 mb-4 sm:grid-cols-3">
      <SummaryCard label="Total" value={stats.total} icon={Users} />
      <SummaryCard label="Actifs" value={stats.active} icon={UserRoundCheck} valueClassName="text-emerald-700 dark:text-emerald-400" />
      <SummaryCard label="Inactifs" value={stats.inactive} icon={UserRoundX} valueClassName="text-gray-600 dark:text-gray-300" />
    </div>
    <div className="flex flex-wrap gap-3 mb-4 items-center">
      <input type="text" placeholder="Rechercher..." value={search} onChange={e=>setSearch(e.target.value)} className="rounded-md border-gray-300 text-sm max-w-xs"/>
      <select value={status} onChange={e=>setStatus(e.target.value)} className="rounded-md border-gray-300 text-sm"><option value="">Tous</option>{Object.entries(EMP_STATUS).map(([k,v])=><option key={k} value={k}>{v.label}</option>)}</select>
      {canCreate&&<button onClick={()=>setModal({mode:'create'})} className="ml-auto bg-indigo-600 hover:bg-indigo-700 text-white text-sm py-2 px-4 rounded-md">+ Nouvel employé</button>}
    </div>
    <div className="overflow-x-auto"><table className="w-full text-sm">
      <thead className="bg-gray-50 border-b"><tr>
        <th className="p-3 text-left text-xs text-gray-600 uppercase">Matricule</th><th className="p-3 text-left text-xs text-gray-600 uppercase">Employé</th>
        <th className="p-3 text-left text-xs text-gray-600 uppercase">Département</th><th className="p-3 text-left text-xs text-gray-600 uppercase">Poste</th>
        <th className="p-3 text-center text-xs text-gray-600 uppercase">Statut</th><th className="p-3 text-right text-xs text-gray-600 uppercase">Actions</th></tr></thead>
      <tbody className="divide-y">{filtered.length===0?<tr><td colSpan={6} className="p-8 text-center text-gray-500">Aucun employé.</td></tr>:filtered.map((e:Employee)=>{const c=EMP_STATUS[e.status]||EMP_STATUS.inactive;return(
        <tr key={e.id} className="hover:bg-gray-50">
          <td className="p-3 font-mono text-xs">{e.matricule}</td><td className="p-3 font-medium">{e.full_name}</td>
          <td className="p-3 text-xs">{e.department?.name||'—'}</td><td className="p-3 text-xs">{e.position?.name||'—'}</td>
          <td className="p-3 text-center"><span className={'px-2 py-1 rounded-full text-xs font-semibold '+c.color}>{c.label}</span></td>
          <td className="p-3 text-right">
            <Link href={route('hr.employees.show',e.id)} className="text-indigo-600 hover:underline text-xs mr-2">Voir</Link>
            {canEdit&&<button onClick={()=>setModal({mode:'edit',item:e})} className="text-blue-600 hover:underline text-xs mr-2">Modifier</button>}
            {canDelete&&<button onClick={()=>setDel(e)} className="text-red-600 hover:underline text-xs">Supprimer</button>}
          </td></tr>);})}
      </tbody></table></div>
    {modal&&<EmployeeModal mode={modal.mode} item={modal.mode==='edit'?modal.item:undefined} departments={allDepartments} onClose={()=>setModal(null)}/>}
    {del&&<ConfirmDelete label={del.full_name} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('hr.employees.destroy',del.id))}/>}
  </div>);
}

/* ===== CONTRATS (CRUD) ===== */
function ContratsTab({contracts = [],allEmployees,contractTypes,positions,cnpsEmployeeRate}:{contracts?:Contract[];allEmployees:AllEmployee[];contractTypes:ContractType[];positions:Position[];cnpsEmployeeRate:number}){
  const {canCreate,canEdit,canDelete}=useModulePermissions('hr');
  const [modal,setModal]=useState<null|{mode:'create'}|{mode:'edit';item:Contract}>(null);
  const [del,setDel]=useState<Contract|null>(null);
  return (<div>
    <div className="flex justify-end mb-4">{canCreate&&<button onClick={()=>setModal({mode:'create'})} className="bg-indigo-600 hover:bg-indigo-700 text-white text-sm py-2 px-4 rounded-md">+ Contrat</button>}</div>
    <div className="overflow-x-auto"><table className="w-full text-sm">
      <thead className="bg-gray-50 border-b"><tr>
        <th className="p-3 text-left text-xs text-gray-600 uppercase">N°</th><th className="p-3 text-left text-xs text-gray-600 uppercase">Employé</th>
        <th className="p-3 text-left text-xs text-gray-600 uppercase">Type</th><th className="p-3 text-left text-xs text-gray-600 uppercase">Début</th>
        <th className="p-3 text-left text-xs text-gray-600 uppercase">Fin</th>
        <th className="p-3 text-right text-xs text-gray-600 uppercase">Catégoriel</th>
        <th className="p-3 text-right text-xs text-gray-600 uppercase">Sursalaire</th>
        <th className="p-3 text-right text-xs text-gray-600 uppercase">Salaire base</th>
        <th className="p-3 text-right text-xs text-gray-600 uppercase">Salaire net contractuel</th>
        <th className="p-3 text-center text-xs text-gray-600 uppercase">Cotisations</th>
        <th className="p-3 text-center text-xs text-gray-600 uppercase">Statut</th><th className="p-3 text-right text-xs text-gray-600 uppercase">Actions</th></tr></thead>
      <tbody className="divide-y">{contracts.length===0?<tr><td colSpan={12} className="p-8 text-center text-gray-500">Aucun contrat.</td></tr>:contracts.map(c=>(
        <tr key={c.id} className="hover:bg-gray-50">
          <td className="p-3 font-mono text-xs">{c.contract_number||'—'}</td><td className="p-3 font-medium">{c.employee.full_name}</td>
          <td className="p-3 text-xs">{c.contract_type}</td><td className="p-3 text-xs">{new Date(c.start_date).toLocaleDateString('fr-FR')}</td>
          <td className="p-3 text-xs">{c.end_date?new Date(c.end_date).toLocaleDateString('fr-FR'):'CDI'}</td>
          <td className="p-3 text-right font-mono text-xs">{c.salaire_categoriel!=null?formatMoney(c.salaire_categoriel):'—'}</td>
          <td className="p-3 text-right font-mono text-xs">{c.sursalaire!=null?formatMoney(c.sursalaire):'—'}</td>
          <td className="p-3 text-right font-mono">{formatMoney(c.base_salary)}</td>
          <td className="p-3 text-right font-mono">{c.net_salary!=null?formatMoney(c.net_salary):'—'}</td>
          <td className="p-3 text-center">
            <div className="flex gap-1 justify-center">
              {c.has_cnps&&<span className="px-1.5 py-0.5 rounded text-xs font-semibold bg-blue-100 text-blue-800">CNPS</span>}
              {c.has_cmu&&<span className="px-1.5 py-0.5 rounded text-xs font-semibold bg-teal-100 text-teal-800">CMU</span>}
              {!c.has_cnps&&!c.has_cmu&&<span className="text-xs text-gray-400">—</span>}
            </div>
          </td>
          <td className="p-3 text-center"><span className={'px-2 py-1 rounded-full text-xs font-semibold '+(c.status==='active'?'bg-green-100 text-green-800':'bg-gray-100 text-gray-700')}>{c.status}</span></td>
          <td className="p-3 text-right">{canEdit&&<button onClick={()=>setModal({mode:'edit',item:c})} className="text-blue-600 hover:underline text-xs mr-3">Modifier</button>}
          {canDelete&&<button onClick={()=>setDel(c)} className="text-red-600 hover:underline text-xs">Supprimer</button>}</td>
        </tr>))}</tbody></table></div>
    {modal&&<ContractModal mode={modal.mode} item={modal.mode==='edit'?modal.item:undefined} allEmployees={allEmployees} positions={positions} contractTypes={contractTypes} cnpsEmployeeRate={cnpsEmployeeRate} onClose={()=>setModal(null)}/>}
    {del&&<ConfirmDelete label={'contrat '+del.employee.full_name} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('hr.contracts.destroy',del.id))}/>}
  </div>);
}

function ContractModal({mode,item,allEmployees,positions,contractTypes,cnpsEmployeeRate,onClose}:{mode:'create'|'edit';item?:Contract;allEmployees:AllEmployee[];positions:Position[];contractTypes:ContractType[];cnpsEmployeeRate:number;onClose:()=>void}){
  const [employeeId,setEmployeeId]=useState(item?.employee?.id!=null?String(item.employee.id):'');
  const [typeId,setTypeId]=useState(item?.contract_type_id!=null?String(item.contract_type_id):'');
  const [number,setNumber]=useState(item?.contract_number||'');
  const [start,setStart]=useState(item?.start_date||new Date().toISOString().slice(0,10));
  const [end,setEnd]=useState(item?.end_date||'');
  const [salary,setSalary]=useState(item?item.base_salary!=null?String(item.base_salary):'0':'0');
  const [netSalary,setNetSalary]=useState(item?.net_salary!=null?String(item.net_salary):'');
  const [categoriel,setCategoriel]=useState(item?.base_salary!=null?String(item.base_salary):'');
  const [sursalaire,setSursalaire]=useState(item?.sursalaire!=null?String(item.sursalaire):'0');
  const [maritalStatus,setMaritalStatus]=useState(item?.employee?.marital_status||'');
  const [dependentsCount,setDependentsCount]=useState(item?.employee?.dependents_count!=null?String(item.employee.dependents_count):'0');
  const [taxParts,setTaxParts]=useState(item?.employee?.tax_parts!=null?String(item.employee.tax_parts):'');
  const [positionId,setPositionId]=useState(item?.employee?.position_id!=null?String(item.employee.position_id):'');
  const [firstName,setFirstName]=useState(item?.employee?.first_name||'');
  const [lastName,setLastName]=useState(item?.employee?.last_name||'');
  const [sex,setSex]=useState(item?.employee?.sex||'');
  const [birthDate,setBirthDate]=useState(item?.employee?.birth_date||'');
  const [birthPlace,setBirthPlace]=useState(item?.employee?.birth_place||'');
  const [nationality,setNationality]=useState(item?.employee?.nationality||'');
  const [idCardNumber,setIdCardNumber]=useState(item?.employee?.id_card_number||'');
  const [cnpsNumber,setCnpsNumber]=useState(item?.employee?.cnps_number||'');
  const [phone,setPhone]=useState(item?.employee?.phone||'');
  const [email,setEmail]=useState(item?.employee?.email||'');
  const [address,setAddress]=useState(item?.employee?.address||'');
  const [hasCmu,setHasCmu]=useState(item?.has_cmu??false);
  const [hasCnps,setHasCnps]=useState(item?.has_cnps??true);

  // Prévisualisation CMU : 500 FCFA x (1 salarié + nombre de personnes à charge).
  // On compte de préférence les enfants réellement enregistrés (table employee_children) ;
  // à défaut, on retombe sur le compteur "dependents_count" de l'employé.
  const selectedEmployee = allEmployees.find(e=>String(e.id)===String(employeeId)) || item?.employee;
  const dependentsForCmu = selectedEmployee
    ? (selectedEmployee.children_count>0 ? selectedEmployee.children_count : selectedEmployee.dependents_count)
    : 0;
  const cmuEstimate = 500 * (1 + dependentsForCmu);

  const submit=(e:React.FormEvent)=>{e.preventDefault();
    const payload={employee_id:employeeId,contract_type_id:typeId||null,contract_number:number,start_date:start,end_date:end||null,
      base_salary:salary,net_salary:netSalary||null,salaire_categoriel:salary,sursalaire:sursalaire||'0',
      marital_status:maritalStatus||null,dependents_count:dependentsCount||'0',tax_parts:taxParts||null,
      position_id:positionId||null,first_name:firstName,last_name:lastName,sex:sex||null,birth_date:birthDate||null,
      birth_place:birthPlace||null,nationality:nationality||null,id_card_number:idCardNumber||null,
      cnps_number:cnpsNumber||null,phone:phone||null,email:email||null,address:address||null,
      has_cmu:hasCmu,has_cnps:hasCnps};
    const onSuccess=()=>{notifyPayrollDataUpdated();onClose();};
    if(mode==='create')router.post(route('hr.contracts.store'),payload,{onSuccess});
    else router.put(route('hr.contracts.update',item!.id),{...payload,employee_id:undefined},{onSuccess});};
  return (<ModalShell title={mode==='create'?' Contrat':' Contrat'} onClose={onClose}><form onSubmit={submit} className="space-y-3">
    <FormSections sections={[
      { title: 'Employé et période', description: 'Affectation et dates du contrat', content: (
        <div className="space-y-3">
          {mode==='create'&&<div><label className="block text-sm font-medium text-gray-700 mb-1">Employé *</label>
            <select value={employeeId} onChange={e=>{
              const id=e.target.value;
              setEmployeeId(id);
              const employee=allEmployees.find(emp=>String(emp.id)===id);
              if(employee){
                setMaritalStatus(employee.marital_status||'');
                setDependentsCount(String(employee.dependents_count||0));
                setTaxParts(employee.tax_parts!=null?String(employee.tax_parts):'');
                setPositionId(employee.position_id!=null?String(employee.position_id):'');
                setFirstName(employee.first_name||'');setLastName(employee.last_name||'');setSex(employee.sex||'');
                setBirthDate(employee.birth_date||'');setBirthPlace(employee.birth_place||'');setNationality(employee.nationality||'');
                setIdCardNumber(employee.id_card_number||'');setCnpsNumber(employee.cnps_number||'');
                setPhone(employee.phone||'');setEmail(employee.email||'');setAddress(employee.address||'');
              }
            }} className="w-full rounded-md border-gray-300 text-sm" required>
              <option value="">—</option>{allEmployees.map((e)=><option key={e.id} value={e.id}>{e.matricule} - {e.full_name}</option>)}</select></div>}
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Type</label>
            <select value={typeId} onChange={e=>setTypeId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm">
              <option value="">—</option>{contractTypes.map((t)=><option key={t.id} value={t.id}>{t.name}</option>)}</select></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Poste de l'employé</label>
            <select value={positionId} onChange={e=>setPositionId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm">
              <option value="">— Aucun poste —</option>{positions.map((position)=><option key={position.id} value={position.id}>{position.name}</option>)}</select></div>
          <Input label="N° contrat" value={number} onChange={setNumber}/>
          <div className="grid grid-cols-2 gap-3">
            <div><label className="block text-sm font-medium text-gray-700 mb-1">Début *</label><input type="date" value={start} onChange={e=>setStart(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></div>
            <div><label className="block text-sm font-medium text-gray-700 mb-1">Fin</label><input type="date" value={end} onChange={e=>setEnd(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></div>
          </div>
        </div>
      ) },
      { title: 'Informations personnelles', description: 'Identité et coordonnées de l’employé', content: (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Nom *</label><input value={lastName} onChange={e=>setLastName(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Prénom *</label><input value={firstName} onChange={e=>setFirstName(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Sexe</label><select value={sex} onChange={e=>setSex(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"><option value="">—</option><option value="M">Masculin</option><option value="F">Féminin</option></select></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Date de naissance</label><input type="date" value={birthDate} onChange={e=>setBirthDate(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Lieu de naissance</label><input value={birthPlace} onChange={e=>setBirthPlace(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Nationalité</label><input value={nationality} onChange={e=>setNationality(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">N° pièce d’identité</label><input value={idCardNumber} onChange={e=>setIdCardNumber(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">N° CNPS</label><input value={cnpsNumber} onChange={e=>setCnpsNumber(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Téléphone</label><input value={phone} onChange={e=>setPhone(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Email</label><input type="email" value={email} onChange={e=>setEmail(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></div>
          <div className="sm:col-span-2"><label className="block text-sm font-medium text-gray-700 mb-1">Adresse</label><textarea value={address} onChange={e=>setAddress(e.target.value)} rows={2} className="w-full rounded-md border-gray-300 text-sm"/></div>
        </div>
      ) },
      { title: 'Rémunération et cotisations', description: 'Salaire contractuel et cotisations applicables', content: (
        <div className="space-y-3">
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Salaire de base (total) *</label><input type="number" min="0" value={salary} onChange={e=>{setSalary(e.target.value);setCategoriel(e.target.value)}} className="w-full rounded-md border-gray-300 text-sm" required/></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Salaire net contractuel (FCFA)</label><input type="number" min="0" step="1" value={netSalary} onChange={e=>setNetSalary(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" placeholder="Montant net convenu"/><p className="mt-1 text-xs text-gray-500">Montant prévu au contrat ; le net du bulletin reste calculé selon les règles de paie.</p></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Salaire catégoriel</label><input type="number" min="0" value={categoriel} readOnly className="w-full rounded-md border-gray-200 bg-gray-50 text-sm text-gray-600"/></div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Sursalaire</label>
            <input type="number" min="0" step="1" value={sursalaire} onChange={e=>setSursalaire(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" placeholder="Montant complémentaire"/>
          </div>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Situation matrimoniale</label>
              <select value={maritalStatus} onChange={e=>setMaritalStatus(e.target.value)} className="w-full rounded-md border-gray-300 text-sm">
                <option value="">—</option><option value="single">Célibataire</option><option value="married">Marié(e)</option><option value="divorced">Divorcé(e)</option><option value="widowed">Veuf(ve)</option>
              </select>
            </div>
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Nombre d'enfants</label>
              <input type="number" min="0" value={dependentsCount} onChange={e=>setDependentsCount(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/>
            </div>
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Nombre de parts fiscales</label>
              <input type="number" min="0" max="20" step="0.5" value={taxParts} onChange={e=>setTaxParts(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" placeholder="Ex. 2"/>
            </div>
          </div>
          <div className="border-t pt-3 space-y-2">
            <label className="flex items-center gap-2 text-sm text-gray-700">
              <input type="checkbox" checked={hasCnps} onChange={e=>setHasCnps(e.target.checked)} className="rounded border-gray-300"/>
              Cotisation CNPS
              <span className="text-xs text-gray-500 ml-1">(Taux salarié actuel : {cnpsEmployeeRate}%)</span>
            </label>
            <label className="flex items-center gap-2 text-sm text-gray-700">
              <input type="checkbox" checked={hasCmu} onChange={e=>setHasCmu(e.target.checked)} className="rounded border-gray-300"/>
              Couverture Maladie Universelle (CMU)
            </label>
            {hasCmu&&(
              <p className="text-xs text-teal-700 bg-teal-50 border border-teal-200 rounded-md px-2 py-1.5">
                Estimation CMU : 500 FCFA × (1 + {dependentsForCmu} personne(s) à charge) = <strong>{formatMoney(cmuEstimate)}</strong> / mois
              </p>
            )}
          </div>
        </div>
      ) },
    ]}/>
    <ModalFooter onClose={onClose}/></form></ModalShell>);
}

/* ===== CONGÉS (workflow) ===== */
function CongesTab({leaves = [],allEmployees,leaveBalances = []}:{leaves?:Leave[];allEmployees:any[];leaveBalances?:LeaveBalance[]}){
  const {canCreate,canEdit,canDelete}=useModulePermissions('hr');
  const [modal,setModal]=useState(false);
  const [del,setDel]=useState<Leave|null>(null);
  return (<div>
    {leaveBalances.length>0&&<div className="mb-6">
      <h3 className="text-sm font-semibold text-gray-700 mb-2"> Solde de congés acquis (cumul par employé)</h3>
      <div className="overflow-x-auto border rounded-md"><table className="w-full text-sm">
        <thead className="bg-gray-50 border-b"><tr>
          <th className="p-3 text-left text-xs text-gray-600 uppercase">Employé</th>
          <th className="p-3 text-center text-xs text-gray-600 uppercase">Solde acquis</th>
          <th className="p-3 text-center text-xs text-gray-600 uppercase">Statut</th></tr></thead>
        <tbody className="divide-y">{leaveBalances.map(b=>(
          <tr key={b.id} className="hover:bg-gray-50">
            <td className="p-3 font-medium">{b.full_name}<span className="text-gray-400 ml-1 font-mono text-xs">({b.matricule})</span></td>
            <td className="p-3 text-center font-mono">{b.balance.toLocaleString('fr-FR',{maximumFractionDigits:1})} j</td>
            <td className="p-3 text-center">
              {b.threshold_reached
                ? <span className="px-2 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800"> ≥ 30 j — à planifier</span>
                : <span className="px-2 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">Normal</span>}
            </td>
          </tr>))}</tbody></table></div>
    </div>}
    <div className="flex justify-end mb-4">{canCreate&&<button onClick={()=>setModal(true)} className="bg-indigo-600 hover:bg-indigo-700 text-white text-sm py-2 px-4 rounded-md">+ Demande de congé</button>}</div>
    <div className="overflow-x-auto"><table className="w-full text-sm">
      <thead className="bg-gray-50 border-b"><tr>
        <th className="p-3 text-left text-xs text-gray-600 uppercase">Employé</th><th className="p-3 text-left text-xs text-gray-600 uppercase">Type</th>
        <th className="p-3 text-left text-xs text-gray-600 uppercase">Du</th><th className="p-3 text-left text-xs text-gray-600 uppercase">Au</th>
        <th className="p-3 text-center text-xs text-gray-600 uppercase">Jours</th><th className="p-3 text-center text-xs text-gray-600 uppercase">Statut</th>
        <th className="p-3 text-right text-xs text-gray-600 uppercase">Actions</th></tr></thead>
      <tbody className="divide-y">{leaves.length===0?<tr><td colSpan={7} className="p-8 text-center text-gray-500">Aucune demande.</td></tr>:leaves.map(l=>(
        <tr key={l.id} className="hover:bg-gray-50">
          <td className="p-3 font-medium">{l.employee.full_name}</td><td className="p-3 text-xs">{LEAVE_TYPE[l.leave_type]||l.leave_type}</td>
          <td className="p-3 text-xs">{new Date(l.start_date).toLocaleDateString('fr-FR')}</td><td className="p-3 text-xs">{new Date(l.end_date).toLocaleDateString('fr-FR')}</td>
          <td className="p-3 text-center">{l.days_count}</td>
          <td className="p-3 text-center"><span className={'px-2 py-1 rounded-full text-xs font-semibold '+(l.status==='approved'?'bg-green-100 text-green-800':l.status==='rejected'?'bg-red-100 text-red-800':'bg-yellow-100 text-yellow-800')}>{l.status==='approved'?'Approuvé':l.status==='rejected'?'Rejeté':'En attente'}</span></td>
          <td className="p-3 text-right">
            {canEdit&&l.status==='pending'&&<>
              <button onClick={()=>router.post(route('hr.leaves.approve',l.id))} className="text-green-600 hover:underline text-xs mr-2">Valider</button>
              <button onClick={()=>router.post(route('hr.leaves.reject',l.id))} className="text-red-600 hover:underline text-xs mr-2">Refuser</button>
            </>}
            {canDelete&&<button onClick={()=>setDel(l)} className="text-red-600 hover:underline text-xs">Supprimer</button>}
          </td></tr>))}</tbody></table></div>
    {modal&&<LeaveModal allEmployees={allEmployees} onClose={()=>setModal(false)}/>}
    {del&&<ConfirmDelete label={'congé '+del.employee.full_name} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('hr.leaves.destroy',del.id))}/>}
  </div>);
}

function LeaveModal({allEmployees,onClose}:{allEmployees:any[];onClose:()=>void}){
  const [employeeId,setEmployeeId]=useState('');
  const [type,setType]=useState('annual');
  const [start,setStart]=useState(new Date().toISOString().slice(0,10));
  const [end,setEnd]=useState(new Date().toISOString().slice(0,10));
  const [reason,setReason]=useState('');
  const submit=(e:React.FormEvent)=>{e.preventDefault();
    router.post(route('hr.leaves.store'),{employee_id:employeeId,leave_type:type,start_date:start,end_date:end,reason},{onSuccess:onClose});};
  return (<ModalShell title=" Demande de congé" onClose={onClose}><form onSubmit={submit} className="space-y-3">
    <FormSections sections={[
      { title: 'Employé et type de congé', content: (
        <div className="space-y-3">
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Employé *</label>
            <select value={employeeId} onChange={e=>setEmployeeId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required>
              <option value="">—</option>{allEmployees.map((e:any)=><option key={e.id} value={e.id}>{e.matricule} - {e.full_name}</option>)}</select></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Type</label>
            <select value={type} onChange={e=>setType(e.target.value)} className="w-full rounded-md border-gray-300 text-sm">
              {Object.entries(LEAVE_TYPE).map(([k,v])=><option key={k} value={k}>{v}</option>)}</select></div>
        </div>
      ) },
      { title: 'Dates et motif', content: (
        <div className="space-y-3">
          <div className="grid grid-cols-2 gap-3">
            <div><label className="block text-sm font-medium text-gray-700 mb-1">Début *</label><input type="date" value={start} onChange={e=>setStart(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></div>
            <div><label className="block text-sm font-medium text-gray-700 mb-1">Fin *</label><input type="date" value={end} onChange={e=>setEnd(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></div>
          </div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Motif</label><textarea value={reason} onChange={e=>setReason(e.target.value)} rows={2} className="w-full rounded-md border-gray-300 text-sm"/></div>
        </div>
      ) },
    ]}/>
    <ModalFooter onClose={onClose}/></form></ModalShell>);
}

/* ===== DOCUMENTS (upload) ===== */
function DocumentsTab({documents = [],allEmployees}:{documents?:Doc[];allEmployees:any[]}){
  const {canCreate,canDelete}=useModulePermissions('hr');
  const [modal,setModal]=useState(false);
  const [del,setDel]=useState<Doc|null>(null);
  const [search,setSearch]=useState('');
  const [typeFilter,setTypeFilter]=useState('');
  const documentTypes=Array.from(new Set(documents.map(document=>document.document_type))).sort((a,b)=>a.localeCompare(b,'fr'));
  const query=search.trim().toLocaleLowerCase('fr');
  const filteredDocuments=documents.filter(document=>{
    const matchesSearch=!query||[
      document.employee.full_name,
      document.employee.matricule,
      document.document_type,
      document.name,
    ].some(value=>value.toLocaleLowerCase('fr').includes(query));
    return matchesSearch&&(!typeFilter||document.document_type===typeFilter);
  });
  const canAddDocument=allEmployees.length>0;

  return (<div className="space-y-6">
    <div className="flex flex-col gap-5 xl:flex-row xl:items-end xl:justify-between">
      <div className="flex items-start gap-4">
        <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#1a3a6a]">
          <FileText aria-hidden="true" className="h-6 w-6"/>
        </span>
        <div>
          <h2 className="text-xl font-bold tracking-tight text-slate-900">Documents du personnel</h2>
          <p className="mt-1 max-w-2xl text-sm leading-6 text-slate-600">Retrouvez les pièces administratives de vos employés et suivez leurs dates d’expiration.</p>
          <span className="mt-3 inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700" aria-live="polite">
            {documents.length} document{documents.length===1?'':'s'}
          </span>
        </div>
      </div>

      {documents.length>0&&<div className="flex flex-col gap-3 sm:flex-row sm:items-center">
        <label className="relative block min-w-0 flex-1 sm:min-w-64">
          <span className="sr-only">Rechercher un document</span>
          <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"/>
          <input
            type="search"
            value={search}
            onChange={event=>setSearch(event.target.value)}
            placeholder="Employé, type ou nom..."
            className="w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-9 pr-3 text-sm text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-[#1a3a6a] focus:outline-none focus:ring-2 focus:ring-blue-100"
          />
        </label>
        <label className="block">
          <span className="sr-only">Filtrer par type de document</span>
          <select
            value={typeFilter}
            onChange={event=>setTypeFilter(event.target.value)}
            className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 shadow-sm focus:border-[#1a3a6a] focus:outline-none focus:ring-2 focus:ring-blue-100 sm:w-48"
          >
            <option value="">Tous les types</option>
            {documentTypes.map(type=><option key={type} value={type}>{type}</option>)}
          </select>
        </label>
        {canCreate&&<button
          type="button"
          onClick={()=>setModal(true)}
          disabled={!canAddDocument}
          title={canAddDocument?'Ajouter un document':'Ajoutez d’abord un employé actif'}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-[#1a3a6a] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#142d52] focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
        >
          <Plus aria-hidden="true" className="h-4 w-4"/>
          Ajouter un document
        </button>}
      </div>}
    </div>

    {documents.length===0?(
      <div className="rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50 px-5 py-12 text-center sm:px-8">
        <span className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-white text-[#1a3a6a] shadow-sm ring-1 ring-slate-200">
          <FileText aria-hidden="true" className="h-7 w-7"/>
        </span>
        <h3 className="mt-4 text-lg font-semibold text-slate-900">Aucun document pour le moment</h3>
        <p className="mx-auto mt-2 max-w-lg text-sm leading-6 text-slate-600">
          {canAddDocument
            ? 'Ajoutez une pièce administrative pour la retrouver ici et suivre sa date d’expiration.'
            : 'Ajoutez d’abord un employé actif pour pouvoir lui associer un document.'}
        </p>
        {canAddDocument&&canCreate&&<button
          type="button"
          onClick={()=>setModal(true)}
          className="mt-5 inline-flex items-center gap-2 rounded-lg bg-[#1a3a6a] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#142d52] focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-2"
        >
          <Plus aria-hidden="true" className="h-4 w-4"/>
          Ajouter le premier document
        </button>}
      </div>
    ):filteredDocuments.length===0?(
      <div className="rounded-2xl border border-slate-200 bg-slate-50 px-5 py-10 text-center sm:px-8">
        <Search aria-hidden="true" className="mx-auto h-8 w-8 text-slate-400"/>
        <h3 className="mt-3 text-base font-semibold text-slate-900">Aucun résultat</h3>
        <p className="mt-1 text-sm text-slate-600">Aucun document ne correspond à cette recherche ou à ce type.</p>
        <button
          type="button"
          onClick={()=>{setSearch('');setTypeFilter('');}}
          className="mt-4 inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-slate-300 focus:ring-offset-2"
        >
          <RotateCcw aria-hidden="true" className="h-4 w-4"/>
          Effacer les filtres
        </button>
      </div>
    ):(
      <div className="overflow-hidden rounded-xl border border-slate-200">
        <div className="overflow-x-auto">
          <table className="w-full min-w-[760px] text-sm">
            <thead className="border-b border-slate-200 bg-slate-50">
              <tr>
                <th scope="col" className="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employé</th>
                <th scope="col" className="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                <th scope="col" className="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Nom du document</th>
                <th scope="col" className="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Expiration</th>
                <th scope="col" className="px-5 py-3.5 text-center text-xs font-semibold uppercase tracking-wider text-slate-600">Fichier</th>
                <th scope="col" className="px-5 py-3.5 text-right text-xs font-semibold uppercase tracking-wider text-slate-600">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 bg-white">
              {filteredDocuments.map(document=>(
                <tr key={document.id} className="transition-colors hover:bg-slate-50">
                  <td className="px-5 py-4">
                    <span className="block font-semibold text-slate-900">{document.employee.full_name}</span>
                    <span className="mt-0.5 block text-xs text-slate-500">{document.employee.matricule}</span>
                  </td>
                  <td className="px-5 py-4">
                    <span className="inline-flex rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-[#1a3a6a]">{document.document_type}</span>
                  </td>
                  <td className="px-5 py-4 font-medium text-slate-800">{document.name}</td>
                  <td className="px-5 py-4 text-slate-600">
                    {document.expires_at?(
                      <span className="inline-flex items-center gap-2">
                        <CalendarDays aria-hidden="true" className="h-4 w-4 text-slate-400"/>
                        {new Date(document.expires_at).toLocaleDateString('fr-FR')}
                      </span>
                    ):'—'}
                  </td>
                  <td className="px-5 py-4 text-center">
                    {document.file_url?(
                      <a href={document.file_url} target="_blank" rel="noopener noreferrer" aria-label={`Télécharger ${document.name}`} className="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-[#1a3a6a] transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-300">
                        <Download aria-hidden="true" className="h-4 w-4"/>
                        Télécharger
                      </a>
                    ):<span className="text-sm text-slate-400">Aucun fichier</span>}
                  </td>
                  <td className="px-5 py-4 text-right">
                    {canDelete&&<button type="button" onClick={()=>setDel(document)} aria-label={`Supprimer ${document.name}`} className="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-rose-700 transition hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-rose-300">
                      <Trash2 aria-hidden="true" className="h-4 w-4"/>
                      Supprimer
                    </button>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <div className="border-t border-slate-200 bg-white px-5 py-3 text-sm text-slate-500" aria-live="polite">
          {filteredDocuments.length} résultat{filteredDocuments.length===1?'':'s'}
        </div>
      </div>
    )}

    {modal&&<DocumentModal allEmployees={allEmployees} onClose={()=>setModal(false)}/>}
    {del&&<ConfirmDelete label={del.name} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('hr.documents.destroy',del.id))}/>}
  </div>);
}

function DocumentModal({allEmployees,onClose}:{allEmployees:any[];onClose:()=>void}){
  const [employeeId,setEmployeeId]=useState('');
  const [type,setType]=useState('CNI');
  const [name,setName]=useState('');
  const [expires,setExpires]=useState('');
  const [file,setFile]=useState<File|null>(null);
  const submit=(e:React.FormEvent)=>{e.preventDefault();
    const fd=new FormData();
    fd.append('employee_id',employeeId);fd.append('document_type',type);fd.append('name',name||type);
    if(expires)fd.append('expires_at',expires);
    if(file)fd.append('file',file);
    router.post(route('hr.documents.store'),fd,{onSuccess:onClose});};
  return (<ModalShell title=" Ajouter un document" onClose={onClose}><form onSubmit={submit} className="space-y-3">
    <FormSections sections={[
      { title: 'Employé et document', content: (
        <div className="space-y-3">
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Employé *</label>
            <select value={employeeId} onChange={e=>setEmployeeId(e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required>
              <option value="">—</option>{allEmployees.map((e:any)=><option key={e.id} value={e.id}>{e.matricule} - {e.full_name}</option>)}</select></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Type</label>
            <select value={type} onChange={e=>setType(e.target.value)} className="w-full rounded-md border-gray-300 text-sm">
              <option>CNI</option><option>CV</option><option>Diplôme</option><option>Contrat</option><option>Certificat médical</option><option>Autre</option></select></div>
          <Input label="Nom du document" value={name} onChange={setName}/>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Date d'expiration</label><input type="date" value={expires} onChange={e=>setExpires(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"/></div>
          <div><label className="block text-sm font-medium text-gray-700 mb-1">Fichier (PDF, image)</label><input type="file" onChange={e=>setFile(e.target.files?.[0]||null)} className="w-full text-sm"/></div>
        </div>
      ) },
    ]}/>
    <ModalFooter onClose={onClose}/></form></ModalShell>);
}

/* ===== RÉFÉRENTIELS (identiques à avant) ===== */
function DepartementsTab({data}:{data:Department[]}){
  const {canCreate,canEdit,canDelete}=useModulePermissions('hr');
  const [modal,setModal]=useState<null|{mode:'create'}|{mode:'edit';item:Department}>(null);
  const [del,setDel]=useState<Department|null>(null);
  return (<div>
    <div className="flex justify-end mb-4">{canCreate&&<button onClick={()=>setModal({mode:'create'})} className="bg-indigo-600 hover:bg-indigo-700 text-white text-sm py-2 px-4 rounded-md">+ Ajouter</button>}</div>
    <table className="w-full text-sm"><thead className="bg-gray-50 border-b"><tr>
      <th className="p-3 text-left text-xs text-gray-600 uppercase">Code</th><th className="p-3 text-left text-xs text-gray-600 uppercase">Nom</th>
      <th className="p-3 text-center text-xs text-gray-600 uppercase">Postes</th><th className="p-3 text-center text-xs text-gray-600 uppercase">Employés</th>
      <th className="p-3 text-right text-xs text-gray-600 uppercase">Actions</th></tr></thead>
      <tbody className="divide-y">{data.map(d=>(<tr key={d.id} className="hover:bg-gray-50">
        <td className="p-3 font-mono text-xs">{d.code}</td><td className="p-3 font-medium">{d.name}</td>
        <td className="p-3 text-center">{d.positions_count}</td><td className="p-3 text-center">{d.employees_count}</td>
        <td className="p-3 text-right">{canEdit&&<button onClick={()=>setModal({mode:'edit',item:d})} className="text-blue-600 hover:underline text-xs mr-3">Modifier</button>}
        {canDelete&&<button onClick={()=>setDel(d)} className="text-red-600 hover:underline text-xs">Supprimer</button>}</td></tr>))}</tbody></table>
    {modal&&<DeptModal mode={modal.mode} item={modal.mode==='edit'?modal.item:undefined} onClose={()=>setModal(null)}/>}
    {del&&<ConfirmDelete label={del.name} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('hr.referentials.departments.destroy',del.id))}/>}
  </div>);
}
function PostesTab({data,allDepartments}:{data:Position[];allDepartments:any[]}){
  const {canCreate,canEdit,canDelete}=useModulePermissions('hr');
  const [modal,setModal]=useState<null|{mode:'create'}|{mode:'edit';item:Position}>(null);
  const [del,setDel]=useState<Position|null>(null);
  const [expanded,setExpanded]=useState<number|null>(null);
  return (<div>
    <div className="flex justify-end mb-4">{canCreate&&<button onClick={()=>setModal({mode:'create'})} className="bg-indigo-600 hover:bg-indigo-700 text-white text-sm py-2 px-4 rounded-md">+ Ajouter</button>}</div>
    <table className="w-full text-sm"><thead className="bg-gray-50 border-b"><tr>
      <th className="p-3 text-left text-xs text-gray-600 uppercase">Code</th><th className="p-3 text-left text-xs text-gray-600 uppercase">Nom</th>
      <th className="p-3 text-left text-xs text-gray-600 uppercase">Département</th><th className="p-3 text-center text-xs text-gray-600 uppercase">Employés</th>
      <th className="p-3 text-right text-xs text-gray-600 uppercase">Actions</th></tr></thead>
      <tbody className="divide-y">{data.map(p=>(<Fragment key={p.id}>
        <tr className="hover:bg-gray-50">
          <td className="p-3 font-mono text-xs">{p.code}</td><td className="p-3 font-medium">{p.name}</td>
          <td className="p-3 text-xs">{p.department?.name||'—'}</td>
          <td className="p-3 text-center">
            <button onClick={()=>setExpanded(expanded===p.id?null:p.id)} className="text-indigo-600 hover:underline text-xs" disabled={p.employees_count===0}>
              {p.employees_count} {p.employees_count>0&&(expanded===p.id?'▲':'▼')}
            </button>
          </td>
          <td className="p-3 text-right">{canEdit&&<button onClick={()=>setModal({mode:'edit',item:p})} className="text-blue-600 hover:underline text-xs mr-3">Modifier</button>}
          {canDelete&&<button onClick={()=>setDel(p)} className="text-red-600 hover:underline text-xs">Supprimer</button>}</td></tr>
        {expanded===p.id&&p.employees_count>0&&(<tr key={p.id+'-detail'} className="bg-gray-50">
          <td colSpan={5} className="p-3">
            <ul className="flex flex-wrap gap-x-6 gap-y-1">
              {p.employees.map(e=>(<li key={e.id} className="text-xs">
                <Link href={route('hr.employees.show',e.id)} className="text-indigo-600 hover:underline">{e.full_name}</Link>
                <span className="text-gray-400 ml-1 font-mono">({e.matricule})</span>
              </li>))}
            </ul>
          </td></tr>)}
      </Fragment>))}</tbody></table>
    {modal&&<PosteModal mode={modal.mode} item={modal.mode==='edit'?modal.item:undefined} allDepartments={allDepartments} onClose={()=>setModal(null)}/>}
    {del&&<ConfirmDelete label={del.name} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('hr.referentials.positions.destroy',del.id))}/>}
  </div>);
}
function TypesTab({data}:{data:ContractType[]}){
  const {canCreate,canEdit,canDelete}=useModulePermissions('hr');
  const [modal,setModal]=useState<null|{mode:'create'}|{mode:'edit';item:ContractType}>(null);
  const [del,setDel]=useState<ContractType|null>(null);
  return (<div>
    <div className="flex justify-end mb-4">{canCreate&&<button onClick={()=>setModal({mode:'create'})} className="bg-indigo-600 hover:bg-indigo-700 text-white text-sm py-2 px-4 rounded-md">+ Ajouter</button>}</div>
    <table className="w-full text-sm"><thead className="bg-gray-50 border-b"><tr>
      <th className="p-3 text-left text-xs text-gray-600 uppercase">Code</th><th className="p-3 text-left text-xs text-gray-600 uppercase">Nom</th>
      <th className="p-3 text-right text-xs text-gray-600 uppercase">Actions</th></tr></thead>
      <tbody className="divide-y">{data.map(c=>(<tr key={c.id} className="hover:bg-gray-50">
        <td className="p-3 font-mono text-xs">{c.code}</td><td className="p-3 font-medium">{c.name}</td>
        <td className="p-3 text-right">{canEdit&&<button onClick={()=>setModal({mode:'edit',item:c})} className="text-blue-600 hover:underline text-xs mr-3">Modifier</button>}
        {canDelete&&<button onClick={()=>setDel(c)} className="text-red-600 hover:underline text-xs">Supprimer</button>}</td></tr>))}</tbody></table>
    {modal&&<TypeModal mode={modal.mode} item={modal.mode==='edit'?modal.item:undefined} onClose={()=>setModal(null)}/>}
    {del&&<ConfirmDelete label={del.name} onClose={()=>setDel(null)} onConfirm={()=>router.delete(route('hr.referentials.contract-types.destroy',del.id))}/>}
  </div>);
}

/* ===== MODALS référentiels ===== */
function DeptModal({mode,item,onClose}:{mode:'create'|'edit';item?:Department;onClose:()=>void}){
  const [code,setCode]=useState(item?.code||'');const [name,setName]=useState(item?.name||'');
  const submit=(e:React.FormEvent)=>{e.preventDefault();const p={code,name};
    if(mode==='create')router.post(route('hr.referentials.departments.store'),p,{onSuccess:onClose});
    else router.put(route('hr.referentials.departments.update',item!.id),p,{onSuccess:onClose});};
  return (<ModalShell title={mode==='create'?' Département':' Département'} onClose={onClose}><form onSubmit={submit} className="space-y-3">
    <FormSections sections={[{title:'Informations du département',content:(
      <div className="space-y-3">
        <Input label="Code *" value={code} onChange={setCode} required/><Input label="Nom *" value={name} onChange={setName} required/>
      </div>
    )}]}/>
    <ModalFooter onClose={onClose}/></form></ModalShell>);
}
function PosteModal({mode,item,allDepartments,onClose}:{mode:'create'|'edit';item?:Position;allDepartments:any[];onClose:()=>void}){
  const [code,setCode]=useState(item?.code||'');const [name,setName]=useState(item?.name||'');const [dept,setDept]=useState(item?.department?.id||'');
  const submit=(e:React.FormEvent)=>{e.preventDefault();const p={code,name,department_id:dept||null};
    if(mode==='create')router.post(route('hr.referentials.positions.store'),p,{onSuccess:onClose});
    else router.put(route('hr.referentials.positions.update',item!.id),p,{onSuccess:onClose});};
  return (<ModalShell title={mode==='create'?' Poste':' Poste'} onClose={onClose}><form onSubmit={submit} className="space-y-3">
    <FormSections sections={[{title:'Informations du poste',content:(
      <div className="space-y-3">
        <Input label="Code *" value={code} onChange={setCode} required/><Input label="Nom *" value={name} onChange={setName} required/>
        <div><label className="block text-sm font-medium text-gray-700 mb-1">Département</label><select value={dept} onChange={e=>setDept(e.target.value)} className="w-full rounded-md border-gray-300 text-sm"><option value="">—</option>{allDepartments.map((d:any)=><option key={d.id} value={d.id}>{d.name}</option>)}</select></div>
      </div>
    )}]}/>
    <ModalFooter onClose={onClose}/></form></ModalShell>);
}
function TypeModal({mode,item,onClose}:{mode:'create'|'edit';item?:ContractType;onClose:()=>void}){
  const [code,setCode]=useState(item?.code||'');const [name,setName]=useState(item?.name||'');
  const submit=(e:React.FormEvent)=>{e.preventDefault();const p={code,name};
    if(mode==='create')router.post(route('hr.referentials.contract-types.store'),p,{onSuccess:onClose});
    else router.put(route('hr.referentials.contract-types.update',item!.id),p,{onSuccess:onClose});};
  return (<ModalShell title={mode==='create'?' Type':' Type'} onClose={onClose}><form onSubmit={submit} className="space-y-3">
    <FormSections sections={[{title:'Informations du type de contrat',content:(
      <div className="space-y-3"><Input label="Code *" value={code} onChange={setCode} required/><Input label="Nom *" value={name} onChange={setName} required/></div>
    )}]}/>
    <ModalFooter onClose={onClose}/></form></ModalShell>);
}
function EmployeeModal({mode,item,departments,onClose}:{mode:'create'|'edit';item?:Employee;departments:any[];onClose:()=>void}){
  const [form,setForm]=useState({first_name:item?.full_name.split(' ')[0]||'',last_name:item?.full_name.split(' ').slice(1).join(' ')||'',email:item?.email||'',phone:item?.phone||'',sex:item?.sex||'',hire_date:item?.hire_date||new Date().toISOString().slice(0,10),department_id:item?.department?.id||'',position_id:item?.position?.id||''});
  const submit=(e:React.FormEvent)=>{e.preventDefault();
    if(mode==='create')router.post(route('hr.employees.store'),form,{onSuccess:onClose});
    else router.put(route('hr.employees.update',item!.id),form,{onSuccess:()=>{notifyPayrollDataUpdated();onClose();}});};
  const set=(k:string,v:any)=>setForm(f=>({...f,[k]:v}));
  return (<ModalShell title="Employé" onClose={onClose}><form onSubmit={submit} className="space-y-4">
    <FormSections sections={[
      { title: 'Identité et contact', description: 'Informations personnelles et coordonnées', content: (
        <>
    <Input label="Prénom *" value={form.first_name} onChange={v=>set('first_name',v)} required/>
    <Input label="Nom *" value={form.last_name} onChange={v=>set('last_name',v)} required/>
    <Input label="Email" value={form.email} onChange={v=>set('email',v)}/>
    <Input label="Téléphone" value={form.phone} onChange={v=>set('phone',v)}/>
        </>
      ) },
      { title: 'Affectation', description: 'Date d’embauche et département', content: (
        <>
    <div><label className="block text-sm font-medium text-gray-700 mb-1">Embauche *</label><input type="date" value={form.hire_date} onChange={e=>set('hire_date',e.target.value)} className="w-full rounded-md border-gray-300 text-sm" required/></div>
    <div><label className="block text-sm font-medium text-gray-700 mb-1">Département</label><select value={form.department_id} onChange={e=>set('department_id',e.target.value)} className="w-full rounded-md border-gray-300 text-sm"><option value="">—</option>{departments.map((d:any)=><option key={d.id} value={d.id}>{d.name}</option>)}</select></div>
        </>
      ) },
    ]}/>
    <ModalFooter onClose={onClose}/></form></ModalShell>);
}

/* ===== GÉNÉRIQUES ===== */
function ModalShell({title,children,onClose}:{title:string;children:React.ReactNode;onClose:()=>void}){
  return (<div className="fixed inset-0 z-50 overflow-y-auto bg-gray-950/60 p-2 backdrop-blur-sm sm:p-4" onClick={onClose}>
    <div role="dialog" aria-modal="true" aria-label={title} className="min-h-[calc(100dvh-1rem)] w-full max-w-none rounded-2xl border border-gray-200 bg-white shadow-2xl dark:border-gray-700 dark:bg-gray-800 sm:min-h-[calc(100dvh-2rem)]" onClick={e=>e.stopPropagation()}>
      <div className="sticky top-0 z-10 border-b border-gray-200 bg-white px-6 py-5 dark:border-gray-700 dark:bg-gray-800"><h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">{title}</h2></div>
      <div className="p-6">{children}</div></div></div>);
}
function Input({label,value,onChange,required}:{label:string;value:string;onChange:(v:string)=>void;required?:boolean}){
  return (<div><label className="block text-sm font-medium text-gray-700 mb-1">{label}</label>
    <input type="text" value={value} onChange={e=>onChange(e.target.value)} required={required} className="w-full rounded-md border-gray-300 text-sm"/></div>);
}
function ModalFooter({onClose}:{onClose:()=>void}){
  return (<div className="flex justify-end gap-3 pt-2">
    <button type="button" onClick={onClose} className="min-h-[2.75rem] rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">Annuler</button>
    <button type="submit" className="min-h-[2.75rem] rounded-lg bg-brand-navy px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-navy-dark">Enregistrer</button></div>);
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
