<?php

namespace InternetGuru\LaravelUser\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use InternetGuru\LaravelUser\Models\UserInstanceRole;

class InstanceMemberAdded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public UserInstanceRole $membership) {}
}
