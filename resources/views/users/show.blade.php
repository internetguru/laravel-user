@use('InternetGuru\LaravelCommon\Support\PhoneNumber')

<section
    class="section section-user-detail"
    x-data="{
        refused: @js($refusedField),
        editName: @js($refusedField === 'name'),
        editEmail: @js($refusedField === 'email'),
        editPhone: @js($refusedField === 'phone'),
        editRole: @js($refusedField === 'role'),
        init() {
            if (this.refused) {
                this.$nextTick(() => this.$root.querySelector(`[name=${this.refused}]`)?.focus());
            }
        },
        closeEdits() {
            this.editName = this.editEmail = this.editPhone = this.editRole = false;
            this.refused = null;
            this.$root.querySelectorAll('[data-stored]').forEach(field => field.value = field.dataset.stored);
        },
        field(name) {
            return {
                'x-bind:class': () => ({ 'is-invalid': this.refused === name }),
                'x-bind:aria-invalid': () => this.refused === name ? 'true' : null,
                'x-bind:aria-describedby': () => this.refused === name ? `user-${name}-error` : null,
            };
        },
    }"
>
    @php
        $ownDetail = $user->id == auth()->user()->id;
        $pausedHint = InternetGuru\LaravelCommon\Support\SafeMode::active() ? __('ig-user::messages.safe-mode.paused') : null;
        // Where people hold roles in an instance, the account role says nothing to anyone but an administrator
        $showAccountRole = ! InternetGuru\LaravelUser\Support\Instances::enabled() || auth()->user()->isAdmin();
    @endphp
    <div class="row row-stretched">
        <div class="card col col-centered">
            <h2 class="h3 mb-3 fw-normal">@lang('ig-user::user.information')</h2>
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
        </div>
        <div class="card col col-centered">
            <h2 class="h3 mb-3 fw-normal">@lang('ig-user::user.authentication')</h2>
            @if ($ownDetail)
                <p class="text-muted">@lang('ig-user::user.authentication-desc')</p>
            @else
                <p>
                    {!! Str::inlineMarkdown(__('ig-user::user.authentication-info', ['url' => route('users.show', auth()->user())])) !!}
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
                <h2 class="h3 mb-3 fw-normal">@lang('ig-user::socialite.add')</h2>
                <x-ig-user::buttons :action="InternetGuru\LaravelUser\Enums\ProviderAction::CONNECT" :inactive="$pausedHint" />
            @endif
        </div>
    </div>
