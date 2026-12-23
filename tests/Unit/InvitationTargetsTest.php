<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Support\ApplicationMemberships;
use Tests\InstanceTestCase;

/** A link into an instance never gives a role in the application, nor the other way round. */
class InvitationTargetsTest extends InstanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['app.demo' => false]);
    }

    private function token(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query['token'];
    }

    public function test_a_link_into_an_instance_gives_no_role_in_the_application()
    {
        $team = $this->team();
        [, $url] = $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $this->member($team, Role::MANAGER));
        $customer = $this->customer();

        try {
            app(ApplicationMemberships::class)->accept($this->token($url), $customer);
            $this->fail('An instance link gave a role in the application.');
        } catch (InstanceMembershipException) {
        }

        $this->assertSame(Role::CUSTOMER, $customer->fresh()->role);
    }

    public function test_a_link_into_the_application_makes_nobody_a_member_of_an_instance()
    {
        [, $url] = app(ApplicationMemberships::class)->invite('new@example.com', Role::OPERATOR, User::factory()->withRole(Role::MANAGER)->create());

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->accept($this->token($url), $this->customer());
    }
}
