<x-ig::icon :name="$device->browser()->icon()" class="user-device-icon" />
<div>
    <strong>{{ $device->browser()->label() }}</strong>
    @if ($isThisDevice)
        <x-ig::label variant="success" class="ms-2">@lang('ig-user::user.devices.this')</x-ig::label>
    @endif
    <div>
        @if ($isThisDevice || $device->isActive())
            @lang('ig-user::user.devices.active-now')
        @else
            @lang('ig-user::user.devices.active', ['time' => $device->active_at->myDiffForHumans()])
        @endif
        @if ($device->ip_address)
            · {{ $device->ip_address }}
        @endif
    </div>
    @if ($device->signed_in_at)
        <div>@lang('ig-user::user.devices.signed-in', ['time' => formatUserLoggedAt($device->signed_in_at)])</div>
    @endif
</div>
