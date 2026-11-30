@props([
    'instance' => null,
    'action' => null,
])

@php
    use InternetGuru\LaravelUser\Models\UserInstanceRequest;
    use InternetGuru\LaravelUser\Support\InstanceContext;
    use InternetGuru\LaravelUser\Support\Instances;

    // Without an instance the application finds it out from what its own fields in the slot say
    $known = Instances::enabled() && $instance !== null;
    $instanceName = $known ? Instances::name($instance) : null;
    $user = auth()->user();
    $isMember = $known && $user !== null && app(InstanceContext::class)->role($user, $instance) !== null;
    $isWaiting = $known && $user !== null && ! $isMember
        && UserInstanceRequest::query()->forInstance($instance)->pending()->where('user_id', $user->id)->exists();
    $action ??= $known ? Instances::route('requests.store', $instance) : null;
@endphp

@if (Instances::enabled() && $action !== null)
    <div {{ $attributes->class(['instance-request']) }} data-testid="instance-request">
        @guest
            <div>@lang('ig-user::instances.request.sign-in')</div>
            @if (config('ig-user.login', true))
                <a class="btn btn-primary mt-3" href="{{ route('login', ['register' => 'true']) }}">@lang('ig-user::instances.invitation.sign-in')</a>
            @endif
        @elseif ($isMember)
            <div>{{ __('ig-user::instances.request.member', ['instance' => $instanceName]) }}</div>
        @elseif ($isWaiting)
            <div>{{ __('ig-user::instances.request.pending', ['instance' => $instanceName]) }}</div>
        @else
            <x-ig::form class="editable-skip" :recaptcha="false" :action="$action">
                {{ $slot }}
                <x-ig::submit>
                    @if ($instanceName === null)
                        @lang('ig-user::instances.request.submit')
                    @else
                        {{ __('ig-user::instances.request.ask', ['instance' => $instanceName]) }}
                    @endif
                </x-ig::submit>
            </x-ig::form>
        @endguest
    </div>
@endif
