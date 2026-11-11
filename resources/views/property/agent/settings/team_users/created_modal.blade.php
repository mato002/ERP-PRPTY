<turbo-frame id="{{ \App\Support\Property\PropertyFormModal::FRAME_ID }}">
    <div class="property-form-modal-content space-y-4" data-property-form-modal-persistent-success>
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100">
            <h3 class="font-semibold">Team member created</h3>
            <p class="mt-1">{{ $message }}</p>
        </div>
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/30">
            <p class="text-xs font-semibold uppercase tracking-wide text-amber-800 dark:text-amber-200">Temporary sign-in details — shown once</p>
            <dl class="mt-3 space-y-2 text-sm text-slate-800 dark:text-slate-100">
                <div><dt class="text-xs text-slate-500">Email</dt><dd class="select-all break-all font-mono">{{ $email }}</dd></div>
                <div><dt class="text-xs text-slate-500">Temporary password</dt><dd class="select-all break-all font-mono font-bold">{{ $temporaryPassword }}</dd></div>
            </dl>
            <p class="mt-3 text-xs text-amber-800 dark:text-amber-200">Copy and share these details securely before closing this dialog.</p>
        </div>
        <div class="flex justify-end">
            <button type="button" onclick="window.__propertyFormModalHostApi?.handleClose()" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white">Done</button>
        </div>
    </div>
</turbo-frame>
