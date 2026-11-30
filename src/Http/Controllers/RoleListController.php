<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\View\View;
use InternetGuru\LaravelUser\Models\User;
use InternetGuru\LaravelUser\Support\Instances;
use InternetGuru\LaravelUser\Support\PermissionSummary;

class RoleListController extends Controller
{
    public function index(PermissionSummary $summary): View
    {
        /** @var User|null $user */
        $user = auth()->user();
        // Where people hold roles in an instance, the roles of the whole application mean something only to its administrators
        $showAccountRoles = ! Instances::enabled() || $user?->isAdmin();

        return view('ig-common::layouts.base', [
            'view' => 'role-list',
            'prefix' => 'ig-user::',
            'props' => [
                'rolePolicy' => $showAccountRoles ? $summary->groupedByRole() : [],
                'instanceRolePolicy' => $summary->groupedByInstanceRole(),
                'summary' => $summary,
            ],
        ]);
    }
}
