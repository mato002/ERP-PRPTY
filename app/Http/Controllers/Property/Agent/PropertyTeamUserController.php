<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Property\Agent\PropertySettingsStoreWebController;
use App\Http\Controllers\Controller;
use App\Models\PmRole;
use App\Models\Employee;
use App\Models\User;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\UserModuleAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Http\Controllers\Property\Concerns\RespondsWithPropertyFormModal;
use App\Support\Property\PropertyFormModal;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PropertyTeamUserController extends Controller
{
    use RespondsWithPropertyFormModal;

    public function create(Request $request): View
    {
        app(PropertySettingsStoreWebController::class)->ensureAccessControlDefaults();

        if (! Schema::hasTable('pm_roles')) {
            return property_view('property.agent.settings.team_users.create', array_merge([
                'roles' => collect(),
                'rolesReady' => false,
            ], $this->propertyFormModalViewData($request)));
        }

        $roles = PmRole::query()
            ->whereIn('portal_scope', ['agent', 'any'])
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'portal_scope']);

        return property_view('property.agent.settings.team_users.create', array_merge([
            'roles' => $roles,
            'rolesReady' => $roles->isNotEmpty(),
        ], $this->propertyFormModalViewData($request)));
    }

    public function store(Request $request): RedirectResponse|Response
    {
        app(PropertySettingsStoreWebController::class)->ensureAccessControlDefaults();

        if (! Schema::hasTable('pm_roles') || ! Schema::hasTable('pm_user_role')) {
            return redirect()
                ->route('property.settings.team_users.create')
                ->withErrors(['role_ids' => __('Run migrations and define at least one agent role under System setup → Access control.')]);
        }

        // A property team login must be linked to an employee row in the same
        // transaction. AgentWorkspaceScope and User::hasPmPermission() use that
        // link to distinguish agency staff from an agency owner. Without it a
        // newly-created login could resolve as its own workspace and inherit
        // owner-level access.
        if (! Schema::hasTable('employees')
            || ! Schema::hasColumn('employees', 'user_id')
            || ! Schema::hasColumn('employees', 'agent_user_id')) {
            return redirect()
                ->route('property.settings.team_users.create')
                ->withErrors(['role_ids' => __('Run the employee workspace-link migrations before creating internal team logins.')]);
        }

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'exists:pm_roles,id'],
        ];
        if (Schema::hasColumn('users', 'phone')) {
            $rules['phone'] = ['nullable', 'string', 'max:32'];
        }

        $validated = $request->validate($rules);

        $roleIds = array_values(array_unique(array_map('intval', $validated['role_ids'])));
        $matched = PmRole::query()
            ->whereIn('portal_scope', ['agent', 'any'])
            ->whereIn('id', $roleIds)
            ->count();

        if ($matched !== count($roleIds)) {
            throw ValidationException::withMessages([
                'role_ids' => __('One or more selected roles are not valid for internal staff.'),
            ]);
        }

        $plainPassword = Str::password(16, symbols: false);

        $user = DB::transaction(function () use ($request, $validated, $plainPassword, $roleIds) {
            $payload = [
                'name' => $validated['name'],
                'email' => Str::lower($validated['email']),
                'password' => Hash::make($plainPassword),
                'property_portal_role' => 'agent',
                'email_verified_at' => now(),
            ];
            if (Schema::hasColumn('users', 'phone')) {
                $phone = trim((string) ($validated['phone'] ?? ''));
                $payload['phone'] = $phone !== '' ? $phone : null;
            }

            $user = User::query()->create($payload);

            $ownerId = (int) $request->user()->subscriptionOwnerId();
            $parts = preg_split('/\\s+/', trim((string) $validated['name']), 2) ?: [];
            $employee = [
                'user_id' => $user->id,
                'agent_user_id' => $ownerId,
                'employee_number' => 'STAFF-'.$ownerId.'-'.strtoupper(Str::random(10)),
                'first_name' => $parts[0] ?? (string) $validated['name'],
                'last_name' => $parts[1] ?? '',
                'email' => Str::lower($validated['email']),
                'employment_status' => 'active',
                'hire_date' => now()->toDateString(),
                'job_title' => 'Agency staff',
                'created_at' => now(),
                'updated_at' => now(),
            ];
            DB::table('employees')->insert(collect($employee)
                ->filter(fn ($value, $column) => Schema::hasColumn('employees', (string) $column))
                ->all());

            if (Schema::hasTable('user_module_accesses')) {
                $actorId = (int) $request->user()->id;
                UserModuleAccess::query()->updateOrCreate(
                    ['user_id' => $user->id, 'module' => 'property'],
                    [
                        'status' => UserModuleAccess::STATUS_APPROVED,
                        'approved_by' => $actorId,
                        'approved_at' => now(),
                    ],
                );
            }

            $user->pmRoles()->sync($roleIds);

            return $user;
        });

        $successMessage = __('Team member :name was created. Share the temporary password securely; they should change it after first login.', ['name' => $user->name]);

        if (PropertyFormModal::fromModal($request)) {
            return response()->view('property.agent.settings.team_users.created_modal', [
                'message' => $successMessage,
                'email' => $user->email,
                'temporaryPassword' => $plainPassword,
            ]);
        }

        return $this->redirectOrPropertyFormModalSuccess(
            $request,
            redirect()
                ->route('property.settings.roles')
                ->with('success', $successMessage)
                ->with('team_user_created', [
                    'email' => $user->email,
                    'temporary_password' => $plainPassword,
                ]),
            $successMessage,
        );
    }

    public function edit(Request $request, User $user): View
    {
        $ownerId = AgentWorkspaceScope::currentAgentUserId() ?? (int) $request->user()->id;
        abort_unless($user->property_portal_role === 'agent' && Employee::query()
            ->where('user_id', $user->id)->where('agent_user_id', $ownerId)->exists(), 404);
        app(PropertySettingsStoreWebController::class)->ensureAccessControlDefaults();
        $roles = PmRole::query()->whereIn('portal_scope', ['agent', 'any'])->orderBy('name')->get(['id', 'name', 'slug', 'portal_scope']);

        return property_view('property.agent.settings.team_users.create', array_merge([
            'roles' => $roles,
            'rolesReady' => $roles->isNotEmpty(),
            'teamUser' => $user->load('pmRoles:id'),
        ], $this->propertyFormModalViewData($request)));
    }

    public function update(Request $request, User $user): RedirectResponse|Response
    {
        $ownerId = AgentWorkspaceScope::currentAgentUserId() ?? (int) $request->user()->id;
        $employee = Employee::query()->where('user_id', $user->id)->where('agent_user_id', $ownerId)->firstOrFail();
        abort_unless($user->property_portal_role === 'agent', 404);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'exists:pm_roles,id'],
        ];
        if (Schema::hasColumn('users', 'phone')) $rules['phone'] = ['nullable', 'string', 'max:32'];
        $validated = $request->validate($rules);
        $roleIds = array_values(array_unique(array_map('intval', $validated['role_ids'])));
        $matched = PmRole::query()->whereIn('portal_scope', ['agent', 'any'])->whereIn('id', $roleIds)->count();
        if ($matched !== count($roleIds)) throw ValidationException::withMessages(['role_ids' => __('One or more selected roles are not valid for internal staff.')]);

        DB::transaction(function () use ($request, $user, $employee, $validated, $roleIds): void {
            $email = Str::lower($validated['email']);
            $user->fill(['name' => $validated['name'], 'email' => $email]);
            if (Schema::hasColumn('users', 'phone')) $user->phone = trim((string) ($validated['phone'] ?? '')) ?: null;
            $user->save();
            $parts = preg_split('/\\s+/', trim((string) $validated['name']), 2) ?: [];
            $employee->fill(['first_name' => $parts[0] ?? $validated['name'], 'last_name' => $parts[1] ?? '', 'email' => $email])->save();
            $user->pmRoles()->sync($roleIds);
        });

        return redirect()->route('property.settings.roles')->with('success', __('Team member updated.'));
    }
}
