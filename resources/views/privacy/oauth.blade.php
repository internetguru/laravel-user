@php use InternetGuru\LaravelUser\Enums\Provider; $providers = Provider::enabledCases(); @endphp
<section data-testid="privacy-account">
    <h2>@lang('ig-user::privacy.account.title')</h2>
    <p>@lang('ig-user::privacy.account.body')</p>

    @if (count($providers))
        <p>@lang('ig-user::privacy.providers.body')</p>
        <ul>
            @foreach ($providers as $provider)
                <li>@lang('ig-user::privacy.received.' . $provider->value)</li>
            @endforeach
        </ul>
        <p>@lang('ig-user::privacy.tokens')</p>
    @endif

    @if (InternetGuru\LaravelUser\Support\DeviceSignIns::enabled())
        <p>@lang('ig-user::privacy.devices')</p>
    @endif

    <p>@lang('ig-user::privacy.use')</p>

    <h3>@lang('ig-user::privacy.deletion.title')</h3>
    <p>@lang('ig-user::privacy.deletion.body')</p>
    @if (count($providers))
        <ul>
            @foreach ($providers as $provider)
                <li>@lang('ig-user::privacy.revoke.' . $provider->value)</li>
            @endforeach
        </ul>
    @endif
</section>
