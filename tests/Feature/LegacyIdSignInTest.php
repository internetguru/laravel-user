<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InternetGuru\LaravelUser\Auth\LegacyIdUserProvider;
use Tests\Concerns\MigratesFromNumericUserIds;
use Tests\TestCase;

class LegacyIdSignInTest extends TestCase
{
    use MigratesFromNumericUserIds;

    /** @var array{id: int, ulid: string} */
    private array $alice;

    /** @var array{id: int, ulid: string} */
    private array $bob;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.demo' => false, 'auth.providers.users.model' => User::class]);
        $this->app['router']->middleware('web')->get('/page', fn () => response('<p>' . implode(' ', (array) session('warning', [])) . '</p>'));

        $this->migrateToNumericUserIds();
        $this->alice = $this->insertNumericUser('alice@example.com');
        $this->bob = $this->insertNumericUser('bob@example.com');
        $this->artisan('migrate')->assertSuccessful();
        DB::table('users')->update(['remember_token' => str_repeat('a', 60)]);
    }

    public function test_a_session_naming_an_old_id_stays_signed_in_and_then_names_the_uuid()
    {
        $this->withSession([$this->sessionKey() => $this->alice['id']])->get('/page')->assertOk();

        $this->assertAuthenticatedAs(User::find($this->alice['ulid']));
        $this->assertSame($this->alice['ulid'], session($this->sessionKey()));
    }

    public function test_a_session_naming_an_account_that_is_gone_is_cleared()
    {
        $this->withSession([$this->sessionKey() => 999])->get('/page')->assertOk();

        $this->assertGuest();
        $this->assertNull(session($this->sessionKey()));
    }

    public function test_a_session_naming_another_user_is_left_to_whoever_acts_now()
    {
        $this->actingAs(User::find($this->bob['ulid']))
            ->withSession([$this->sessionKey() => $this->alice['id']])
            ->get('/page');

        $this->assertSame($this->alice['id'], session($this->sessionKey()));
    }

    public function test_a_remember_cookie_naming_an_old_id_signs_in_and_is_renewed_with_the_uuid()
    {
        $response = $this->withCookie($this->recallerName(), $this->recaller($this->alice['id']))->get('/page');

        $this->assertAuthenticatedAs(User::find($this->alice['ulid']));
        $this->assertStringStartsWith($this->alice['ulid'] . '|', $response->getCookie($this->recallerName())->getValue());
        $this->assertSame($this->alice['ulid'], session($this->sessionKey()));
    }

    public function test_a_remember_cookie_naming_an_old_id_is_renewed_while_signed_in_by_session()
    {
        $response = $this->withSession([$this->sessionKey() => $this->alice['ulid']])
            ->withCookie($this->recallerName(), $this->recaller($this->alice['id']))
            ->get('/page');

        $this->assertStringStartsWith($this->alice['ulid'] . '|', $response->getCookie($this->recallerName())->getValue());
    }

    public function test_a_remember_cookie_of_another_user_is_not_renewed()
    {
        $response = $this->withSession([$this->sessionKey() => $this->alice['ulid'], 'ig-user.sign-in-key' => hash('sha256', str_repeat('a', 60))])
            ->withCookie($this->recallerName(), $this->recaller($this->bob['id']))
            ->get('/page');

        $this->assertNull($response->getCookie($this->recallerName(), false));
    }

    public function test_an_old_id_cookie_with_a_stale_token_shows_the_notice()
    {
        $response = $this->withCookie($this->recallerName(), $this->recaller($this->alice['id'], str_repeat('b', 60)))->get('/page');

        $this->assertGuest();
        $response->assertSee(__('ig-user::auth.signed-out', ['url' => route('login')]), false);
    }

    public function test_a_cookie_naming_an_unknown_number_is_left_alone()
    {
        $response = $this->withCookie($this->recallerName(), $this->recaller(999))->get('/page');

        $this->assertGuest();
        $response->assertDontSee(__('ig-user::auth.signed-out', ['url' => route('login')]), false);
        $this->assertNull($response->getCookie($this->recallerName(), false));
    }

    public function test_the_users_provider_translates_old_ids_and_finds_nobody_for_anything_else()
    {
        $provider = auth()->createUserProvider('users');

        $this->assertInstanceOf(LegacyIdUserProvider::class, $provider);
        $this->assertSame($this->alice['ulid'], $provider->retrieveById($this->alice['id'])?->getAuthIdentifier());
        $this->assertSame($this->alice['ulid'], $provider->retrieveById((string) $this->alice['id'])?->getAuthIdentifier());
        $this->assertSame($this->alice['ulid'], $provider->retrieveById($this->alice['ulid'])?->getAuthIdentifier());
        $this->assertNull($provider->retrieveById(999));
        $this->assertNull($provider->retrieveById(substr($this->alice['ulid'], 0, 10) . '-x'));
    }

    public function test_queued_models_naming_an_old_id_are_restored()
    {
        $restored = (new User)->newQueryForRestoration([$this->alice['id'], $this->bob['ulid'], 999])->pluck('id')->sort()->values()->all();

        $this->assertSame(collect([$this->alice['ulid'], $this->bob['ulid']])->sort()->values()->all(), $restored);
        $this->assertNull((new User)->newQueryForRestoration(999)->first());
        $this->assertSame($this->alice['ulid'], (new User)->newQueryForRestoration($this->alice['id'])->value('id'));
    }

    private function sessionKey(): string
    {
        return auth()->guard()->getName();
    }

    private function recallerName(): string
    {
        return auth()->guard()->getRecallerName();
    }

    private function recaller(int|string $id, ?string $token = null): string
    {
        return $id . '|' . ($token ?? str_repeat('a', 60)) . '|' . auth()->guard()->hashPasswordForCookie('');
    }
}
