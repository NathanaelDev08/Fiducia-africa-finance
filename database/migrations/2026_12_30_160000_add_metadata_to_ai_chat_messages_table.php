<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_chat_messages') && ! Schema::hasColumn('ai_chat_messages', 'metadata')) {
            Schema::table('ai_chat_messages', function (Blueprint $table): void {
                $table->json('metadata')->nullable()->after('provider');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ai_chat_messages') && Schema::hasColumn('ai_chat_messages', 'metadata')) {
            Schema::table('ai_chat_messages', function (Blueprint $table): void {
                $table->dropColumn('metadata');
            });
        }
    }
};
