<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Named after sessions, whose tables laravel-common's read-only mode lets through
        Schema::create('user_device_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid32('user_id')->constrained()->cascadeOnDelete();
            // SHA-256 of the secret in the device's cookie; the secret itself is never stored
            $table->char('device_key', 64);
            // SHA-256 of the account's remember token the device signed in with
            $table->char('sign_in_key', 64);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            // Unknown for a device signed in before this table existed
            $table->timestamp('signed_in_at')->nullable();
            $table->timestamp('active_at')->index();
            $table->unique(['user_id', 'device_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_device_sessions');
    }
};
