<?php

namespace App\Models;

use InternetGuru\LaravelUser\Models\User as BaseUser;
use InternetGuru\LaravelUser\Traits\HasInstanceRoles;

class User extends BaseUser
{
    use HasInstanceRoles;
}
