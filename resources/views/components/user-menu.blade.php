@auth
    <div class="dropdown">
        <button class="btn dropdown-toggle text-white" type="button" id="userMenu"
            data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
            title="@lang('ig-user::user.detail')">
            <x-ig::icon :name="'fa-solid fa-fw ' . auth()->user()->role->icon()" />
        </button>
        <ul class="dropdown-menu" aria-labelledby="userMenu">
            {{-- Where people hold roles in an instance, the account role says nothing to anyone but an administrator --}}
            <li><span class="dropdown-item-text">{{ auth()->user()->name }} @if (! InternetGuru\LaravelUser\Support\Instances::enabled() || auth()->user()->isAdmin()){!! formatUserRoleLabelSlim(auth()->user()->role) !!}@endif</span></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" style="border:none;" href="{{ route('users.show', auth()->user()) }}">@lang('ig-user::user.detail')</a></li>
        </ul>
    </div>
@elseif (config('ig-user.login', true))
    <div>
        @if (url()->current() !== route('login'))
            <a href="{{ route('login') }}">
        @else
            <a>
        @endif
                @lang('ig-user::auth.login-register')
            </a>
    </div>
@endauth
