@use('InternetGuru\LaravelCommon\Support\PhoneNumber')

<dl class="mb-0">
    {{-- name --}}
    <dt>
        @lang('ig-user::user.name')
        @can('crud', $user)
            @if ($pausedHint)
                <x-ig::inactive :hint="$pausedHint" class="btn btn-link ms-2">@lang('ig-user::user.edit')</x-ig::inactive>
            @else
                <button class="btn btn-link ms-2" @click.prevent="const open = ! editName; closeEdits(); editName = open">
                    <span x-show="!editName">@lang('ig-user::user.edit')</span>
                    <span x-show="editName">@lang('ig-user::user.cancel')</span>
                </button>
            @endif
        @endcan
    </dt>
    <dd x-bind:class="{ 'user-edit-active': editName }">
        <span x-show="!editName">
            {{ $user->name }}
        </span>
        <x-ig::form class="editable-skip" :recaptcha="false" x-show="editName" :action="route('users.update', $user)">
            <div @class(['input-group', 'has-validation' => $refusedField === 'name'])>
                <input name="name" type="text" class="form-control" value="{{ $refusedField === 'name' ? $refusedValue : $user->name }}" data-stored="{{ $user->name }}" x-bind="field('name')" autocomplete="name" />
                <button type="submit" class="btn btn-primary">@lang('ig-user::user.save')</button>
                @include('ig-user::partials.field-error', ['field' => 'name'])
            </div>
        </x-ig::form>
    </dd>
    {{-- email --}}
    <dt>
        @lang('ig-user::user.email')
        @can('administrate', $user)
            @if ($pausedHint)
                <x-ig::inactive :hint="$pausedHint" class="btn btn-link ms-2">@lang('ig-user::user.edit')</x-ig::inactive>
            @else
                <button class="btn btn-link ms-2" @click.prevent="const open = ! editEmail; closeEdits(); editEmail = open">
                    <span x-show="!editEmail">@lang('ig-user::user.edit')</span>
                    <span x-show="editEmail">@lang('ig-user::user.cancel')</span>
                </button>
            @endif
        @endcan
    </dt>
    <dd x-bind:class="{ 'user-edit-active': editEmail }">
        <span x-show="!editEmail">{{ $user->email }}</span>
        <x-ig::form class="editable-skip" :recaptcha="false" x-show="editEmail" :action="route('users.update', $user)">
            <div @class(['input-group', 'has-validation' => $refusedField === 'email'])>
                <input name="email" type="email" class="form-control" value="{{ $refusedField === 'email' ? $refusedValue : $user->email }}" data-stored="{{ $user->email }}" x-bind="field('email')" autocomplete="email" />
                <button type="submit" class="btn btn-primary">@lang('ig-user::user.save')</button>
                @include('ig-user::partials.field-error', ['field' => 'email'])
            </div>
        </x-ig::form>
    </dd>
    {{-- phone --}}
    <dt>
        @lang('ig-user::user.phone')
        @can('crud', $user)
            @if ($pausedHint)
                <x-ig::inactive :hint="$pausedHint" class="btn btn-link ms-2">@lang('ig-user::user.edit')</x-ig::inactive>
            @else
                <button class="btn btn-link ms-2" @click.prevent="const open = ! editPhone; closeEdits(); editPhone = open">
                    <span x-show="!editPhone">@lang('ig-user::user.edit')</span>
                    <span x-show="editPhone">@lang('ig-user::user.cancel')</span>
                </button>
            @endif
        @endcan
    </dt>
    <dd x-bind:class="{ 'user-edit-active': editPhone }">
        <span x-show="!editPhone">
            <x-ig::phone :number="$user->phone" />
        </span>
        <x-ig::form class="editable-skip" :recaptcha="false" x-show="editPhone" :action="route('users.update', $user)">
            <div @class(['input-group', 'has-validation' => $refusedField === 'phone'])>
                <input name="phone" type="tel" class="form-control" value="{{ $refusedField === 'phone' ? $refusedValue : PhoneNumber::format($user->phone) }}" data-stored="{{ PhoneNumber::format($user->phone) }}" x-bind="field('phone')" autocomplete="tel" />
                <button type="submit" class="btn btn-primary">@lang('ig-user::user.save')</button>
                @include('ig-user::partials.field-error', ['field' => 'phone'])
            </div>
        </x-ig::form>
    </dd>
    @if ($showAccountRole)
    {{-- role --}}
    <dt>
        @lang('ig-user::user.role')
        @can('administrate', $user)
            @if ($pausedHint)
                <x-ig::inactive :hint="$pausedHint" class="btn btn-link ms-2">@lang('ig-user::user.edit')</x-ig::inactive>
            @else
                <button class="btn btn-link ms-2" @click.prevent="const open = ! editRole; closeEdits(); editRole = open">
                    <span x-show="!editRole">@lang('ig-user::user.edit')</span>
                    <span x-show="editRole">@lang('ig-user::user.cancel')</span>
                </button>
            @endif
        @endcan
    </dt>
    <dd x-bind:class="{ 'user-edit-active': editRole }">
        <span x-show="!editRole">{!! formatUserRoleLabel($user->role) !!}</span>
        <x-ig::form class="editable-skip" :recaptcha="false" x-show="editRole" :action="route('users.update', $user)">
            <div @class(['input-group', 'has-validation' => $refusedField === 'role'])>
                <select name="role" class="form-select" data-stored="{{ $user->role->value }}" x-bind="field('role')">
                    @foreach ($user::roles()::cases() as $role)
                        @if(auth()->user()->can('setRole', [$user, $role->level()]))
                            <option
                                value="{{ $role->value }}"
                                @if($role->value == $user->role->value) selected @endif
                            >{{ $role->translation() }}</option>
                        @endcan
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary">@lang('ig-user::user.save')</button>
                @include('ig-user::partials.field-error', ['field' => 'role'])
            </div>
        </x-ig::form>
    </dd>
    @endif
    {{-- last login --}}
    <dt>@lang('ig-user::user.logged-at')</dt>
    <dd data-testid="user-logged-at">
        @if ($user->logged_at)
            {{ formatUserLoggedAt($user->logged_at) }} ({{ $user->logged_at->myDiffForHumans() }})
        @else
            @lang('ig-user::user.logged-at.never')
        @endif
        @if ($ownDetail)
            <a class="btn btn-link link-danger ms-2" href="{{ route('logout') }}" data-testid="user-logout">{{ Str::ucfirst(__('ig-user::user.logout')) }}</a>
        @endif
    </dd>
</dl>
