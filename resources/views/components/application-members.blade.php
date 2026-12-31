@php
    $pausedHint = InternetGuru\LaravelCommon\Support\SafeMode::active() ? __('ig-user::messages.safe-mode.paused') : null;
@endphp
<section {{ $attributes->class(['section', 'section-instance-members', 'section-application-members']) }} data-testid="application-members">
    <div class="row row-stretched">
        <div class="card col col-centered">
            <div class="application-members-body">
            <ul class="instance-list list-unstyled">
                @foreach ($requests as $roleRequest)
                    @php($roles = $grantableRoles($roleRequest))
                    <li class="instance-list-item" data-testid="application-request-{{ $roleRequest->user_id }}">
                        <div class="instance-list-who">
                            <strong>{{ $roleRequest->user?->name }}</strong>
                            · @lang('ig-user::instances.requests.app.mark')
                            <span class="instance-list-detail">{{ $breakableEmail($roleRequest->user?->email) }}</span>
                        </div>
                        @if ($roles !== [])
                            <div class="instance-list-role">
                                <x-ig::form class="editable-skip" :recaptcha="false" :action="route('users.requests.approve', ['roleRequest' => $roleRequest->id])">
                                    <x-ig::input
                                        type="select"
                                        name="request_role"
                                        :id="'application-request-role-' . $roleRequest->user_id"
                                        :disabled="(bool) $pausedHint"
                                        :options="$roleOptions($roles)"
                                        :aria-label="__('ig-user::instances.members.role.name', ['name' => (string) $roleRequest->user?->name])"
                                    >@lang('ig-user::instances.members.role')</x-ig::input>
                                    <x-ig::submit :inactive="$pausedHint">@lang('ig-user::instances.requests.approve')</x-ig::submit>
                                </x-ig::form>
                            </div>
                            <div class="instance-list-actions">
                                <x-ig::form class="editable-skip" :recaptcha="false" :action="route('users.requests.decline', ['roleRequest' => $roleRequest->id])">
                                    <button type="submit" class="btn btn-link link-danger" data-testid="application-request-decline-{{ $roleRequest->user_id }}" aria-label="{{ __('ig-user::instances.requests.decline.name', ['name' => (string) $roleRequest->user?->name]) }}">@lang('ig-user::instances.requests.decline')</button>
                                </x-ig::form>
                            </div>
                        @else
                            <div class="instance-list-note">@lang('ig-user::instances.requests.app.out-of-reach')</div>
                        @endif
                    </li>
                @endforeach

                @if ($invitableRoles !== [])
                    <li class="instance-list-invite" data-testid="application-invitations">
                        <x-ig::form class="editable-skip" :recaptcha="false" :action="route('users.invitations.store')">
                            <div class="instance-list-who">
                                <div class="instance-list-lead">@lang('ig-user::instances.invitations.new')</div>
                                <x-ig::input type="email" name="email" id="application-invitation-email" autocomplete="off" :disabled="(bool) $pausedHint" required>@lang('ig-user::instances.invitations.email')</x-ig::input>
                            </div>
                            <div class="instance-list-role">
                                <x-ig::input type="select" name="role" id="application-invitation-role" :disabled="(bool) $pausedHint" :options="$roleOptions($invitableRoles)">@lang('ig-user::instances.invitations.role')</x-ig::input>
                                <x-ig::submit :inactive="$pausedHint">@lang('ig-user::instances.invitations.send')</x-ig::submit>
                            </div>
                        </x-ig::form>

                        @if ($newLink !== null)
                            <div class="instance-invitation-link" data-testid="application-invitation-link">
                                <div>{{ __('ig-user::instances.invitations.link', ['email' => $newLink['email']]) }}</div>
                                <code>{{ $newLink['url'] }}</code>
                                <x-ig::copy-url :url="$newLink['url']" class="btn btn-primary" rel="noreferrer">@lang('ig-user::instances.invitations.copy')</x-ig::copy-url>
                            </div>
                        @endif
                    </li>
                @endif
            </ul>
            @if ($invitations->isNotEmpty())
                <div class="application-invitations-waiting" data-testid="application-invitations-waiting">
                    <div class="instance-list-lead">{{ __('ig-user::instances.invitations.waiting', ['count' => $invitations->count()]) }}</div>
                    <ul class="instance-list list-unstyled">
                        @foreach ($invitations as $invitation)
                            <li class="instance-list-item" data-testid="application-invitation-{{ $invitation->id }}">
                                <div class="instance-list-who">
                                    <strong>{{ $breakableEmail($invitation->email) }}</strong>
                                    <span class="instance-list-detail">{{ __('ig-user::instances.invitations.expires', ['date' => $invitation->expires_at->toDisplayTimezone()->dateTimeForHumans()]) }}</span>
                                </div>
                                <div class="instance-list-role">{!! formatUserRoleLabel($invitation->role) !!}</div>
                                <div class="instance-list-actions">
                                    <x-ig::form class="editable-skip" :recaptcha="false" :action="route('users.invitations.revoke', ['invitation' => $invitation->id])">
                                        <button type="submit" class="btn btn-link link-danger" aria-label="{{ __('ig-user::instances.invitations.revoke.name', ['email' => $invitation->email]) }}">@lang('ig-user::instances.invitations.revoke')</button>
                                    </x-ig::form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
            </div>
        </div>
    </div>
</section>
