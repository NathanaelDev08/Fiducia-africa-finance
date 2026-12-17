<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('warehouses')) {
            Schema::create('warehouses', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->string('code', 30);
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['company_id', 'code']);
            });
        }

        if (! Schema::hasTable('stock_lots')) {
            Schema::create('stock_lots', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('stock_item_id')->constrained('stock_items')->cascadeOnDelete();
                $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
                $table->string('lot_number', 100);
                $table->date('expiry_date')->nullable();
                $table->decimal('quantity', 18, 3)->default(0);
                $table->timestamps();
                $table->unique(['stock_item_id', 'warehouse_id', 'lot_number']);
            });
        }

        if (Schema::hasTable('stock_items') && ! Schema::hasColumn('stock_items', 'barcode')) {
            Schema::table('stock_items', function (Blueprint $table): void {
                $table->string('barcode', 100)->nullable()->unique();
            });
        }

        if (Schema::hasTable('stock_movements') && ! Schema::hasColumn('stock_movements', 'serial_number')) {
            Schema::table('stock_movements', function (Blueprint $table): void {
                $table->string('serial_number', 100)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_movements') && Schema::hasColumn('stock_movements', 'serial_number')) {
            Schema::table('stock_movements', fn (Blueprint $table) => $table->dropColumn('serial_number'));
        }
        if (Schema::hasTable('stock_items') && Schema::hasColumn('stock_items', 'barcode')) {
            Schema::table('stock_items', fn (Blueprint $table) => $table->dropColumn('barcode'));
        }
        Schema::dropIfExists('stock_lots');
        Schema::dropIfExists('warehouses');
    }
};
