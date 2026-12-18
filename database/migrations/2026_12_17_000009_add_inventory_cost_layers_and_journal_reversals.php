<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_lots')) {
            Schema::table('stock_lots', function (Blueprint $table): void {
                if (! Schema::hasColumn('stock_lots', 'unit_cost')) {
                    $table->decimal('unit_cost', 18, 2)->default(0);
                }
                if (! Schema::hasColumn('stock_lots', 'received_at')) {
                    $table->date('received_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('stock_movements') && ! Schema::hasColumn('stock_movements', 'stock_lot_id')) {
            Schema::table('stock_movements', function (Blueprint $table): void {
                $table->foreignId('stock_lot_id')->nullable()->constrained('stock_lots')->nullOnDelete();
            });
        }

        foreach (['sales_invoice_items', 'purchase_invoice_items'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'warehouse_id')) {
                    $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
                }
                if ($tableName === 'purchase_invoice_items' && ! Schema::hasColumn($tableName, 'lot_number')) {
                    $table->string('lot_number', 100)->nullable();
                }
            });
        }

        if (Schema::hasTable('journal_entries') && ! Schema::hasColumn('journal_entries', 'reversal_of_id')) {
            Schema::table('journal_entries', function (Blueprint $table): void {
                $table->foreignId('reversal_of_id')
                    ->nullable()
                    ->unique()
                    ->constrained('journal_entries')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_movements') && Schema::hasColumn('stock_movements', 'stock_lot_id')) {
            Schema::table('stock_movements', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('stock_lot_id');
            });
        }

        if (Schema::hasTable('journal_entries') && Schema::hasColumn('journal_entries', 'reversal_of_id')) {
            Schema::table('journal_entries', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('reversal_of_id');
            });
        }

        foreach (['sales_invoice_items', 'purchase_invoice_items'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (Schema::hasColumn($tableName, 'warehouse_id')) {
                    $table->dropConstrainedForeignId('warehouse_id');
                }
                if ($tableName === 'purchase_invoice_items' && Schema::hasColumn($tableName, 'lot_number')) {
                    $table->dropColumn('lot_number');
                }
            });
        }

        if (Schema::hasTable('stock_lots')) {
            Schema::table('stock_lots', function (Blueprint $table): void {
                $table->dropColumn(['unit_cost', 'received_at']);
            });
        }
    }
};
