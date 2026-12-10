<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tax_declarations') && ! Schema::hasColumn('tax_declarations', 'its_data')) {
            Schema::table('tax_declarations', function (Blueprint $table): void {
                $table->json('its_data')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tax_declarations') && Schema::hasColumn('tax_declarations', 'its_data')) {
            Schema::table('tax_declarations', function (Blueprint $table): void {
                $table->dropColumn('its_data');
            });
        }
    }
};
