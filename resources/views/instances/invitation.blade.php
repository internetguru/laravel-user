<section class="section section-instance-invitation" data-testid="instance-invitation">
    <div class="row row-basic row-stretched">
        <div class="card">
            @if ($invitation === null)
                <div>@lang('ig-user::instances.invitation.invalid')</div>
            @else
                <div>
                    {{ __($instance === null ? 'ig-user::instances.invitation.app.intro' : 'ig-user::instances.invitation.intro', ['instance' => $targetName, 'role' => $roleLabel]) }}
                </div>
                @auth
                    <div class="mt-3">
                        {{ __('ig-user::instances.invitation.signed-in', [
                            'name' => auth()->user()->name,
                            'email' => auth()->user()->email,
                        ]) }}
                    </div>
                    @if ($mayRedeem)
                        <x-ig::form class="editable-skip" :recaptcha="false" :action="route('instances.invitation.accept')">
                            <x-ig::submit :inactive="InternetGuru\LaravelCommon\Support\SafeMode::active() ? __('ig-user::messages.safe-mode.paused') : null">{{ __($instance === null ? 'ig-user::instances.invitation.app.accept' : 'ig-user::instances.invitation.accept', ['instance' => $targetName]) }}</x-ig::submit>
                        </x-ig::form>
                    @else
                        <div class="mt-3">@lang('ig-user::instances.invitation.demo')</div>
                    @endif
                @else
                    <div class="mt-3">@lang('ig-user::instances.invitation.sign-in.info')</div>
                    @if (config('ig-user.login', true))
                        <a class="btn btn-primary mt-3" rel="noreferrer" data-testid="instance-invitation-sign-in" href="{{ route('login', ['register' => 'true']) }}">@lang('ig-user::instances.invitation.sign-in')</a>
                    @endif
                @endauth
            @endif
        </div>
    </div>
</section>
