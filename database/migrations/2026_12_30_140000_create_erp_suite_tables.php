<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('journal_items') && ! Schema::hasColumn('journal_items', 'lettering_code')) {
            Schema::table('journal_items', function (Blueprint $table): void {
                $table->string('lettering_code', 32)->nullable()->index();
            });
        }

        // Lot 1 : Comptabilité analytique
        Schema::create('cost_centers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name');
            $table->string('type', 20)->default('center'); // center | project | branch
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('analytic_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('journal_item_id')->constrained('journal_items')->cascadeOnDelete();
            $table->foreignId('cost_center_id')->constrained('cost_centers')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->decimal('percentage', 5, 2)->default(100);
            $table->timestamps();
            $table->index(['company_id', 'cost_center_id']);
        });

        // Lot 2 : Pointage, prêts/avances, solde de tout compte
        Schema::create('time_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('work_date');
            $table->decimal('hours_worked', 6, 2)->default(8);
            $table->decimal('overtime_15', 6, 2)->default(0);
            $table->decimal('overtime_50', 6, 2)->default(0);
            $table->decimal('overtime_75', 6, 2)->default(0);
            $table->decimal('overtime_100', 6, 2)->default(0);
            $table->decimal('absence_hours', 6, 2)->default(0);
            $table->string('source', 20)->default('manual'); // manual | csv
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'work_date']);
        });

        Schema::create('employee_loans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('reference', 40);
            $table->string('type', 20)->default('loan'); // loan | advance
            $table->decimal('principal_amount', 15, 2);
            $table->decimal('monthly_deduction', 15, 2);
            $table->decimal('remaining_balance', 15, 2);
            $table->string('start_period', 7); // YYYY-MM
            $table->string('status', 20)->default('active'); // active | settled | cancelled
            $table->foreignId('accounting_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'reference']);
        });

        Schema::create('employee_loan_repayments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_loan_id')->constrained('employee_loans')->cascadeOnDelete();
            $table->string('period', 7);
            $table->decimal('amount', 15, 2);
            $table->timestamp('paid_at');
            $table->timestamps();
        });

        Schema::create('end_of_contract_settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('termination_date');
            $table->string('reason', 40); // resignation | dismissal | retirement | mutual | end_cdd
            $table->decimal('years_of_service', 6, 2)->default(0);
            $table->decimal('average_monthly_salary', 15, 2)->default(0);
            $table->decimal('severance_pay', 15, 2)->default(0);
            $table->decimal('notice_pay', 15, 2)->default(0);
            $table->decimal('leave_days_remaining', 6, 2)->default(0);
            $table->decimal('leave_pay', 15, 2)->default(0);
            $table->decimal('total_gross', 15, 2)->default(0);
            $table->string('status', 20)->default('draft'); // draft | validated
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'employee_id']);
        });

        // Lot 3 : Portail client/fournisseur, FNE, Budgets, Campagnes d'inventaire
        Schema::create('portal_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('entity_type', 20); // client | supplier
            $table->unsignedBigInteger('entity_id');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'entity_type', 'entity_id']);
        });

        Schema::create('fne_certifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('sales_invoice_id')->unique()->constrained('sales_invoices')->cascadeOnDelete();
            $table->string('status', 20)->default('pending'); // pending | sandbox | certified | failed
            $table->string('fne_number', 80)->nullable();
            $table->text('qr_payload')->nullable();
            $table->timestamp('certified_at')->nullable();
            $table->json('response_summary')->nullable();
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('name');
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->decimal('annual_amount', 15, 2);
            $table->unsignedTinyInteger('warning_threshold_pct')->default(85);
            $table->timestamps();
            $table->index(['company_id', 'fiscal_year']);
        });

        Schema::create('inventory_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('code', 40);
            $table->string('name');
            $table->string('status', 20)->default('open'); // open | validated
            $table->timestamp('counted_at')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('inventory_campaign_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('inventory_campaign_id')->constrained('inventory_campaigns')->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained('stock_items')->cascadeOnDelete();
            $table->decimal('expected_qty', 15, 3)->default(0);
            $table->decimal('counted_qty', 15, 3)->nullable();
            $table->decimal('variance_qty', 15, 3)->default(0);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->timestamps();
            $table->unique(['inventory_campaign_id', 'stock_item_id']);
        });

        // Lot 4 : Échanges cabinet-client, règles d'import bancaire, OCR & anomalies
        Schema::create('cabinet_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('cabinet_id')->nullable()->constrained('cabinets')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('entity_type', 40)->nullable(); // invoice | entry | declaration | general
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->text('body');
            $table->string('attachment_name')->nullable();
            $table->string('attachment_path')->nullable();
            $table->boolean('is_document_request')->default(false);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
        });

        Schema::create('bank_categorization_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('keyword', 120);
            $table->foreignId('target_account_id')->constrained('accounts')->cascadeOnDelete();
            $table->foreignId('journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'is_active', 'priority']);
        });

        Schema::create('invoice_ocr_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('extracted_supplier')->nullable();
            $table->string('extracted_reference')->nullable();
            $table->date('extracted_date')->nullable();
            $table->decimal('extracted_ht', 15, 2)->nullable();
            $table->decimal('extracted_tax', 15, 2)->nullable();
            $table->decimal('extracted_ttc', 15, 2)->nullable();
            $table->unsignedTinyInteger('confidence')->default(0);
            $table->boolean('duplicate_warning')->default(false);
            $table->json('anomaly_flags')->nullable();
            $table->string('status', 20)->default('analyzed'); // analyzed | applied
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_ocr_scans');
        Schema::dropIfExists('bank_categorization_rules');
        Schema::dropIfExists('cabinet_messages');
        Schema::dropIfExists('inventory_campaign_lines');
        Schema::dropIfExists('inventory_campaigns');
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('fne_certifications');
        Schema::dropIfExists('portal_tokens');
        Schema::dropIfExists('end_of_contract_settlements');
        Schema::dropIfExists('employee_loan_repayments');
        Schema::dropIfExists('employee_loans');
        Schema::dropIfExists('time_entries');
        Schema::dropIfExists('analytic_lines');
        Schema::dropIfExists('cost_centers');

        if (Schema::hasTable('journal_items') && Schema::hasColumn('journal_items', 'lettering_code')) {
            Schema::table('journal_items', function (Blueprint $table): void {
                $table->dropColumn('lettering_code');
            });
        }
    }
};
