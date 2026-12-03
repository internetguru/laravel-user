@extends('ig-common::layouts.email-plain')

@section('content')
@foreach ($lines as $line)
{!! $line !!}

@endforeach
{!! $actionText !!}: {!! $actionUrl !!}
@parent
@endsection
