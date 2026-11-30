<?php

namespace InternetGuru\LaravelUser\View\Components;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\View\Component;
use Illuminate\View\View;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\Instances;

/** The instances the signed-in user is a member of, each with a way to leave; shows nothing to anyone else. */
class InstanceRoles extends Component
{
    /** @var list<array{membership: UserInstanceRole, instance: Model}> */
    public array $memberships = [];

    public function __construct(?User $user = null)
    {
        /** @var User|null $own */
        $own = auth()->user();

        if (! Instances::enabled() || $own === null || ($user !== null && ! $own->is($user))) {
            return;
        }

        foreach (UserInstanceRole::query()->where('user_id', $own->getKey())->get() as $membership) {
            $instance = $membership->resolveInstance();
            if ($instance !== null) {
                $this->memberships[] = ['membership' => $membership, 'instance' => $instance];
            }
        }
    }

    public function shouldRender(): bool
    {
        return $this->memberships !== [];
    }

    public function render(): View
    {
        return view('ig-user::components.instance-roles');
    }
}
