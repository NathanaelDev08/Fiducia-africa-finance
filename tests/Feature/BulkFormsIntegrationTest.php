<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Hr\Models\Employee;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Treasury\Models\CashRegister;
use App\Modules\Treasury\Models\BankStatement;
use App\Modules\Treasury\Models\BankStatementLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class BulkFormsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->company = Company::create([
            'name' => 'Entreprise de test',
            'slug' => 'entreprise-test',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);

        $user = User::factory()->create(['email' => 'admin@fiducia-africa.local']);
        $user->companies()->attach($this->company->id, [
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($user)->withSession([
            'active_company_id' => $this->company->id,
        ]);
    }

    public function test_bulk_employee_csv_import_persists_rows_and_reports_malformed_rows(): void
    {
        $rows = [['first_name', 'last_name', 'email', 'phone', 'hire_date']];

        for ($index = 1; $index <= 120; $index++) {
            $rows[] = [
                'Employé'.$index,
                'Test'.$index,
                "employe{$index}@example.test",
                '0700000000',
                '2026-01-01',
            ];
        }

        $rows[] = ['ligne-incomplète'];

        $this->from('/imports')
            ->post('/imports/employees', ['file' => $this->csvUpload('employees.csv', $rows)])
            ->assertRedirect('/imports')
            ->assertSessionHas('lastImport', [
                'type' => 'employés',
                'created' => 120,
                'errors' => 1,
            ]);

        $this->assertDatabaseCount('employees', 120);
        $this->assertDatabaseHas('employees', [
            'company_id' => $this->company->id,
            'first_name' => 'Employé120',
            'last_name' => 'Test120',
        ]);
    }

    public function test_import_templates_download_with_headers_expected_by_each_import(): void
    {
        $templates = [
            'employees' => 'first_name,last_name,email,phone,hire_date',
            'journal' => 'entry_date,journal_code,reference,description,account_number,debit,credit',
            'accounts' => 'number,name,class,type',
            'bank-statement' => 'date,reference,description,debit,credit',
            'cash-transactions' => 'transaction_date,reference,description,type,amount',
        ];

        foreach ($templates as $template => $headers) {
            $this->get(route('imports.templates.download', ['template' => $template]))
                ->assertOk()
                ->assertHeader('content-type', 'text/csv; charset=UTF-8')
                ->assertHeader('content-disposition', "attachment; filename=modele_{$template}.csv")
                ->assertStreamedContent($headers."\r\n");
        }

        $this->get(route('imports.templates.download', ['template' => 'unknown']))
            ->assertNotFound();
    }

    public function test_bulk_account_import_is_visible_on_the_accounting_screen(): void
    {
        $rows = [['Numéro', 'Libellé', 'Classe', 'Type']];

        for ($index = 1; $index <= 120; $index++) {
            $rows[] = [
                '4'.str_pad((string) $index, 5, '0', STR_PAD_LEFT),
                'Compte fournisseur '.$index,
                '4',
                'liability',
            ];
        }

        $this->from('/comptabilite/plan-comptable')
            ->post('/accounting/accounts/import', ['file' => $this->csvUpload('accounts.csv', $rows)])
            ->assertRedirect('/comptabilite/plan-comptable')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('accounts', 120);

        $this->get('/comptabilite/plan-comptable')
            ->assertRedirect(route('accounting.index', ['tab' => 'settings']));

        $this->get(route('accounting.index', ['tab' => 'settings']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Accounting/Index', false)
                ->has('accounts', 120)
                ->where('accounts.0.name', 'Compte fournisseur 1')
            );
    }

    public function test_excel_account_import_and_export_use_the_company_chart(): void
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray([
            ['Numéro', 'Libellé', 'Classe', 'Type'],
            ['411000', 'Clients Excel', 4, 'asset'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'accounts-');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        try {
            $upload = UploadedFile::fake()->createWithContent('accounts.xlsx', file_get_contents($path));

            $this->from('/comptabilite/plan-comptable')
                ->post('/accounting/accounts/import', ['file' => $upload])
                ->assertRedirect('/comptabilite/plan-comptable')
                ->assertSessionHasNoErrors();
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseHas('accounts', [
            'company_id' => $this->company->id,
            'number' => '411000',
            'name' => 'Clients Excel',
        ]);

        $export = $this->get(route('accounting.accounts.export'))
            ->assertOk()
            ->assertDownload('plan-comptable.xlsx')
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $exportPath = tempnam(sys_get_temp_dir(), 'exported-accounts-');
        file_put_contents($exportPath, $export->streamedContent());
        $exportedSpreadsheet = IOFactory::load($exportPath);
        $this->assertSame('Numéro', $exportedSpreadsheet->getActiveSheet()->getCell('A1')->getValue());
        $this->assertSame('411000', (string) $exportedSpreadsheet->getActiveSheet()->getCell('A2')->getValue());
        $this->assertSame('Clients Excel', $exportedSpreadsheet->getActiveSheet()->getCell('B2')->getValue());
        $exportedSpreadsheet->disconnectWorksheets();
        @unlink($exportPath);
    }

    public function test_first_manual_account_creation_also_initializes_the_required_chart_slug(): void
    {
        $this->post('/accounting/accounts', [
            'number' => '411000',
            'name' => 'Clients',
            'class_number' => 4,
            'type' => 'asset',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $chart = ChartAccount::where('company_id', $this->company->id)->firstOrFail();

        $this->assertSame('syscohada', $chart->slug);
        $this->assertDatabaseHas('accounts', [
            'company_id' => $this->company->id,
            'chart_account_id' => $chart->id,
            'number' => '411000',
            'name' => 'Clients',
        ]);
    }

    public function test_bulk_journal_import_groups_two_hundred_lines_into_one_hundred_entries(): void
    {
        $chart = ChartAccount::create([
            'company_id' => $this->company->id,
            'name' => 'Plan de test',
            'slug' => 'plan-test',
        ]);

        $debitAccount = Account::create([
            'company_id' => $this->company->id,
            'chart_account_id' => $chart->id,
            'number' => '411000',
            'name' => 'Clients',
            'class_number' => 4,
            'type' => 'asset',
        ]);
        $creditAccount = Account::create([
            'company_id' => $this->company->id,
            'chart_account_id' => $chart->id,
            'number' => '701000',
            'name' => 'Prestations',
            'class_number' => 7,
            'type' => 'revenue',
        ]);
        Journal::create([
            'company_id' => $this->company->id,
            'code' => 'VE',
            'name' => 'Ventes',
            'type' => 'sales',
        ]);

        $rows = [['entry_date', 'journal_code', 'reference', 'description', 'account_number', 'debit', 'credit']];

        for ($index = 1; $index <= 100; $index++) {
            $reference = 'BATCH-'.$index;
            $rows[] = ['2026-12-01', 'VE', $reference, 'Vente '.$index, $debitAccount->number, '1000', '0'];
            $rows[] = ['2026-12-01', 'VE', $reference, 'Vente '.$index, $creditAccount->number, '0', '1000'];
        }

        $this->from('/imports')
            ->post('/imports/journal', ['file' => $this->csvUpload('journal.csv', $rows)])
            ->assertRedirect('/imports')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('journal_entries', 100);
        $this->assertDatabaseCount('journal_items', 200);
        $this->assertSame(
            100,
            JournalEntry::where('company_id', $this->company->id)->count()
        );
    }

    public function test_cash_register_and_bulk_csv_round_trip_to_inertia_and_export(): void
    {
        $this->from('/tresorerie?tab=cash')
            ->post('/tresorerie/cash/registers', [
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'opening_balance' => 10000,
                'closing_balance' => 25000,
            ])
            ->assertRedirect('/tresorerie?tab=cash')
            ->assertSessionHasNoErrors();

        $register = CashRegister::where('company_id', $this->company->id)->firstOrFail();
        $rows = [['transaction_date', 'reference', 'description', 'type', 'amount']];

        for ($index = 1; $index <= 120; $index++) {
            $rows[] = [
                '2026-12-'.str_pad((string) (($index % 28) + 1), 2, '0', STR_PAD_LEFT),
                'TX-'.$index,
                'Transaction '.$index,
                $index % 2 === 0 ? 'in' : 'out',
                '125.50',
            ];
        }

        $rows[] = ['date-invalide', 'TX-BAD-DATE', 'Date invalide', 'in', '50'];
        $rows[] = ['2026-12-05', 'TX-BAD-AMOUNT', 'Montant invalide', 'out', '-10'];

        $this->from('/tresorerie?tab=cash')
            ->post('/tresorerie/cash/import', [
                'register_id' => $register->id,
                'file' => $this->csvUpload('cash.csv', $rows),
            ])
            ->assertRedirect('/tresorerie?tab=cash')
            ->assertSessionHas('success', '120 transaction(s) importée(s), 2 erreur(s).');

        $this->assertDatabaseCount('cash_transactions', 120);
        $this->assertDatabaseMissing('cash_transactions', [
            'cash_register_id' => $register->id,
            'reference' => 'TX-BAD-DATE',
        ]);

        $jsonRows = [];
        for ($index = 1; $index <= 10; $index++) {
            $jsonRows[] = [
                'transaction_date' => '2026-12-15',
                'reference' => 'JSON-'.$index,
                'description' => 'Transaction JSON '.$index,
                'type' => $index % 2 === 0 ? 'debit' : 'credit',
                'amount' => 75,
            ];
        }
        $jsonRows[] = [
            'transaction_date' => 'date-invalide',
            'reference' => 'JSON-BAD-DATE',
            'type' => 'in',
            'amount' => 75,
        ];

        $this->from('/tresorerie?tab=cash')
            ->post('/tresorerie/cash/import', [
                'register_id' => $register->id,
                'file' => UploadedFile::fake()->createWithContent(
                    'cash.json',
                    json_encode($jsonRows, JSON_THROW_ON_ERROR)
                ),
            ])
            ->assertRedirect('/tresorerie?tab=cash')
            ->assertSessionHas('success', '10 transaction(s) importée(s), 1 erreur(s).');

        $this->assertDatabaseCount('cash_transactions', 130);

        $this->get('/tresorerie?tab=cash')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Treasury/Index', false)
                ->has('cashTransactions', 130)
            );

        $this->get('/tresorerie/cash/export/json?register_id='.$register->id)
            ->assertOk()
            ->assertJsonCount(130);
    }

    public function test_bank_statement_csv_import_persists_lines(): void
    {
        $rows = [
            ['date', 'reference', 'description', 'debit', 'credit'],
            ['2026-12-01', 'BAN-001', 'Retrait guichet', '50000', '0'],
            ['2026-12-02', 'BAN-002', 'Versement client', '0', '125000'],
        ];

        $this->from('/tresorerie?tab=statements')
            ->post('/tresorerie/statements/import', [
                'file' => $this->csvUpload('statement.csv', $rows),
            ])
            ->assertRedirect('/tresorerie?tab=statements')
            ->assertSessionHas('success', '2 ligne(s) importée(s).');

        $statement = BankStatement::where('company_id', $this->company->id)->firstOrFail();
        $this->assertDatabaseCount('bank_statement_lines', 2);
        $this->assertSame(2, $statement->lines()->count());
        $this->assertDatabaseHas('bank_statement_lines', [
            'bank_statement_id' => $statement->id,
            'reference' => 'BAN-002',
            'credit' => 125000,
        ]);
    }

    public function test_sales_and_purchasing_multi_line_forms_persist_calculated_totals(): void
    {
        $this->post('/ventes/clients', [
            'code' => 'CLI-BULK-001',
            'name' => 'Client de test',
            'email' => 'client@example.test',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $client = Client::where('company_id', $this->company->id)->firstOrFail();
        $salesItems = $this->lineItems(100, 2, 125);

        $this->post('/ventes/orders', [
            'client_id' => $client->id,
            'validity_date' => '2026-12-31',
            'items' => $salesItems,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/ventes/invoices', [
            'client_id' => $client->id,
            'invoice_date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'items' => $salesItems,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $salesOrder = SalesOrder::where('company_id', $this->company->id)->firstOrFail();
        $salesInvoice = SalesInvoice::where('company_id', $this->company->id)->firstOrFail();

        $this->assertSame(100, $salesOrder->items()->count());
        $this->assertEquals(29500, (float) $salesInvoice->total_ttc);

        $this->post('/ventes/payments', [
            'client_id' => $client->id,
            'sales_invoice_id' => $salesInvoice->id,
            'payment_date' => '2026-12-10',
            'payment_method' => 'mobile',
            'amount' => 500,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->get('/ventes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sales/Index', false)
                ->has('clients', 1)
                ->has('orders', 1)
                ->has('invoices', 1)
                ->has('payments', 1)
                ->where('invoices.0.total_ttc', 29500)
            );

        $this->post('/achats/suppliers', [
            'code' => 'SUP-BULK-001',
            'name' => 'Fournisseur de test',
            'email' => 'supplier@example.test',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $supplier = Supplier::where('company_id', $this->company->id)->firstOrFail();
        $purchaseItems = $this->lineItems(100, 1, 50);

        $this->post('/achats/orders', [
            'supplier_id' => $supplier->id,
            'expected_date' => '2026-12-31',
            'items' => $purchaseItems,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/achats/invoices', [
            'supplier_id' => $supplier->id,
            'supplier_invoice_number' => 'FOURN-001',
            'invoice_date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'items' => $purchaseItems,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $purchaseOrder = PurchaseOrder::where('company_id', $this->company->id)->firstOrFail();
        $purchaseInvoice = PurchaseInvoice::where('company_id', $this->company->id)->firstOrFail();

        $this->assertSame(100, $purchaseOrder->items()->count());
        $this->assertEquals(5900, (float) $purchaseInvoice->total_ttc);

        $this->post('/achats/payments', [
            'supplier_id' => $supplier->id,
            'purchase_invoice_id' => $purchaseInvoice->id,
            'payment_date' => '2026-12-10',
            'payment_method' => 'check',
            'amount' => 500,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->get('/achats')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Purchasing/Index', false)
                ->has('suppliers', 1)
                ->has('orders', 1)
                ->has('invoices', 1)
                ->has('payments', 1)
                ->where('invoices.0.total_ttc', 5900)
            );
    }

    public function test_employee_form_photo_and_document_uploads_persist_to_database_and_storage(): void
    {
        Storage::fake('s3');
        config(['filesystems.uploads_disk' => 's3']);

        $this->post('/hr/employees', [
            'first_name' => 'Aminata',
            'last_name' => 'Test',
            'email' => 'aminata@example.test',
            'hire_date' => '2026-01-01',
            'payment_method' => 'bank',
        ])->assertRedirect('/hr?tab=employes')->assertSessionHasNoErrors();

        $employee = Employee::where('company_id', $this->company->id)->firstOrFail();

        $this->post('/hr/employees/'.$employee->id.'/photo', [
            'photo' => UploadedFile::fake()->image('employee.png'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/hr/documents', [
            'employee_id' => $employee->id,
            'document_type' => 'contract',
            'name' => 'Contrat de test',
            'file' => UploadedFile::fake()->create('contrat.pdf', 100, 'application/pdf'),
            'expires_at' => '2027-12-31',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $employee->refresh();
        $this->assertNotNull($employee->photo_path);
        Storage::disk('s3')->assertExists($employee->photo_path);

        $document = $employee->documents()->firstOrFail();
        $this->assertNotNull($document->file_path);
        Storage::disk('s3')->assertExists($document->file_path);
    }

    public function test_main_data_entry_pages_render_for_an_authenticated_company_admin(): void
    {
        $paths = [
            '/dashboard',
            '/comptabilite',
            '/comptabilite/ecritures/nouvelle',
            '/comptabilite/analyse',
            '/comptabilite/grand-livre',
            '/hr',
            '/hr/employees',
            '/hr/employees/create',
            '/hr/referentials',
            '/rh/contrats',
            '/rh/departements',
            '/rh/conges',
            '/achats',
            '/ventes',
            '/immobilisations',
            '/stock',
            '/tresorerie?tab=cash',
            '/paie',
            '/paie/create',
            '/paie/bulletins',
            '/paie/calculs',
            '/paie/integration',
            '/paie/rubriques',
            '/paie/journal',
            '/fiscalite',
            '/fiscalite/echeancier',
            '/fiscalite/parametres',
            '/rapports',
            '/rapports/rh',
            '/rapports/paie',
            '/rapports/fiscaux',
            '/rapports',
            '/profile',
            '/devises',
            '/notifications',
            '/imports',
            '/recherche',
            '/feedback',
            '/parametrage',
            '/documents',
        ];

        foreach ($paths as $path) {
            $response = $this->get($path);
            $this->assertSame(200, $response->getStatusCode(), 'Unexpected response for '.$path);
        }

        $this->get('/comptabilite/plan-comptable')->assertRedirect('/comptabilite?tab=settings');
        $this->get('/comptabilite/journaux')->assertRedirect('/comptabilite?tab=journals');
        $this->get('/comptabilite/balance')->assertRedirect('/comptabilite/analyse?tab=balance');
        $this->get('/rapports/balance')->assertRedirect('/rapports?tab=balance');
        $this->get('/rapports/resultat')->assertRedirect('/rapports?tab=resultat');
        $this->get('/rapports/bilan')->assertRedirect('/rapports?tab=bilan');
    }

    public function test_accounting_pages_allow_active_company_admin_role_without_a_global_role(): void
    {
        $this->get('/comptabilite')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Accounting/Index', false)
                ->has('entries')
                ->has('accounts')
                ->has('journals')
            );

        $this->get('/comptabilite/ecritures/nouvelle')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Accounting/CreateEcriture', false)
                ->has('journals')
                ->has('accounts')
            );
    }

    private function lineItems(int $count, int $quantity, int $unitPrice): array
    {
        return array_map(
            fn (int $index): array => [
                'description' => 'Ligne de test '.$index,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'tax_rate' => 18,
            ],
            range(1, $count)
        );
    }

    private function csvUpload(string $filename, array $rows): UploadedFile
    {
        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return UploadedFile::fake()->createWithContent($filename, $contents);
    }
}
