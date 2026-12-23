<?php

namespace InternetGuru\LaravelUser\View\Components;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Illuminate\View\View;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Support\Application;
use InternetGuru\LaravelUser\Support\ApplicationMemberships;

/** Invitations to a role in the whole application and the requests for one, beside the user list; the users are the members. */
class ApplicationMembers extends Component
{
    /** @var array<string, mixed>|null */
    private ?array $shown = null;

    /** Shows nothing to who may not list the users, nor where there is nothing to invite to, wait for or decide. */
    public function shouldRender(): bool
    {
        if ($this->actor()?->can('viewAny', User::class) !== true) {
            return false;
        }
        $shown = $this->shown();

        return $shown['invitableRoles'] !== [] || $shown['invitations']->isNotEmpty() || $shown['requests']->isNotEmpty();
    }

    public function render(): View
    {
        return view('ig-user::components.application-members', $this->shown());
    }

    /** @return array<string, mixed> */
    protected function shown(): array
    {
        /** @var User $actor */
        $actor = $this->actor();
        $memberships = app(ApplicationMemberships::class);

        return $this->shown ??= [
            'requests' => Application::requestsEnabled()
                ? UserInstanceRequest::query()->forApplication()->pending()->with('user')->oldest()->get()
                    // Who was given a role by hand meanwhile waits for nothing
                    ->filter(fn (UserInstanceRequest $request): bool => $request->user !== null && ! Application::hasRole($request->user))
                : collect(),
            'heading' => Application::requestsEnabled() ? 'ig-user::instances.app.heading' : 'ig-user::instances.app.heading.invitations',
            'invitations' => UserInstanceInvitation::query()->forApplication()->pending()->latest()->get(),
            'invitableRoles' => $memberships->invitableRoles($actor),
            'newLink' => $this->newLink(),
        ];
    }

    /**
     * @param  list<Role>  $roles
     * @return list<array{id: string, name: string}>
     */
    public function roleOptions(array $roles): array
    {
        return array_map(fn ($role): array => ['id' => $role->value, 'name' => Application::roleLabel($role)], $roles);
    }

    /** @return list<Role> */
    public function grantableRoles(UserInstanceRequest $request): array
    {
        /** @var User $actor */
        $actor = $this->actor();

        return $request->user === null ? [] : app(ApplicationMemberships::class)->grantableRoles($actor, $request->user);
    }

    /** An e-mail address that, where a row is too narrow for it, breaks before the @ rather than anywhere. */
    public function breakableEmail(?string $email): HtmlString
    {
        return new HtmlString(str_replace('@', '<wbr>@', e((string) $email)));
    }

    /** @return array{email: string, url: string}|null the link of the invitation just made, flashed encrypted for this one page */
    protected function newLink(): ?array
    {
        $flashed = session(InstanceInvitationController::LINK_FLASH_KEY);

        if (! is_array($flashed) || ! is_string($flashed['email'] ?? null) || ! is_string($flashed['url'] ?? null)
            || ($flashed['instance_type'] ?? null) !== Application::TYPE) {
            return null;
        }

        try {
            return ['email' => $flashed['email'], 'url' => Crypt::decryptString($flashed['url'])];
        } catch (DecryptException) {
            return null;
        }
    }

    protected function actor(): ?User
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user;
    }
}