</section>
<x-ig-user::instance-roles :user="$user" />
@can('merge', [$user, $user])
<section class="section user-merges">
    <div class="row row-stretched">
        <div class="card col col-centered">
            <h2 class="h3 mb-3 fw-normal">@lang('ig-user::user.merges')</h2>
            <p class="text-muted">@lang('ig-user::user.merges-info')</p>
            <dl class="mb-0 mt-3">
                @forelse ($user->mergedUsers() as $mergedUser)
                    <dt>{{ $mergedUser->name }}</dt>
                    <dd class="mb-3">
                        {{ $mergedUser->email }}
                        @if ($pausedHint)
                            <x-ig::inactive :hint="$pausedHint" class="btn btn-link ms-2">@lang('ig-user::user.unmerge')</x-ig::inactive>
                        @else
                            <x-ig::form class="editable-skip d-inline" :recaptcha="false" :action="route('users.unmerge', $user)">
                                <input type="hidden" name="merge_user_id" value="{{ $mergedUser->id }}" />
                                <button type="submit" class="btn btn-link link-danger ms-2">@lang('ig-user::user.unmerge')</button>
                            </x-ig::form>
                        @endif
                    </dd>
                @empty
                    <p class="text-muted">@lang('ig-user::user.merges-empty')</p>
                @endforelse
            </dl>
            @php
                // One row over the inline limit is enough to tell whether the whole list still
                // fits in the page or the picker has to search the server instead. Above it
                // nothing travels with the page: every keystroke searches the server.
                $mergeInlineLimit = (int) config('ig-user.merge_inline_limit', 100);
                $mergeCandidates = $user::mergeCandidateOptions($user, limit: $mergeInlineLimit + 1);
                $mergeSearchUrl = count($mergeCandidates) > $mergeInlineLimit
                    ? route('users.merge-candidates', $user)
                    : null;
                $mergeCandidates = $mergeSearchUrl ? [] : $mergeCandidates;
                // A list that already fits is simply shown: there is nothing to search through
                $mergeShowSearch = $mergeSearchUrl || count($mergeCandidates) > $user::MERGE_CANDIDATES_SHOWN;
            @endphp
            @if ($mergeSearchUrl || count($mergeCandidates))
                {{-- The candidates are drawn by Alpine, where the application starts no tooltips, so the heading tells the reason --}}
                <h2 class="h3 mb-3 mt-3 fw-normal">@lang('ig-user::user.merge')@if ($pausedHint)@include('ig-common::components.partials.input-tooltip', ['text' => $pausedHint])@endif</h2>
                <x-ig::form class="editable-skip" :recaptcha="false" :action="route('users.merge', $user)">
                    <div
                        @class(['merge-search', 'merge-search-static' => ! $mergeShowSearch])
                        x-data="mergeSearch(@js($mergeCandidates), @js($mergeSearchUrl), @js($user::MERGE_CANDIDATES_SHOWN))"
                    >
                        @if ($mergeShowSearch)
                            <input
                                type="search"
                                class="form-control"
                                autocomplete="off"
                                aria-controls="merge-candidate-list"
                                aria-label="@lang('ig-user::user.merges-select')"
                                placeholder="@lang('ig-user::user.merges-search')"
                                x-model="search"
                                x-on:input="onInput()"
                                x-on:keydown.arrow-down.prevent="move(1)"
                                x-on:keydown.arrow-up.prevent="move(-1)"
                                x-on:keydown.enter.prevent="addActive()"
                            />
                        @endif
                        {{-- Fixed height for as many rows as the search shows, so nothing below it jumps --}}
                        <ul class="merge-candidate-list" id="merge-candidate-list" role="listbox" aria-live="polite">
                            <template x-for="(candidate, index) in visible" :key="candidate.id">
                                <li
                                    class="merge-candidate"
                                    role="option"
                                    :class="{ active: index === active, merged: candidate.merged }"
                                    :aria-selected="index === active"
                                    x-on:mouseenter="active = index"
                                >
                                    <span class="merge-candidate-name" x-text="candidate.name"></span>
                                    <span class="merge-candidate-email" x-text="candidate.email"></span>
                                    {{-- An account already in the group keeps its row, greyed out --}}
                                    <button
                                        type="submit"
                                        class="btn btn-sm btn-primary merge-candidate-add"
                                        name="merge_user_id"
                                        :value="candidate.id"
                                        :data-index="index"
                                        :disabled="candidate.merged || @js((bool) $pausedHint)"
                                    >
                                        <span x-show="! candidate.merged">@lang('ig-user::user.merges-add')</span>
                                        <span x-show="candidate.merged" x-cloak>@lang('ig-user::user.merges-added')</span>
                                    </button>
                                </li>
                            </template>
                            {{-- Without a search box the list always has rows, so none of the notes can apply --}}
                            @if ($mergeShowSearch)
                                <li class="merge-candidate-note" x-show="note === 'loading'">
                                    <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                                    @lang('ig-user::user.merges-loading')
                                </li>
                                <li class="merge-candidate-note" x-show="note === 'hint'">@lang('ig-user::user.merges-hint')</li>
                                <li class="merge-candidate-note" x-show="note === 'none'">@lang('ig-user::user.merges-none')</li>
                                <li class="merge-candidate-note" x-show="note === 'more'">@lang('ig-user::user.merges-more')</li>
                            @endif
                        </ul>
                    </div>
                </x-ig::form>
            @endif
        </div>
    </div>
</section>
@endcan
@can('administrate', $user)
<section class="section user-history">
    <div class="row row-stretched">
        <div class="card col col-centered">
            <h2 class="h3 mb-3 fw-normal">@lang('ig-user::user.history')</h2>
            <x-ig::association-history :model="$user" />
        </div>
    </div>
</section>
@endcan
