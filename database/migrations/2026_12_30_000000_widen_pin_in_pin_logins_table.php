<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pin_logins', function (Blueprint $table) {
            $table->string('pin', 8)->change();
        });

        // A 6-digit PIN no longer passes the form; expired rather than deleted, so a pending registration can ask for a new one
        DB::table('pin_logins')->where('expires_at', '>', now())->update(['expires_at' => now()]);
    }

    public function down(): void
    {
        // The longer PINs would not fit; the rows stay, so a pending registration can ask for a new one
        DB::table('pin_logins')->update(['pin' => '000000', 'expires_at' => now()]);

        Schema::table('pin_logins', function (Blueprint $table) {
            $table->string('pin', 6)->change();
        });
    }
};
