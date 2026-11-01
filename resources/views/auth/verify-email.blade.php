<x-guest-layout :title="__('Verify email').' — '.config('app.name')">

    <div class="mb-8 flex items-center justify-between gap-4">
        <a
            href="{{ url('/') }}"
            class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-slate-200 text-slate-600 transition hover:border-[#4d8d82]/40 hover:text-[#4d8d82]"
            aria-label="{{ __('Back to home') }}"
        >
            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
        </a>
    </div>

    <h1 class="text-3xl font-bold tracking-tight text-slate-900">{{ __('Verify your email to continue') }}</h1>
    <p class="mt-2 text-sm leading-relaxed text-slate-500">
        {{ __('You are signed in, but this account’s email address has not been verified yet. Verify it using the link we sent, then return here to continue. If you cannot find the email, you can send another.') }}
    </p>
    <p class="mt-3 text-sm font-medium text-slate-700">{{ auth()->user()->email }}</p>

    @if (session('status') === 'verification-link-sent')
        <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
            We requested a new verification email. Check your inbox and spam folder. If it does not arrive, the sender’s email authentication may need attention.
        </div>
    @endif
    @error('email')
        <div class="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $message }}</div>
    @enderror

    <div class="mt-10 flex flex-col gap-3 sm:flex-row sm:items-center">
        <form method="POST" action="{{ route('verification.send') }}" data-turbo="false">
            @csrf
            <button
                type="submit"
                class="inline-flex w-full items-center justify-center gap-2 rounded-full bg-[#4d8d82] px-8 py-3.5 text-sm font-semibold text-white shadow-lg shadow-[#4d8d82]/30 transition hover:bg-[#3f7a70] sm:w-auto"
            >
                {{ __('Resend verification email') }}
            </button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button
                type="submit"
                class="w-full rounded-full border border-slate-200 py-3.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 sm:w-auto sm:px-6"
            >
                {{ __('Log out') }}
            </button>
        </form>
    </div>
</x-guest-layout>
