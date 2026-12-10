<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'tax_regime')) {
                $table->string('tax_regime', 30)->nullable();
            }

            if (! Schema::hasColumn('companies', 'annual_turnover')) {
                $table->decimal('annual_turnover', 18, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        $columns = [];

        if (Schema::hasColumn('companies', 'annual_turnover')) {
            $columns[] = 'annual_turnover';
        }

        if (Schema::hasColumn('companies', 'tax_regime')) {
            $columns[] = 'tax_regime';
        }

        if ($columns !== []) {
            Schema::table('companies', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};
