<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('record_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 20);
            $table->unsignedBigInteger('record_id');
            $table->text('body');
            $table->timestamps();

            $table->index(['company_id', 'entity_type', 'record_id', 'created_at'], 'record_activities_entity_index');
        });

        if (Schema::hasTable('employee_activities')) {
            DB::table('employee_activities')->orderBy('id')->chunkById(100, function ($activities): void {
                foreach ($activities as $activity) {
                    DB::table('record_activities')->insert([
                        'company_id' => $activity->company_id,
                        'user_id' => $activity->user_id,
                        'entity_type' => 'employee',
                        'record_id' => $activity->employee_id,
                        'body' => $activity->body,
                        'created_at' => $activity->created_at,
                        'updated_at' => $activity->updated_at,
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('record_activities');
    }
};
