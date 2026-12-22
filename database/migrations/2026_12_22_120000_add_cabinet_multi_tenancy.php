<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cabinets', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('type', 20)->default('COMPANY');
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->foreignId('cabinet_id')->nullable()->constrained('cabinets')->nullOnDelete();
            $table->string('management_mode', 30)->default('SELF_MANAGED');
        });

        Schema::table('company_user', function (Blueprint $table): void {
            $table->json('permissions')->nullable();
        });

        Schema::create('cabinet_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cabinet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 30)->default('member');
            $table->json('permissions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['cabinet_id', 'user_id']);
        });

        Schema::create('cabinet_company_access', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cabinet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('access_level', 30)->default('read');
            $table->json('permissions');
            $table->boolean('mandate')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['cabinet_id', 'company_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 100);
            $table->string('resource', 255)->nullable();
            $table->string('result', 20);
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['company_id', 'occurred_at']);
            $table->index(['user_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('cabinet_company_access');
        Schema::dropIfExists('cabinet_memberships');
        Schema::table('company_user', function (Blueprint $table): void {
            $table->dropColumn('permissions');
        });
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cabinet_id');
            $table->dropColumn('management_mode');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('type');
        });
        Schema::dropIfExists('cabinets');
    }
};
