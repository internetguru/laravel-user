<section {{ $attributes->class(['section', 'section-instance-roles']) }} data-testid="instance-roles">
    <div class="row row-stretched">
        <div class="card col col-centered">
            <h2 class="h3 mb-3 fw-normal">@lang('ig-user::instances.roles.heading')</h2>
            @include('ig-user::components.partials.instance-role-list')
        </div>
    </div>
</section>
