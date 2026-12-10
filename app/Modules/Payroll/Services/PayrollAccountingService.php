<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayrollPayment;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PayrollAccountingService
{
    public function __construct(private PayrollRulesService $rulesService)
    {
    }

    public function postPayRunToAccounting(PayRun $payRun): JournalEntry
    {
        if ($payRun->status !== 'validated') {
            throw new RuntimeException("La paie doit être validée avant d'être comptabilisée.");
        }

        if ($payRun->accounting_entry_id) {
            throw new RuntimeException('Cette période de paie a déjà été comptabilisée.');
        }

        return DB::transaction(function () use ($payRun) {
            $company = $payRun->company;
            $rules = $this->rulesService->forCompany($company);
            $payRun->load('payslips.items.payItem');

            if ($payRun->payslips->isEmpty()) {
                throw new RuntimeException('Aucun bulletin calculé à comptabiliser.');
            }

            $journal = Journal::query()
                ->where('company_id', $company->id)
                ->where('type', 'payroll')
                ->where('is_active', true)
                ->first()
                ?? Journal::query()
                    ->where('company_id', $company->id)
                    ->where('code', 'OD')
                    ->where('is_active', true)
                    ->first();

            if (! $journal) {
                throw new RuntimeException('Aucun journal de paie ni journal OD actif n’est configuré pour cette entreprise.');
            }

            $amountsByRole = [];
            foreach ($payRun->payslips as $payslip) {
                foreach ($payslip->items as $item) {
                    $code = strtoupper($item->payItem?->code ?? '');
                    $amount = (float) $item->amount;

                    if ($item->type === 'earning') {
                        $role = $this->earningExpenseRole($code, (bool) $item->payItem?->is_taxable);
                        $this->addAmount($amountsByRole, $role, $amount, 'debit');
                        continue;
                    }

                    if ($item->type === 'employer_contribution') {
                        [$expenseRole, $payableRole] = $this->employerContributionRoles($code);
                        $this->addAmount($amountsByRole, $expenseRole, $amount, 'debit');
                        $this->addAmount($amountsByRole, $payableRole, $amount, 'credit');
                        continue;
                    }

                    if ($item->type === 'employee_contribution') {
                        $role = str_starts_with($code, 'CMU_') ? 'cmu_payable' : 'cnps_payable';
                        $this->addAmount($amountsByRole, $role, $amount, 'credit');
                        continue;
                    }

                    if ($item->type === 'tax') {
                        $this->addAmount($amountsByRole, 'its_payable', $amount, 'credit');
                        continue;
                    }

                    if ($item->type === 'deduction') {
                        $role = match (true) {
                            str_contains($code, 'AVANCE'), str_contains($code, 'PRET') => 'employee_advance_recovery',
                            str_contains($code, 'ASSURANCE'), str_contains($code, 'MUTUELLE') => 'insurance_payable',
                            default => 'net_salary_payable',
                        };
                        $this->addAmount($amountsByRole, $role, $amount, 'credit');
                    }
                }

                $this->addAmount($amountsByRole, 'net_salary_payable', (float) $payslip->net_salary, 'credit');
            }

            $accounts = [];
            foreach ($amountsByRole as $role => $entry) {
                if (abs($entry['debit']) < 0.005 && abs($entry['credit']) < 0.005) {
                    continue;
                }

                $accountNumber = $rules['accounting'][$role] ?? null;
                if (! $accountNumber) {
                    throw new RuntimeException("Le compte SYSCOHADA du rôle « {$role} » n’est pas paramétré.");
                }

                $account = Account::query()
                    ->where('company_id', $company->id)
                    ->where('number', $accountNumber)
                    ->where('is_active', true)
                    ->first();
                if (! $account) {
                    throw new RuntimeException("Le compte {$accountNumber} configuré pour « {$role} » est introuvable ou inactif.");
                }
                $accounts[$role] = $account;
            }

            $journalEntry = JournalEntry::create([
                'company_id' => $company->id,
                'journal_id' => $journal->id,
                'entry_date' => $payRun->period_end,
                'reference' => $journal->generateNextNumber(),
                'description' => "Paie {$payRun->name}",
                'status' => 'draft',
                'source_type' => PayRun::class,
                'source_id' => $payRun->id,
            ]);

            foreach ($amountsByRole as $role => $entry) {
                $debit = round($entry['debit'], 2);
                $credit = round($entry['credit'], 2);
                if (abs($debit) < 0.005 && abs($credit) < 0.005) {
                    continue;
                }

                JournalItem::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $accounts[$role]->id,
                    'debit' => max(0, $debit) + max(0, -$credit),
                    'credit' => max(0, $credit) + max(0, -$debit),
                    'description' => "Paie {$payRun->name} — {$role}",
                ]);
            }

            $journalEntry->validateAndPost();
            $payRun->update(['accounting_entry_id' => $journalEntry->id, 'status' => 'posted']);

            return $journalEntry;
        });
    }

    public function postPaymentToAccounting(PayrollPayment $payment): JournalEntry
    {
        if ($payment->journal_entry_id) {
            throw new RuntimeException('Ce paiement de paie est déjà comptabilisé.');
        }

        return DB::transaction(function () use ($payment) {
            $company = $payment->company;
            $rules = $this->rulesService->forCompany($company);
            $liabilityRole = match ($payment->liability_code) {
                'NET_SALARIES', 'OTHER_DEDUCTIONS' => 'net_salary_payable',
                'CNPS' => 'cnps_payable',
                'CMU' => 'cmu_payable',
                'ITS' => 'its_payable',
                'FDFP' => 'fdfp_payable',
                'EMPLOYER_CONTRIBUTION' => 'employer_contribution_payable',
                'ADVANCE_RECOVERY' => 'employee_advance_recovery',
                'INSURANCE' => 'insurance_payable',
                default => throw new RuntimeException('Le type de dette de ce paiement est invalide.'),
            };
            $cashRole = $payment->payment_method === 'cash' ? 'cash' : 'bank';
            $liabilityAccount = $this->accountForRole($company->id, $rules, $liabilityRole);
            $cashAccount = $this->accountForRole($company->id, $rules, $cashRole);
            $journal = Journal::query()
                ->where('company_id', $company->id)
                ->where('type', $payment->payment_method)
                ->where('is_active', true)
                ->first()
                ?? Journal::query()
                    ->where('company_id', $company->id)
                    ->where('type', 'payroll')
                    ->where('is_active', true)
                    ->first();

            if (! $journal) {
                throw new RuntimeException('Aucun journal actif n’est configuré pour comptabiliser ce paiement.');
            }

            $entry = JournalEntry::create([
                'company_id' => $company->id,
                'journal_id' => $journal->id,
                'entry_date' => $payment->paid_on,
                'reference' => $journal->generateNextNumber(),
                'description' => "Règlement de paie {$payment->liability_code}",
                'status' => 'draft',
                'source_type' => PayrollPayment::class,
                'source_id' => $payment->id,
            ]);
            JournalItem::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $liabilityAccount->id,
                'debit' => $payment->amount,
                'credit' => 0,
                'description' => "Règlement {$payment->liability_code}",
            ]);
            JournalItem::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $cashAccount->id,
                'debit' => 0,
                'credit' => $payment->amount,
                'description' => $payment->payment_method === 'cash' ? 'Paiement en espèces' : 'Paiement par banque',
            ]);

            $entry->validateAndPost();
            $payment->update(['journal_entry_id' => $entry->id]);

            return $entry;
        });
    }

    private function earningExpenseRole(string $code, bool $isTaxable): string
    {
        if (str_starts_with($code, 'SALAIRE_')) {
            return 'salary_expense';
        }
        if (str_contains($code, '_NON_TAXABLE')) {
            return 'non_taxable_allowance_expense';
        }
        if (str_contains($code, '_TAXABLE')) {
            return 'salary_expense';
        }
        if (str_contains($code, 'PRIME') || str_contains($code, 'BONUS') || str_starts_with($code, 'HEURES_SUP') || str_starts_with($code, 'HS_')) {
            return 'bonus_expense';
        }

        return $isTaxable ? 'salary_expense' : 'non_taxable_allowance_expense';
    }

    private function employerContributionRoles(string $code): array
    {
        if (str_starts_with($code, 'CNPS_')) {
            return ['cnps_expense', 'cnps_payable'];
        }
        if (str_starts_with($code, 'CMU_')) {
            return ['cmu_expense', 'cmu_payable'];
        }
        if (str_starts_with($code, 'FDFP_APPRENTISSAGE')) {
            return ['apprenticeship_expense', 'fdfp_payable'];
        }
        if (str_starts_with($code, 'FDFP_')) {
            return ['continuing_training_expense', 'fdfp_payable'];
        }

        return ['employer_contribution_expense', 'employer_contribution_payable'];
    }

    private function addAmount(array &$amountsByRole, string $role, float $amount, string $side): void
    {
        $amountsByRole[$role] ??= ['debit' => 0.0, 'credit' => 0.0];
        $amountsByRole[$role][$side] += $amount;
    }

    private function accountForRole(int $companyId, array $rules, string $role): Account
    {
        $number = $rules['accounting'][$role] ?? null;
        if (! $number) {
            throw new RuntimeException("Le compte SYSCOHADA du rôle « {$role} » n’est pas paramétré.");
        }

        $account = Account::query()
            ->where('company_id', $companyId)
            ->where('number', $number)
            ->where('is_active', true)
            ->first();
        if (! $account) {
            throw new RuntimeException("Le compte {$number} configuré pour « {$role} » est introuvable ou inactif.");
        }

        return $account;
    }
}
