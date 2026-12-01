@use('InternetGuru\LaravelUser\Support\Instances')

<section {{ $attributes->class(['section', 'section-instance-roles']) }} data-testid="instance-roles">
    <div class="row row-stretched">
        <div class="card col col-centered">
            <h2 class="h3 mb-3 fw-normal">@lang('ig-user::instances.roles.heading')</h2>
            <ul class="instance-list instance-list-own">
                @foreach ($memberships as $item)
                    <li class="instance-list-item" data-testid="instance-role-{{ $item['membership']->id }}">
                        <div class="instance-list-who">
                            <a href="{{ Instances::url($item['instance']) }}">{{ Instances::name($item['instance']) }}</a>
                        </div>
                        <div class="instance-list-role">{!! formatInstanceRoleLabel($item['membership']->role) !!}</div>
                        <div class="instance-list-actions">
                            <x-ig::form
                                class="editable-skip"
                                :recaptcha="false"
                                :action="Instances::route('members.remove', $item['instance'], ['membership' => $item['membership']->id])"
                                :data-confirm="__('ig-user::instances.members.leave.confirm', ['instance' => Instances::name($item['instance'])])"
                                x-data
                                x-on:submit="confirm($el.dataset.confirm) || $event.preventDefault()"
                            >
                                <button type="submit" class="btn btn-link link-danger" data-testid="instance-role-leave-{{ $item['membership']->id }}">@lang('ig-user::instances.members.leave')</button>
                            </x-ig::form>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>
