{{-- Temporary page, replaced when its module is converted. --}}
@extends('layouts.app')

@section('content')
    @if (session('message'))
        <p class="mb-md font-semibold" role="status">{{ session('message') }}</p>
    @endif
    <p>The {{ $pageTitle }} page has not been converted yet.</p>
@endsection
