<?php

namespace InternetGuru\LaravelUser\Support;

use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\User as BaseUser;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Supplies the sample arguments the role list evaluates policy abilities with.
 *
 * Only the types the package itself knows are resolved here: accounts, the role enum and
 * scalars. Every other class resolves to null, and an ability that cannot accept null for it
 * is left out of the summary rather than guessed at — see PermissionSummary.
 *
 * Applications add their own model types by extending this class and binding the subclass:
 *
 *     $this->app->bind(PolicyArgumentResolver::class, AppPolicyArgumentResolver::class);
 */
class PolicyArgumentResolver
{
    protected bool $inInstance = false;

    /** @var Role|null */
    protected ?BackedEnum $instanceRole = null;

    /**
     * The same resolver for what a role may do inside an instance.
     *
     * Its accounts keep the lowest role in the application and hold the given role in every
     * instance, or none for someone who is not a member, and a parameter typed as an instance
     * model gets an unsaved sample. An application resolver building its own models hangs them
     * on such a sample, e.g. an offer of a venue of a new restaurant.
     *
     * @param  Role|null  $instanceRole
     */
    public function inInstance(?BackedEnum $instanceRole): static
    {
        $resolver = clone $this;
        $resolver->inInstance = true;
        $resolver->instanceRole = $instanceRole;

        return $resolver;
    }

    public function isInInstance(): bool
    {
        return $this->inInstance;
    }

    /**
     * A null role stands for a signed-out visitor, so every account argument becomes null and
     * an ability insisting on a real account drops out of the summary on its own.
     *
     * @param  Role|null  $role
     */
    public function resolve(ReflectionParameter $parameter, ?BackedEnum $role): mixed
    {
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType) {
            return null;
        }

        $name = $type->getName();

        if (is_a($name, BaseUser::class, true)) {
            return $role === null ? null : $this->user($role);
        }

        if ($name === User::roles()) {
            return $this->lowestRole();
        }

        if ($this->inInstance && ($instance = $this->instance($name)) !== null) {
            return $instance;
        }

        return match ($name) {
            'int' => 0,
            'float' => 0.0,
            'string' => '',
            'bool' => false,
            'array' => [],
            default => null,
        };
    }

    /**
     * An account of the evaluated role, never a stored one: the summary describes the role
     * model rather than the current database, and a null key keeps every relation query empty.
     *
     * Both the acting and the target account get the same role, so an ability comparing the two
     * reads as "what a role may do to its own peer".
     *
     * @param  Role  $role
     */
    protected function user(BackedEnum $role): BaseUser
    {
        $user = new User;
        $user->name = $role->translation();
        $user->role = $role;

        if ($this->inInstance) {
            // Held in memory only: the sample is never stored, so its role is never read from the database either
            app(InstanceContext::class)->assume($user, $this->instanceRole);
            $user->name = $this->instanceRole === null ? $user->name : Instances::roleLabel($this->instanceRole);
        }

        return $user;
    }

    /**
     * An unsaved sample of the instance model a parameter asks for, or of the first declared one
     * for a parameter typed as any model.
     */
    protected function instance(string $type): ?Model
    {
        foreach (Instances::models() as $class) {
            if (is_a($class, $type, true)) {
                return new $class;
            }
        }

        return null;
    }

    /**
     * @return Role
     */
    protected function lowestRole(): BackedEnum
    {
        $roles = User::roles()::cases();
        usort($roles, fn ($a, $b): int => $a->level() <=> $b->level());

        return $roles[0];
    }
}
