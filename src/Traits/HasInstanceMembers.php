<?php

namespace InternetGuru\LaravelUser\Traits;

use Illuminate\Database\Eloquent\Relations\HasMany;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\Instances;

/**
 * For a model that is an instance of the application, such as a restaurant: its members,
 * invitations and requests to join, and what the package's screens and e-mails call it and link
 * to. The model must be listed in `ig-user.instance_models`.
 */
trait HasInstanceMembers // @phpstan-ignore trait.unused (used by the applications)
{
    /**
     * A deleted instance takes its memberships, invitations and requests along. A soft-deleted one
     * keeps them, to come back as it was.
     */
    public static function bootHasInstanceMembers(): void
    {
        static::deleted(function ($instance) {
            if (method_exists($instance, 'isForceDeleting') && ! $instance->isForceDeleting()) {
                return;
            }

            $instance->instanceMemberships()->get()->each->delete();
            $instance->instanceInvitations()->delete();
            $instance->instanceRequests()->delete();
        });
    }

    /**
     * @return HasMany<UserInstanceRole, $this>
     */
    public function instanceMemberships(): HasMany
    {
        return $this->hasMany(UserInstanceRole::class, 'instance_id')
            ->where('instance_type', Instances::alias(static::class));
    }

    /**
     * @return HasMany<UserInstanceInvitation, $this>
     */
    public function instanceInvitations(): HasMany
    {
        return $this->hasMany(UserInstanceInvitation::class, 'instance_id')
            ->where('instance_type', Instances::alias(static::class));
    }

    /**
     * @return HasMany<UserInstanceRequest, $this>
     */
    public function instanceRequests(): HasMany
    {
        return $this->hasMany(UserInstanceRequest::class, 'instance_id')
            ->where('instance_type', Instances::alias(static::class));
    }

    public function instanceName(): string
    {
        return (string) ($this->getAttribute('name') ?? $this->getKey());
    }

    /**
     * Where a member works in the instance: where a person lands after joining it.
     */
    public function instanceUrl(): string
    {
        return url('/');
    }

    /**
     * The members screen, which the e-mails to managers link to. An application that shows
     * `<x-ig-user::instance-members>` on a page of its own returns that page here.
     */
    public function instanceMembersUrl(): string
    {
        return Instances::route('members.index', $this);
    }
}
