<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('social_contributions') || ! Schema::hasTable('social_contribution_rates')) {
            return;
        }

        $contributionId = DB::table('social_contributions')
            ->where('code', 'DEMO-3-CNPS')
            ->value('id');

        if ($contributionId === null) {
            return;
        }

        DB::table('social_contribution_rates')
            ->where('social_contribution_id', $contributionId)
            ->where('employee_rate', 4.25)
            ->where('is_active', true)
            ->update(['employee_rate' => 6.3, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Keep the corrected demo rate when rolling back unrelated migrations.
    }
};
