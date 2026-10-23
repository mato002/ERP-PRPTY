<div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
    <div>
        <label class="block text-sm font-bold text-slate-700 mb-2">Name</label>
        <input name="name" value="{{ old('name') }}" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required />
        @error('name')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>

    <div>
        <label class="block text-sm font-bold text-slate-700 mb-2">Email</label>
        <input type="email" name="email" value="{{ old('email') }}" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required />
        @error('email')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>

    <div>
        <label class="block text-sm font-bold text-slate-700 mb-2">Password</label>
        <input type="password" name="password" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required />
        @error('password')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label class="block text-sm font-bold text-slate-700 mb-2">Property portal role (optional)</label>
            <select name="property_portal_role" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">None</option>
                @foreach (['agent' => 'Agent', 'landlord' => 'Landlord', 'tenant' => 'Tenant'] as $k => $lbl)
                    <option value="{{ $k }}" @selected(old('property_portal_role') === $k)>{{ $lbl }}</option>
                @endforeach
            </select>
            @error('property_portal_role')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-bold text-slate-700 mb-2">Loan role (optional)</label>
            <select name="loan_role" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">None</option>
                @foreach ([
                    'admin' => 'Administrator',
                    'manager' => 'Manager',
                    'officer' => 'Loan officer',
                    'accountant' => 'Accountant',
                    'applicant' => 'Applicant',
                    'user' => 'General user',
                ] as $k => $lbl)
                    <option value="{{ $k }}" @selected(old('loan_role') === $k)>{{ $lbl }}</option>
                @endforeach
            </select>
            @error('loan_role')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
    </div>

    <div class="flex items-end">
        <label class="inline-flex items-center gap-2 text-sm font-bold text-slate-700">
            <input type="checkbox" name="is_super_admin" value="1" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" @checked(old('is_super_admin')) />
            Super admin (full access)
        </label>
    </div>

    @if ($hasModuleAccessTable)
        @php($statuses = ['approved' => 'Approved', 'pending' => 'Pending', 'revoked' => 'Revoked'])
        <div class="rounded-xl border border-slate-100 bg-slate-50 p-4 space-y-4">
            <h2 class="text-sm font-black text-slate-900">Module access</h2>
            <p class="text-xs text-slate-600">Loan staff need <span class="font-semibold">Loan module</span> set to Approved (and usually a loan role above).</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-2">Property module</label>
                    <select name="module_property" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @foreach ($statuses as $k => $lbl)
                            <option value="{{ $k }}" @selected(old('module_property', 'pending') === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                    @error('module_property')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-2">Loan module</label>
                    <select name="module_loan" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @foreach ($statuses as $k => $lbl)
                            <option value="{{ $k }}" @selected(old('module_loan', 'approved') === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                    @error('module_loan')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
    @endif
</div>
