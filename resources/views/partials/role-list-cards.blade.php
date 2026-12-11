@foreach ($rolePolicy as $roleStructure)
    <div class="card">
        <h2 class="h4">{!! $instanceRoles ? formatInstanceRoleLabel($roleStructure['role']) : formatUserRoleLabel($roleStructure['role']) !!}</h2>
        @if (! $roleStructure['granted'] && ! $roleStructure['revoked'])
            <p>@lang('ig-user::role-list.no-additional-permissions')</p>
        @endif
        <ul class="list-unstyled">
            @foreach ($roleStructure['granted'] + $roleStructure['revoked'] as $policyMethod => $policyStructure)
                <li @if (app()->hasDebugModeEnabled()) x-data="{ open: false }" @endif>
                    <div class="role-policy">
                        <div>
                            @if ($policyStructure['allowed'])
                                <i class="fa-solid fa-fw fa-plus text-success"></i>
                            @else
                                <i class="fa-solid fa-fw fa-minus text-danger"></i>
                            @endif
                            {{-- In debug mode the permission itself opens its arguments, so the list reads the same either way --}}
                            @if (app()->hasDebugModeEnabled())
                                <button
                                    type="button"
                                    class="role-policy-arguments"
                                    title="{{ __('ig-user::role-list.arguments') }}"
                                    x-on:click="open = true"
                                >{{ $summary->label($policyMethod) }}</button>
                            @else
                                {{ $summary->label($policyMethod) }}
                            @endif
                        </div>
                    </div>
                    @if (app()->hasDebugModeEnabled())
                        <template x-teleport="body">
                            <div x-show="open" x-cloak>
                                <div class="modal fade show d-block" tabindex="-1" role="dialog" aria-modal="true" aria-label="{{ __('ig-user::role-list.arguments') }}"
                                    x-on:keydown.escape.window="open = false"
                                    x-on:click.self="open = false">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">{{ $policyMethod }}</h5>
                                                <button type="button" class="btn-close" aria-label="{{ __('ig-user::role-list.close') }}" x-on:click="open = false"></button>
                                            </div>
                                            <div class="modal-body">
                                                <pre class="pre-scrollable"><code>{{ $summary->describeArguments($policyStructure['arguments']) }}</code></pre>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-primary" x-on:click="open = false">@lang('ig-user::role-list.close')</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-backdrop fade show"></div>
                            </div>
                        </template>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endforeach
