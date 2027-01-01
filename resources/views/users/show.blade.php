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
        // `administrate` looks only at the viewer's role, `crud` at whose account it is
        $canAdministrate = auth()->user()->can('crud', $user) && auth()->user()->can('administrate', $user);
        $pausedHint = InternetGuru\LaravelCommon\Support\SafeMode::active() ? __('ig-user::messages.safe-mode.paused') : null;
        // Where people hold roles in an instance, the account role says nothing to anyone but an administrator
        $showAccountRole = ! InternetGuru\LaravelUser\Support\Instances::enabled() || auth()->user()->isAdmin();
        $instanceRoles = new InternetGuru\LaravelUser\View\Components\InstanceRoles($user);

        $tabs = array_filter([
            'information' => __('ig-user::user.information'),
            'authentication' => __('ig-user::user.authentication'),
            'instances' => $instanceRoles->shouldRender() ? __('ig-user::instances.roles.heading') : null,
            'merges' => auth()->user()->can('merge', [$user, $user]) ? __('ig-user::user.merges') : null,
            'devices' => $devices !== null ? __('ig-user::user.devices') : null,
            'history' => $canAdministrate ? __('ig-user::user.history') : null,
        ]);
        $selected = array_key_first($tabs);
    @endphp
    <div class="row">
        <x-ig::card class="card-user-detail">
            {{-- Tabs beside their panels, folding into an accordion on a narrow screen. Inline, as not every application loads the package's scripts. --}}
            <div
                class="user-tabs"
                style="--user-tabs: {{ count($tabs) }}"
                x-data="{
                    tab: @js($selected),
                    tabs: @js(array_keys($tabs)),
                    collapsed: false,
                    wide: window.matchMedia('(min-width: 40em)'),
                    init() {
                        this.openLinked();
                        window.addEventListener('hashchange', () => this.openLinked());
                        this.wide.addEventListener('change', (event) => { if (event.matches) this.collapsed = false; });
                    },
                    openLinked() {
                        const linked = window.location.hash.slice(1);
                        this.tab = [linked, @js($refusedField === null) && this.recall(), this.tab].find((tab) => this.tabs.includes(tab));
                    },
                    recall() {
                        try { return localStorage.getItem('user-tab'); } catch { return null; }
                    },
                    choose(tab) {
                        this.collapsed = this.tab === tab && ! this.wide.matches && ! this.collapsed;
                        this.tab = tab;
                        try { localStorage.setItem('user-tab', tab); } catch { /* only a nicety */ }
                        // A link's tab must not come back on reload once another was chosen
                        if (window.location.hash) history.replaceState(history.state, '', window.location.pathname + window.location.search);
                    },
                    isOpen(tab) { return this.tab === tab && ! this.collapsed; },
                }"
            >
                @foreach ($tabs as $tab => $label)
                    <h2 class="user-tab-heading">
                        <button
                            type="button"
                            id="user-tab-{{ $tab }}"
                            @class(['user-tab', 'user-tab-selected' => $tab === $selected])
                            :class="{ 'user-tab-selected': isOpen(@js($tab)) }"
                            aria-controls="user-panel-{{ $tab }}"
                            aria-expanded="{{ $tab === $selected ? 'true' : 'false' }}"
                            :aria-expanded="isOpen(@js($tab)) ? 'true' : 'false'"
                            x-on:click="choose(@js($tab))"
                        >
                            <x-ig::icon name="fa-solid fa-fw fa-plus" class="user-tab-mark" />
                            <span>{{ $label }}</span>
                        </button>
                    </h2>

                    <div
                        id="user-panel-{{ $tab }}"
                        @class(['user-panel', 'user-panel-hidden' => $tab !== $selected])
                        :class="{ 'user-panel-hidden': ! isOpen(@js($tab)) }"
                        role="region"
                        aria-labelledby="user-tab-{{ $tab }}"
                    >
                        @switch($tab)
                            @case('information')
                                @include('ig-user::users.partials.information')
                                @break
                            @case('authentication')
                                @include('ig-user::users.partials.authentication')
                                @break
                            @case('instances')
                                <div data-testid="instance-roles">
                                    @include('ig-user::components.partials.instance-role-list', ['memberships' => $instanceRoles->memberships])
                                </div>
                                @break
                            @case('merges')
                                @include('ig-user::users.partials.merges')
                                @break
                            @case('devices')
                                @include('ig-user::users.partials.devices')
                                @break
                            @case('history')
                                <x-ig::association-history :model="$user" />
                                @break
                        @endswitch
                    </div>
                @endforeach
            </div>
        </x-ig::card>
    </div>
</section>
@if ($devices !== null)
    <x-ig::modal
        id="sign-out-devices"
        :title="$ownDetail ? __('ig-user::user.devices.sign-out.title') : __('ig-user::user.devices.sign-out-everywhere.title')"
    >
        <p>{{ $ownDetail ? __('ig-user::user.devices.sign-out.info') : __('ig-user::user.devices.sign-out-everywhere.info', ['name' => $user->name ?: $user->email]) }}</p>
        <x-ig::form class="editable-skip mt-3" :recaptcha="false" :action="route($ownDetail ? 'users.sign-out-others' : 'users.sign-out-everywhere', $user)">
            <button type="submit" class="btn btn-danger" data-testid="devices-sign-out-confirm">{{ $ownDetail ? __('ig-user::user.devices.sign-out') : __('ig-user::user.devices.sign-out-everywhere') }}</button>
            <button type="button" class="btn btn-link ms-2" onclick="window.igModal.close('sign-out-devices')">@lang('ig-user::user.cancel')</button>
        </x-ig::form>
    </x-ig::modal>
@endif
