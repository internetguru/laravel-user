<div {{ $attributes->class(['instance-request']) }} data-testid="instance-request">
    @if ($state === 'guest')
        <div>@lang('ig-user::instances.request.sign-in')</div>
        @if (config('ig-user.login', true))
            <a class="btn btn-primary mt-3" href="{{ route('login', ['register' => 'true']) }}">@lang('ig-user::instances.invitation.sign-in')</a>
        @endif
    @elseif ($state === 'member')
        <div>{{ __('ig-user::instances.request.member', ['instance' => $instanceName]) }}</div>
    @elseif ($state === 'waiting')
        <div>{{ __('ig-user::instances.request.pending', ['instance' => $instanceName]) }}</div>
    @else
        <x-ig::form class="editable-skip" :recaptcha="false" :action="$formAction">
            {{ $slot }}
            <x-ig::submit>
                @if ($instanceName === null)
                    @lang('ig-user::instances.request.submit')
                @else
                    {{ __('ig-user::instances.request.ask', ['instance' => $instanceName]) }}
                @endif
            </x-ig::submit>
        </x-ig::form>
    @endif
</div>
