@props([
    'instance',
])

@php
    use InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController;
    use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
    use InternetGuru\LaravelUser\Models\UserInstanceRequest;
    use InternetGuru\LaravelUser\Models\UserInstanceRole;
    use InternetGuru\LaravelUser\Support\InstanceMemberships;
    use InternetGuru\LaravelUser\Support\Instances;

    $actor = auth()->user();
    $instanceName = Instances::name($instance);
    $memberships = app(InstanceMemberships::class);
    $assignableRoles = $memberships->assignableRoles($instance, $actor);
    $approvableRoles = $memberships->approvableRoles($instance, $actor);
    $invitableRoles = $actor->can('invite', [UserInstanceRole::class, $instance])
        ? $memberships->invitableRoles($instance, $actor)
        : [];
    $roleOptions = fn (array $roles) => array_map(
        fn ($role) => ['id' => $role->value, 'name' => Instances::roleLabel($role)],
        $roles
    );

    $members = UserInstanceRole::query()->forInstance($instance)->with('user')->get()
        ->sortBy(fn ($member) => [-$member->role->level(), (string) $member->user?->name])
        ->values();
    $requests = UserInstanceRequest::query()->forInstance($instance)->pending()->with('user')->oldest()->get();
    $invitations = UserInstanceInvitation::query()->forInstance($instance)->pending()->latest()->get();
    $newLink = session(InstanceInvitationController::LINK_FLASH_KEY);
@endphp

