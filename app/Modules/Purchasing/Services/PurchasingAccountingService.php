<?php
namespace App\Modules\Purchasing\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Support\ModuleIntegrationService;
use Illuminate\Support\Facades\DB;

class PurchasingAccountingService
{
    /**
     * Comptabilise une facture d'achat :
     * 6xx (charge) au débit
     * 445 (TVA déductible) au débit
     * 401 (fournisseur) au crédit
     */
    public function postInvoice(PurchaseInvoice $invoice): JournalEntry
    {
        return DB::transaction(function () use ($invoice): JournalEntry {
            $invoice = PurchaseInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->accounting_entry_id) {
                throw new \Exception('Cette facture est déjà comptabilisée.');
            }
            if ($invoice->status === 'cancelled') {
                throw new \Exception('Une facture annulée ne peut pas être comptabilisée.');
            }
            $isCreditNote = ! is_null($invoice->credit_note_of_id);
            if ($isCreditNote) {
                $original = PurchaseInvoice::query()->lockForUpdate()->findOrFail($invoice->credit_note_of_id);
                if ($original->company_id !== $invoice->company_id || ! $original->accounting_entry_id || $original->status === 'cancelled') {
                    throw new \Exception('L’avoir doit être lié à une facture fournisseur comptabilisée et non annulée.');
                }
                if ($original->creditNotes()->where('id', '!=', $invoice->id)->where('status', '!=', 'cancelled')->exists()) {
                    throw new \Exception('Un avoir actif existe déjà pour cette facture.');
                }
            }

            $company = $invoice->company;

        // Récupérer les comptes
        $journal = Journal::firstOrCreate(
            ['company_id' => $company->id, 'code' => 'ACH'],
            ['name' => 'Achats', 'type' => 'purchase']
        );

        $defaultExpense = Account::where('company_id', $company->id)->where('number', 'like', '601%')->first()
            ?? Account::where('company_id', $company->id)->where('class_number', 6)->first();

        $vatAccount = Account::where('company_id', $company->id)->where('number', 'like', '445%')->first();

        $supplierAccountNumber = $invoice->supplier->account_number ?: '401' . str_pad($invoice->supplier_id, 5, '0', STR_PAD_LEFT);
        $chart = ChartAccount::query()
            ->where('company_id', $company->id)
            ->orderByDesc('is_default')
            ->first();
        if (! $chart) {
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
        $supplierAccount = Account::firstOrCreate(
            ['company_id' => $company->id, 'chart_account_id' => $chart->id, 'number' => $supplierAccountNumber],
            ['name' => 'Fournisseur ' . $invoice->supplier->name, 'class_number' => 4, 'type' => 'supplier']
        );

        // Créer l'écriture
        $entry = JournalEntry::create([
            'company_id' => $company->id,
            'journal_id' => $journal->id,
            'entry_date' => $invoice->invoice_date,
            'reference' => 'ACH-' . $invoice->reference,
            'description' => 'Facture ' . ($invoice->supplier_invoice_number ?: $invoice->reference) . ' - ' . $invoice->supplier->name,
            'status' => 'draft',
            'source_type' => PurchaseInvoice::class,
            'source_id' => $invoice->id,
        ]);

        // Lignes par article (compte de charge)
        foreach ($invoice->items as $item) {
            $account = $item->account ?? $defaultExpense;
            if ($account && (float) $item->total_ht > 0) {
                JournalItem::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $account->id,
                    'debit' => $isCreditNote ? 0 : $item->total_ht,
                    'credit' => $isCreditNote ? $item->total_ht : 0,
                    'description' => $item->description,
                ]);
            }
        }

        // Ligne TVA
        if ($vatAccount && (float) $invoice->total_tax > 0) {
            JournalItem::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $vatAccount->id,
                'debit' => $isCreditNote ? 0 : $invoice->total_tax,
                'credit' => $isCreditNote ? $invoice->total_tax : 0,
                'description' => 'TVA déductible',
            ]);
        }

        // Ligne fournisseur (créditeur)
        JournalItem::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $supplierAccount->id,
            'debit' => $isCreditNote ? $invoice->total_ttc : 0,
            'credit' => $isCreditNote ? 0 : $invoice->total_ttc,
            'description' => $invoice->supplier->name,
        ]);

            $entry->validateAndPost();
            if ($isCreditNote) {
                app(ModuleIntegrationService::class)->issuePurchaseCreditNote($invoice);
            } else {
                app(ModuleIntegrationService::class)->receivePurchaseInvoice($invoice);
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
     * Comptabilise un paiement fournisseur :
     * 401 (fournisseur) au débit
     * 521 (banque) au crédit
     */
    public function postPayment(SupplierPayment $payment): JournalEntry
    {
        return DB::transaction(function () use ($payment): JournalEntry {
            $payment = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->accounting_entry_id) {
                throw new \Exception('Ce paiement est déjà comptabilisé.');
            }

            $company = $payment->company;

        $isCash = $payment->payment_method === 'cash';
        $journal = Journal::firstOrCreate(
            ['company_id' => $company->id, 'code' => $isCash ? 'CAI' : 'BQ'],
            ['name' => $isCash ? 'Caisse' : 'Banque', 'type' => $isCash ? 'cash' : 'bank']
        );

        $supplierAccountNumber = $payment->supplier->account_number ?: '401' . str_pad($payment->supplier_id, 5, '0', STR_PAD_LEFT);
        $supplierAccount = Account::firstOrCreate(
            ['company_id' => $company->id, 'number' => $supplierAccountNumber],
            ['name' => 'Fournisseur ' . $payment->supplier->name, 'class_number' => 4, 'type' => 'supplier']
        );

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
            'company_id' => $company->id,
            'journal_id' => $journal->id,
            'entry_date' => $payment->payment_date,
            'reference' => 'REG-' . $payment->reference,
            'description' => 'Paiement ' . $payment->supplier->name,
            'status' => 'draft',
            'source_type' => SupplierPayment::class,
            'source_id' => $payment->id,
        ]);

        JournalItem::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $supplierAccount->id,
            'debit' => $payment->amount,
            'credit' => 0,
            'description' => $payment->supplier->name,
        ]);

        JournalItem::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $settlementAccount->id,
            'debit' => 0,
            'credit' => $payment->amount,
            'description' => 'Paiement ' . $payment->reference,
        ]);

            $entry->validateAndPost();
            app(ModuleIntegrationService::class)->recordSupplierCashPayment($payment);
            $payment->update(['accounting_entry_id' => $entry->id]);

        // Mettre à jour le montant payé de la facture liée
        if ($payment->purchase_invoice_id) {
            $invoice = $payment->purchaseInvoice;
            $totalPaid = $invoice->payments()->sum('amount');
            $invoice->update([
                'amount_paid' => $totalPaid,
                'status' => $totalPaid >= (float) $invoice->total_ttc ? 'paid' : 'validated',
            ]);
        }

            return $entry;
        });
    }
}
