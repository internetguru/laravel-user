@if ($ownDetail)
    <p class="text-muted">@lang('ig-user::user.authentication-desc')</p>
@else
    <p>
        {!! Str::inlineMarkdown(__('ig-user::user.authentication-info', ['url' => route('users.show', auth()->user()) . '#authentication'])) !!}
    </p>
@endif
<dl class="mb-0 mt-3">
    @forelse($user->socialites as $socialite)
        @php
            $provider = $socialite->provider->value;
        @endphp
        <dt>
            <x-ig-user::provider-icon :provider="$provider" class="socialite-{{ $provider }}-icon" />
            {{ Str::ucfirst($provider) }}
        </dt>
        <dd class="mb-3">
            {{ strlen($socialite->name) ? $socialite->name : __('ig-user::user.no-name') }}
            @if ($ownDetail && $pausedHint)
                <x-ig::inactive :hint="$pausedHint" class="btn btn-link ms-2">@lang('ig-user::socialite.unlink')</x-ig::inactive>
            @elseif ($ownDetail)
                <a
                    class="btn btn-link link-danger ms-2"
                    href="{{ route('socialite.action', [
                        'provider' => $provider,
                        'action' => InternetGuru\LaravelUser\Enums\ProviderAction::DISCONNECT,
                    ]) }}"
                >@lang('ig-user::socialite.unlink')</a>
            @endif
            @if ($socialite->email)
                <br/>{{ $socialite->email }}
            @endif
        </dd>
    @empty
        {{-- A div, not a p: .card p forces its own margins over a utility class. --}}
        <div class="text-muted mb-3">@lang('ig-user::user.no-identities')</div>
    @endforelse
</dl>
@if ($ownDetail)
    <h3 class="h3 mb-3 fw-normal">@lang('ig-user::socialite.add')</h3>
    <x-ig-user::buttons :action="InternetGuru\LaravelUser\Enums\ProviderAction::CONNECT" :inactive="$pausedHint" />
@endif
