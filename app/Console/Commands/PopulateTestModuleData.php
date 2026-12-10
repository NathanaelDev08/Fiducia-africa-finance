<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class PopulateTestModuleData extends Command
{
    protected $signature = 'demo-data:populate
        {--company= : Isolated [CHARGE TEST] company ID}
        {--confirm= : Must equal POPULATE_DEMO_<company-id>}';

    protected $description = 'Populate the isolated test company with sample data for business modules';

    private int $companyId;
    private array $columnCache = [];

    public function handle(): int
    {
        $companyId = (int) $this->option('company');
        $company = Company::find($companyId);

        if (! $company || ! str_starts_with($company->name, '[CHARGE TEST]')) {
            $this->error('Refusing to seed: select an existing [CHARGE TEST] company.');

            return self::FAILURE;
        }

        if ($this->option('confirm') !== "POPULATE_DEMO_{$companyId}") {
            $this->error("Confirmation required: --confirm=POPULATE_DEMO_{$companyId}");

            return self::FAILURE;
        }

        $this->companyId = $companyId;

        try {
            DB::transaction(function (): void {
                $this->seedPeopleAndPayroll();
                $this->seedSalesAndPurchasing();
                $this->seedInventory();
                $this->seedTreasury();
                $this->seedAssets();
                $this->seedTaxAndCurrencyData();
            });
        } catch (\Throwable $exception) {
            $this->error("Demo data transaction rolled back: {$exception->getMessage()}");

            return self::FAILURE;
        }

        Cache::forget("dashboard.overview.{$companyId}");
        $this->info("Sample data is ready for {$company->name} (ID {$companyId}).");
        $this->line('Accounting already contains the existing load-test entries; reports use that data.');
        $this->line('No real-company records, company settings, or audit logs were changed.');

        return self::SUCCESS;
    }

    private function seedPeopleAndPayroll(): void
    {
        $departmentId = $this->insertOnce('departments', [
            'company_id' => $this->companyId,
            'code' => $this->code('DEPT-FIN'),
        ], [
            'name' => '[DÉMO] Comptabilité',
        ]);

        $positionId = $this->insertOnce('positions', [
            'company_id' => $this->companyId,
            'code' => $this->code('POS-ACC'),
        ], [
            'name' => '[DÉMO] Comptable',
            'department_id' => $departmentId,
        ]);

        $contractTypeId = DB::table('contract_types')->where('code', 'CDI')->value('id');
        if (! $contractTypeId) {
            throw new RuntimeException('The required CDI contract type is missing.');
        }

        $employees = [];
        foreach ([
            ['001', 'Awa', 'Koné', 650000],
            ['002', 'Moussa', 'Traoré', 720000],
        ] as [$suffix, $firstName, $lastName, $salary]) {
            $employeeValues = [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => "demo-{$this->companyId}-{$suffix}@example.invalid",
                'sex' => $suffix === '001' ? 'F' : 'M',
                'hire_date' => now()->subMonths(8)->toDateString(),
                'department_id' => $departmentId,
                'position_id' => $positionId,
                'professional_category' => 'Employé',
                'cnps_number' => $this->code("CNPS-{$suffix}"),
                'bank_name' => 'Banque de démonstration',
                'bank_account' => '0000000000',
                'status' => 'active',
                'base_salary' => $salary,
                'salary' => $salary,
                'payment_method' => 'bank',
            ];
            $employeeId = $this->insertOnce('employees', [
                'company_id' => $this->companyId,
                'matricule' => $this->code("EMP-{$suffix}"),
            ], $employeeValues);
            $this->updateDemoRow('employees', [
                'id' => $employeeId,
                'company_id' => $this->companyId,
            ], $employeeValues);

            $employees[] = ['id' => $employeeId, 'salary' => $salary, 'suffix' => $suffix];

            $this->insertOnce('employee_contracts', [
                'employee_id' => $employeeId,
            ], [
                'company_id' => $this->companyId,
                'contract_type_id' => $contractTypeId,
                'contract_number' => $this->code("CTR-{$suffix}"),
                'start_date' => now()->subMonths(8)->toDateString(),
                'working_hours_per_week' => 40,
                'base_salary' => $salary,
                'status' => 'active',
            ]);
        }

        $employee = $employees[0];
        $this->insertOnce('leaves', [
            'company_id' => $this->companyId,
            'employee_id' => $employee['id'],
            'start_date' => now()->addDays(14)->toDateString(),
        ], [
            'leave_type' => 'annual',
            'end_date' => now()->addDays(18)->toDateString(),
            'days_count' => 5,
            'status' => 'pending',
            'notes' => '[DÉMO] Demande de congé annuel',
            'reason' => '[DÉMO] Congé annuel',
        ]);

        $start = now()->startOfMonth()->toDateString();
        $end = now()->endOfMonth()->toDateString();
        $payRunId = $this->insertOnce('pay_runs', [
            'company_id' => $this->companyId,
            'period_start' => $start,
        ], [
            'name' => '[DÉMO] Paie ' . now()->format('m/Y'),
            'period_end' => $end,
            'payment_date' => $end,
            'status' => 'calculated',
            'notes' => '[DÉMO] Données fictives de démonstration',
        ]);

        $this->insertOnce('pay_items', [
            'company_id' => $this->companyId,
            'code' => $this->code('PAY-BASE'),
        ], [
            'name' => '[DÉMO] Salaire de base',
            'type' => 'earning',
            'calculation_method' => 'fixed',
            'base_type' => 'base_salary',
            'is_taxable' => true,
            'is_subject_to_contributions' => true,
            'is_visible_on_payslip' => true,
            'display_order' => 1,
            'is_active' => true,
        ]);
        $transportPayItemId = $this->insertOnce('pay_items', [
            'company_id' => $this->companyId,
            'code' => $this->code('PAY-TRANSPORT'),
        ], [
            'name' => '[DÉMO] Prime de transport',
            'type' => 'earning',
            'calculation_method' => 'fixed',
            'base_type' => 'custom',
            'is_taxable' => true,
            'is_subject_to_contributions' => true,
            'is_visible_on_payslip' => true,
            'display_order' => 2,
            'is_active' => true,
        ]);
        $payslipPayItems = [
            ['code' => 'PAY-CNPS-EMP', 'name' => '[DÉMO] Cotisation CNPS salariale', 'type' => 'employee_contribution', 'rate' => 6.3, 'order' => 10],
            ['code' => 'PAY-ITS', 'name' => '[DÉMO] Impôt sur salaire', 'type' => 'tax', 'rate' => 5, 'order' => 20],
            ['code' => 'PAY-CNPS-ER', 'name' => '[DÉMO] Cotisation CNPS patronale', 'type' => 'employer_contribution', 'rate' => 7.7, 'order' => 30],
            ['code' => 'PAY-AT', 'name' => '[DÉMO] Accidents du travail', 'type' => 'employer_contribution', 'rate' => 2, 'order' => 31],
        ];
        foreach ($payslipPayItems as &$item) {
            $item['id'] = $this->insertOnce('pay_items', [
                'company_id' => $this->companyId,
                'code' => $this->code($item['code']),
            ], [
                'name' => $item['name'],
                'type' => $item['type'],
                'calculation_method' => 'percentage_base',
                'base_type' => 'base_salary',
                'is_taxable' => false,
                'is_subject_to_contributions' => false,
                'is_visible_on_payslip' => true,
                'display_order' => $item['order'],
                'is_active' => true,
            ]);
        }
        unset($item);

        $contributionId = $this->insertOnce('social_contributions', [
            'code' => $this->code('CNPS'),
        ], [
            'name' => '[DÉMO] Cotisation sociale',
            'organism' => 'CNPS',
            'is_active' => true,
        ]);
        $rateIdentity = [
            'social_contribution_id' => $contributionId,
            'effective_from' => now()->startOfYear()->toDateString(),
        ];
        $rateValues = [
            'employee_rate' => 6.3,
            'employer_rate' => 7.7,
            'ceiling' => 1200000,
            'is_active' => true,
        ];
        $this->insertOnce('social_contribution_rates', $rateIdentity, $rateValues);
        $this->updateDemoRow('social_contribution_rates', $rateIdentity, $rateValues);

        foreach ($employees as $employee) {
            $gross = $employee['salary'] + 60000;
            $employeeCnpsBase = min($gross, 1200000);
            $employeeCnps = (int) round($employeeCnpsBase * 0.063);
            $incomeTax = (int) round($gross * 0.05);
            $deductions = $employeeCnps + $incomeTax;
            $employerCnps = (int) round($gross * 0.077);
            $workAccident = (int) round($gross * 0.02);
            $employerContributions = $employerCnps + $workAccident;
            $net = $gross - $deductions;
            $payslipValues = [
                'company_id' => $this->companyId,
                'status' => 'calculated',
                'period_start' => $start,
                'period_end' => $end,
                'base_salary' => $employee['salary'],
                'gross_salary' => $gross,
                'total_earnings' => $gross,
                'total_deductions' => $deductions,
                'net_salary' => $net,
                'employer_contributions' => $employerContributions,
                'taxable_income' => $gross - $employeeCnps,
                'income_tax' => $incomeTax,
            ];
            $payslipId = $this->insertOnce('payslips', [
                'pay_run_id' => $payRunId,
                'employee_id' => $employee['id'],
            ], $payslipValues);
            $this->updateDemoRow('payslips', [
                'id' => $payslipId,
                'company_id' => $this->companyId,
            ], $payslipValues);

            $legacyBaseLine = DB::table('payslip_items')
                ->where('payslip_id', $payslipId)
                ->where('name', '[DÉMO] Salaire de base')
                ->first();
            if ($legacyBaseLine) {
                DB::table('payslip_items')
                    ->where('id', $legacyBaseLine->id)
                    ->where('payslip_id', $payslipId)
                    ->update([
                        'pay_item_id' => $transportPayItemId,
                        'name' => '[DÉMO] Prime de transport',
                        'updated_at' => now(),
                    ]);
            }

            $transportLineIdentity = [
                'payslip_id' => $payslipId,
                'name' => '[DÉMO] Prime de transport',
            ];
            $transportLineValues = [
                'pay_item_id' => $transportPayItemId,
                'type' => 'earning',
                'base_amount' => 60000,
                'rate' => null,
                'amount' => 60000,
                'is_earning' => true,
                'display_order' => 2,
            ];
            $this->insertOnce('payslip_items', $transportLineIdentity, $transportLineValues);
            $this->updateDemoRow('payslip_items', $transportLineIdentity, $transportLineValues);

            foreach ($payslipPayItems as $item) {
                $amount = match ($item['code']) {
                    'PAY-CNPS-EMP' => $employeeCnps,
                    'PAY-ITS' => $incomeTax,
                    'PAY-CNPS-ER' => $employerCnps,
                    'PAY-AT' => $workAccident,
                };
                $lineIdentity = [
                    'payslip_id' => $payslipId,
                    'name' => $item['name'],
                ];
                $lineValues = [
                    'pay_item_id' => $item['id'],
                    'type' => $item['type'],
                    'base_amount' => $item['code'] === 'PAY-CNPS-EMP' ? $employeeCnpsBase : $gross,
                    'rate' => $item['rate'],
                    'amount' => $amount,
                    'is_earning' => false,
                    'display_order' => $item['order'],
                ];
                $this->insertOnce('payslip_items', $lineIdentity, $lineValues);
                $this->updateDemoRow('payslip_items', $lineIdentity, $lineValues);
            }
        }
    }

    private function seedSalesAndPurchasing(): void
    {
        $revenueAccountId = DB::table('accounts')
            ->where('company_id', $this->companyId)
            ->where('class_number', 7)
            ->orderBy('number')
            ->value('id');
        $expenseAccountId = DB::table('accounts')
            ->where('company_id', $this->companyId)
            ->where('class_number', 6)
            ->orderBy('number')
            ->value('id');

        if (! $revenueAccountId || ! $expenseAccountId) {
            throw new RuntimeException('The test company needs revenue and expense accounts first.');
        }

        $clientId = $this->insertOnce('clients', [
            'company_id' => $this->companyId,
            'code' => $this->code('CLI-001'),
        ], [
            'name' => '[DÉMO] Client Abidjan',
            'contact_name' => 'Contact fictif',
            'email' => "client-{$this->companyId}@example.invalid",
            'phone' => '+225 00 00 00 01',
            'account_number' => '411000',
            'payment_terms' => 30,
            'is_active' => true,
        ]);

        $supplierId = $this->insertOnce('suppliers', [
            'company_id' => $this->companyId,
            'code' => $this->code('SUP-001'),
        ], [
            'name' => '[DÉMO] Fournisseur Abidjan',
            'contact_name' => 'Contact fictif',
            'email' => "supplier-{$this->companyId}@example.invalid",
            'phone' => '+225 00 00 00 02',
            'account_number' => '401000',
            'payment_terms' => 30,
            'is_active' => true,
        ]);

        $salesOrderId = $this->insertOnce('sales_orders', [
            'company_id' => $this->companyId,
            'reference' => $this->code('SO-001'),
        ], [
            'client_id' => $clientId,
            'order_date' => now()->subDays(8)->toDateString(),
            'validity_date' => now()->addDays(22)->toDateString(),
            'status' => 'accepted',
            'total_ht' => 1200000,
            'total_tax' => 216000,
            'total_ttc' => 1416000,
            'notes' => '[DÉMO] Commande de vente',
        ]);
        $this->insertOnce('sales_order_items', [
            'sales_order_id' => $salesOrderId,
            'description' => '[DÉMO] Prestation de conseil',
        ], [
            'quantity' => 1,
            'unit_price' => 1200000,
            'total_ht' => 1200000,
            'total_tax' => 216000,
            'total_ttc' => 1416000,
            'tax_rate' => 18,
        ]);

        $salesInvoiceId = $this->insertOnce('sales_invoices', [
            'company_id' => $this->companyId,
            'reference' => $this->code('INV-001'),
        ], [
            'client_id' => $clientId,
            'sales_order_id' => $salesOrderId,
            'invoice_date' => now()->subDays(12)->toDateString(),
            'due_date' => now()->addDays(18)->toDateString(),
            'status' => 'pending',
            'total_ht' => 850000,
            'total_tax' => 153000,
            'total_ttc' => 1003000,
            'amount_paid' => 0,
            'notes' => '[DÉMO] Facture de vente',
        ]);
        $this->insertOnce('sales_invoice_items', [
            'sales_invoice_id' => $salesInvoiceId,
            'description' => '[DÉMO] Prestation de conseil',
        ], [
            'account_id' => $revenueAccountId,
            'quantity' => 1,
            'unit_price' => 850000,
            'total_ht' => 850000,
            'total_tax' => 153000,
            'total_ttc' => 1003000,
            'tax_rate' => 18,
        ]);

        $paidSalesInvoiceId = $this->insertOnce('sales_invoices', [
            'company_id' => $this->companyId,
            'reference' => $this->code('INV-002'),
        ], [
            'client_id' => $clientId,
            'invoice_date' => now()->subDays(20)->toDateString(),
            'due_date' => now()->subDays(5)->toDateString(),
            'status' => 'paid',
            'total_ht' => 400000,
            'total_tax' => 72000,
            'total_ttc' => 472000,
            'amount_paid' => 472000,
            'notes' => '[DÉMO] Facture de vente réglée',
        ]);
        $this->insertOnce('sales_invoice_items', [
            'sales_invoice_id' => $paidSalesInvoiceId,
            'description' => '[DÉMO] Assistance informatique',
        ], [
            'account_id' => $revenueAccountId,
            'quantity' => 1,
            'unit_price' => 400000,
            'total_ht' => 400000,
            'total_tax' => 72000,
            'total_ttc' => 472000,
            'tax_rate' => 18,
        ]);
        $this->insertOnce('customer_payments', [
            'company_id' => $this->companyId,
            'reference' => $this->code('REC-001'),
        ], [
            'client_id' => $clientId,
            'sales_invoice_id' => $paidSalesInvoiceId,
            'payment_date' => now()->subDays(5)->toDateString(),
            'payment_method' => 'bank',
            'amount' => 472000,
            'notes' => '[DÉMO] Règlement de facture',
        ]);

        $purchaseOrderId = $this->insertOnce('purchase_orders', [
            'company_id' => $this->companyId,
            'reference' => $this->code('PO-001'),
        ], [
            'supplier_id' => $supplierId,
            'order_date' => now()->subDays(6)->toDateString(),
            'expected_date' => now()->addDays(10)->toDateString(),
            'status' => 'approved',
            'total_ht' => 420000,
            'total_tax' => 75600,
            'total_ttc' => 495600,
            'notes' => '[DÉMO] Commande d’achat',
        ]);
        $this->insertOnce('purchase_order_items', [
            'purchase_order_id' => $purchaseOrderId,
            'description' => '[DÉMO] Fournitures de bureau',
        ], [
            'quantity' => 1,
            'unit_price' => 420000,
            'total_ht' => 420000,
            'total_tax' => 75600,
            'total_ttc' => 495600,
            'tax_rate' => 18,
        ]);

        $purchaseInvoiceId = $this->insertOnce('purchase_invoices', [
            'company_id' => $this->companyId,
            'reference' => $this->code('PINV-001'),
        ], [
            'supplier_id' => $supplierId,
            'purchase_order_id' => $purchaseOrderId,
            'supplier_invoice_number' => $this->code('SUP-INV-001'),
            'invoice_date' => now()->subDays(4)->toDateString(),
            'due_date' => now()->addDays(26)->toDateString(),
            'status' => 'pending',
            'total_ht' => 250000,
            'total_tax' => 45000,
            'total_ttc' => 295000,
            'amount_paid' => 0,
            'notes' => '[DÉMO] Facture d’achat',
        ]);
        $this->insertOnce('purchase_invoice_items', [
            'purchase_invoice_id' => $purchaseInvoiceId,
            'description' => '[DÉMO] Fournitures de bureau',
        ], [
            'account_id' => $expenseAccountId,
            'quantity' => 1,
            'unit_price' => 250000,
            'total_ht' => 250000,
            'total_tax' => 45000,
            'total_ttc' => 295000,
            'tax_rate' => 18,
        ]);

        $paidPurchaseInvoiceId = $this->insertOnce('purchase_invoices', [
            'company_id' => $this->companyId,
            'reference' => $this->code('PINV-002'),
        ], [
            'supplier_id' => $supplierId,
            'supplier_invoice_number' => $this->code('SUP-INV-002'),
            'invoice_date' => now()->subDays(18)->toDateString(),
            'due_date' => now()->subDays(3)->toDateString(),
            'status' => 'paid',
            'total_ht' => 180000,
            'total_tax' => 32400,
            'total_ttc' => 212400,
            'amount_paid' => 212400,
            'notes' => '[DÉMO] Facture d’achat réglée',
        ]);
        $this->insertOnce('purchase_invoice_items', [
            'purchase_invoice_id' => $paidPurchaseInvoiceId,
            'description' => '[DÉMO] Consommables informatiques',
        ], [
            'account_id' => $expenseAccountId,
            'quantity' => 1,
            'unit_price' => 180000,
            'total_ht' => 180000,
            'total_tax' => 32400,
            'total_ttc' => 212400,
            'tax_rate' => 18,
        ]);
        $this->insertOnce('supplier_payments', [
            'company_id' => $this->companyId,
            'reference' => $this->code('PAY-SUP-001'),
        ], [
            'supplier_id' => $supplierId,
            'purchase_invoice_id' => $paidPurchaseInvoiceId,
            'payment_date' => now()->subDays(3)->toDateString(),
            'payment_method' => 'bank',
            'amount' => 212400,
            'notes' => '[DÉMO] Règlement de facture fournisseur',
        ]);
    }

    private function seedInventory(): void
    {
        foreach ([
            ['001', 'Cartouches imprimante', 18, 12500, 5],
            ['002', 'Rames de papier A4', 42, 3500, 10],
            ['003', 'Clés USB 32 Go', 3, 5000, 8],
        ] as [$suffix, $name, $quantity, $unitCost, $threshold]) {
            $itemId = $this->insertOnce('stock_items', [
                'company_id' => $this->companyId,
                'code' => $this->code("STK-{$suffix}"),
            ], [
                'name' => "[DÉMO] {$name}",
                'category' => '[DÉMO] Fournitures',
                'unit' => 'unité',
                'quantity_on_hand' => $quantity,
                'unit_cost' => $unitCost,
                'reorder_threshold' => $threshold,
                'is_active' => true,
            ]);

            $this->insertOnce('stock_movements', [
                'company_id' => $this->companyId,
                'reference' => $this->code("STK-MV-{$suffix}"),
            ], [
                'stock_item_id' => $itemId,
                'type' => 'in',
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'note' => '[DÉMO] Réception de stock',
                'movement_date' => now()->subDays(3)->toDateString(),
            ]);
        }
    }

    private function seedTreasury(): void
    {
        $accountId = DB::table('accounts')
            ->where('company_id', $this->companyId)
            ->where('number', 'like', '52%')
            ->orderBy('number')
            ->value('id');

        $periodStart = now()->subMonth()->startOfMonth();
        $periodEnd = now()->subMonth()->endOfMonth();
        $statementId = $this->insertOnce('bank_statements', [
            'company_id' => $this->companyId,
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
        ], [
            'account_id' => $accountId,
            'opening_balance' => 1250000,
            'closing_balance' => 1480000,
            'status' => 'draft',
        ]);

        $this->insertOnce('bank_statement_lines', [
            'bank_statement_id' => $statementId,
            'reference' => $this->code('BANK-LINE-001'),
        ], [
            'transaction_date' => $periodEnd->copy()->subDays(5)->toDateString(),
            'description' => '[DÉMO] Virement client reçu',
            'debit' => 230000,
            'credit' => 0,
            'status' => 'unmatched',
        ]);

        $cashStart = now()->startOfMonth();
        $cashEnd = now()->endOfMonth();
        $registerId = $this->insertOnce('cash_registers', [
            'company_id' => $this->companyId,
            'period_start' => $cashStart->toDateString(),
            'period_end' => $cashEnd->toDateString(),
        ], [
            'opening_balance' => 100000,
            'closing_balance' => 145000,
            'status' => 'open',
        ]);

        $this->insertOnce('cash_transactions', [
            'cash_register_id' => $registerId,
            'reference' => $this->code('CASH-IN-001'),
        ], [
            'transaction_date' => now()->subDays(2)->toDateString(),
            'description' => '[DÉMO] Encaissement client',
            'type' => 'in',
            'amount' => 60000,
            'status' => 'recorded',
        ]);
        $this->insertOnce('cash_transactions', [
            'cash_register_id' => $registerId,
            'reference' => $this->code('CASH-OUT-001'),
        ], [
            'transaction_date' => now()->subDay()->toDateString(),
            'description' => '[DÉMO] Achat de fournitures',
            'type' => 'out',
            'amount' => 15000,
            'status' => 'recorded',
        ]);
    }

    private function seedAssets(): void
    {
        foreach ([
            ['001', 'Ordinateur portable', 1200000, 36],
            ['002', 'Mobilier de bureau', 850000, 60],
        ] as [$suffix, $name, $cost, $usefulLife]) {
            $assetId = $this->insertOnce('assets', [
                'code' => $this->code("ASSET-{$suffix}"),
            ], [
                'company_id' => $this->companyId,
                'name' => "[DÉMO] {$name}",
                'acquisition_date' => now()->subMonths(6)->toDateString(),
                'acquisition_cost' => $cost,
                'residual_value' => 0,
                'useful_life_months' => $usefulLife,
                'depreciation_method' => 'linear',
                'status' => 'active',
            ]);

            $amount = (int) round($cost / $usefulLife);
            $this->insertOnce('asset_depreciations', [
                'asset_id' => $assetId,
                'period' => now()->subMonth()->format('Y-m'),
            ], [
                'company_id' => $this->companyId,
                'depreciation_date' => now()->subMonth()->endOfMonth()->toDateString(),
                'amount' => $amount,
                'accumulated' => $amount,
                'net_book_value' => $cost - $amount,
                'status' => 'draft',
            ]);
        }
    }

    private function seedTaxAndCurrencyData(): void
    {
        $period = DB::table('periods')
            ->where('company_id', $this->companyId)
            ->orderByDesc('start_date')
            ->first();

        if (! $period) {
            throw new RuntimeException('The test company has no fiscal period for the VAT sample.');
        }

        $this->insertOnce('tax_declarations', [
            'company_id' => $this->companyId,
            'reference' => $this->code('TAX-VAT-001'),
        ], [
            'type' => 'vat',
            'period' => substr((string) $period->start_date, 0, 7),
            'due_date' => now()->addDays(8)->toDateString(),
            'status' => 'pending',
            'base_amount' => 850000,
            'tax_amount' => 108000,
            'notes' => '[DÉMO] Déclaration TVA fictive',
        ]);

        $this->insertOnce('vat_declarations', [
            'company_id' => $this->companyId,
            'period_id' => $period->id,
        ], [
            'reference' => $this->code('VAT-001'),
            'name' => '[DÉMO] Déclaration TVA',
            'period_start' => $period->start_date,
            'period_end' => $period->end_date,
            'due_date' => now()->addDays(8)->toDateString(),
            'total_sales_ht' => 850000,
            'total_vat_collected' => 153000,
            'total_purchases_ht' => 250000,
            'total_vat_deductible' => 45000,
            'vat_to_pay' => 108000,
            'status' => 'calculated',
            'notes' => '[DÉMO] Déclaration fictive',
        ]);

        foreach ([
            ['VAT', 'Déclaration TVA [DÉMO]', now()->addDays(8)],
            ['PAYROLL', 'Déclaration sociale [DÉMO]', now()->addDays(12)],
        ] as [$type, $name, $dueDate]) {
            $this->insertOnce('fiscal_deadlines', [
                'company_id' => $this->companyId,
                'type' => $type,
                'name' => $name,
            ], [
                'due_date' => $dueDate->toDateString(),
                'status' => 'pending',
                'notes' => '[DÉMO] Échéance fictive',
            ]);
        }

        foreach ([
            ['EUR', 'Euro', 655.957],
            ['USD', 'Dollar américain', 605.5],
        ] as [$code, $name, $rate]) {
            $this->insertOnce('exchange_rates', [
                'company_id' => $this->companyId,
                'currency_code' => $code,
                'effective_from' => now()->startOfYear()->toDateString(),
            ], [
                'currency_name' => $name,
                'rate_to_base' => $rate,
                'is_active' => true,
            ]);
        }
    }

    private function insertOnce(string $table, array $identity, array $values): int
    {
        $columns = $this->columns($table);
        foreach (array_keys($identity) as $column) {
            if (! in_array($column, $columns, true)) {
                throw new RuntimeException("Identity column [{$table}.{$column}] is missing.");
            }
        }

        $existing = DB::table($table)->where($identity)->first();
        if ($existing) {
            return (int) $existing->id;
        }

        $row = array_intersect_key(array_merge($identity, $values), array_flip($columns));
        if (in_array('created_at', $columns, true)) {
            $row['created_at'] = now();
        }
        if (in_array('updated_at', $columns, true)) {
            $row['updated_at'] = now();
        }

        return (int) DB::table($table)->insertGetId($row);
    }

    private function updateDemoRow(string $table, array $identity, array $values): void
    {
        $columns = $this->columns($table);
        $row = array_intersect_key($values, array_flip($columns));
        if (in_array('updated_at', $columns, true)) {
            $row['updated_at'] = now();
        }

        DB::table($table)->where($identity)->update($row);
    }

    private function columns(string $table): array
    {
        if (! array_key_exists($table, $this->columnCache)) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Required demo module table [{$table}] is missing.");
            }

            $this->columnCache[$table] = Schema::getColumnListing($table);
        }

        return $this->columnCache[$table];
    }

    private function code(string $value): string
    {
        return "DEMO-{$this->companyId}-{$value}";
    }
}
