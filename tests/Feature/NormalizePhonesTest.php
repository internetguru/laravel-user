<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class NormalizePhonesTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_stores_phones_in_e164_and_drops_the_rest()
    {
        config(['ig-common.phone.default_region' => 'CZ']);
        Log::spy();
        $spaced = User::factory()->create();
        $national = User::factory()->create();
        $clean = User::factory()->create();
        $note = User::factory()->create();
        $none = User::factory()->create(['phone' => null]);

        // Written past the cast, as rows stored before it were.
        DB::table('users')->where('id', $spaced->id)->update(['phone' => '+420 777 123 456']);
        DB::table('users')->where('id', $national->id)->update(['phone' => '777 123-456']);
        DB::table('users')->where('id', $clean->id)->update(['phone' => '+12015550123']);
        DB::table('users')->where('id', $note->id)->update(['phone' => 'call after 5']);

        $migration = require __DIR__ . '/../../database/migrations/2026_12_01_000000_normalize_phones.php';
        $migration->up();

        $this->assertSame('+420777123456', $spaced->fresh()->phone);
        $this->assertSame('+420777123456', $national->fresh()->phone);
        $this->assertSame('+12015550123', $clean->fresh()->phone);
        $this->assertNull($note->fresh()->phone);
        $this->assertNull($none->fresh()->phone);
        Log::shouldHaveReceived('warning')->once()
            ->with('User phone dropped, it is not a phone number', ['id' => $note->id, 'phone' => 'call after 5']);
    }

    public function test_migration_refuses_national_numbers_without_a_region()
    {
        config(['ig-common.phone.default_region' => null, 'app.locale' => 'en']);
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['phone' => '777 123 456']);

        $migration = require __DIR__ . '/../../database/migrations/2026_12_01_000000_normalize_phones.php';

        try {
            $migration->up();
            $this->fail('The migration ran without a region.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('IG_PHONE_DEFAULT_REGION', $e->getMessage());
        }
        $this->assertSame('777 123 456', DB::table('users')->where('id', $user->id)->value('phone'));
    }
}
