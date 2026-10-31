@php($title = 'My Profile — Super Admin')
@extends('layouts.superadmin', ['title' => $title])

@section('content')
    <x-swal-flash />
    @include('profile.partials.profile-content')
@endsection
