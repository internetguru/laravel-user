<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use InternetGuru\LaravelUser\Models\PinLogin;
use Tests\TestCase;

class WidenPinTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_six_digit_pin_is_expired_and_its_registration_can_get_a_new_one()
    {
        Notification::fake();
        $this->travel(-2)->minutes();
        PinLogin::create([
            'email' => 'new@example.com',
            'pin' => '123456',
            'expires_at' => now()->addMinutes(10),
            'register' => true,
        ]);
        $this->travelBack();

        (require __DIR__ . '/../../database/migrations/2026_12_30_000000_widen_pin_in_pin_logins_table.php')->up();

        $this->withSession([PinLogin::SESSION_KEY => 'new@example.com'])
            ->post(route('pin-login.form'), ['resend' => '1'])
            ->assertSessionHasNoErrors();

        $pinLogin = PinLogin::sole();
        $this->assertSame(8, strlen($pinLogin->pin));
        $this->assertTrue($pinLogin->register);
    }
}
