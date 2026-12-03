<?php

namespace InternetGuru\LaravelUser\Traits;

use Illuminate\Database\Eloquent\Relations\HasMany;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\Instances;

/** For a model listed in `ig-user.instance_models`: its members, invitations and requests, and what the package calls it and links to. */
trait HasInstanceMembers
{
    public static function bootHasInstanceMembers(): void
    {
        static::deleted(function (self $instance) {
            // A soft-deleted instance keeps its members, to come back as it was
            if (method_exists($instance, 'isForceDeleting') && ! $instance->isForceDeleting()) {
                return;
            }

            $instance->instanceMemberships()->get()->each->delete();
            $instance->instanceInvitations()->delete();
            $instance->instanceRequests()->delete();
        });
    }

    /** @return HasMany<UserInstanceRole, $this> */
    public function instanceMemberships(): HasMany
    {
        return $this->hasMany(UserInstanceRole::class, 'instance_id')
            ->where('instance_type', Instances::alias(static::class));
    }

    /** @return HasMany<UserInstanceInvitation, $this> */
    public function instanceInvitations(): HasMany
    {
        return $this->hasMany(UserInstanceInvitation::class, 'instance_id')
            ->where('instance_type', Instances::alias(static::class));
    }

    /** @return HasMany<UserInstanceRequest, $this> */
    public function instanceRequests(): HasMany
    {
        return $this->hasMany(UserInstanceRequest::class, 'instance_id')
            ->where('instance_type', Instances::alias(static::class));
    }

    public function instanceName(): string
    {
        return (string) ($this->getAttribute('name') ?? $this->getKey());
    }

    /** Where a person lands after joining the instance. */
    public function instanceUrl(): string
    {
        return url('/');
    }

    /** The members screen the e-mails to managers link to. */
    public function instanceMembersUrl(): string
    {
        return Instances::route('members.index', $this);
    }
}
