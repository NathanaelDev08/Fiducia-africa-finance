<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_order_items')) {
            Schema::table('sales_order_items', function (Blueprint $table): void {
                if (! Schema::hasColumn('sales_order_items', 'converted_quantity')) {
                    $table->decimal('converted_quantity', 18, 4)->default(0);
                }
            });
        }

        if (Schema::hasTable('sales_orders')) {
            Schema::table('sales_orders', function (Blueprint $table): void {
                if (! Schema::hasColumn('sales_orders', 'signature_name')) {
                    $table->string('signature_name')->nullable();
                }
                if (! Schema::hasColumn('sales_orders', 'signed_at')) {
                    $table->timestamp('signed_at')->nullable();
                }
                if (! Schema::hasColumn('sales_orders', 'signature_data')) {
                    $table->longText('signature_data')->nullable();
                }
            });
        }

        Schema::create('erp_credit_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 50)->unique();
            $table->decimal('amount', 18, 2);
            $table->string('method', 20);
            $table->string('status', 20)->default('draft');
            $table->timestamp('refunded_at')->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('accounting_entry_id')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'sales_invoice_id', 'status']);
        });

        if (Schema::hasTable('sales_invoices')) {
            Schema::table('sales_invoices', function (Blueprint $table): void {
                if (! Schema::hasColumn('sales_invoices', 'recurring_source_id')) {
                    $table->unsignedBigInteger('recurring_source_id')->nullable();
                }
                if (! Schema::hasColumn('sales_invoices', 'recurring_period_key')) {
                    $table->string('recurring_period_key', 30)->nullable();
                }
            });
        }

        Schema::create('erp_treasury_forecasts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('snapshot_date');
            $table->decimal('forecast_30', 18, 2);
            $table->decimal('forecast_60', 18, 2);
            $table->decimal('forecast_90', 18, 2);
            $table->decimal('opening_cash', 18, 2)->default(0);
            $table->json('details')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'snapshot_date']);
        });

        Schema::create('erp_notification_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('channel', 20);
            $table->boolean('enabled')->default(true);
            $table->json('categories')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'user_id', 'channel']);
        });

        Schema::create('erp_approval_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 40);
            $table->string('department')->nullable();
            $table->decimal('minimum_amount', 18, 2)->default(0);
            $table->unsignedSmallInteger('approval_level')->default(1);
            $table->foreignId('approver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'entity_type', 'is_active']);
        });

        Schema::create('erp_approval_delegations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delegator_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('delegate_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'delegator_id', 'is_active']);
        });

        Schema::create('erp_offline_sync_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_batch_id', 100);
            $table->string('status', 20)->default('received');
            $table->json('payload');
            $table->json('result')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'client_batch_id']);
        });

        if (Schema::hasTable('financial_attachments')) {
            Schema::table('financial_attachments', function (Blueprint $table): void {
                if (! Schema::hasColumn('financial_attachments', 'document_type')) {
                    $table->string('document_type', 40)->nullable();
                }
                if (! Schema::hasColumn('financial_attachments', 'is_mandatory')) {
                    $table->boolean('is_mandatory')->default(false);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_offline_sync_batches');
        Schema::dropIfExists('erp_approval_delegations');
        Schema::dropIfExists('erp_approval_rules');
        Schema::dropIfExists('erp_notification_settings');
        Schema::dropIfExists('erp_treasury_forecasts');
        Schema::dropIfExists('erp_credit_refunds');

        if (Schema::hasTable('sales_order_items') && Schema::hasColumn('sales_order_items', 'converted_quantity')) {
            Schema::table('sales_order_items', fn (Blueprint $table) => $table->dropColumn('converted_quantity'));
        }
        if (Schema::hasTable('sales_invoices')) {
            Schema::table('sales_invoices', function (Blueprint $table): void {
                foreach (['recurring_source_id', 'recurring_period_key'] as $column) {
                    if (Schema::hasColumn('sales_invoices', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        if (Schema::hasTable('sales_orders')) {
            Schema::table('sales_orders', function (Blueprint $table): void {
                foreach (['signature_name', 'signed_at', 'signature_data'] as $column) {
                    if (Schema::hasColumn('sales_orders', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        if (Schema::hasTable('financial_attachments')) {
            Schema::table('financial_attachments', function (Blueprint $table): void {
                foreach (['document_type', 'is_mandatory'] as $column) {
                    if (Schema::hasColumn('financial_attachments', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
