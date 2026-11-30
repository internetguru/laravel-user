<?php

namespace InternetGuru\LaravelUser\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use InternetGuru\LaravelUser\Models\UserInstanceRole;

/**
 * A user is no longer a member of an instance: removed, gone on their own, or deleted with their
 * account or the instance. The membership is already deleted and still says who, where and in
 * which role; applications hang their cleanup on it.
 */
class InstanceMemberRemoved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public UserInstanceRole $membership) {}
}
