<?php

namespace InternetGuru\LaravelUser\View\Components;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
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

        $memberships = UserInstanceRole::query()->where('user_id', $own->getKey())->get();
        $instances = $this->instancesOf($memberships);

        foreach ($memberships as $membership) {
            $instance = $instances[$membership->instance_type][$membership->instance_id] ?? null;
            if ($instance !== null) {
                $this->memberships[] = ['membership' => $membership, 'instance' => $instance];
            }
        }
    }

    /**
     * One query per instance model rather than per membership; an instance gone since is left out.
     *
     * @param  Collection<int, UserInstanceRole>  $memberships
     * @return array<string, array<int|string, Model>>
     */
    private function instancesOf(Collection $memberships): array
    {
        $models = Instances::models();
        $instances = [];

        foreach ($memberships->groupBy('instance_type') as $alias => $group) {
            $class = $models[$alias] ?? null;
            if ($class === null) {
                continue;
            }
            $instances[$alias] = $class::query()
                ->whereKey($group->pluck('instance_id')->unique()->values()->all())
                ->get()
                ->keyBy((new $class)->getKeyName())
                ->all();
        }

        return $instances;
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
