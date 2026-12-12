@props(['provider'])

{{--
    Renders the provider's own brand mark when this package ships one, and falls back to the
    Font Awesome icon configured in `services.<provider>.icon` for every other provider.
--}}
@php
    $logo = 'icons.' . $provider;
@endphp

@if (view()->exists('ig-user::components.' . $logo))
    <x-dynamic-component :component="'ig-user::' . $logo" :attributes="$attributes" />
@else
    {{ InternetGuru\LaravelCommon\View\Components\Icon::html((string) config("services.{$provider}.icon"), $attributes->getAttributes()) }}
@endif
