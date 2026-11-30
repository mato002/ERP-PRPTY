<section id="update-profile">
    <header>
        <h2 class="text-lg font-semibold text-slate-900">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-slate-600">
            {{ __("Update your account's profile information and email address.") }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2" data-profile-photo-form>
        @csrf
        @method('patch')

        <div class="sm:col-span-2">
            <x-input-label for="profile_photo" :value="__('Profile image')" class="text-slate-600 text-xs font-semibold uppercase tracking-wide" />
            <div class="mt-3 flex items-center gap-4">
                <div class="h-16 w-16 rounded-full border border-slate-200 bg-slate-100 overflow-hidden flex items-center justify-center text-slate-500 text-xl font-semibold">
                    @if (!empty($user?->profile_photo_url))
                        <img src="{{ $user->profile_photo_url }}" alt="Profile image" class="h-full w-full object-cover">
                    @else
                        {{ strtoupper(substr((string) ($user->name ?? 'U'), 0, 1)) }}
                    @endif
                </div>
                <div class="flex-1">
                    <input id="profile_photo" name="profile_photo" type="file" accept="image/png,image/jpeg,image/webp" data-profile-photo-input class="block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200" />
                    <p class="mt-1 text-xs text-slate-500" data-profile-photo-feedback>Accepted: JPG, PNG, WEBP. Up to 5 MB; larger images are optimized before upload.</p>
                </div>
            </div>
            <label class="mt-3 inline-flex items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" name="remove_profile_photo" value="1" class="rounded border-slate-300 text-[#4d8d82] focus:ring-[#4d8d82]" />
                Remove current image
            </label>
            <x-input-error class="mt-2" :messages="$errors->get('profile_photo')" />
        </div>

        <div>
            <x-input-label for="name" :value="__('Name')" class="text-slate-600 text-xs font-semibold uppercase tracking-wide" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full rounded-xl border-slate-200 bg-white text-slate-900 focus:border-[#4d8d82] focus:ring-[#4d8d82]" :value="old('name', $user->name)" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" class="text-slate-600 text-xs font-semibold uppercase tracking-wide" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full rounded-xl border-slate-200 bg-white text-slate-900 focus:border-[#4d8d82] focus:ring-[#4d8d82]" :value="old('email', $user->email)" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />

            <label for="profile-current-password" class="mt-4 block text-xs font-semibold uppercase tracking-wide text-slate-600">Current password <span class="font-normal normal-case tracking-normal text-slate-500">(required only when changing email)</span></label>
            <input id="profile-current-password" name="current_password" type="password" autocomplete="current-password" class="mt-1 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-[#4d8d82] focus:ring-[#4d8d82]" />
            <x-input-error class="mt-2" :messages="$errors->get('current_password')" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-amber-700">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="underline text-sm text-[#4d8d82] hover:text-[#3f7a70] rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#4d8d82]">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                </div>
            @elseif (request()->boolean('verified'))
                <p class="mt-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">
                    {{ __('Email verified successfully.') }}
                </p>
            @endif
        </div>

        <div class="sm:col-span-2 rounded-xl border border-slate-200 bg-slate-50 p-4">
            <x-input-label for="ui_font_family" value="System font" class="text-slate-700 text-xs font-semibold uppercase tracking-wide" />
            <p class="mt-1 text-sm text-slate-600">Choose the font used across your signed-in system screens. This preference only affects your account.</p>
            <select id="ui_font_family" name="ui_font_family" class="mt-3 block w-full rounded-xl border-slate-200 bg-white text-slate-900 focus:border-[#4d8d82] focus:ring-[#4d8d82]">
                <option value="roboto_condensed" @selected(old('ui_font_family', $user->ui_font_family ?? 'roboto_condensed') === 'roboto_condensed')>Roboto Condensed (current)</option>
                <option value="inter" @selected(old('ui_font_family', $user->ui_font_family ?? 'roboto_condensed') === 'inter')>Inter</option>
                <option value="open_sans" @selected(old('ui_font_family', $user->ui_font_family ?? 'roboto_condensed') === 'open_sans')>Open Sans</option>
                <option value="plus_jakarta_sans" @selected(old('ui_font_family', $user->ui_font_family ?? 'roboto_condensed') === 'plus_jakarta_sans')>Plus Jakarta Sans</option>
                <option value="ibm_plex_sans" @selected(old('ui_font_family', $user->ui_font_family ?? 'roboto_condensed') === 'ibm_plex_sans')>IBM Plex Sans — accounting &amp; ledgers</option>
                <option value="dm_sans" @selected(old('ui_font_family', $user->ui_font_family ?? 'roboto_condensed') === 'dm_sans')>DM Sans</option>
                <option value="lato" @selected(old('ui_font_family', $user->ui_font_family ?? 'roboto_condensed') === 'lato')>Lato</option>
                <option value="jetbrains_mono" @selected(old('ui_font_family', $user->ui_font_family ?? 'roboto_condensed') === 'jetbrains_mono')>JetBrains Mono — monospaced</option>
                <option value="system" @selected(old('ui_font_family', $user->ui_font_family ?? 'roboto_condensed') === 'system')>System default</option>
            </select>
            <x-input-error class="mt-2" :messages="$errors->get('ui_font_family')" />
        </div>

        <div class="flex items-center gap-4 sm:col-span-2">
            <x-primary-button class="rounded-full border-transparent bg-[#4d8d82] hover:bg-[#3f7a70] focus:bg-[#3f7a70] active:bg-[#386f66] focus:ring-[#4d8d82]">{{ __('Save') }}</x-primary-button>
        </div>
    </form>
</section>
