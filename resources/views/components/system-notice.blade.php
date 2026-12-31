@props(['sysMessage' => null, 'sysMessageType' => 'info', 'appRequired' => false])

@php
    $user = auth()->user();
    $useAppRole = $user
        ? ($user::roles())::tryFrom(config('ig-user.system_notice_role', 'operator'))
        : null;
    $canLinkIdentity = ! config('app.readonly') && ! InternetGuru\LaravelCommon\Support\SafeMode::active();
    $sysMessageType = in_array($sysMessageType, ['info', 'success', 'warning', 'danger'], true) ? $sysMessageType : 'info';
@endphp

{{-- Decides itself what to show, so it renders above the chain, not inside it. --}}
<x-ig::mode-info />

@if ($sysMessage)
    <div class="container-fluid alert alert-{{ $sysMessageType }} mb-0 rounded-0" data-testid="sys-message">
        <p class="my-0">
            {!! $sysMessage !!}
        </p>
    </div>
@elseif ($user && $canLinkIdentity && $user->socialites()->count() === 0)
    <div class="container-fluid alert alert-info mb-0 rounded-0" data-testid="identity-link">
        <p class="my-0">
            {!! __('ig-user::layouts.identity-link', ['url' => route('users.show', $user)]) !!}
        </p>
    </div>
@elseif ($user && $useAppRole && $user->role->level() >= $useAppRole->level())
    <div class="container-fluid alert alert-info mb-0 rounded-0 use-app" data-testid="use-app">
        <p class="my-0">
            {!! $appRequired ? __('ig-user::layouts.use-app-required') : __('ig-user::layouts.use-app') !!}
        </p>
    </div>
    @include('ig-user::components.partials.standalone-notice-script')
@elseif (auth()->guest())
    <div class="container-fluid alert alert-info mb-0 rounded-0 d-none app-login" data-testid="app-login">
        <p class="my-0">
            {!! __('ig-user::layouts.app-login', ['url' => route('login')]) !!}
        </p>
    </div>
    @include('ig-user::components.partials.standalone-notice-script')
@endif
