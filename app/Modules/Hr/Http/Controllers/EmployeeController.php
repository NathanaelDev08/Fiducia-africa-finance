<?php

namespace App\Modules\Hr\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Hr\Models\ContractType;
use App\Modules\Hr\Models\Department;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeContract;
use App\Modules\Hr\Models\EmployeeDocument;
use App\Modules\Hr\Models\Leave;
use App\Modules\Hr\Models\Position;
use App\Modules\Payroll\Models\SocialContribution;
use App\Support\CustomFieldService;
use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class EmployeeController extends Controller
{
    public function __construct()
    {
        $this->middleware('module:hr');
    }

    protected function company(Request $request): Company
    {
        return $this->currentCompany($request);
    }

    private function rules(Company $company): array
    {
        return [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'sex' => 'nullable|in:M,F',
            'birth_date' => 'nullable|date',
            'birth_place' => 'nullable|string|max:255',
            'nationality' => 'nullable|string|max:100',
            'id_card_number' => 'nullable|string|max:100',
            'cnps_number' => 'nullable|string|max:100',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string',
            'marital_status' => 'nullable|in:single,married,divorced,widowed',
            'dependents_count' => 'nullable|integer|min:0',
            'tax_parts' => 'nullable|numeric|min:0|max:20',
            'spouse_name' => 'nullable|string|max:255',
            'spouse_profession' => 'nullable|string|max:255',
            'spouse_employer' => 'nullable|string|max:255',
            'hire_date' => 'required|date',
            'seniority_date' => 'nullable|date',
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('company_id', $company->id)],
            'position_id' => ['nullable', Rule::exists('positions', 'id')->where('company_id', $company->id)],
            'payment_method' => 'nullable|in:bank,cash,mobile_money',
            'bank_name' => 'nullable|string|max:255',
            'bank_account' => 'nullable|string|max:100',
            'mobile_money' => 'nullable|string|max:100',
            'status' => 'nullable|in:active,inactive,suspended,terminated',
        ];
    }

    private function mapEmployee(Employee $e): array
    {
        return [
            'id' => $e->id, 'matricule' => $e->matricule,
            'photo_path' => $e->photo_path,
            'photo_url' => Media::url($e->photo_path),
            'first_name' => $e->first_name, 'last_name' => $e->last_name,
            'full_name' => trim(($e->first_name ?? '') . ' ' . ($e->last_name ?? '')),
            'sex' => $e->sex, 'birth_date' => $e->birth_date?->toDateString(),
            'birth_place' => $e->birth_place, 'nationality' => $e->nationality,
            'id_card_number' => $e->id_card_number, 'cnps_number' => $e->cnps_number,
            'email' => $e->email, 'phone' => $e->phone, 'address' => $e->address,
            'position_id' => $e->position_id,
            'marital_status' => $e->marital_status, 'dependents_count' => (int) ($e->dependents_count ?? 0),
            'tax_parts' => $e->tax_parts !== null ? (float) $e->tax_parts : null,
            'spouse_name' => $e->spouse_name, 'spouse_profession' => $e->spouse_profession, 'spouse_employer' => $e->spouse_employer,
            'hire_date' => $e->hire_date?->toDateString(), 'seniority_date' => $e->seniority_date?->toDateString(),
            'department_id' => $e->department_id, 'position_id' => $e->position_id,
            'department' => $e->department, 'position' => $e->position,
            'payment_method' => $e->payment_method, 'bank_name' => $e->bank_name,
            'bank_account' => $e->bank_account, 'mobile_money' => $e->mobile_money,
            'custom_fields' => $e->custom_fields ?? [],
            'status' => $e->status,
        ];
    }

    private function references($company): array
    {
        return [
            'departments' => Department::where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'positions' => Position::where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'department_id']),
            'contractTypes' => ContractType::where('is_active', true)->get(['id', 'name', 'code']),
        ];
    }

    /* ===== FORMULAIRE CRÉATION ===== */
    public function create(Request $request)
    {
        $company = $this->company($request);
        return Inertia::render('Hr/Employees/Form', array_merge($this->references($company), [
            'employee' => null,
            'customFieldDefinitions' => app(CustomFieldService::class)->definitions($company->id, 'employee'),
        ]));
    }

    /* ===== FORMULAIRE ÉDITION ===== */
    public function edit(Request $request, Employee $employee)
    {
        if ($employee->company_id !== $this->company($request)->id) abort(403);
        $employee->load(['department', 'position']);
        $company = $this->company($request);
        return Inertia::render('Hr/Employees/Form', array_merge($this->references($company), [
            'employee' => $this->mapEmployee($employee),
            'customFieldDefinitions' => app(CustomFieldService::class)->definitions($company->id, 'employee'),
        ]));
    }

    /* ===== ENREGISTRER (CREATE) ===== */
    public function store(Request $request)
    {
        $company = $this->company($request);
        $data = $request->validate($this->rules($company));
        $data['custom_fields'] = app(CustomFieldService::class)->validateValues($request, $company->id, 'employee');

        $n = Employee::where('company_id', $company->id)->withTrashed()->count() + 1;
        $employee = Employee::create(array_merge($data, [
            'company_id' => $company->id,
            'matricule' => 'EMP-' . now()->format('Y') . '-' . str_pad($n, 4, '0', STR_PAD_LEFT),
            'status' => $data['status'] ?? 'active',
            'seniority_date' => $data['seniority_date'] ?? $data['hire_date'],
        ]));

        activity()->performedOn($employee)->causedBy(auth()->user())->log('Création employé');

        return redirect()->route('hr.index', ['tab' => 'employes'])
            ->with('success', "Employé {$employee->full_name} créé (Matricule: {$employee->matricule}).");
    }

    /* ===== METTRE À JOUR (UPDATE) ===== */
    public function update(Request $request, Employee $employee)
    {
        $company = $this->company($request);
        if ($employee->company_id !== $company->id) abort(403);
        $data = $request->validate($this->rules($company));
        if (! $request->exists('custom_fields')) {
            $request->merge(['custom_fields' => $employee->custom_fields ?? []]);
        }
        $data['custom_fields'] = app(CustomFieldService::class)->validateValues($request, $company->id, 'employee');
        $employee->update($data);

        activity()->performedOn($employee)->causedBy(auth()->user())
            ->withProperties(['changes' => $employee->getChanges()])->log('Mise à jour employé');

        return redirect()->route('hr.employees.show', $employee->id)
            ->with('success', "Employé {$employee->full_name} mis à jour.");
    }

    /* ===== PHOTO DE PROFIL ===== */
    public function storePhoto(Request $request, Employee $employee)
    {
        if ($employee->company_id !== $this->company($request)->id) abort(403);
        $request->validate([
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        if ($employee->photo_path && Media::disk()->exists($employee->photo_path)) {
            Media::disk()->delete($employee->photo_path);
        }

        $path = $request->file('photo')->store('employees/' . $employee->id, Media::diskName());
        $employee->update(['photo_path' => $path]);

        return back()->with('success', 'Photo mise à jour.');
    }

    /* ===== PAGE UNIFIÉE /hr ===== */
    public function hub(Request $request)
    {
        $company = $this->company($request);

        $employees = Employee::where('company_id', $company->id)
            ->with(['department', 'position'])->orderBy('last_name')->get()
            ->map(fn ($e) => [
                'id' => $e->id, 'matricule' => $e->matricule,
                'first_name' => $e->first_name, 'last_name' => $e->last_name,
                'full_name' => trim(($e->first_name ?? '') . ' ' . ($e->last_name ?? '')),
                'email' => $e->email, 'phone' => $e->phone, 'sex' => $e->sex,
                'hire_date' => $e->hire_date?->toDateString(), 'status' => $e->status,
                'department' => $e->department ? ['id' => $e->department->id, 'name' => $e->department->name] : null,
                'position' => $e->position ? ['id' => $e->position->id, 'name' => $e->position->name] : null,
            ]);

        $departments = Department::where('company_id', $company->id)
            ->withCount(['positions', 'employees'])->orderBy('code')->get()
            ->map(fn ($d) => ['id' => $d->id, 'code' => $d->code, 'name' => $d->name,
                'is_active' => (bool) ($d->is_active ?? true), 'positions_count' => $d->positions_count, 'employees_count' => $d->employees_count]);

        $positions = Position::where('company_id', $company->id)
            ->with(['department', 'employees' => fn ($q) => $q->select('id', 'position_id', 'first_name', 'last_name', 'matricule')->orderBy('last_name')])
            ->withCount('employees')->orderBy('code')->get()
            ->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name,
                'is_active' => (bool) ($p->is_active ?? true),
                'department' => $p->department ? ['id' => $p->department->id, 'name' => $p->department->name] : null,
                'employees_count' => $p->employees_count,
                'employees' => $p->employees->map(fn ($e) => [
                    'id' => $e->id, 'matricule' => $e->matricule,
                    'full_name' => trim(($e->first_name ?? '') . ' ' . ($e->last_name ?? '')),
                ]),
            ]);

        $contractTypes = ContractType::orderBy('code')->get()
            ->map(fn ($c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'is_active' => (bool) ($c->is_active ?? true)]);

        $contracts = EmployeeContract::where('company_id', $company->id)
            ->with(['employee' => fn ($q) => $q->withCount('children'), 'contractType'])->orderByDesc('start_date')->get()
            ->map(fn ($c) => ['id' => $c->id, 'contract_number' => $c->contract_number,
                'employee' => ['id' => $c->employee->id, 'first_name' => $c->employee->first_name, 'last_name' => $c->employee->last_name,
                    'full_name' => trim(($c->employee->first_name ?? '') . ' ' . ($c->employee->last_name ?? '')), 'matricule' => $c->employee->matricule,
                    'sex' => $c->employee->sex, 'birth_date' => $c->employee->birth_date?->toDateString(), 'birth_place' => $c->employee->birth_place,
                    'nationality' => $c->employee->nationality, 'id_card_number' => $c->employee->id_card_number, 'cnps_number' => $c->employee->cnps_number,
                    'phone' => $c->employee->phone, 'email' => $c->employee->email, 'address' => $c->employee->address,
                    'dependents_count' => (int) ($c->employee->dependents_count ?? 0), 'children_count' => (int) ($c->employee->children_count ?? 0),
                    'marital_status' => $c->employee->marital_status, 'tax_parts' => $c->employee->tax_parts !== null ? (float) $c->employee->tax_parts : null,
                    'position_id' => $c->employee->position_id],
                'contract_type' => $c->contractType->name ?? '—', 'contract_type_id' => $c->contract_type_id, 'start_date' => $c->start_date?->toDateString(),
                'end_date' => $c->end_date?->toDateString(), 'base_salary' => (float) $c->base_salary,
                'net_salary' => $c->net_salary !== null ? (float) $c->net_salary : null,
                'salaire_categoriel' => $c->salaire_categoriel !== null ? (float) $c->salaire_categoriel : null,
                'sursalaire' => $c->sursalaire !== null ? (float) $c->sursalaire : null,
                'has_cmu' => (bool) $c->has_cmu, 'has_cnps' => (bool) $c->has_cnps,
                'status' => $c->status]);

        // Taux salarié CNPS actuellement en vigueur (somme des taux "employee" des cotisations actives de l'organisme CNPS),
        // calculé dynamiquement à partir des mêmes données que le PayrollEngine — pas une valeur figée.
        $cnpsEmployeeRate = SocialContribution::where('is_active', true)->where('organism', 'CNPS')->get()
            ->reduce(function ($carry, $contrib) {
                $rate = $contrib->getActiveRateForDate(now());
                return $carry + ($rate ? (float) $rate->employee_rate : 0);
            }, 0.0);

        $leaves = [];
        if (Schema::hasTable('leaves')) {
            $leaves = Leave::where('company_id', $company->id)->with('employee')->orderByDesc('start_date')->get()
                ->map(fn ($l) => ['id' => $l->id,
                    'employee' => ['id' => $l->employee->id, 'full_name' => trim(($l->employee->first_name ?? '') . ' ' . ($l->employee->last_name ?? '')), 'matricule' => $l->employee->matricule],
                    'leave_type' => $l->leave_type, 'start_date' => $l->start_date?->toDateString(),
                    'end_date' => $l->end_date?->toDateString(), 'days_count' => $l->days_count, 'status' => $l->status]);
        }

        $documents = EmployeeDocument::with('employee')
            ->where('company_id', $company->id)
            ->orderByDesc('created_at')->get()
            ->map(fn ($d) => ['id' => $d->id,
                'employee' => ['id' => $d->employee->id, 'full_name' => trim(($d->employee->first_name ?? '') . ' ' . ($d->employee->last_name ?? '')), 'matricule' => $d->employee->matricule],
                'document_type' => $d->document_type, 'name' => $d->name, 'file_path' => $d->file_path,
                'file_url' => Media::url($d->file_path, 15),
                'expires_at' => $d->expires_at?->toDateString(), 'status' => $d->status]);

        $allEmployees = Employee::where('company_id', $company->id)->where('status', 'active')
            ->withCount('children')
            ->orderBy('last_name')                        ->with('position')
            ->get(['id', 'matricule', 'first_name', 'last_name', 'sex', 'birth_date', 'birth_place', 'nationality', 'id_card_number', 'cnps_number', 'phone', 'email', 'address', 'dependents_count', 'marital_status', 'tax_parts', 'position_id'])
            ->map(fn ($e) => ['id' => $e->id, 'first_name' => $e->first_name, 'last_name' => $e->last_name,
                'full_name' => trim($e->first_name . ' ' . $e->last_name), 'matricule' => $e->matricule,
                'sex' => $e->sex, 'birth_date' => $e->birth_date?->toDateString(), 'birth_place' => $e->birth_place,
                'nationality' => $e->nationality, 'id_card_number' => $e->id_card_number, 'cnps_number' => $e->cnps_number,
                'phone' => $e->phone, 'email' => $e->email, 'address' => $e->address,
                'dependents_count' => (int) ($e->dependents_count ?? 0), 'children_count' => (int) ($e->children_count ?? 0),
                'marital_status' => $e->marital_status, 'tax_parts' => $e->tax_parts !== null ? (float) $e->tax_parts : null,
                'position_id' => $e->position_id, 'position_name' => $e->position?->name]);

        // Cumul des congés acquis par employé actif (calculé, non stocké) pour l'onglet Congés.
        $leaveBalances = Employee::where('company_id', $company->id)->active()->whereNotNull('hire_date')
            ->orderBy('last_name')->get()
            ->map(fn (Employee $e) => [
                'id' => $e->id, 'matricule' => $e->matricule,
                'full_name' => trim(($e->first_name ?? '') . ' ' . ($e->last_name ?? '')),
                'balance' => $e->accruedLeaveBalance(),
                'threshold_reached' => $e->hasReachedLeaveBalanceThreshold(),
            ])->values();

        return Inertia::render('Hr/Index', [
            'employees' => $employees, 'departments' => $departments, 'positions' => $positions,
            'contractTypes' => $contractTypes, 'contracts' => $contracts, 'leaves' => $leaves,
            'documents' => $documents, 'allEmployees' => $allEmployees, 'leaveBalances' => $leaveBalances,
            'cnpsEmployeeRate' => round($cnpsEmployeeRate, 3),
            'allDepartments' => $departments->map(fn ($d) => ['id' => $d['id'], 'name' => $d['name']])->values(),
            'stats' => [
                'total' => Employee::where('company_id', $company->id)->count(),
                'active' => Employee::where('company_id', $company->id)->where('status', 'active')->count(),
                'inactive' => Employee::where('company_id', $company->id)->where('status', '!=', 'active')->count(),
            ],
            'initialTab' => $request->query('tab', 'employes'),
        ]);
    }

    public function index(Request $request) { return $this->hub($request); }

    public function show(Request $request, Employee $employee)
    {
        if ($employee->company_id !== $this->company($request)->id) abort(403);
        $employee->load(['department', 'position', 'contracts.contractType', 'documents', 'children']);
        $company = $this->company($request);

        return Inertia::render('Hr/Employees/Show', [
            'employee' => array_merge($this->mapEmployee($employee), [
                'contracts' => $employee->contracts->map(fn ($c) => [
                    'id' => $c->id, 'contract_number' => $c->contract_number,
                    'contract_type' => $c->contractType->name ?? '—', 'start_date' => $c->start_date?->toDateString(),
                    'end_date' => $c->end_date?->toDateString(), 'base_salary' => (float) $c->base_salary,
                    'net_salary' => $c->net_salary !== null ? (float) $c->net_salary : null, 'status' => $c->status,
                ]),
                'documents' => $employee->documents->map(fn ($d) => [
                    'id' => $d->id, 'document_type' => $d->document_type, 'name' => $d->name,
                    'file_url' => Media::url($d->file_path, 15),
                    'status' => $d->status, 'expires_at' => $d->expires_at?->toDateString(),
                ]),
                'children' => $employee->children->map(fn ($c) => [
                    'id' => $c->id, 'name' => $c->name, 'birth_date' => $c->birth_date?->toDateString(),
                ]),
            ]),
            'customFieldDefinitions' => app(CustomFieldService::class)->definitions($company->id, 'employee'),
            'departments' => Department::where('company_id', $company->id)->where('is_active', true)->get(['id', 'name']),
            'positions' => Position::where('company_id', $company->id)->where('is_active', true)->get(['id', 'name', 'department_id']),
            'contractTypes' => ContractType::where('is_active', true)->get(['id', 'name', 'code']),
        ]);
    }

    public function destroy(Request $request, Employee $employee)
    {
        if ($employee->company_id !== $this->company($request)->id) abort(403);
        if ($employee->status === 'active') return back()->with('error', 'Impossible de supprimer un employé actif.');
        $fullName = $employee->full_name;
        $employee->delete();
        activity()->causedBy(auth()->user())->log("Suppression employé {$fullName}");
        return redirect()->route('hr.index', ['tab' => 'employes'])->with('success', "Employé {$fullName} supprimé.");
    }

    public function deactivate(Request $request, Employee $employee)
    {
        if ($employee->company_id !== $this->company($request)->id) abort(403);
        $employee->update(['status' => 'inactive']);
        return back()->with('success', "Employé {$employee->full_name} désactivé.");
    }

    public function activate(Request $request, Employee $employee)
    {
        if ($employee->company_id !== $this->company($request)->id) abort(403);
        $employee->update(['status' => 'active']);
        return back()->with('success', "Employé {$employee->full_name} réactivé.");
    }
}
