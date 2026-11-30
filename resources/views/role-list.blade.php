@if (! empty($rolePolicy))
    <section class="section section-role-policy">
        <div class="row">
            @include('ig-user::partials.role-list-cards', ['rolePolicy' => $rolePolicy, 'instanceRoles' => false])
        </div>
    </section>
@endif
@if (! empty($instanceRolePolicy))
    <section class="section section-role-policy section-instance-role-policy" data-testid="instance-role-list">
        <h2>@lang('ig-user::role-list.instance-roles.title')</h2>
        <p>@lang('ig-user::role-list.instance-roles.description')</p>
        <div class="row">
            @include('ig-user::partials.role-list-cards', ['rolePolicy' => $instanceRolePolicy, 'instanceRoles' => true])
        </div>
    </section>
@endif
