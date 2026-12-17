<?php

namespace App\Http\Controllers;

use App\Models\RecordActivity;
use App\Modules\Hr\Models\Employee;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Treasury\Models\CashRegister;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class RecordActivityController extends Controller
{
    private const ENTITIES = [
        'employee' => ['model' => Employee::class, 'module' => 'hr'],
        'client' => ['model' => Client::class, 'module' => 'sales'],
        'supplier' => ['model' => Supplier::class, 'module' => 'purchasing'],
        'sales_invoice' => ['model' => SalesInvoice::class, 'module' => 'sales'],
        'purchase_invoice' => ['model' => PurchaseInvoice::class, 'module' => 'purchasing'],
        'pay_run' => ['model' => PayRun::class, 'module' => 'payroll'],
        'cash_register' => ['model' => CashRegister::class, 'module' => 'cash'],
    ];

    public function index(Request $request, string $entityType, int $recordId)
    {
        [$model, $module] = $this->entity($entityType);
        $company = $this->currentCompany($request);
        abort_unless($request->user()->hasModulePermission($module, 'can_view'), 403);

        $record = $model::query()->where('company_id', $company->id)->findOrFail($recordId);

        $activities = RecordActivity::query()
            ->where('company_id', $company->id)
            ->where('entity_type', $entityType)
            ->where('record_id', $record->id)
            ->with('user:id,name')
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (RecordActivity $activity): array => [
                'id' => $activity->id,
                'body' => $activity->body,
                'author' => $activity->user->name,
                'created_at' => $activity->created_at?->toISOString(),
            ]);

        return response()->json([
            'activities' => $activities,
            'can_create' => $request->user()->hasModulePermission($module, 'can_create'),
        ]);
    }

    public function store(Request $request, string $entityType, int $recordId)
    {
        [$model, $module] = $this->entity($entityType);
        $company = $this->currentCompany($request);
        abort_unless($request->user()->hasModulePermission($module, 'can_create'), 403);

        $record = $model::query()->where('company_id', $company->id)->findOrFail($recordId);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $activity = RecordActivity::create([
            'company_id' => $company->id,
            'user_id' => $request->user()->id,
            'entity_type' => $entityType,
            'record_id' => $record->id,
            'body' => trim($data['body']),
        ]);

        activity()
            ->performedOn($record)
            ->causedBy($request->user())
            ->withProperties(['company_id' => $company->id, 'activity_id' => $activity->id])
            ->log('Note ajoutée au fil d’activité');

        return back()->with('success', 'Note ajoutée au fil d’activité.');
    }

    /**
     * @return array{0: class-string<Model>, 1: string}
     */
    private function entity(string $entityType): array
    {
        abort_unless(isset(self::ENTITIES[$entityType]), 404);

        return [self::ENTITIES[$entityType]['model'], self::ENTITIES[$entityType]['module']];
    }
}
