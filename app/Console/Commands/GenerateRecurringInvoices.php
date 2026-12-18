<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateRecurringInvoices extends Command
{
    protected $signature = 'erp:generate-recurring-invoices';
    protected $description = 'Generate due recurring sales invoices';

    public function handle(): int
    {
        $generated = 0;

        SalesInvoice::query()
            ->whereNotNull('recurring_interval')
            ->whereNotNull('next_invoice_date')
            ->whereNull('recurring_source_id')
            ->whereDate('next_invoice_date', '<=', now()->toDateString())
            ->whereNotIn('status', ['cancelled'])
            ->with('items')
            ->get()
            ->each(function (SalesInvoice $source) use (&$generated): void {
                DB::transaction(function () use ($source, &$generated): void {
                    $source = SalesInvoice::query()->lockForUpdate()->findOrFail($source->id);
                    if (! $source->next_invoice_date || $source->next_invoice_date->gt(now())) {
                        return;
                    }
                    $periodKey = $source->next_invoice_date->format('Y-m');
                    if (SalesInvoice::query()
                        ->where('company_id', $source->company_id)
                        ->where('recurring_source_id', $source->id)
                        ->where('recurring_period_key', $periodKey)
                        ->exists()) {
                        $source->update([
                            'next_invoice_date' => $this->nextDate($source->next_invoice_date, $source->recurring_interval),
                        ]);
                        return;
                    }

                    $invoice = SalesInvoice::create([
                        'company_id' => $source->company_id,
                        'client_id' => $source->client_id,
                        'reference' => $this->nextReference($source->company),
                        'invoice_date' => now()->toDateString(),
                        'due_date' => now()->addDays(30)->toDateString(),
                        'status' => 'draft',
                        'approval_status' => 'draft',
                        'recurring_interval' => $source->recurring_interval,
                        'next_invoice_date' => $this->nextDate($source->next_invoice_date, $source->recurring_interval),
                        'recurring_source_id' => $source->id,
                        'recurring_period_key' => $periodKey,
                        'total_ht' => $source->total_ht,
                        'total_tax' => $source->total_tax,
                        'total_ttc' => $source->total_ttc,
                    ]);

                    foreach ($source->items as $item) {
                        SalesInvoiceItem::create([
                            'sales_invoice_id' => $invoice->id,
                            'account_id' => $item->account_id,
                            'stock_item_id' => $item->stock_item_id,
                            'description' => $item->description,
                            'quantity' => $item->quantity,
                            'unit_price' => $item->unit_price,
                            'tax_rate' => $item->tax_rate,
                            'total_ht' => $item->total_ht,
                            'total_tax' => $item->total_tax,
                            'total_ttc' => $item->total_ttc,
                        ]);
                    }

                    $source->update([
                        'next_invoice_date' => $invoice->next_invoice_date,
                        'status' => $source->status,
                    ]);
                    $generated++;
                });
            });

        $this->info("{$generated} facture(s) récurrente(s) générée(s).");
        return self::SUCCESS;
    }

    private function nextReference(Company $company): string
    {
        $year = now()->format('Y');
        $last = SalesInvoice::where('company_id', $company->id)
            ->where('reference', 'like', "FAC-$year-%")
            ->max('reference');
        $number = $last ? ((int) substr($last, -4)) + 1 : 1;
        return 'FAC-' . $year . '-' . str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    private function nextDate(\Illuminate\Support\Carbon $date, ?string $interval): \Illuminate\Support\Carbon
    {
        return match ($interval) {
            'quarterly' => $date->copy()->addMonths(3),
            'yearly' => $date->copy()->addYear(),
            default => $date->copy()->addMonth(),
        };
    }
}
