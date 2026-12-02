{{-- Tujuan kembali setelah membayar booking aplikasi (keputusan M-09). Tidak membaca data booking. --}}
@extends('mobile.layout')

@section('title', __('mobile.pages.return_title'))

@section('content')
    <h1>{{ __('mobile.pages.return_title') }}</h1>
    <p>{{ __('mobile.pages.return_text', ['code' => $code]) }}</p>
    <a class="button" href="{{ $appUrl }}">{{ __('mobile.pages.return_button') }}</a>
    <p class="hint">{{ __('mobile.pages.return_hint') }}</p>
@endsection
