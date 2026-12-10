<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'tax_activity')) {
                $table->string('tax_activity', 30)->default('other');
            }
            if (! Schema::hasColumn('companies', 'has_approved_management_center')) {
                $table->boolean('has_approved_management_center')->default(false);
            }
            if (! Schema::hasColumn('companies', 'tax_service_center')) {
                $table->string('tax_service_center', 10)->default('cdi');
            }
        });

        Schema::table('tax_declarations', function (Blueprint $table): void {
            if (Schema::hasColumn('tax_declarations', 'due_date')) {
                $table->date('due_date')->nullable()->change();
            }
            if (! Schema::hasColumn('tax_declarations', 'regime_code')) {
                $table->string('regime_code', 30)->nullable();
            }
            if (! Schema::hasColumn('tax_declarations', 'declaration_data')) {
                $table->json('declaration_data')->nullable();
            }
            if (! Schema::hasColumn('tax_declarations', 'is_provisional')) {
                $table->boolean('is_provisional')->default(false);
            }
            if (! Schema::hasColumn('tax_declarations', 'provisional_confirmed_at')) {
                $table->timestamp('provisional_confirmed_at')->nullable();
            }
        });

        Schema::table('fiscal_deadlines', function (Blueprint $table): void {
            if (! Schema::hasColumn('fiscal_deadlines', 'rule_key')) {
                $table->string('rule_key')->nullable();
                $table->unique(['company_id', 'rule_key']);
            }
            if (! Schema::hasColumn('fiscal_deadlines', 'period')) {
                $table->string('period', 20)->nullable();
            }
            if (! Schema::hasColumn('fiscal_deadlines', 'source')) {
                $table->string('source')->nullable();
            }
            if (! Schema::hasColumn('fiscal_deadlines', 'is_provisional')) {
                $table->boolean('is_provisional')->default(false);
            }
        });

        if (! Schema::hasTable('company_tax_regime_history')) {
            Schema::create('company_tax_regime_history', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->json('old_profile')->nullable();
                $table->json('new_profile');
                $table->string('source', 20)->default('manual');
                $table->timestamp('effective_at');
                $table->timestamps();
                $table->index(['company_id', 'effective_at']);
            });
        }

        if (! Schema::hasTable('tax_declaration_documents')) {
            Schema::create('tax_declaration_documents', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('tax_declaration_id')->constrained('tax_declarations')->cascadeOnDelete();
                $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('file_name');
                $table->string('storage_path');
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
                $table->index(['company_id', 'tax_declaration_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_declaration_documents');
        Schema::dropIfExists('company_tax_regime_history');

        if (Schema::hasTable('fiscal_deadlines')) {
            Schema::table('fiscal_deadlines', function (Blueprint $table): void {
                if (Schema::hasColumn('fiscal_deadlines', 'rule_key')) {
                    $table->dropUnique(['company_id', 'rule_key']);
                    $table->dropColumn('rule_key');
                }
                foreach (['period', 'source', 'is_provisional'] as $column) {
                    if (Schema::hasColumn('fiscal_deadlines', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('tax_declarations')) {
            Schema::table('tax_declarations', function (Blueprint $table): void {
                if (
                    Schema::hasColumn('tax_declarations', 'due_date')
                    && ! DB::table('tax_declarations')->whereNull('due_date')->exists()
                ) {
                    $table->date('due_date')->nullable(false)->change();
                }
                foreach (['regime_code', 'declaration_data', 'is_provisional', 'provisional_confirmed_at'] as $column) {
                    if (Schema::hasColumn('tax_declarations', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('companies')) {
            Schema::table('companies', function (Blueprint $table): void {
                foreach (['tax_activity', 'has_approved_management_center', 'tax_service_center'] as $column) {
                    if (Schema::hasColumn('companies', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
