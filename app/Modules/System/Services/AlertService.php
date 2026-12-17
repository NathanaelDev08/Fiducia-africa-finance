<?php
namespace App\Modules\System\Services;

use App\Notifications\SystemAlertNotification;
use App\Modules\Hr\Models\EmployeeContract;
use App\Modules\Hr\Models\EmployeeDocument;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Tax\Models\TaxDeclaration;
use App\Modules\Inventory\Models\StockItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AlertService
{
    public function build($company): array
    {
        $alerts = [];
        $today = now()->startOfDay();
        $in30 = $today->copy()->addDays(30);

        // Échéances fiscales
        TaxDeclaration::where('company_id', $company->id)->whereNotIn('status', ['paid'])
            ->where('due_date', '<=', $in30)->get()
            ->each(function ($d) use ($today, &$alerts) {
                $overdue = $d->due_date->lt($today);
                $alerts[] = ['type'=>'tax','severity'=>$overdue?'high':'medium',
                    'key'=>'tax-'.$d->id,
                    'message'=>'Échéance ' . ($d->reference ?? $d->type) . ' (' . number_format((float)$d->tax_amount,0,',',' ') . ' FCFA) ' . ($overdue?'en retard':'le ' . $d->due_date->format('d/m/Y')),
                    'link'=>route('tax.index')];
            });

        if (Schema::hasTable('fiscal_deadlines')) {
            DB::table('fiscal_deadlines')->where('company_id', $company->id)
                ->whereNotIn('status', ['paid', 'completed', 'cancelled'])
                ->where('due_date', '<=', $in30->toDateString())
                ->get()
                ->each(function ($deadline) use ($today, &$alerts) {
                    $dueDate = \Illuminate\Support\Carbon::parse($deadline->due_date);
                    $overdue = $dueDate->lt($today);
                    $alerts[] = [
                        'type' => in_array($deadline->type, ['social', 'cnps', 'cmu'], true) ? 'social' : 'tax',
                        'severity' => $overdue ? 'high' : 'medium',
                        'key' => 'fiscal-deadline-' . $deadline->id,
                        'message' => ($deadline->name ?: 'Échéance déclarative') . ($overdue ? ' en retard depuis le ' : ' à traiter le ') . $dueDate->format('d/m/Y'),
                        'link' => route('tax.index', ['tab' => 'deadlines']),
                    ];
                });
        }

        // Documents expirant
        EmployeeDocument::whereHas('employee', fn($q)=>$q->where('company_id',$company->id))
            ->whereNotNull('expires_at')->where('expires_at','<=',$in30)->get()
            ->each(function ($d) use ($today, &$alerts) {
                $expired = $d->expires_at->lt($today);
                $alerts[] = ['type'=>'document','severity'=>$expired?'high':'low',
                    'key'=>'document-'.$d->id,
                    'message'=>'Document « ' . $d->name . ' » de ' . $d->employee->full_name . ' ' . ($expired?'expiré':'expire le ' . $d->expires_at->format('d/m/Y')),
                    'link'=>route('hr.index',['tab'=>'documents'])];
            });

        // Factures fournisseurs en retard
        PurchaseInvoice::where('company_id',$company->id)->whereNotIn('status',['paid','cancelled'])
            ->whereNotNull('due_date')->where('due_date','<=',$in30)->get()
            ->each(function ($i) use ($today, &$alerts) { $alerts[] = ['type'=>'supplier','severity'=>$i->due_date->lt($today)?'high':'medium',
                'key'=>'supplier-invoice-'.$i->id,
                'message'=>'Facture fournisseur ' . $i->reference . ' (' . $i->supplier->name . ') ' . ($i->due_date->lt($today) ? 'en retard' : 'à régler le '.$i->due_date->format('d/m/Y')) . ' : ' . number_format($i->remainingAmount(),0,',',' ') . ' FCFA',
                'link'=>route('purchasing.index',['tab'=>'invoices'])]; });

        // Factures clients en retard
        SalesInvoice::where('company_id',$company->id)->whereNotIn('status',['paid','cancelled'])
            ->whereNotNull('due_date')->where('due_date','<=',$in30)->get()
            ->each(function ($i) use ($today, &$alerts) { $alerts[] = ['type'=>'customer','severity'=>$i->due_date->lt($today)?'high':'medium',
                'key'=>'customer-invoice-'.$i->id,
                'message'=>'Facture client ' . $i->reference . ' (' . $i->client->name . ') ' . ($i->due_date->lt($today) ? 'en retard' : 'à encaisser le '.$i->due_date->format('d/m/Y')) . ' : ' . number_format($i->remainingAmount(),0,',',' ') . ' FCFA',
                'link'=>route('sales.index',['tab'=>'invoices'])]; });

        // Contrats expirant
        EmployeeContract::where('company_id',$company->id)->where('status','active')
            ->whereNotNull('end_date')->where('end_date','<=',$in30)->get()
            ->each(function ($c) use (&$alerts) { $alerts[] = ['type'=>'contract','severity'=>'low',
                'key'=>'contract-'.$c->id,
                'message'=>'Contrat de ' . $c->employee->full_name . ' expire le ' . $c->end_date->format('d/m/Y'),
                'link'=>route('hr.index',['tab'=>'contrats'])]; });
        // Stocks sous le seuil
        StockItem::where('company_id', $company->id)
            ->where('is_active', true)
            ->whereColumn('quantity_on_hand', '<=', 'reorder_threshold')
            ->where('reorder_threshold', '>', 0)
            ->get()
            ->each(function (StockItem $item) use (&$alerts): void {
                $alerts[] = [
                'type' => 'inventory',
                'severity' => 'high',
                'key' => 'stock-low-' . $item->id,
                'message' => 'Stock faible pour ' . $item->name . ' : ' . (float) $item->quantity_on_hand . ' ' . $item->unit . ' disponible(s)',
                'link' => route('inventory.index', ['tab' => 'items']),
                ];
            });

        $users = $company->users()->wherePivot('is_active', true)->get();
        foreach ($users as $user) {
            foreach ($alerts as $alert) {
                $alreadySent = $user->notifications()
                    ->where('type', SystemAlertNotification::class)
                    ->where('data', 'like', '%"key":"' . $alert['key'] . '"%')
                    ->exists();

                if (!$alreadySent) {
                    $user->notify(new SystemAlertNotification($alert));
                }
            }
        }

        return $alerts;
    }
}
