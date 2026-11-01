<?php

namespace App\Http\Controllers\Property;

use App\Http\Controllers\Controller;
use App\Models\PmPortalAnnouncement;
use App\Models\PmPortalAnnouncementRead;
use App\Models\PmTenant;
use App\Models\Property;
use App\Models\User;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Services\Property\LandlordPortalAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PropertyAnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->property_portal_role === 'agent'
            && $request->user()->hasPmPermission('communications.manage'), 403);

        $announcements = PmPortalAnnouncement::query()
            ->with('property:id,name')
            ->withCount('reads')
            ->withCount(['reads as acknowledgement_count' => fn ($query) => $query->whereNotNull('acknowledged_at')])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return property_view('property.agent.communications.announcements', [
            'announcements' => $announcements,
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->property_portal_role === 'agent'
            && $request->user()->hasPmPermission('communications.manage'), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:20000'],
            'audience' => ['required', Rule::in(['all_portal_users', 'tenants', 'landlords'])],
            'severity' => ['required', Rule::in(['info', 'warning', 'urgent'])],
            'property_id' => ['nullable', 'integer', 'exists:properties,id'],
            'requires_acknowledgement' => ['nullable', 'boolean'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $property = ! empty($data['property_id'])
            ? Property::query()->whereKey($data['property_id'])->whereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds())->firstOrFail()
            : null;

        PmPortalAnnouncement::query()->create([
            'workspace_agent_id' => AgentWorkspaceScope::currentAgentUserId() ?? $request->user()->id,
            'property_id' => $property?->id,
            'audience' => $data['audience'],
            'title' => $data['title'],
            'body' => $data['body'],
            'severity' => $data['severity'],
            'requires_acknowledgement' => (bool) ($data['requires_acknowledgement'] ?? false),
            'status' => 'published',
            'published_at' => now(),
            'expires_at' => $data['expires_at'] ?? null,
            'created_by_user_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Announcement published to the selected portal audience.');
    }

    public function tenantIndex(Request $request): View
    {
        abort_unless($request->user()->property_portal_role === 'tenant', 403);

        return $this->portalIndex($request->user(), 'tenant');
    }

    public function landlordIndex(Request $request): View
    {
        abort_unless($request->user()->property_portal_role === 'landlord', 403);

        return $this->portalIndex($request->user(), 'landlord');
    }

    public function acknowledge(Request $request, PmPortalAnnouncement $announcement): RedirectResponse
    {
        $user = $request->user();
        $role = (string) $user->property_portal_role;
        abort_unless(in_array($role, ['tenant', 'landlord'], true) && $this->announcementVisibleTo($announcement, $user, $role), 404);

        PmPortalAnnouncementRead::query()->updateOrCreate(
            ['announcement_id' => $announcement->id, 'user_id' => $user->id],
            ['read_at' => now(), 'acknowledged_at' => now()],
        );

        return back()->with('success', 'Acknowledgement recorded.');
    }

    private function portalIndex(User $user, string $role): View
    {
        $workspaceIds = $this->workspaceIdsForPortalUser($user, $role);
        $announcements = PmPortalAnnouncement::query()
            ->withoutGlobalScopes()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereIn('audience', ['all_portal_users', $role === 'tenant' ? 'tenants' : 'landlords'])
            ->whereIn('workspace_agent_id', $workspaceIds)
            ->where(function ($query) use ($user, $role): void {
                $query->whereNull('property_id');
                if ($role === 'tenant') {
                    $tenantId = (int) ($user->pmTenantProfile?->id ?? 0);
                    if ($tenantId > 0) {
                        $query->orWhereIn('property_id', function ($properties) use ($tenantId): void {
                            $properties->select('pu.property_id')
                                ->from('pm_lease_unit as lu')
                                ->join('property_units as pu', 'pu.id', '=', 'lu.property_unit_id')
                                ->join('pm_leases as l', 'l.id', '=', 'lu.pm_lease_id')
                                ->where('l.pm_tenant_id', $tenantId)
                                ->where('l.status', 'active');
                        });
                    }
                } else {
                    $propertyIds = LandlordPortalAccess::propertyIds($user);
                    if ($propertyIds->isNotEmpty()) {
                        $query->orWhereIn('property_id', $propertyIds);
                    }
                }
            })
            ->with(['reads' => fn ($query) => $query->where('user_id', $user->id)])
            ->latest('published_at')
            ->paginate(30);

        PmPortalAnnouncementRead::query()->upsert(
            $announcements->getCollection()->map(fn (PmPortalAnnouncement $announcement) => [
                'announcement_id' => $announcement->id,
                'user_id' => $user->id,
                'read_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ])->all(),
            ['announcement_id', 'user_id'],
            ['read_at', 'updated_at'],
        );
        $announcements->getCollection()->load(['reads' => fn ($query) => $query->where('user_id', $user->id)]);

        return property_view('property.'.$role.'.announcements', [
            'announcements' => $announcements,
        ]);
    }

    private function announcementVisibleTo(PmPortalAnnouncement $announcement, User $user, string $role): bool
    {
        if ($announcement->status !== 'published'
            || $announcement->published_at?->isFuture()
            || ($announcement->expires_at && $announcement->expires_at->isPast())
            || ! in_array($announcement->audience, ['all_portal_users', $role === 'tenant' ? 'tenants' : 'landlords'], true)) {
            return false;
        }
        if (! $this->workspaceIdsForPortalUser($user, $role)->contains((int) $announcement->workspace_agent_id)) {
            return false;
        }
        if (! $announcement->property_id) {
            return true;
        }
        if ($role === 'landlord') {
            return LandlordPortalAccess::ownsProperty($user, (int) $announcement->property_id);
        }

        $tenantId = (int) ($user->pmTenantProfile?->id ?? 0);
        return $tenantId > 0 && DB::table('pm_lease_unit as lu')
            ->join('property_units as pu', 'pu.id', '=', 'lu.property_unit_id')
            ->join('pm_leases as l', 'l.id', '=', 'lu.pm_lease_id')
            ->where('l.pm_tenant_id', $tenantId)
            ->where('l.status', 'active')
            ->where('pu.property_id', $announcement->property_id)
            ->exists();
    }

    /** @return \Illuminate\Support\Collection<int, int> */
    private function workspaceIdsForPortalUser(User $user, string $role)
    {
        if ($role === 'landlord') {
            $ownerIds = DB::table('property_landlord as pl')
                ->join('properties as p', 'p.id', '=', 'pl.property_id')
                ->where('pl.user_id', $user->id)->pluck('p.agent_user_id')
                ->map(fn ($id) => (int) $id)->filter()->unique()->values();
            return $this->includeAgencyRoots($ownerIds);
        }

        $tenantId = (int) ($user->pmTenantProfile?->id ?? 0);
        if ($tenantId < 1) return collect();
        $ownerIds = DB::table('pm_lease_unit as lu')
            ->join('property_units as pu', 'pu.id', '=', 'lu.property_unit_id')
            ->join('properties as p', 'p.id', '=', 'pu.property_id')
            ->join('pm_leases as l', 'l.id', '=', 'lu.pm_lease_id')
            ->where('l.pm_tenant_id', $tenantId)->where('l.status', 'active')
            ->pluck('p.agent_user_id')->map(fn ($id) => (int) $id)->filter()->unique()->values();
        return $this->includeAgencyRoots($ownerIds);
    }

    private function includeAgencyRoots($ownerIds)
    {
        $ownerIds = collect($ownerIds)->map(fn ($id) => (int) $id)->filter()->unique();
        if ($ownerIds->isEmpty() || ! \Illuminate\Support\Facades\Schema::hasTable('employees')) return $ownerIds->values();
        $agencyIds = DB::table('employees')->whereIn('user_id', $ownerIds)->pluck('agent_user_id')->map(fn ($id) => (int) $id);
        return $ownerIds->merge($agencyIds)->filter()->unique()->values();
    }
}
