<?php
namespace App\Modules\Sales\Services;

use App\Models\Company;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\CustomerPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Support\ModuleIntegrationService;
use Illuminate\Support\Facades\DB;

class SalesAccountingService
{
    /**
     * Comptabilise une facture de vente :
     * 411 (client) au débit
     * 70x (produit) au crédit
     * 443 (TVA collectée) au crédit
     */
    public function postInvoice(SalesInvoice $invoice): JournalEntry
    {
        return DB::transaction(function () use ($invoice): JournalEntry {
            $invoice = SalesInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->accounting_entry_id) throw new \Exception('Facture déjà comptabilisée.');
            if ($invoice->status === 'cancelled') throw new \Exception('Une facture annulée ne peut pas être comptabilisée.');
            $isCreditNote = ! is_null($invoice->credit_note_of_id);
            if ($isCreditNote) {
                $original = SalesInvoice::query()->lockForUpdate()->findOrFail($invoice->credit_note_of_id);
                if ($original->company_id !== $invoice->company_id || ! $original->accounting_entry_id || $original->status === 'cancelled') {
                    throw new \Exception('L’avoir doit être lié à une facture de vente comptabilisée et non annulée.');
                }
                if ($original->creditNotes()->where('id', '!=', $invoice->id)->where('status', '!=', 'cancelled')->exists()) {
                    throw new \Exception('Un avoir actif existe déjà pour cette facture.');
                }
            }

            $company = $invoice->company;

        $journal = Journal::firstOrCreate(
            ['company_id' => $company->id, 'code' => 'VTES'],
            ['name' => 'Ventes', 'type' => 'sale']
        );

        $defaultRevenue = Account::where('company_id', $company->id)->where('number', 'like', '701%')->first()
            ?? Account::where('company_id', $company->id)->where('class_number', 7)->first();

        $vatAccount = Account::where('company_id', $company->id)->where('number', 'like', '443%')->first();

        $clientAccount = $this->getOrCreateClientAccount($company, $invoice->client);

        $entry = JournalEntry::create([
            'company_id' => $company->id, 'journal_id' => $journal->id,
            'entry_date' => $invoice->invoice_date,
            'reference' => 'VTES-' . $invoice->reference,
            'description' => 'Facture ' . $invoice->reference . ' - ' . $invoice->client->name,
            'status' => 'draft', 'source_type' => SalesInvoice::class, 'source_id' => $invoice->id,
        ]);

        foreach ($invoice->items as $item) {
            $account = $item->account ?? $defaultRevenue;
            if ($account && (float) $item->total_ht > 0) {
                JournalItem::create(['journal_entry_id' => $entry->id, 'account_id' => $account->id,
                    'debit' => $isCreditNote ? $item->total_ht : 0,
                    'credit' => $isCreditNote ? 0 : $item->total_ht,
                    'description' => $item->description]);
            }
        }

        if ($vatAccount && (float) $invoice->total_tax > 0) {
            JournalItem::create(['journal_entry_id' => $entry->id, 'account_id' => $vatAccount->id,
                'debit' => $isCreditNote ? $invoice->total_tax : 0,
                'credit' => $isCreditNote ? 0 : $invoice->total_tax,
                'description' => 'TVA collectée']);
        }

        JournalItem::create(['journal_entry_id' => $entry->id, 'account_id' => $clientAccount->id,
            'debit' => $isCreditNote ? 0 : $invoice->total_ttc,
            'credit' => $isCreditNote ? $invoice->total_ttc : 0,
            'description' => $invoice->client->name]);

            $entry->validateAndPost();
            if ($isCreditNote) {
                app(ModuleIntegrationService::class)->receiveSalesCreditNote($invoice);
            } else {
                app(ModuleIntegrationService::class)->issueSalesInvoice($invoice);
            }
            $invoice->update([
                'accounting_entry_id' => $entry->id,
                'status' => 'validated',
                'approval_status' => 'posted',
                'validated_at' => $invoice->validated_at ?? now(),
            ]);
            return $entry;
        });
    }

    /**
     * Comptabilise un encaissement :
     * 521 (banque) au débit
     * 411 (client) au crédit
     */
    public function postPayment(CustomerPayment $payment): JournalEntry
    {
        return DB::transaction(function () use ($payment): JournalEntry {
            $payment = CustomerPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->accounting_entry_id) throw new \Exception('Encaissement déjà comptabilisé.');
            $company = $payment->company;

        $isCash = $payment->payment_method === 'cash';
        $journal = Journal::firstOrCreate(
            ['company_id' => $company->id, 'code' => $isCash ? 'CAI' : 'BQ'],
            ['name' => $isCash ? 'Caisse' : 'Banque', 'type' => $isCash ? 'cash' : 'bank']
        );

        $clientAccount = $this->getOrCreateClientAccount($company, $payment->client);

        $settlementAccount = $isCash
            ? Account::where('company_id', $company->id)
                ->where(fn ($query) => $query->where('is_cash_account', true)->orWhere('number', 'like', '57%'))
                ->orderByDesc('is_cash_account')
                ->first()
            : Account::where('company_id', $company->id)->where('number', 'like', '521%')->first()
                ?? Account::where('company_id', $company->id)->where('type', 'bank')->first();
        if (! $settlementAccount) {
            throw new \Exception($isCash
                ? 'Aucun compte de caisse (57) configuré.'
                : 'Aucun compte bancaire (521) configuré.');
        }

        $entry = JournalEntry::create([
            'company_id' => $company->id, 'journal_id' => $journal->id,
            'entry_date' => $payment->payment_date,
            'reference' => 'ENC-' . $payment->reference,
            'description' => 'Encaissement ' . $payment->client->name,
            'status' => 'draft', 'source_type' => CustomerPayment::class, 'source_id' => $payment->id,
        ]);

        JournalItem::create(['journal_entry_id' => $entry->id, 'account_id' => $settlementAccount->id,
            'debit' => $payment->amount, 'credit' => 0, 'description' => 'Encaissement ' . $payment->reference]);

        JournalItem::create(['journal_entry_id' => $entry->id, 'account_id' => $clientAccount->id,
            'debit' => 0, 'credit' => $payment->amount, 'description' => $payment->client->name]);

            $entry->validateAndPost();
            app(ModuleIntegrationService::class)->recordCustomerCashPayment($payment);
            $payment->update(['accounting_entry_id' => $entry->id]);

        if ($payment->sales_invoice_id) {
            $invoice = $payment->salesInvoice;
            $totalPaid = $invoice->payments()->sum('amount');
            $invoice->update(['amount_paid' => $totalPaid,
                'status' => $totalPaid >= (float) $invoice->total_ttc ? 'paid' : 'validated']);
        }
            return $entry;
        });
    }

    private function getOrCreateClientAccount(Company $company, Client $client): Account
    {
        $chart = ChartAccount::where('company_id', $company->id)
            ->orderByDesc('is_default')
            ->first();

        if (!$chart) {
            $chart = ChartAccount::firstOrCreate(
                ['company_id' => $company->id, 'slug' => 'syscohada'],
                [
                    'name' => 'Plan SYSCOHADA révisé',
                    'standard' => 'SYSCOHADA',
                    'version' => '2024',
                    'is_default' => true,
                    'is_active' => true,
                ]
            );
        }

        $number = $client->account_number ?: '411' . str_pad((string) $client->id, 5, '0', STR_PAD_LEFT);

        return Account::firstOrCreate(
            [
                'company_id' => $company->id,
                'chart_account_id' => $chart->id,
                'number' => $number,
            ],
            ['name' => 'Client ' . $client->name, 'class_number' => 4, 'type' => 'customer']
        );
    }
}
