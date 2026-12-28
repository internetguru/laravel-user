{{-- Roles and invitations fold away over the list, which may be endless: the roles and
     permissions reference moved to its own page, reached by the link in the panel. --}}
@can('viewRoleList', \App\Models\User::class)
    {{-- Unfold at once when the panel holds something transient to act on: the one-page link of
         a fresh invitation, or a validation error on one of its forms. --}}
    @php($membersOpen = $errors->hasAny(['email', 'role', 'request_role'])
        || session()->has(\InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController::LINK_FLASH_KEY))
    <section class="section section-user-management">
        <details class="foldable" data-testid="user-management"{{ $membersOpen ? ' open' : '' }}>
            <summary>@lang('ig-user::layouts.roles-invitations.title')</summary>
            <div class="foldable-panel">
                <x-ig-user::application-members />
                <p class="foldable-panel-link text-center">
                    <a href="{{ route('role-list') }}" data-testid="role-list-link">@lang('ig-user::layouts.role-list.title')</a>
                </p>
            </div>
        </details>
    </section>
@endcan

<section class="section section-user-list">
    <div class="row row-stretched">
        <div class="card col">
            <livewire:table-model-browser
                model="\App\Models\User@summary"
                :viewAttributes="[
                    'name' => __('ig-user::user.summary.name'),
                    'email' => __('ig-user::user.summary.email'),
                    'role' => __('ig-user::user.summary.role'),
                    'logged_at' => __('ig-user::user.summary.logged_at'),
                ]"
                :filters="[
                    'name' => [
                        'label' => __('ig-user::user.summary.name'),
                        'column' => 'name',
                    ],
                    'email' => [
                        'label' => __('ig-user::user.summary.email'),
                        'column' => 'email',
                        'ascii_fast' => true,
                    ],
                    'role' => [
                        'type' => 'options',
                        'label' => __('ig-user::user.summary.role'),
                        'options' => \App\Models\User::roleOptions(),
                        'column' => 'role',
                    ],
                    'logged' => [
                        'type' => 'date',
                        'label' => __('ig-user::user.summary.logged_at'),
                        'column' => 'logged_at',
                    ],
                    'never-logged-in' => [
                        'type' => 'checkbox',
                        'label' => __('ig-user::user.summary.never-logged-in'),
                    ],
                ]"
                filterSessionKey="laravel-user-user-filters"
                :formats="[
                    'name' => 'formatUserNameLink',
                    'role' => 'formatUserRoleLabel',
                    'logged_at' => 'formatUserLoggedAt',
                ]"
                :rawFormats="[
                    'role' => 'formatUserRole',
                ]"
                :enableSort="false"
                defaultSortColumn="name"
                defaultSortDirection="asc"
                :alignments="[
                    'name' => 'start',
                    'email' => 'start',
                    'role' => 'start',
                    'logged_at' => 'start',
                ]"
                :column-widths="[
                    'name' => 'minmax(7em, auto)',
                    'email' => 'minmax(10em, auto)',
                    'role' => 'minmax(max-content, auto)',
                    'logged_at' => 'minmax(7em, auto)',
                ]"
            />
        </div>
    </div>
</section>
