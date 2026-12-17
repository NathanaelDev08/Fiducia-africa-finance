<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_field_definitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 20);
            $table->string('label', 100);
            $table->string('field_key', 50);
            $table->string('type', 20);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'entity_type', 'field_key']);
            $table->index(['company_id', 'entity_type']);
        });

        Schema::table('clients', function (Blueprint $table): void {
            $table->json('custom_fields')->nullable();
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            $table->json('custom_fields')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropColumn('custom_fields');
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            $table->dropColumn('custom_fields');
        });

        Schema::dropIfExists('custom_field_definitions');
    }
};
