@use('InternetGuru\LaravelUser\Support\Instances')
@php
    $pausedHint = InternetGuru\LaravelCommon\Support\SafeMode::active() ? __('ig-user::messages.safe-mode.paused') : null;
@endphp

<section {{ $attributes->class(['section', 'section-instance-members']) }} data-testid="instance-members">
    <div class="row row-stretched">
        <div class="card col col-centered">
            <h2 class="h3 mb-3 fw-normal">@lang('ig-user::instances.members.heading') ({{ $members->count() }})</h2>
            <ul class="instance-list">
                @foreach ($members as $member)
                    @php
                        $memberName = (string) $member->user?->name;
                        $own = $actor->is($member->user);
                        $withinReach = in_array($member->role, $assignableRoles, true);
                        $roleChangeable = $withinReach && count($assignableRoles) > 1;
                    @endphp
                    <li class="instance-list-item" data-testid="instance-member-{{ $member->user_id }}">
                        <div class="instance-list-who">
                            <strong>{{ $memberName }}</strong>{{ $member->user ? getYouSuffix($member->user) : '' }}
                            <span class="instance-list-detail">{{ $breakableEmail($member->user?->email) }}</span>
                        </div>
                        {{-- The role as a label, or as the select that changes it --}}
                        <div class="instance-list-role">
                            @if ($roleChangeable)
                                {{-- With scripts, there is something to save only once another role is chosen --}}
                                <x-ig::form class="editable-skip" :recaptcha="false" :action="Instances::route('members.update', $instance, ['membership' => $member->id])" x-data="{ changed: false }">
                                    <x-ig::input
                                        type="select"
                                        name="member_role"
                                        :id="'instance-member-role-' . $member->user_id"
                                        :options="$roleOptions($assignableRoles)"
                                        :value="$member->role->value"
                                        :disabled="(bool) $pausedHint"
                                        :aria-label="__('ig-user::instances.members.role.name', ['name' => $memberName])"
                                        :data-role="$member->role->value"
                                        x-on:change="changed = $event.target.value !== $event.target.dataset.role"
                                    >@lang('ig-user::instances.members.role')</x-ig::input>
                                    <x-ig::submit :inactive="$pausedHint" x-bind:disabled="! changed">@lang('ig-user::user.save')</x-ig::submit>
                                </x-ig::form>
                            @else
                                {!! formatInstanceRoleLabel($member->role) !!}
                            @endif
                        </div>
                        <div class="instance-list-actions">
                            @if ($own || $withinReach)
                                <x-ig::form
                                    class="editable-skip"
                                    :recaptcha="false"
                                    :action="Instances::route('members.remove', $instance, ['membership' => $member->id])"
                                    :data-confirm="$own
                                        ? __('ig-user::instances.members.leave.confirm', ['instance' => $instanceName])
                                        : __('ig-user::instances.members.remove.confirm', ['name' => $memberName, 'instance' => $instanceName])"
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

                {{-- Who asks to join waits among the members, for the role to give them --}}
                @foreach ($requests as $joinRequest)
                    <li class="instance-list-item" data-testid="instance-request-{{ $joinRequest->user_id }}">
                        <div class="instance-list-who">
                            <strong>{{ $joinRequest->user?->name }}</strong>
                            · @lang('ig-user::instances.requests.mark')
                            <span class="instance-list-detail">{{ $breakableEmail($joinRequest->user?->email) }}</span>
                        </div>
                        <div class="instance-list-role">
                            <x-ig::form class="editable-skip" :recaptcha="false" :action="Instances::route('requests.approve', $instance, ['joinRequest' => $joinRequest->id])">
                                <x-ig::input
                                    type="select"
                                    name="request_role"
                                    :id="'instance-request-role-' . $joinRequest->user_id"
                                    :disabled="(bool) $pausedHint"
                                    :options="$roleOptions($approvableRoles)"
                                    :aria-label="__('ig-user::instances.members.role.name', ['name' => (string) $joinRequest->user?->name])"
                                >@lang('ig-user::instances.members.role')</x-ig::input>
                                <x-ig::submit :inactive="$pausedHint">@lang('ig-user::instances.requests.approve')</x-ig::submit>
                            </x-ig::form>
                        </div>
                        <div class="instance-list-actions">
                            <x-ig::form class="editable-skip" :recaptcha="false" :action="Instances::route('requests.decline', $instance, ['joinRequest' => $joinRequest->id])">
                                <button type="submit" class="btn btn-link link-danger" data-testid="instance-request-decline-{{ $joinRequest->user_id }}" aria-label="{{ __('ig-user::instances.requests.decline.name', ['name' => (string) $joinRequest->user?->name]) }}">@lang('ig-user::instances.requests.decline')</button>
                            </x-ig::form>
                        </div>
                    </li>
                @endforeach

                @if ($invitableRoles !== [])
                    {{-- One line to invite, in the columns of the rows above it --}}
                    <li class="instance-list-invite" data-testid="instance-invitations">
                        <x-ig::form class="editable-skip" :recaptcha="false" :action="Instances::route('invitations.store', $instance)">
                            <div class="instance-list-who">
                                <div class="instance-list-lead">@lang('ig-user::instances.invitations.new')</div>
                                <x-ig::input type="email" name="email" id="instance-invitation-email" autocomplete="off" :disabled="(bool) $pausedHint" required>@lang('ig-user::instances.invitations.email')</x-ig::input>
                            </div>
                            <div class="instance-list-role">
                                <x-ig::input type="select" name="role" id="instance-invitation-role" :disabled="(bool) $pausedHint" :options="$roleOptions($invitableRoles)">@lang('ig-user::instances.invitations.role')</x-ig::input>
                                <x-ig::submit :inactive="$pausedHint">@lang('ig-user::instances.invitations.send')</x-ig::submit>
                            </div>
                        </x-ig::form>

                        @if ($newLink !== null)
                            <div class="instance-invitation-link" data-testid="instance-invitation-link">
                                <div>{{ __('ig-user::instances.invitations.link', ['email' => $newLink['email']]) }}</div>
                                <code>{{ $newLink['url'] }}</code>
                                <x-ig::copy-url :url="$newLink['url']" class="btn btn-primary" rel="noreferrer">@lang('ig-user::instances.invitations.copy')</x-ig::copy-url>
                            </div>
                        @endif
                    </li>

                    @foreach ($invitations as $invitation)
                        <li class="instance-list-item" data-testid="instance-invitation-{{ $invitation->id }}">
                            <div class="instance-list-who">
                                <strong>{{ $breakableEmail($invitation->email) }}</strong>
                                <span class="instance-list-detail">{{ __('ig-user::instances.invitations.expires', ['date' => $invitation->expires_at->toDisplayTimezone()->dateTimeForHumans()]) }}</span>
                            </div>
                            <div class="instance-list-role">{!! formatInstanceRoleLabel($invitation->role) !!}</div>
                            <div class="instance-list-actions">
                                <x-ig::form class="editable-skip" :recaptcha="false" :action="Instances::route('invitations.revoke', $instance, ['invitation' => $invitation->id])">
                                    <button type="submit" class="btn btn-link link-danger" aria-label="{{ __('ig-user::instances.invitations.revoke.name', ['email' => $invitation->email]) }}">@lang('ig-user::instances.invitations.revoke')</button>
                                </x-ig::form>
                            </div>
                        </li>
                    @endforeach
                @endif
            </ul>
        </div>
    </div>
</section>
