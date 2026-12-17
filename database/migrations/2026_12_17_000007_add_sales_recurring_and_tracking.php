<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_invoices')) {
            Schema::table('sales_invoices', function (Blueprint $table): void {
                if (! Schema::hasColumn('sales_invoices', 'recurring_interval')) {
                    $table->string('recurring_interval', 20)->nullable();
                }
                if (! Schema::hasColumn('sales_invoices', 'next_invoice_date')) {
                    $table->date('next_invoice_date')->nullable();
                }
                if (! Schema::hasColumn('sales_invoices', 'reminder_sent_at')) {
                    $table->timestamp('reminder_sent_at')->nullable();
                }
                if (! Schema::hasColumn('sales_invoices', 'sent_at')) {
                    $table->timestamp('sent_at')->nullable();
                }
                if (! Schema::hasColumn('sales_invoices', 'viewed_at')) {
                    $table->timestamp('viewed_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sales_invoices')) {
            Schema::table('sales_invoices', function (Blueprint $table): void {
                foreach (['recurring_interval', 'next_invoice_date', 'reminder_sent_at', 'sent_at', 'viewed_at'] as $column) {
                    if (Schema::hasColumn('sales_invoices', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
