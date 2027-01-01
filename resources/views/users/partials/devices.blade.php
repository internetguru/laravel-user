@php
    $signIns = app(InternetGuru\LaravelUser\Support\DeviceSignIns::class);
    [$thisDevices, $otherDevices] = $ownDetail
        ? $devices->partition(fn ($device) => $signIns->isThisDevice($device, request()))
        : [collect(), $devices];
    $shownDevices = 5;
@endphp
@if ($ownDetail)
    <div class="user-device" data-testid="user-device-this">
        @include('ig-user::users.partials.device', ['device' => $thisDevices->first() ?? $signIns->unrecorded(request()), 'isThisDevice' => true])
    </div>
    <a class="btn btn-outline-danger" href="{{ route('logout') }}" data-testid="devices-sign-out-here">@lang('ig-user::user.devices.sign-out-here')</a>
@endif

<div @class(['user-devices-others' => $ownDetail]) x-data="{ all: false }">
    @if ($otherDevices->isEmpty())
        <div class="mb-3" data-testid="devices-none">{{ $ownDetail ? __('ig-user::user.devices.none') : __('ig-user::user.devices.none-listed') }}</div>
    @else
        <ul class="user-device-list" x-ref="list">
            @foreach ($otherDevices as $device)
                <li class="user-device" tabindex="-1" data-testid="user-device"@if ($loop->index >= $shownDevices) x-show="all" x-cloak @endif>
                    @include('ig-user::users.partials.device', ['isThisDevice' => false])
                </li>
            @endforeach
        </ul>
        @if ($otherDevices->count() > $shownDevices)
            <button
                type="button"
                class="btn btn-link d-block mb-3"
                x-show="! all"
                x-on:click="all = true; setTimeout(() => $refs.list.children[{{ $shownDevices }}].focus(), 50)"
            >@lang('ig-user::user.devices.show-all') ({{ $otherDevices->count() }})</button>
        @endif
    @endif
    @if (! $ownDetail)
        {{-- Offered with an empty list too: a device not used since the list exists is signed in without being on it --}}
        <button type="button" class="btn btn-outline-danger" onclick="window.igModal.open('sign-out-devices')" data-testid="devices-sign-out">@lang('ig-user::user.devices.sign-out-everywhere')</button>
    @elseif ($otherDevices->isEmpty())
        <x-ig::inactive :hint="__('ig-user::user.devices.none')" class="btn btn-outline-danger" data-testid="devices-sign-out">@lang('ig-user::user.devices.sign-out')</x-ig::inactive>
    @else
        <button type="button" class="btn btn-outline-danger" onclick="window.igModal.open('sign-out-devices')" data-testid="devices-sign-out">@lang('ig-user::user.devices.sign-out')</button>
    @endif
</div>
