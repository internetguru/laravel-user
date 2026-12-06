<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * For an installation that switched users to uuid keys before the old numbers were kept: without
 * the table, LegacyUserId would let those numbers through to users.id.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Still numeric: the uuid key migration creates the table itself
        if (Schema::hasTable('user_legacy_ids') || Schema::hasColumn('users', 'ulid')) {
            return;
        }

        Schema::create('user_legacy_ids', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_id')->primary();
            $table->char('user_id', 26)->index();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    // The table usually comes from the uuid key migration, so rolling this back keeps it
    public function down(): void {}
};
