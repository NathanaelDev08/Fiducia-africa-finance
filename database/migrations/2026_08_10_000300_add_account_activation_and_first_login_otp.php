<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('activation_token_hash', 64)->nullable();
            $table->timestamp('activation_expires_at')->nullable();
            $table->boolean('first_login_otp_required')->default(false);
            $table->timestamp('first_login_otp_verified_at')->nullable();
        });

        Schema::create('user_login_otps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('code_hash', 64);
            $table->timestamp('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_login_otps');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'activation_token_hash',
                'activation_expires_at',
                'first_login_otp_required',
                'first_login_otp_verified_at',
            ]);
        });
    }
};
