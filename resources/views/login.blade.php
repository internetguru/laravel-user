@php
    $providers = App\Models\User::providers()::enabledCases();
    $prev_url = App\Models\User::getPreviousUrl();
    $managerExists = App\Models\User::managerExists();
    $isRegistrationPaused = InternetGuru\LaravelCommon\Support\SafeMode::active();
    $registers = ! $isRegistrationPaused && (! $managerExists || request()->boolean('register'));
@endphp

<section class="section section-login">
    <div class="row row-basic row-stretched">
        <div class="card card-login" x-data="{
            register: @js($registers),
        }">
            <h2 class="display-6">@lang('ig-user::auth.login.choose_method')</h2>

            <div class="socialite socialite-buttons">
                @foreach ($providers as $provider)
                    <a @class([
                            'btn',
                            'btn-primary',
                            "btn-socialite-{$provider->value}",
                        ])
                        x-bind:href="register
                            ? @js(route('socialite.action', ['provider' => $provider, 'action' => 'register', 'prev_url' => $prev_url]))
                            : @js(route('socialite.action', ['provider' => $provider, 'action' => 'login', 'prev_url' => $prev_url]))"
                    >
                        <x-ig-user::provider-icon :provider="$provider->value" />
                        {{ ucfirst($provider->value) }}
                    </a>
                @endforeach
            </div>

            <x-ig::form :action="route('pin-login.form')" class="editable-skip">
                <x-ig::input type="email" name="email" autocomplete="email" required>@lang('ig-user::auth.login.email')</x-ig::input>
                <input type="hidden" name="register" x-bind:value="register" />
                <input type="hidden" name="prev_url" value="{{ $prev_url }}" />
                <x-ig::submit>@lang('ig-user::auth.login.send_pin')</x-ig::submit>
            </x-ig::form>

            <x-ig::input type="checkbox" name="register_check" id="register_check"
                :checked="$registers"
                :disabled="! $managerExists || $isRegistrationPaused"
                :aria-describedby="$isRegistrationPaused ? 'registration-paused' : null"
                x-bind:checked="register"
                x-on:change="register = !register"
            >@lang('ig-user::auth.login.register_if_not_found')</x-ig::input>
            @if ($isRegistrationPaused)
                <p class="mb-0" id="registration-paused" data-testid="registration-paused">@lang('ig-user::messages.register.safe-mode')</p>
            @endif
        </div>
    </div>
</section>
