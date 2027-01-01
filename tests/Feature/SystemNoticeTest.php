<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Testing\TestView;
use InternetGuru\LaravelCommon\Support\Notice;
use InternetGuru\LaravelUser\Enums\Role;
use Tests\TestCase;

class SystemNoticeTest extends TestCase
{
    /**
     * Give the user a linked identity so the notice falls through to the install hint.
     */
    private function operator(): User
    {
        $user = User::factory()->withRole(Role::OPERATOR)->create();
        $user->socialites()->create([
            'provider' => (User::providers())::cases()[0],
            'provider_id' => 'provider-id',
            'name' => $user->name,
            'email' => $user->email,
        ]);

        return $user;
    }

    public function test_install_hint_links_part_of_the_message_to_the_add_to_homescreen_guide()
    {
        $this->actingAs($this->operator());

        $view = $this->blade('<x-ig-user::system-notice />');

        $view->assertSee('data-testid="use-app"', false);
        $view->assertSee('data-add-to-homescreen', false);
        $view->assertSee(__('ig-user::layouts.use-app'), false);
    }

    public function test_install_hint_is_linked_in_every_locale()
    {
        foreach (['cs', 'da', 'en'] as $locale) {
            $message = __('ig-user::layouts.use-app', locale: $locale);

            $this->assertStringContainsString('data-add-to-homescreen', $message, "Missing trigger in [$locale].");
            $this->assertMatchesRegularExpression('/\w<\/a>/u', $message, "Link wraps no text in [$locale].");
        }
    }

    public function test_install_hint_says_the_app_is_mandatory_when_required()
    {
        $this->actingAs($this->operator());

        $view = $this->blade('<x-ig-user::system-notice :appRequired="true" />');

        $view->assertSee('data-testid="use-app"', false);
        $view->assertSee('data-add-to-homescreen', false);
        $view->assertSee(__('ig-user::layouts.use-app-required'), false);
        $view->assertDontSee(__('ig-user::layouts.use-app'), false);
    }

    public function test_mandatory_install_hint_is_linked_in_every_locale()
    {
        foreach (['cs', 'da', 'en'] as $locale) {
            $message = __('ig-user::layouts.use-app-required', locale: $locale);

            $this->assertStringContainsString('data-add-to-homescreen', $message, "Missing trigger in [$locale].");
            $this->assertMatchesRegularExpression('/\w<\/a>/u', $message, "Link wraps no text in [$locale].");
        }
    }

    public function test_install_hint_is_hidden_below_the_configured_role()
    {
        config(['ig-user.system_notice_role' => 'manager']);

        $this->actingAs($this->operator());

        $view = $this->blade('<x-ig-user::system-notice />');

        $view->assertDontSee('data-testid="use-app"', false);
    }

    public function test_install_hint_is_shown_from_the_configured_role_up()
    {
        config(['ig-user.system_notice_role' => 'customer']);

        $user = User::factory()->withRole(Role::CUSTOMER)->create();
        $user->socialites()->create([
            'provider' => (User::providers())::cases()[0],
            'provider_id' => 'provider-id',
            'name' => $user->name,
            'email' => $user->email,
        ]);

        $this->actingAs($user);

        $view = $this->blade('<x-ig-user::system-notice />');

        $view->assertSee('data-testid="use-app"', false);
    }

    public function test_install_hint_degrades_to_plain_text_without_the_guide_script()
    {
        $this->actingAs($this->operator());

        $view = $this->blade('<x-ig-user::system-notice />');

        // Falls back when the application does not bundle resources/js/add-to-homescreen.js
        $view->assertSee('window.AddToHomeScreenInstance', false);
        $view->assertSee('.use-app [data-add-to-homescreen]', false);
    }

    public function test_system_message_is_shown_as_info_by_default()
    {
        $view = $this->blade('<x-ig-user::system-notice sysMessage="Plan notice" />');

        $view->assertSee('alert alert-info mb-0', false);
        $view->assertSee('Plan notice', false);
    }

    public function test_system_message_takes_the_given_type()
    {
        $view = $this->blade('<x-ig-user::system-notice sysMessage="Plan notice" sysMessageType="warning" />');

        $view->assertSee('alert alert-warning mb-0', false);
        $view->assertDontSee('alert-info', false);
    }

    public function test_system_message_of_an_unknown_type_is_shown_as_info()
    {
        $view = $this->blade('<x-ig-user::system-notice sysMessage="Plan notice" sysMessageType="primary" />');

        $view->assertSee('alert alert-info mb-0', false);
        $view->assertDontSee('alert-primary', false);
    }

    public function test_mail_notice_and_system_message_show_together_on_localhost()
    {
        config(['app.env' => 'local', 'app.url' => 'http://localhost']);

        $view = $this->blade('<x-ig-user::system-notice sysMessage="Plan notice" />');

        $view->assertSee('data-testid="demo-info"', false);
        $view->assertSee('data-testid="sys-message"', false);
        $view->assertSee('Plan notice', false);
    }

    private function isShown(TestView $view, string $testid): bool
    {
        return preg_match('/<li[^>]*data-testid="' . $testid . '"([^>]*)>/', (string) $view, $match) === 1 && ! str_contains($match[1], 'hidden');
    }

    public function test_hints_show_together_only_without_another_message()
    {
        $this->actingAs(User::factory()->withRole(Role::OPERATOR)->create());

        $alone = $this->blade('<x-ig-user::system-notice />');
        $this->assertTrue($this->isShown($alone, 'identity-link'));
        $this->assertTrue($this->isShown($alone, 'use-app'));

        $besideMessage = $this->blade('<x-ig-user::system-notice sysMessage="Plan notice" sysMessageLabel="Plan" />');
        $this->assertTrue($this->isShown($besideMessage, 'sys-message'));
        $this->assertFalse($this->isShown($besideMessage, 'identity-link'));
        $this->assertFalse($this->isShown($besideMessage, 'use-app'));
    }

    public function test_a_required_app_is_asked_for_beside_another_message()
    {
        $this->actingAs($this->operator());

        $this->assertTrue($this->isShown($this->blade('<x-ig-user::system-notice sysMessage="Plan notice" :appRequired="true" />'), 'use-app'));
    }

    public function test_further_notices_stay_apart_from_the_system_message()
    {
        $view = $this->blade('<x-ig-user::system-notice sysMessage="Plan notice" :notices="$notices" />', [
            'notices' => [new Notice('info', 'Page notice', testid: 'page-notice')],
        ]);

        $view->assertSeeInOrder(['data-testid="sys-message"', 'Plan notice', 'data-testid="page-notice"', 'Page notice', 'data-testid="app-login"'], false);
    }

    public function test_mail_notice_shows_when_mail_is_captured_off_localhost()
    {
        config([
            'app.env' => 'production',
            'app.demo' => true,
            'app.url' => 'https://example.com',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'mailpit',
        ]);

        $view = $this->blade('<x-ig-user::system-notice />');

        $view->assertSee('data-testid="demo-info"', false);
    }

    public function test_sign_in_hint_links_to_the_sign_in_page_within_its_sentence()
    {
        foreach (['cs', 'da', 'en'] as $locale) {
            app()->setLocale($locale);

            $view = $this->blade('<x-ig-user::system-notice />');

            $view->assertSee('data-testid="app-login"', false);
            $view->assertSee(__('ig-user::layouts.app-login', ['url' => route('login')]), false);
            $view->assertSee('href="' . route('login') . '"', false);
        }
    }
}
