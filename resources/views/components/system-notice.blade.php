@props(['sysMessage' => null, 'sysMessageType' => 'info', 'sysMessageLabel' => null, 'notices' => [], 'appRequired' => false])

@php
    use InternetGuru\LaravelCommon\Support\Notice;
    use InternetGuru\LaravelCommon\Support\SafeMode;

    $user = auth()->user();
    $useAppRole = $user
        ? ($user::roles())::tryFrom(config('ig-user.system_notice_role', 'operator'))
        : null;
    $canLinkIdentity = ! config('app.readonly') && ! SafeMode::active();
    $isAppOffered = $user && $useAppRole && $user->role->level() >= $useAppRole->level();

    if ($sysMessage) {
        array_unshift($notices, new Notice($sysMessageType, $sysMessage, $sysMessageLabel, testid: 'sys-message'));
    }
    if ($user && $canLinkIdentity && $user->socialites()->count() === 0) {
        $notices[] = new Notice(
            Notice::HINT,
            __('ig-user::layouts.identity-link', ['url' => route('users.show', $user)]),
            __('ig-user::layouts.identity-link.label'),
            'fa-solid fa-link',
            'identity-link',
        );
    }
    if ($isAppOffered) {
        $notices[] = new Notice(
            $appRequired ? 'info' : Notice::HINT,
            $appRequired ? __('ig-user::layouts.use-app-required') : __('ig-user::layouts.use-app'),
            __('ig-user::layouts.use-app.label'),
            'fa-solid fa-mobile-screen',
            'use-app',
            'use-app',
        );
    }
    if (! $user) {
        $notices[] = new Notice(
            Notice::HINT,
            __('ig-user::layouts.app-login', ['url' => route('login')]),
            __('ig-user::layouts.app-login.label'),
            'fa-solid fa-right-to-bracket',
            'app-login',
            'app-login',
            hidden: true,
        );
    }
@endphp

<x-ig::notice-bar :notices="$notices" />

@if ($isAppOffered || ! $user)
    @include('ig-user::components.partials.standalone-notice-script')
@endif
