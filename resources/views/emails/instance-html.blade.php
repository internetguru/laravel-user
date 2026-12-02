@extends('ig-common::layouts.email-html')

@section('content')
@foreach ($lines as $line)
<p>{{ $line }}</p>
@endforeach

<p><a class="button" href="{{ $actionUrl }}">{{ $actionText }}</a></p>

@parent
@endsection
