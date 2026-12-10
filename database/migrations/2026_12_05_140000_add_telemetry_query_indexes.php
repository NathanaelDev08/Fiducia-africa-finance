<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telemetry_events', function (Blueprint $table) {
            $table->index(
                ['company_id', 'occurred_at', 'user_id'],
                'telemetry_events_company_time_user_index'
            );
            $table->index(
                ['company_id', 'event_name', 'occurred_at'],
                'telemetry_events_company_event_time_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('telemetry_events', function (Blueprint $table) {
            $table->dropIndex('telemetry_events_company_time_user_index');
            $table->dropIndex('telemetry_events_company_event_time_index');
        });
    }
};
