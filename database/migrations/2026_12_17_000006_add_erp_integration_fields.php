<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales_invoice_items', 'purchase_invoice_items', 'sales_order_items', 'purchase_order_items'] as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                    if (! Schema::hasColumn($tableName, 'stock_item_id')) {
                        $table->foreignId('stock_item_id')->nullable()->constrained('stock_items')->nullOnDelete();
                    }
                });
            }
        }

        if (Schema::hasTable('stock_items')) {
            Schema::table('stock_items', function (Blueprint $table): void {
                if (! Schema::hasColumn('stock_items', 'warehouse_id')) {
                    $table->unsignedBigInteger('warehouse_id')->nullable();
                }
                if (! Schema::hasColumn('stock_items', 'lot_number')) {
                    $table->string('lot_number')->nullable();
                }
                if (! Schema::hasColumn('stock_items', 'costing_method')) {
                    $table->string('costing_method', 20)->default('average');
                }
            });
        }

        if (Schema::hasTable('stock_movements')) {
            Schema::table('stock_movements', function (Blueprint $table): void {
                if (! Schema::hasColumn('stock_movements', 'warehouse_id')) {
                    $table->unsignedBigInteger('warehouse_id')->nullable();
                }
                if (! Schema::hasColumn('stock_movements', 'lot_number')) {
                    $table->string('lot_number')->nullable();
                }
                if (! Schema::hasColumn('stock_movements', 'unit_cost')) {
                    $table->decimal('unit_cost', 18, 2)->nullable();
                }
            });
        }

        foreach (['sales_invoices', 'purchase_invoices'] as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                    if (! Schema::hasColumn($tableName, 'approval_status')) {
                        $table->string('approval_status', 20)->default('draft');
                    }
                    if (! Schema::hasColumn($tableName, 'submitted_at')) {
                        $table->timestamp('submitted_at')->nullable();
                    }
                    if (! Schema::hasColumn($tableName, 'submitted_by')) {
                        $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
                    }
                    if (! Schema::hasColumn($tableName, 'validated_at')) {
                        $table->timestamp('validated_at')->nullable();
                    }
                    if (! Schema::hasColumn($tableName, 'validated_by')) {
                        $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
                    }
                    if (! Schema::hasColumn($tableName, 'cancelled_at')) {
                        $table->timestamp('cancelled_at')->nullable();
                    }
                    if (! Schema::hasColumn($tableName, 'cancelled_by')) {
                        $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                    }
                });
            }
        }

        if (Schema::hasTable('cash_registers')) {
            Schema::table('cash_registers', function (Blueprint $table): void {
                if (! Schema::hasColumn('cash_registers', 'expected_closing_balance')) {
                    $table->decimal('expected_closing_balance', 18, 2)->nullable();
                }
                if (! Schema::hasColumn('cash_registers', 'reconciliation_difference')) {
                    $table->decimal('reconciliation_difference', 18, 2)->nullable();
                }
                if (! Schema::hasColumn('cash_registers', 'closed_at')) {
                    $table->timestamp('closed_at')->nullable();
                }
                if (! Schema::hasColumn('cash_registers', 'closed_by')) {
                    $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('sales_invoices')) {
            Schema::table('sales_invoices', function (Blueprint $table): void {
                if (! Schema::hasColumn('sales_invoices', 'credit_note_of_id')) {
                    $table->foreignId('credit_note_of_id')->nullable()->constrained('sales_invoices')->nullOnDelete();
                }
            });
        }
        if (Schema::hasTable('purchase_invoices')) {
            Schema::table('purchase_invoices', function (Blueprint $table): void {
                if (! Schema::hasColumn('purchase_invoices', 'credit_note_of_id')) {
                    $table->foreignId('credit_note_of_id')->nullable()->constrained('purchase_invoices')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['sales_invoice_items', 'purchase_invoice_items', 'sales_order_items', 'purchase_order_items'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'stock_item_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropConstrainedForeignId('stock_item_id');
                });
            }
        }

        foreach (['sales_invoices', 'purchase_invoices'] as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                    foreach (['submitted_by', 'validated_by', 'cancelled_by'] as $column) {
                        if (Schema::hasColumn($tableName, $column)) {
                            $table->dropConstrainedForeignId($column);
                        }
                    }
                    if (Schema::hasColumn($tableName, 'credit_note_of_id')) {
                        $table->dropConstrainedForeignId('credit_note_of_id');
                    }
                    foreach (['approval_status', 'submitted_at', 'validated_at', 'cancelled_at'] as $column) {
                        if (Schema::hasColumn($tableName, $column)) {
                            $table->dropColumn($column);
                        }
                    }
                });
            }
        }

        if (Schema::hasTable('stock_items')) {
            Schema::table('stock_items', function (Blueprint $table): void {
                foreach (['warehouse_id', 'lot_number', 'costing_method'] as $column) {
                    if (Schema::hasColumn('stock_items', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('stock_movements')) {
            Schema::table('stock_movements', function (Blueprint $table): void {
                foreach (['warehouse_id', 'lot_number'] as $column) {
                    if (Schema::hasColumn('stock_movements', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('cash_registers')) {
            Schema::table('cash_registers', function (Blueprint $table): void {
                if (Schema::hasColumn('cash_registers', 'closed_by')) {
                    $table->dropConstrainedForeignId('closed_by');
                }
                foreach (['expected_closing_balance', 'reconciliation_difference', 'closed_at'] as $column) {
                    if (Schema::hasColumn('cash_registers', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
