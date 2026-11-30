<x-guest-layout :title="__('Choose a workspace').' — '.config('app.name')">
    <div class="relative">
        <div class="pointer-events-none absolute -inset-5 rounded-[2rem] bg-slate-900/5 blur-xl" aria-hidden="true"></div>
        <section role="dialog" aria-modal="true" aria-labelledby="choose-module-title" class="relative rounded-2xl border border-slate-200 bg-white p-5 shadow-xl sm:p-7">
            <div class="mb-6 text-center">
                <span class="mx-auto mb-4 grid h-12 w-12 place-items-center rounded-2xl bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100" aria-hidden="true">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="8" height="7" rx="1.5"/><rect x="13" y="4" width="8" height="7" rx="1.5"/><rect x="3" y="13" width="8" height="7" rx="1.5"/><rect x="13" y="13" width="8" height="7" rx="1.5"/></svg>
                </span>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-700">Workspace access</p>
                <h1 id="choose-module-title" class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Where would you like to go?</h1>
                <p class="mt-2 text-sm leading-6 text-slate-600">Choose the workspace you want to open. You can switch later from your account menu.</p>
            </div>

            <div class="grid gap-3">
                @foreach($modules as $module)
                    @php($isPlatform = $module === 'superadmin')
                    <a href="{{ route('module.switch', ['module' => $module]) }}" data-choose-module-enter="{{ $module }}" data-turbo-frame="_top" data-turbo="false" class="group flex items-center gap-4 rounded-xl border border-slate-200 bg-white p-4 text-left transition hover:-translate-y-0.5 hover:border-emerald-300 hover:bg-emerald-50/60 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2">
                        <span class="grid h-12 w-12 shrink-0 place-items-center rounded-xl {{ $isPlatform ? 'bg-slate-900 text-white' : 'bg-emerald-700 text-white' }}">
                            @if($isPlatform)
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 20V7l8-4 8 4v13M2 20h20M8 10h2m4 0h2M8 14h2m4 0h2M10 20v-3h4v3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            @else
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 20V6l9-3 9 3v14M7 20v-5h10v5M8 9h.01M12 9h.01M16 9h.01" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            @endif
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-bold text-slate-900">{{ $isPlatform ? 'Platform administration' : 'Property workspace' }}</span>
                            <span class="mt-1 block text-sm leading-5 text-slate-600">{{ $isPlatform ? 'Manage users, approvals, packages and platform settings.' : 'Manage properties, tenants, payments, reports and daily operations.' }}</span>
                        </span>
                        <svg class="h-5 w-5 shrink-0 text-slate-400 transition group-hover:translate-x-1 group-hover:text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </a>
                @endforeach
            </div>
            <p class="mt-5 text-center text-xs text-slate-500">Your sign-in and verification are shared across both workspaces.</p>
        </section>
    </div>
</x-guest-layout>
