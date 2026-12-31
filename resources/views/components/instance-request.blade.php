<div {{ $attributes->class(['instance-request']) }} data-testid="instance-request">
    @if ($state === 'guest')
        <div>@lang($appName === null ? 'ig-user::instances.request.sign-in' : 'ig-user::instances.request.app.sign-in')</div>
        @if (config('ig-user.login', true))
            <a class="btn btn-primary mt-3" href="{{ route('login', ['register' => 'true']) }}">@lang('ig-user::instances.invitation.sign-in')</a>
        @endif
    @elseif ($state === 'member' && $appName !== null)
        <div>{{ __('ig-user::instances.request.app.member', ['app' => $appName]) }}</div>
    @elseif ($state === 'member')
        <div>{{ __('ig-user::instances.request.member', ['instance' => $instanceName]) }}</div>
    @elseif ($state === 'waiting' && $appName !== null)
        <div>{{ __('ig-user::instances.request.app.pending', ['app' => $appName]) }}</div>
    @elseif ($state === 'waiting')
        <div>{{ __('ig-user::instances.request.pending', ['instance' => $instanceName]) }}</div>
    @else
        <x-ig::form class="editable-skip" :recaptcha="false" :action="$formAction">
            {{ $slot }}
            <x-ig::submit :inactive="InternetGuru\LaravelCommon\Support\SafeMode::active() ? __('ig-user::messages.safe-mode.paused') : null">
                @if ($appName !== null)
                    {{ __('ig-user::instances.request.app.ask', ['app' => $appName]) }}
                @elseif ($instanceName === null)
                    @lang('ig-user::instances.request.submit')
                @else
                    {{ __('ig-user::instances.request.ask', ['instance' => $instanceName]) }}
                @endif
            </x-ig::submit>
        </x-ig::form>
    @endif
</div>
