<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pay_runs', 'payroll_rules_snapshot')) {
            Schema::table('pay_runs', function (Blueprint $table) {
                $table->json('payroll_rules_snapshot')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pay_runs', 'payroll_rules_snapshot')) {
            Schema::table('pay_runs', function (Blueprint $table) {
                $table->dropColumn('payroll_rules_snapshot');
            });
        }
    }
};
