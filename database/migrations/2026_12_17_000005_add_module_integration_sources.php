<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_movements') && ! Schema::hasColumn('stock_movements', 'source_type')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->string('source_type')->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->index(['source_type', 'source_id']);
            });
        }

        if (Schema::hasTable('cash_transactions') && ! Schema::hasColumn('cash_transactions', 'source_type')) {
            Schema::table('cash_transactions', function (Blueprint $table) {
                $table->string('source_type')->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->index(['source_type', 'source_id']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_movements') && Schema::hasColumn('stock_movements', 'source_type')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->dropIndex(['source_type', 'source_id']);
                $table->dropColumn(['source_type', 'source_id']);
            });
        }

        if (Schema::hasTable('cash_transactions') && Schema::hasColumn('cash_transactions', 'source_type')) {
            Schema::table('cash_transactions', function (Blueprint $table) {
                $table->dropIndex(['source_type', 'source_id']);
                $table->dropColumn(['source_type', 'source_id']);
            });
        }
    }
};
