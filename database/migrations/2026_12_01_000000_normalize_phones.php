<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InternetGuru\LaravelCommon\Support\PhoneNumber;

return new class extends Migration
{
    /**
     * Store every phone number in E.164; one that cannot be read as a phone number is dropped and logged.
     */
    public function up(): void
    {
        $this->ensureNationalNumbersHaveARegion();

        DB::table('users')->whereNotNull('phone')->select(['id', 'phone'])
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $phone = PhoneNumber::toE164($row->phone);
                    if ($phone === $row->phone) {
                        continue;
                    }

                    if ($phone === null) {
                        Log::warning('User phone dropped, it is not a phone number', ['id' => $row->id, 'phone' => $row->phone]);
                    }

                    DB::table('users')->where('id', $row->id)->update(['phone' => $phone]);
                }
            });
    }

    private function ensureNationalNumbersHaveARegion(): void
    {
        $hasNationalNumbers = DB::table('users')->whereNotNull('phone')->where('phone', 'not like', '+%')->where('phone', 'not like', '00%')->exists();
        if ($hasNationalNumbers && PhoneNumber::defaultRegion() === null) {
            throw new RuntimeException('Phone numbers without a country code need a default region: set IG_PHONE_DEFAULT_REGION.');
        }
    }

    public function down(): void
    {
        // The original formatting is not worth restoring.
    }
};
