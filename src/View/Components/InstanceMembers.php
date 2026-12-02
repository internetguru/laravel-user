<?php

namespace InternetGuru\LaravelUser\View\Components;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Illuminate\View\View;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\InstanceMemberships;
use InternetGuru\LaravelUser\Support\Instances;

/** The members screen of an instance; shows nothing to someone who may not manage its members. */
class InstanceMembers extends Component
{
    public function __construct(public Model $instance) {}

    public function shouldRender(): bool
    {
        return Instances::enabled() && $this->actor()?->can('manageMembers', [UserInstanceRole::class, $this->instance]) === true;
    }

    public function render(): View
    {
        /** @var User $actor */
        $actor = $this->actor();
        $memberships = app(InstanceMemberships::class);

        return view('ig-user::components.instance-members', [
            'actor' => $actor,
            'instanceName' => Instances::name($this->instance),
            'members' => $this->members(),
            'requests' => UserInstanceRequest::query()->forInstance($this->instance)->pending()->with('user')->oldest()->get(),
            'invitations' => UserInstanceInvitation::query()->forInstance($this->instance)->pending()->latest()->get(),
            'assignableRoles' => $memberships->assignableRoles($this->instance, $actor),
            'approvableRoles' => $memberships->approvableRoles($this->instance, $actor),
            'invitableRoles' => $actor->can('invite', [UserInstanceRole::class, $this->instance])
                ? $memberships->invitableRoles($this->instance, $actor)
                : [],
            'newLink' => $this->newLink(),
        ]);
    }

    /**
     * @param  list<Role>  $roles
     * @return list<array{id: string, name: string}>
     */
    public function roleOptions(array $roles): array
    {
        return array_map(fn ($role): array => ['id' => $role->value, 'name' => Instances::roleLabel($role)], $roles);
    }

    /** An e-mail address that, where a row is too narrow for it, breaks before the @ rather than anywhere. */
    public function breakableEmail(?string $email): HtmlString
    {
        return new HtmlString(str_replace('@', '<wbr>@', e((string) $email)));
    }

    /** @return Collection<int, UserInstanceRole> */
    protected function members(): Collection
    {
        return UserInstanceRole::query()->forInstance($this->instance)->with('user')->get()
            ->sortBy(fn (UserInstanceRole $member): array => [-$member->role->level(), (string) $member->user?->name])
            ->values();
    }

    /** @return array{email: string, url: string}|null the link of the invitation just made, flashed encrypted for this one page */
    protected function newLink(): ?array
    {
        $flashed = session(InstanceInvitationController::LINK_FLASH_KEY);

        if (! is_array($flashed) || ! is_string($flashed['email'] ?? null) || ! is_string($flashed['url'] ?? null)) {
            return null;
        }

        // Another tab may show the members of another instance before the one the link was made for
        if (($flashed['instance_type'] ?? null) !== Instances::alias($this->instance)
            || (string) ($flashed['instance_id'] ?? '') !== (string) $this->instance->getKey()) {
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
