<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\View\View;
use InternetGuru\LaravelUser\Models\User;
use InternetGuru\LaravelUser\Support\PermissionSummary;

class RoleListController extends Controller
{
    public function index(PermissionSummary $summary): View
    {
        /** @var User|null $user */
        $user = auth()->user();

        return view('ig-common::layouts.base', [
            'view' => 'role-list',
            'prefix' => 'ig-user::',
            'props' => $summary->shownTo($user),
        ]);
    }
}