<section class="section section-instance-members" data-testid="instance-members">
    <div class="row row-stretched">
        <div class="card col col-centered">
            <h2 class="h3 mb-3 fw-normal">@lang('ig-user::instances.members.heading')</h2>
            <ul class="instance-list">
                @foreach ($members as $member)
                    @php
                        $memberName = (string) $member->user?->name;
                        $own = $actor->is($member->user);
                        $withinReach = in_array($member->role, $assignableRoles, true);
                        $confirmRemoval = $own
                            ? __('ig-user::instances.members.leave.confirm', ['instance' => $instanceName])
                            : __('ig-user::instances.members.remove.confirm', ['name' => $memberName, 'instance' => $instanceName]);
                    @endphp
                    <li class="instance-list-item" data-testid="instance-member-{{ $member->user_id }}">
                        <div class="instance-list-who">
                            <strong>{{ $memberName }}</strong>{{ $member->user ? getYouSuffix($member->user) : '' }}
                            <span class="instance-list-email">{{ $member->user?->email }}</span>
                        </div>
                        <div class="instance-list-role">{!! formatInstanceRoleLabel($member->role) !!}</div>
                        <div class="instance-list-actions">
                            @if ($withinReach && count($assignableRoles) > 1)
                                <x-ig::form class="editable-skip" :recaptcha="false" :action="Instances::route('members.update', $instance, ['membership' => $member->id])">
                                    <div class="input-group">
                                        <select name="role" class="form-select" aria-label="{{ __('ig-user::instances.members.role', ['name' => $memberName]) }}" data-testid="instance-member-role-{{ $member->user_id }}">
                                            @foreach ($roleOptions($assignableRoles) as $option)
                                                <option value="{{ $option['id'] }}" @selected($option['id'] === $member->role->value)>{{ $option['name'] }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-primary">@lang('ig-user::user.save')</button>
                                    </div>
                                </x-ig::form>
                            @endif
                            @if ($own || $withinReach)
                                <x-ig::form
                                    class="editable-skip"
                                    :recaptcha="false"
                                    :action="Instances::route('members.remove', $instance, ['membership' => $member->id])"
                                    :data-confirm="$confirmRemoval"
                                    x-data
                                    x-on:submit="confirm($el.dataset.confirm) || $event.preventDefault()"
                                >
                                    <button type="submit" class="btn btn-link link-danger" data-testid="instance-member-remove-{{ $member->user_id }}">
                                        @if ($own)
                                            @lang('ig-user::instances.members.leave')
                                        @else
                                            @lang('ig-user::instances.members.remove')
                                        @endif
                                    </button>
                                </x-ig::form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

<section class="section section-instance-requests" data-testid="instance-requests">
    <div class="row row-stretched">
        <div class="card col col-centered">
            <h2 class="h3 mb-3 fw-normal">@lang('ig-user::instances.requests.heading')</h2>
            @if ($requests->isEmpty())
                <div class="mb-0">@lang('ig-user::instances.requests.empty')</div>
            @else
                <ul class="instance-list">
                    @foreach ($requests as $joinRequest)
                        @php
                            $requesterName = (string) $joinRequest->user?->name;
                        @endphp
                        <li class="instance-list-item" data-testid="instance-request-{{ $joinRequest->user_id }}">
                            <div class="instance-list-who">
                                <strong>{{ $requesterName }}</strong>
                                <span class="instance-list-email">{{ $joinRequest->user?->email }}</span>
                            </div>
                            <div class="instance-list-role">{{ $joinRequest->created_at?->toDisplayTimezone()->dateTimeForHumans() }}</div>
                            <div class="instance-list-actions">
                                <x-ig::form class="editable-skip" :recaptcha="false" :action="Instances::route('requests.approve', $instance, ['joinRequest' => $joinRequest->id])">
                                    <div class="input-group">
                                        <select name="role" class="form-select" aria-label="{{ __('ig-user::instances.requests.role', ['name' => $requesterName]) }}">
                                            @foreach ($roleOptions($approvableRoles) as $option)
                                                <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-primary" data-testid="instance-request-approve-{{ $joinRequest->user_id }}">@lang('ig-user::instances.requests.approve')</button>
                                    </div>
                                </x-ig::form>
                                <x-ig::form class="editable-skip" :recaptcha="false" :action="Instances::route('requests.decline', $instance, ['joinRequest' => $joinRequest->id])">
                                    <button type="submit" class="btn btn-link link-danger" data-testid="instance-request-decline-{{ $joinRequest->user_id }}">@lang('ig-user::instances.requests.decline')</button>
                                </x-ig::form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</section>

@if ($invitableRoles !== [])
    <section class="section section-instance-invitations" data-testid="instance-invitations">
        <div class="row row-stretched">
            <div class="card col col-centered">
                <h2 class="h3 mb-3 fw-normal">@lang('ig-user::instances.invitations.heading')</h2>
                <div>@lang('ig-user::instances.invitations.info')</div>

                @if (is_array($newLink))
                    <div class="instance-invitation-link" data-testid="instance-invitation-link">
                        <div>{{ __('ig-user::instances.invitations.link', ['email' => $newLink['email']]) }}</div>
                        <code>{{ $newLink['url'] }}</code>
                        <x-ig::copy-url :url="$newLink['url']" class="btn btn-primary" rel="noreferrer">@lang('ig-user::instances.invitations.copy')</x-ig::copy-url>
                    </div>
                @endif

                <x-ig::form class="editable-skip" :recaptcha="false" :action="Instances::route('invitations.store', $instance)">
                    <x-ig::input type="email" name="email" id="instance-invitation-email" autocomplete="off" required>@lang('ig-user::instances.invitations.email')</x-ig::input>
                    <x-ig::input type="select" name="role" id="instance-invitation-role" :options="$roleOptions($invitableRoles)">@lang('ig-user::instances.invitations.role')</x-ig::input>
                    <x-ig::submit>@lang('ig-user::instances.invitations.send')</x-ig::submit>
                </x-ig::form>

                @if ($invitations->isNotEmpty())
                    <h3 class="h4 mt-4 mb-3 fw-normal">@lang('ig-user::instances.invitations.waiting')</h3>
                    <ul class="instance-list">
                        @foreach ($invitations as $invitation)
                            <li class="instance-list-item" data-testid="instance-invitation-{{ $invitation->id }}">
                                <div class="instance-list-who">
                                    <strong>{{ $invitation->email }}</strong>
                                    <span class="instance-list-email">{{ __('ig-user::instances.invitations.expires', ['date' => $invitation->expires_at->toDisplayTimezone()->dateTimeForHumans()]) }}</span>
                                </div>
                                <div class="instance-list-role">{!! formatInstanceRoleLabel($invitation->role) !!}</div>
                                <div class="instance-list-actions">
                                    <x-ig::form class="editable-skip" :recaptcha="false" :action="Instances::route('invitations.revoke', $instance, ['invitation' => $invitation->id])">
                                        <button type="submit" class="btn btn-link link-danger">@lang('ig-user::instances.invitations.revoke')</button>
                                    </x-ig::form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </section>
@endif
