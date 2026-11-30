<?php

namespace InternetGuru\LaravelUser\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use InternetGuru\LaravelUser\Models\UserInstanceRole;

/** The membership is already deleted and still says who, where and in which role. */
class InstanceMemberRemoved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public UserInstanceRole $membership) {}
}
