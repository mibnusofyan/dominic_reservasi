@extends('errors.layout')

@section('code', '419')
@section('title', 'Halaman kedaluwarsa')
@section('message', 'Halaman ini terlalu lama terbuka. Muat ulang, lalu coba lagi.')

@section('action')
    <a href="{{ url()->previous() }}">Muat ulang halaman</a>
@endsection
