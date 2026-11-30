<?php

namespace InternetGuru\LaravelUser\Exceptions;

use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Support\Instances;
use RuntimeException;

/**
 * A change of instance members the rules refuse. The message is written for the person who asked
 * for the change, in their language.
 */
class InstanceMembershipException extends RuntimeException
{
    public static function lastManager(Model $instance): self
    {
        return new self(__('ig-user::instances.error.last-manager', ['instance' => Instances::name($instance)]));
    }

    public static function roleNotAllowed(): self
    {
        return new self(__('ig-user::instances.error.role-not-allowed'));
    }

    public static function alreadyMember(Model $instance): self
    {
        return new self(__('ig-user::instances.error.already-member', ['instance' => Instances::name($instance)]));
    }

    public static function notMember(): self
    {
        return new self(__('ig-user::instances.error.not-member'));
    }

    public static function requestTooSoon(Model $instance): self
    {
        return new self(__('ig-user::instances.error.request-too-soon', ['instance' => Instances::name($instance)]));
    }

    public static function requestGone(): self
    {
        return new self(__('ig-user::instances.error.request-gone'));
    }

    public static function invitationInvalid(): self
    {
        return new self(__('ig-user::instances.invitation.invalid'));
    }

    public static function invitationInDemo(): self
    {
        return new self(__('ig-user::instances.invitation.demo'));
    }
}
