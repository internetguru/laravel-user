<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use InternetGuru\LaravelCommon\Http\Middleware\PreventDuplicateSubmissions;
use InternetGuru\LaravelUser\Enums\Provider;
use InternetGuru\LaravelUser\Enums\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\LenientRolePolicy;
use Tests\Concerns\ReadOnlyUserPolicy;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_displays_users()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $users = User::factory()->count(3)->create(['logged_at' => now()]);

        $response = $this->actingAs($admin)->get(route('users.index'));

        $response->assertStatus(200);
        $response->assertViewIs('ig-common::layouts.base');
        $response->assertViewHas('view', 'users.index');
        foreach ($users->push($admin) as $user) {
            $response->assertSeeText($user->email);
        }
    }

    public function test_index_folds_roles_and_invitations_and_links_to_the_roles_page()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);

        $this->actingAs($admin)->get(route('users.index'))
            ->assertSee('data-testid="user-management"', false)
            ->assertSee('data-testid="role-list-link"', false)
            ->assertSee('href="' . route('role-list') . '"', false)
            ->assertDontSee('data-testid="user-management" open', false)
            ->assertDontSee('section-role-policy', false);
    }

    public function test_index_shows_last_login()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create(['logged_at' => '2026-01-15 10:30:00']);

        $this->actingAs($admin)->get(route('users.index'))
            ->assertSee(__('ig-user::user.summary.logged_at'))
            ->assertSee(formatUserLoggedAt($user->logged_at));
    }

    public function test_index_filters_by_last_login()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN, 'name' => 'Admin Person']);
        User::factory()->create(['name' => 'January Person', 'logged_at' => '2026-01-15 10:30:00']);
        User::factory()->create(['name' => 'March Person', 'logged_at' => '2026-03-15 10:30:00']);

        $this->actingAs($admin)->get(route('users.index', ['q' => 'logged:2026-01']))
            ->assertSee('January Person')
            ->assertDontSee('March Person');
    }

    public function test_show_displays_user()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create();

        $response = $this->actingAs($admin)->get(route('users.show', $user));

        $response->assertStatus(200);
        $response->assertViewIs('ig-common::layouts.base');
        $response->assertViewHas('view', 'users.show');
        $response->assertViewHas('props.user', $user);
    }

    public function test_an_application_lets_others_open_a_user_detail_without_editing_it()
    {
        Gate::policy(User::class, ReadOnlyUserPolicy::class);
        $operator = User::factory()->create(['role' => Role::OPERATOR]);
        $customer = User::factory()->create(['role' => Role::CUSTOMER]);

        $this->actingAs($operator)->get(route('users.show', $customer))
            ->assertOk()
            ->assertSeeText($customer->email)
            ->assertDontSee('open = ! editName', false)
            ->assertDontSee('open = ! editEmail', false);
        $this->post(route('users.update', $customer), ['name' => 'Changed Name'])->assertForbidden();
    }

    public function test_a_manager_who_may_only_open_an_admin_gets_no_edit_buttons_or_history()
    {
        Gate::policy(User::class, ReadOnlyUserPolicy::class);
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $admin = User::factory()->create(['role' => Role::ADMIN]);

        $this->actingAs($manager)->get(route('users.show', $admin))
            ->assertOk()
            ->assertDontSee('open = ! editEmail', false)
            ->assertDontSee('open = ! editRole', false)
            ->assertDontSee('user-panel-history', false);
    }

    public function test_show_displays_last_login_with_sign_out_only_on_own_detail()
    {
        $user = User::factory()->create(['role' => Role::ADMIN, 'logged_at' => '2026-01-15 10:30:00']);
        $other = User::factory()->create(['logged_at' => null]);

        $this->actingAs($user)->get(route('users.show', $user))
            ->assertSeeInOrder([__('ig-user::user.logged-at'), formatUserLoggedAt($user->logged_at), __('ig-user::user.logout')])
            ->assertSee('data-testid="user-logout"', false);

        $this->actingAs($user)->get(route('users.show', $other))
            ->assertSee(__('ig-user::user.logged-at.never'))
            ->assertDontSee('data-testid="user-logout"', false);
    }

    public function test_show_displays_no_identities_message_when_user_has_no_socialites()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create();

        $response = $this->actingAs($admin)->get(route('users.show', $user));

        $response->assertStatus(200);
        $response->assertSee(__('ig-user::user.no-identities'));
    }

    public function test_update_name_successfully()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create(['name' => 'Old Name']);

        $response = $this->actingAs($admin)->post(route('users.update', $user), [
            'name' => 'New Name',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', __('ig-user::user.update.name'));
        $this->assertEquals('New Name', $user->fresh()->name);
    }

    public function test_update_email_successfully()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create(['email' => 'old@gmail.com']);

        $response = $this->actingAs($admin)->post(route('users.update', $user), [
            'email' => 'new@gmail.com',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', __('ig-user::user.update.email'));
        $this->assertEquals('new@gmail.com', $user->fresh()->email);
    }

    public function test_update_email_is_refused_for_the_own_account_below_manager()
    {
        $customer = User::factory()->create(['role' => Role::CUSTOMER, 'email' => 'old@gmail.com']);

        $this->actingAs($customer)
            ->post(route('users.update', $customer), ['email' => 'new@gmail.com'])
            ->assertForbidden();

        $this->assertEquals('old@gmail.com', $customer->fresh()->email);
    }

    public function test_a_manager_updates_the_email_of_a_customer_but_not_of_an_admin()
    {
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $customer = User::factory()->create(['role' => Role::CUSTOMER, 'email' => 'customer@gmail.com']);
        $admin = User::factory()->create(['role' => Role::ADMIN, 'email' => 'admin@gmail.com']);

        $this->actingAs($manager)
            ->post(route('users.update', $customer), ['email' => 'new@gmail.com'])
            ->assertSessionHas('success');
        $this->post(route('users.update', $admin), ['email' => 'other@gmail.com'])->assertForbidden();

        $this->assertEquals('new@gmail.com', $customer->fresh()->email);
        $this->assertEquals('admin@gmail.com', $admin->fresh()->email);
    }

    public function test_update_phone_successfully()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create(['phone' => null]);

        $response = $this->actingAs($admin)->post(route('users.update', $user), [
            'phone' => '+420123456789',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', __('ig-user::user.update.phone'));
        $this->assertEquals('+420123456789', $user->fresh()->phone);
    }

    public function test_update_phone_stores_national_input_in_e164()
    {
        config(['ig-common.phone.default_region' => 'CZ']);
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create(['phone' => null]);

        $response = $this->actingAs($admin)->post(route('users.update', $user), [
            'phone' => '777 123 456',
        ]);

        $response->assertRedirect();
        $this->assertEquals('+420777123456', $user->fresh()->phone);
    }

    public function test_update_phone_rejects_what_is_not_a_phone_number()
    {
        config(['ig-common.phone.default_region' => 'CZ']);
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create(['phone' => '+420777123456']);

        $response = $this->actingAs($admin)->post(route('users.update', $user), [
            'phone' => '12345',
        ]);

        $response->assertSessionHasErrors('phone');
        $this->assertEquals('+420777123456', $user->fresh()->phone);
    }

    public function test_show_links_the_formatted_phone()
    {
        config(['ig-common.phone.default_region' => 'CZ']);
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create(['phone' => '+420777123456']);

        $this->actingAs($admin)->get(route('users.show', $user))
            ->assertSee('href="tel:+420777123456"', false)
            ->assertSee('+420 777 123 456');
    }

    public function test_update_phone_to_null()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create(['phone' => '+420123456789']);

        $response = $this->actingAs($admin)->post(route('users.update', $user), [
            'phone' => '',
        ]);

        $response->assertRedirect();
        $this->assertNull($user->fresh()->phone);
    }

    public function test_update_role_successfully()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);

        $response = $this->actingAs($admin)->post(route('users.update', $user), [
            'role' => Role::OPERATOR->value,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', __('ig-user::user.update.role'));
        $this->assertEquals(Role::OPERATOR, $user->fresh()->role);
    }

    public function test_update_name_validation_fails()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create();

        $response = $this->actingAs($admin)->from('/users/' . $user->id)->post(route('users.update', $user), [
            'name' => '',
        ]);

        $response->assertRedirect('/users/' . $user->id);
        $response->assertSessionHasErrors('name');
    }

    public function test_update_name_rejects_meaningless_name()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create(['name' => 'Old Name']);

        $response = $this->actingAs($admin)->post(route('users.update', $user), [
            'name' => '...',
        ]);

        $response->assertSessionHasErrors(['name' => __('ig-user::user.name.invalid')]);
        $this->assertEquals('Old Name', $user->fresh()->name);
    }

    public function test_update_email_validation_fails()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create();

        $response = $this->actingAs($admin)->from('/users/' . $user->id)->post(route('users.update', $user), [
            'email' => 'invalid-email',
        ]);

        $response->assertRedirect('/users/' . $user->id);
        $response->assertSessionHasErrors('email');
    }

    public function test_update_email_to_existing_email_fails()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create(['email' => 'unique@gmail.com']);
        User::factory()->create(['email' => 'existing@gmail.com']);

        $response = $this->actingAs($admin)->from('/users/' . $user->id)->post(route('users.update', $user), [
            'email' => 'existing@gmail.com',
        ]);

        $response->assertRedirect('/users/' . $user->id);
        $response->assertSessionHasErrors('email');
    }

    #[TestWith(['name', '...'])]
    #[TestWith(['email', 'taken@gmail.com'])]
    #[TestWith(['phone', '12345'])]
    public function test_a_refused_value_is_shown_with_its_error_at_the_field_and_without_a_toast(string $field, string $value)
    {
        config(['ig-common.phone.default_region' => 'CZ']);
        $this->actingAs(User::factory()->create(['role' => Role::ADMIN]));
        User::factory()->create(['email' => 'taken@gmail.com']);
        $user = User::factory()->create();

        $this->from(route('users.show', $user))->post(route('users.update', $user), [$field => $value]);
        $error = session('errors')->first($field);
        $toastErrors = $this->errorsLeftForTheToast();

        $this->get(route('users.show', $user))
            ->assertOk()
            ->assertSee('value="' . $value . '"', false)
            ->assertSeeInOrder(['data-testid="input-error-' . $field . '"', $error], false);

        $this->assertSame([false], $toastErrors->all());
    }

    public function test_a_manager_cannot_lower_the_role_of_an_administrator()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);

        $this->actingAs(User::factory()->create(['role' => Role::MANAGER]))
            ->post(route('users.update', $admin), ['role' => Role::CUSTOMER->value])
            ->assertForbidden();

        $this->assertSame(Role::ADMIN, $admin->fresh()->role);
    }

    public function test_an_administrator_keeps_the_role_even_when_the_application_sets_roles_by_a_rule_of_its_own()
    {
        Gate::policy(User::class, LenientRolePolicy::class);
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $peer = User::factory()->create(['role' => Role::MANAGER]);
        $this->actingAs(User::factory()->create(['role' => Role::MANAGER]));

        $this->post(route('users.update', $admin), ['role' => Role::CUSTOMER->value])->assertForbidden();
        $this->post(route('users.update', $peer), ['role' => Role::OPERATOR->value])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(Role::ADMIN, $admin->fresh()->role);
        $this->assertSame(Role::OPERATOR, $peer->fresh()->role);
    }

    public function test_a_refused_role_is_explained_at_the_field_and_without_a_toast()
    {
        $this->actingAs(User::factory()->create(['role' => Role::ADMIN]));
        $user = User::factory()->create();

        $this->from(route('users.show', $user))->post(route('users.update', $user), ['role' => 'invalid-role']);
        $toastErrors = $this->errorsLeftForTheToast();

        $this->get(route('users.show', $user))->assertSee('data-testid="input-error-role"', false);

        $this->assertSame([false], $toastErrors->all());
    }

    public function test_an_error_without_a_field_stays_for_the_toast()
    {
        $this->actingAs(User::factory()->create(['role' => Role::ADMIN]));
        $user = User::factory()->create();
        config(['ig-user.merge' => true]);

        $this->from(route('users.show', $user))->post(route('users.merge', $user), ['merge_user_id' => '']);
        $toastErrors = $this->errorsLeftForTheToast();

        $this->get(route('users.show', $user))->assertDontSee('data-testid="input-error-', false);

        $this->assertSame([true], $toastErrors->all());
    }

    public function test_an_error_of_another_form_with_the_same_field_stays_for_the_toast()
    {
        $this->actingAs(User::factory()->create(['role' => Role::ADMIN]));
        $user = User::factory()->create();
        $toastErrors = $this->errorsLeftForTheToast();

        $this->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['email' => 'Refused']))])
            ->get(route('users.show', $user))
            ->assertDontSee('data-testid="input-error-', false);

        $this->assertSame([true], $toastErrors->all());
    }

    /**
     * The toast reads the session while the page is drawn; after the request the errors are gone either way.
     *
     * @return Collection<int, bool>
     */
    private function errorsLeftForTheToast(): Collection
    {
        $seen = new Collection;
        View::composer('ig-user::users.show', fn () => $seen->push(session()->has('errors')));

        return $seen;
    }

    public function test_update_role_validation_fails()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create();

        $response = $this->actingAs($admin)->from('/users/' . $user->id)->post(route('users.update', $user), [
            'role' => 'invalid-role',
        ]);

        $response->assertRedirect('/users/' . $user->id);
        $response->assertSessionHasErrors('role');
    }

    public function test_update_throws_bad_request_for_unexpected_request()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $user = User::factory()->create();

        $response = $this->actingAs($admin)->post(route('users.update', $user), [
            'unexpected' => 'data',
        ]);

        $response->assertStatus(400);
    }

    public function test_unauthorized_user_cannot_update_another_user()
    {
        $operator = User::factory()->create(['role' => Role::OPERATOR]);
        $user = User::factory()->create();

        $response = $this->actingAs($operator)->post(route('users.update', $user), [
            'name' => 'New Name',
        ]);

        $response->assertStatus(403);
    }

    public function test_user_can_update_own_profile()
    {
        $user = User::factory()->create(['name' => 'Old Name']);

        $response = $this->actingAs($user)->post(route('users.update', $user), [
            'name' => 'New Name',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', __('ig-user::user.update.name'));
        $this->assertEquals('New Name', $user->fresh()->name);
    }

    public function test_basic_user_cannot_update_others_profile()
    {
        $user = User::factory()->withRole(Role::CUSTOMER)->create();
        $otherUser = User::factory()->create(['name' => 'Old Name']);

        $response = $this->actingAs($user)->post(route('users.update', $otherUser), [
            'name' => 'New Name',
        ]);

        $response->assertStatus(403);
    }

    public function test_manager_can_update_roles_within_limits()
    {
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $operator = User::factory()->create(['role' => Role::OPERATOR]);

        $response = $this->actingAs($manager)->post(route('users.update', $operator), [
            'role' => Role::CUSTOMER->value,
        ]);

        $response->assertRedirect();
        $this->assertEquals(Role::CUSTOMER, $operator->fresh()->role);

        $response = $this->actingAs($manager)->post(route('users.update', $operator), [
            'role' => Role::ADMIN->value,
        ]);

        $response->assertStatus(403);
    }

    public function test_guest_cannot_access_user_routes()
    {
        $user = User::factory()->create();

        $this->get(route('users.index'))->assertRedirect('/login');
        $this->get(route('users.show', $user))->assertRedirect('/login');
        $this->post(route('users.update', $user), ['name' => 'New Name'])->assertRedirect('/login');
        $this->post(route('users.merge', $user), ['merge_user_id' => 1])->assertRedirect('/login');
        $this->post(route('users.unmerge', $user), ['merge_user_id' => 1])->assertRedirect('/login');
    }

    public function test_merge_endpoints_are_disabled_by_default()
    {
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $other = User::factory()->create(['role' => Role::CUSTOMER]);

        $this->actingAs($manager)->post(route('users.merge', $user), [
            'merge_user_id' => $other->id,
        ])->assertStatus(403);

        $this->actingAs($manager)->post(route('users.unmerge', $user), [
            'merge_user_id' => $other->id,
        ])->assertStatus(403);

        $this->assertDatabaseCount('user_merges', 0);
    }

    public function test_manager_can_merge_and_unmerge_accounts()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $other = User::factory()->create(['role' => Role::CUSTOMER]);

        $response = $this->actingAs($manager)->post(route('users.merge', $user), [
            'merge_user_id' => $other->id,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', __('ig-user::user.merge.added', ['name' => e($other->name)]));
        $this->assertTrue($user->fresh()->isMergedWith($other));
        $this->assertDatabaseHas('user_merges', [
            'user_id' => min($user->id, $other->id),
            'merged_user_id' => max($user->id, $other->id),
        ]);

        $response = $this->actingAs($manager)->post(route('users.unmerge', $user), [
            'merge_user_id' => $other->id,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', __('ig-user::user.merge.removed', ['name' => e($other->name)]));
        $this->assertFalse($user->fresh()->isMergedWith($other));
        $this->assertDatabaseCount('user_merges', 0);
    }

    public function test_merge_writes_history_for_both_accounts()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $other = User::factory()->create(['role' => Role::CUSTOMER]);

        $this->actingAs($manager)->post(route('users.merge', $user), [
            'merge_user_id' => $other->id,
        ]);

        foreach ([$user, $other] as $account) {
            $history = $account->fresh()->associationHistories()->where('column_name', 'merged')->get();

            $this->assertCount(1, $history);
            $this->assertSame('', $history->first()->column_prev_value);
            $this->assertSame($manager->id, $history->first()->author_id);
        }
    }

    public function test_merge_is_idempotent_and_does_not_error()
    {
        config(['ig-user.merge' => true]);
        // The same form sent twice on purpose, not a duplicate submission.
        $this->withoutMiddleware(PreventDuplicateSubmissions::class);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $other = User::factory()->create(['role' => Role::CUSTOMER]);

        $payload = ['merge_user_id' => $other->id];

        $this->actingAs($manager)->post(route('users.merge', $user), $payload);
        $response = $this->actingAs($manager)->post(route('users.merge', $user), $payload);

        $response->assertRedirect();
        $response->assertSessionHas('success', __('ig-user::user.merge.already'));
        $this->assertDatabaseCount('user_merges', 1);
    }

    public function test_unmerging_unrelated_accounts_does_not_error()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $other = User::factory()->create(['role' => Role::CUSTOMER]);

        $response = $this->actingAs($manager)->post(route('users.unmerge', $user), [
            'merge_user_id' => $other->id,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', __('ig-user::user.merge.not-merged'));
    }

    public function test_operator_cannot_merge_accounts()
    {
        config(['ig-user.merge' => true]);

        $operator = User::factory()->create(['role' => Role::OPERATOR]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $other = User::factory()->create(['role' => Role::CUSTOMER]);

        $this->actingAs($operator)->post(route('users.merge', $user), [
            'merge_user_id' => $other->id,
        ])->assertStatus(403);

        $this->assertDatabaseCount('user_merges', 0);
    }

    public function test_manager_cannot_merge_an_admin_account()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $admin = User::factory()->create(['role' => Role::ADMIN]);

        // Neither by naming the admin as the route subject nor as the merge target
        $this->actingAs($manager)->post(route('users.merge', $manager), [
            'merge_user_id' => $admin->id,
        ])->assertStatus(403);

        $this->actingAs($manager)->post(route('users.merge', $admin), [
            'merge_user_id' => $manager->id,
        ])->assertStatus(403);

        $this->assertDatabaseCount('user_merges', 0);
    }

    public function test_merge_validates_the_target_account()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);

        $this->actingAs($manager)
            ->post(route('users.merge', $user), [])
            ->assertSessionHasErrors('merge_user_id');

        $this->actingAs($manager)
            ->post(route('users.merge', $user), ['merge_user_id' => 999999])
            ->assertSessionHasErrors('merge_user_id');

        // Merging an account with itself is meaningless
        $this->actingAs($manager)
            ->post(route('users.merge', $user), ['merge_user_id' => $user->id])
            ->assertStatus(400);

        $this->assertDatabaseCount('user_merges', 0);
    }

    public function test_merging_does_not_change_roles()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $customer = User::factory()->create(['role' => Role::CUSTOMER]);
        $operator = User::factory()->create(['role' => Role::OPERATOR]);

        $this->actingAs($manager)->post(route('users.merge', $customer), [
            'merge_user_id' => $operator->id,
        ]);

        $this->assertEquals(Role::CUSTOMER, $customer->fresh()->role);
        $this->assertEquals(Role::OPERATOR, $operator->fresh()->role);
    }

    public function test_show_lists_merged_accounts_for_a_manager()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $other = User::factory()->create(['role' => Role::CUSTOMER, 'name' => 'Merged Person']);

        $user->mergeWith($other);

        $response = $this->actingAs($manager)->get(route('users.show', $user));

        $response->assertStatus(200);
        $response->assertSee(__('ig-user::user.merges'));
        $response->assertSee('Merged Person');
        $response->assertSee($other->email);
    }

    public function test_show_renders_the_seznam_brand_mark_instead_of_a_font_awesome_fallback()
    {
        $user = User::factory()->create();
        $user->socialites()->create([
            'provider' => Provider::SEZNAM,
            'provider_id' => 'seznam-1',
            'name' => 'Seznam User',
            'email' => 'user@seznam.cz',
        ]);

        $response = $this->actingAs($user)->get(route('users.show', $user));

        $response->assertStatus(200);
        $response->assertSee('<svg', false);
        $response->assertSee('fill="#C00"', false);
        $response->assertDontSee(config('services.seznam.icon'), false);
    }

    public function test_show_falls_back_to_the_configured_icon_for_providers_without_a_brand_mark()
    {
        $user = User::factory()->create();
        $user->socialites()->create([
            'provider' => Provider::GOOGLE,
            'provider_id' => 'google-1',
            'name' => 'Google User',
            'email' => 'user@gmail.com',
        ]);

        $response = $this->actingAs($user)->get(route('users.show', $user));

        $response->assertStatus(200);
        $response->assertSee('<svg class="svg-inline--fa fa-google', false);
    }

    public function test_show_describes_the_benefit_of_adding_an_identity()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('users.show', $user));

        $response->assertStatus(200);
        $response->assertSee(__('ig-user::user.authentication-desc'));
    }

    public function test_show_lists_a_short_candidate_list_without_a_search_box()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $candidate = User::factory()->create(['role' => Role::CUSTOMER, 'name' => 'Merge Candidate']);

        $response = $this->actingAs($manager)->get(route('users.show', $user));

        $response->assertStatus(200);
        $response->assertSee('x-data="mergeSearch(', false);
        $response->assertSee($candidate->name);
        $response->assertSee($candidate->email);
        $response->assertSee(__('ig-user::user.merges-add'));

        // nothing to search through, so no search box and no hint to start typing
        $response->assertDontSee(__('ig-user::user.merges-search'));
        $response->assertDontSee(__('ig-user::user.merges-hint'));
    }

    public function test_show_renders_a_searchable_merge_candidate_picker()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $candidates = User::factory()->count(User::MERGE_CANDIDATES_SHOWN + 1)->create(['role' => Role::CUSTOMER]);

        $response = $this->actingAs($manager)->get(route('users.show', $user));

        $response->assertStatus(200);
        $response->assertSee(__('ig-user::user.merges-search'));
        $response->assertSee(__('ig-user::user.merges-hint'));
        $response->assertSee(__('ig-user::user.merges-none'));
        $response->assertSee(__('ig-user::user.merges-more'));
        $response->assertSee('x-data="mergeSearch(', false);
        $response->assertSee('x-for="(candidate, index) in visible"', false);
        $response->assertSee($candidates->first()->email);
    }

    public function test_show_embeds_the_candidates_while_the_installation_is_small()
    {
        config(['ig-user.merge' => true, 'ig-user.merge_inline_limit' => 10]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $candidate = User::factory()->create(['role' => Role::CUSTOMER, 'name' => 'Merge Candidate']);

        $response = $this->actingAs($manager)->get(route('users.show', $user));

        $response->assertStatus(200);
        $response->assertSee($candidate->email);
        // the URL travels JSON encoded inside x-data, so match the path instead of the raw route
        $response->assertDontSee('merge-candidates', false);
    }

    public function test_show_switches_to_server_side_search_above_the_inline_limit()
    {
        config(['ig-user.merge' => true, 'ig-user.merge_inline_limit' => 2]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        User::factory()->count(5)->create(['role' => Role::CUSTOMER]);

        $response = $this->actingAs($manager)->get(route('users.show', $user));

        $response->assertStatus(200);
        $response->assertSee('merge-candidates', false);
        $response->assertSee('mergeSearch([],', false);
    }

    public function test_merge_candidates_endpoint_searches_by_name_and_email()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $match = User::factory()->create(['role' => Role::CUSTOMER, 'name' => 'Jana Dvorakova', 'email' => 'jana@example.com']);
        $other = User::factory()->create(['role' => Role::CUSTOMER, 'name' => 'Petr Svoboda', 'email' => 'petr@example.com']);

        $response = $this->actingAs($manager)->getJson(route('users.merge-candidates', $user) . '?q=jana');

        $response->assertStatus(200);
        $response->assertJsonFragment(['id' => (string) $match->id, 'name' => $match->name, 'email' => $match->email]);
        $response->assertJsonMissing(['id' => (string) $other->id]);
    }

    public function test_merge_candidates_endpoint_returns_one_row_over_what_the_picker_shows()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        User::factory()->count(User::MERGE_CANDIDATES_SHOWN + 5)->create(['role' => Role::CUSTOMER]);

        $response = $this->actingAs($manager)->getJson(route('users.merge-candidates', $user));

        $response->assertStatus(200);

        // one row over the limit is what tells the picker to ask for a narrower search
        $this->assertCount(User::MERGE_CANDIDATES_SHOWN + 1, $response->json());
    }

    public function test_merge_candidates_endpoint_keeps_the_existing_group_flagged_as_merged()
    {
        config(['ig-user.merge' => true]);

        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);
        $member = User::factory()->create(['role' => Role::CUSTOMER]);
        $other = User::factory()->create(['role' => Role::CUSTOMER]);
        $user->mergeWith($member);

        $response = $this->actingAs($manager)->getJson(route('users.merge-candidates', $user->fresh()));

        $response->assertStatus(200);

        // a merged account keeps its row, greyed out, instead of disappearing from under the cursor
        $response->assertJsonFragment(['id' => (string) $member->id, 'merged' => true]);
        $response->assertJsonFragment(['id' => (string) $other->id, 'merged' => false]);
        $response->assertJsonMissing(['id' => (string) $user->id]);
    }

    public function test_merge_candidates_endpoint_is_denied_without_the_merge_ability()
    {
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);

        // merging is disabled by default, which denies the gate for everyone
        $this->actingAs($manager)->getJson(route('users.merge-candidates', $user))->assertForbidden();

        config(['ig-user.merge' => true]);

        $operator = User::factory()->create(['role' => Role::OPERATOR]);
        $this->actingAs($operator)->getJson(route('users.merge-candidates', $user))->assertForbidden();

        $this->post(route('users.merge-candidates', $user))->assertStatus(405);
    }

    public function test_show_hides_the_merge_section_while_merging_is_disabled()
    {
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $user = User::factory()->create(['role' => Role::CUSTOMER]);

        $response = $this->actingAs($manager)->get(route('users.show', $user));

        $response->assertStatus(200);
        $response->assertDontSee(__('ig-user::user.merges'));
    }

    public function test_show_hides_the_merge_section_from_non_managers()
    {
        $operator = User::factory()->create(['role' => Role::OPERATOR]);

        $response = $this->actingAs($operator)->get(route('users.show', $operator));

        $response->assertStatus(200);
        $response->assertDontSee(__('ig-user::user.merges'));
    }
}
