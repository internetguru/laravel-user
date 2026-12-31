<?php

// Three visitors at their own limit, so that one alone cannot spend a limit shared by everyone
$sharedPinLimit = max(30, 3 * (int) env('AUTH_PIN_EMAIL_LIMIT', 10));

return [

    'login' => env('AUTH_LOGIN_ENABLED', true),

    'demo' => env('AUTH_DEMO', false),

    // Sign-in codes one address of a visitor may have sent in an hour, to any emails together; 0 for no limit
    'pin_email_limit' => (int) env('AUTH_PIN_EMAIL_LIMIT', 10),

    // Emails one address of a visitor may try in the sign-in form in an hour, known or not; 0 for no limit
    'pin_lookup_limit' => (int) env('AUTH_PIN_LOOKUP_LIMIT', 10),

    // Wrong sign-in codes from all visitors together in an hour, after which verifying one needs reCAPTCHA; 0 for no limit
    'pin_failed_limit' => (int) env('AUTH_PIN_FAILED_LIMIT', 30),

    // Sign-in codes sent to all visitors together in an hour, after which asking for one needs a higher reCAPTCHA score; 0 for no limit
    'pin_sent_limit' => (int) env('AUTH_PIN_SENT_LIMIT', $sharedPinLimit),

    // Those sent to emails without an account, after which no account can be opened by code until the hour is over; 0 for no limit
    'pin_sent_new_limit' => (int) env('AUTH_PIN_SENT_NEW_LIMIT', $sharedPinLimit),

    // Whether emails of services giving out temporary mailboxes are kept from opening an account
    'refuse_temporary_emails' => env('AUTH_REFUSE_TEMPORARY_EMAILS', true),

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

    // For the migration to uuid user keys, which finds constrained columns, integer columns named
    // user_id, *_user_id or *_by and polymorphic relations holding a user on its own:
    // other columns holding a user id, as table => [columns],
    'user_references' => [],

    // and polymorphic relations that hold no user yet but will, as table => morph name.
    'user_morphs' => [],

    'system_notice_role' => env('AUTH_SYSTEM_NOTICE_ROLE', 'operator'),

    // The highest role an invitation to the whole application may carry, never above the inviter's own role
    'invitation_max_role' => env('AUTH_INVITATION_MAX_ROLE', 'supervisor'),

    // Signed-in users may ask a manager for a role in the whole application; off by default, as every customer could ask
    'role_requests' => env('AUTH_ROLE_REQUESTS_ENABLED', false),

    // Roles held in one instance of the application, such as a restaurant or a team; off by default
    'instances' => env('AUTH_INSTANCES_ENABLED', false),

    // Instance models as alias => class; the alias is stored and carried in URLs, so it must not change
    'instance_models' => [],

    'instance_roles' => ['operator', 'supervisor', 'manager'],

    // The highest role an invitation may carry, never above the inviter's own role in the instance
    'instance_invitation_max_role' => env('AUTH_INSTANCE_INVITATION_MAX_ROLE', 'supervisor'),

    'instance_invitation_days' => (int) env('AUTH_INSTANCE_INVITATION_DAYS', 7),

    // Invitations one address may get in a day, from all instances together
    'instance_invitation_recipient_limit' => (int) env('AUTH_INSTANCE_INVITATION_RECIPIENT_LIMIT', 3),

    // Invitations one instance may send in a day
    'instance_invitation_instance_limit' => (int) env('AUTH_INSTANCE_INVITATION_INSTANCE_LIMIT', 20),

    // Requests to join one user may have waiting at a time
    'instance_request_max_waiting' => (int) env('AUTH_INSTANCE_REQUEST_MAX_WAITING', 3),

    // Days a request to join waits before it expires
    'instance_request_days' => (int) env('AUTH_INSTANCE_REQUEST_DAYS', 30),

    // Days after which a declined request may be repeated
    'instance_request_retry_days' => (int) env('AUTH_INSTANCE_REQUEST_RETRY_DAYS', 7),

    // Days settled invitations and requests are kept before the daily prune deletes them; 0 keeps them
    'instance_prune_days' => (int) env('AUTH_INSTANCE_PRUNE_DAYS', 30),

    // Deprecated: use ig-common.lang_domains
    'lang_domains' => collect(explode(',', env('LANG_DOMAINS', '')))
        ->filter()
        ->mapWithKeys(function (string $item) {
            [$lang, $domain] = explode(':', $item, 2);

            return [$lang => $domain];
        })
        ->toArray(),

];
