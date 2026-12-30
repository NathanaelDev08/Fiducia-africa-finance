<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('asset_categories')) {
            Schema::create('asset_categories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->string('code', 32);
                $table->string('name');
                $table->string('depreciation_method', 24)->default('linear');
                $table->unsignedInteger('useful_life_months')->default(60);
                $table->foreignId('account_asset_id')->nullable()->constrained('accounts')->nullOnDelete();
                $table->foreignId('account_depreciation_id')->nullable()->constrained('accounts')->nullOnDelete();
                $table->foreignId('account_expense_id')->nullable()->constrained('accounts')->nullOnDelete();
                $table->foreignId('journal_id')->nullable()->constrained('journals')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['company_id', 'code']);
            });
        }

        if (! Schema::hasTable('payment_methods')) {
            Schema::create('payment_methods', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->string('code', 32);
                $table->string('name');
                $table->string('type', 32)->default('bank');
                $table->foreignId('journal_id')->nullable()->constrained('journals')->nullOnDelete();
                $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['company_id', 'code']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('asset_categories');
    }
};
