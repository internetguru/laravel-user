<?php

return [

    'login' => env('AUTH_LOGIN_ENABLED', true),

    'demo' => env('AUTH_DEMO', false),

    'merge' => env('AUTH_MERGE_ENABLED', false),

    // Up to this many merge candidates travel inside the user detail page and are filtered
    // in the browser. Above it the picker searches the server instead, so the page never
    // carries the whole user table.
    'merge_inline_limit' => (int) env('AUTH_MERGE_INLINE_LIMIT', 100),

    'role_list' => [

        // Directories the role list scans for policies, as path => namespace. Policies
        // registered with the gate are always included, so packages need no entry here.
        'policy_paths' => [
            app_path('Policies') => 'App\\Policies',
        ],

    ],

    'system_notice_role' => env('AUTH_SYSTEM_NOTICE_ROLE', 'operator'),

    // Roles held in one instance of the application (a restaurant, a company, a team) rather than
    // in all of it. Off by default: no routes, no policy and no section on the role list.
    'instances' => env('AUTH_INSTANCES_ENABLED', false),

    // The models that are instances, as alias => class. The alias is what the tables store and
    // the URLs carry, so it stays the same when the class is renamed or moved.
    'instance_models' => [],

    // Roles a user may hold in an instance, by value of the roles enum.
    'instance_roles' => ['operator', 'supervisor', 'manager'],

    // The highest role an invitation may carry. An invitation never gives MANAGER or above,
    // whatever is set here.
    'instance_invitation_max_role' => env('AUTH_INSTANCE_INVITATION_MAX_ROLE', 'supervisor'),

    'instance_invitation_days' => (int) env('AUTH_INSTANCE_INVITATION_DAYS', 7),

    // How long after a declined request the same user may ask to join the same instance again.
    'instance_request_retry_days' => (int) env('AUTH_INSTANCE_REQUEST_RETRY_DAYS', 7),

    'lang_domains' => collect(explode(',', env('LANG_DOMAINS', '')))
        ->filter()
        ->mapWithKeys(function (string $item) {
            [$lang, $domain] = explode(':', $item, 2);

            return [$lang => $domain];
        })
        ->toArray(),

];
