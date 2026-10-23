@php($title = 'Add user — Super Admin')
@extends('layouts.superadmin', ['title' => $title])

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-black tracking-tight text-slate-900">Add user</h1>
        <p class="mt-1 text-sm text-slate-600">Create a staff account, set loan role for loan staff, and approve Property / Loan module access as needed.</p>
    </div>

    <form method="post" action="{{ route('superadmin.users.store') }}" class="max-w-2xl space-y-6">
        @csrf
        @include('superadmin.users._create_fields')
        <div class="flex flex-col sm:flex-row items-center gap-3">
            <button class="w-full sm:w-auto rounded-xl bg-indigo-600 px-6 py-3 text-sm font-bold text-white hover:bg-indigo-700">Create user</button>
            <a href="{{ route('superadmin.users.index') }}" class="w-full sm:w-auto text-center rounded-xl border border-slate-300 bg-white px-6 py-3 text-sm font-bold text-slate-700 hover:bg-slate-50">Cancel</a>
        </div>
    </form>
@endsection
