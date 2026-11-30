<?php

use Carbon\Carbon;
use InternetGuru\LaravelCommon\Contracts\HasLabel;
use InternetGuru\LaravelCommon\View\Components\Label;
use InternetGuru\LaravelUser\Models\User;
use InternetGuru\LaravelUser\Support\Instances;

/**
 * @param  User  $user
 */
function getYouSuffix(object $user): string
{
    return auth()->id() === $user->id ? ' (' . __('ig-user::user.you') . ')' : '';
}

/**
 * @param  User  $user
 */
function formatUserNameLink(string $name, object $user): string
{
    return sprintf('<a href="%s">%s</a>%s', route('users.show', $user), $name, getYouSuffix($user));
}

function formatUserEmail(string $email): string
{
    return sprintf('<a href="mailto:%s">%s</a>', $email, $email);
}

/**
 * A role as plain text, for sorting a column on it and for an exported cell.
 *
 * @param  mixed  $role
 */
function formatUserRole($role): string
{
    return $role->translation();
}

/**
 * A role as a label, for a column read on screen. An application may put its
 * own enum in place of the packaged Role; one that says nothing about how it
 * should look is left as plain text rather than refused.
 *
 * @param  mixed  $role
 */
function formatUserRoleLabel($role): string
{
    return $role instanceof HasLabel ? $role->toLabelHtml() : formatUserRole($role);
}

/**
 * The same label cut down, for a role read inside a line of text rather than in
 * a column of its own. Kept apart from formatUserRoleLabel rather than given a
 * flag: that one is a model browser column formatter, which is handed the row
 * itself as a second argument.
 *
 * @param  mixed  $role
 */
function formatUserRoleLabelSlim($role): string
{
    return $role instanceof HasLabel ? $role->toLabelHtml(slim: true) : formatUserRole($role);
}

/**
 * @param  mixed  $role  shown as a label under the name the application gives the role in an instance
 */
function formatInstanceRoleLabel($role, bool $slim = false): string
{
    $name = Instances::roleLabel($role);

    if (! $role instanceof HasLabel || ! $role instanceof UnitEnum) {
        return e($name);
    }

    // A case with a variant of its own has no slot in the palette its enum shares
    $variant = $role->variant();

    return Label::html(
        $name,
        variant: $variant,
        group: $variant === null ? $role::class : null,
        key: $variant === null ? $role->name : null,
        icon: method_exists($role, 'icon') ? 'fa-solid fa-fw ' . $role->icon() : null,
        slim: $slim,
    );
}

/**
 * @param  DateTimeInterface|string|null  $loggedAt
 */
function formatUserLoggedAt($loggedAt): string
{
    return Carbon::parse($loggedAt)->toDisplayTimezone()->dateTimeForHumans();
}
