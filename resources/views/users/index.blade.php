{{-- What waits for a decision stands over the list, which may be endless --}}
<x-ig-user::application-members />

@can('viewRoleList', \App\Models\User::class)
    <section class="section section-user-roles">
        <div class="row row-stretched">
            <details class="card col" data-testid="user-list-roles">
                <summary><h2 class="h3 fw-normal">@lang('ig-user::layouts.role-list.title')</h2></summary>
                @include('ig-user::role-list')
            </details>
        </div>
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
