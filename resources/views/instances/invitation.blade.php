@php
    use InternetGuru\LaravelUser\Support\Instances;
@endphp

{{-- The address never holds the secret, and nothing this page links to learns where the visitor came from --}}
<section class="section section-instance-invitation" data-testid="instance-invitation">
    <div class="row row-basic row-stretched">
        <div class="card">
            @if ($invitation === null)
                <div>@lang('ig-user::instances.invitation.invalid')</div>
            @else
                <div>
                    {{ __('ig-user::instances.invitation.intro', [
                        'instance' => Instances::name($instance),
                        'role' => Instances::roleLabel($invitation->role),
                    ]) }}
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
                            <x-ig::submit>{{ __('ig-user::instances.invitation.accept', ['instance' => Instances::name($instance)]) }}</x-ig::submit>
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
