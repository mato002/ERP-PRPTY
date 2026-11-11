<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Schema;

class PmTenant extends Model
{
    protected $table = 'pm_tenants';

    protected $fillable = [
        'user_id',
        'agent_user_id',
        'name',
        'phone',
        'secondary_phone',
        'email',
        'national_id',
        'emergency_contact',
        'emergency_contacts',
        'account_number',
        'tenant_type',
        'other_names',
        'gender',
        'kra_pin',
        'postal_address',
        'postal_code',
        'town',
        'country',
        'photo_path',
        'bank_name',
        'bank_branch',
        'bank_account_name',
        'bank_account_number',
        'risk_level',
        'opening_arrears_rent',
        'opening_arrears_utilities',
        'opening_arrears_penalties',
        'opening_arrears_other',
        'opening_arrears_amount',
        'opening_arrears_status',
        'opening_arrears_as_of',
        'opening_arrears_notes',
        'opening_arrears_items',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'opening_arrears_rent' => 'decimal:2',
            'opening_arrears_utilities' => 'decimal:2',
            'opening_arrears_penalties' => 'decimal:2',
            'opening_arrears_other' => 'decimal:2',
            'opening_arrears_amount' => 'decimal:2',
            'opening_arrears_as_of' => 'date',
            'opening_arrears_items' => 'array',
            'emergency_contacts' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (PmTenant $tenant): void {
            if (! Schema::hasColumn('pm_tenants', 'account_number')) {
                return;
            }
            if (! empty($tenant->account_number)) {
                return;
            }

            $tenant->updateQuietly([
                'account_number' => self::nextTntAccountNumber(
                    (int) ($tenant->agent_user_id ?? 0) > 0 ? (int) $tenant->agent_user_id : null
                ),
            ]);
        });

        static::creating(function (PmTenant $tenant): void {
            if (! Schema::hasColumn('pm_tenants', 'agent_user_id')) {
                return;
            }

            $actor = auth()->user();
            $actorId = (int) ($actor?->id ?? 0);
            $stamped = (int) ($tenant->agent_user_id ?? 0);

            // Super-admin-created tenants stay private to the admin unless an
            // agent workspace is explicitly assigned on the record.
            if (($actor?->is_super_admin ?? false) === true) {
                if ($actorId > 0 && ($stamped === 0 || $stamped === $actorId)) {
                    $tenant->agent_user_id = $actorId;
                }

                return;
            }

            $ownerId = AgentWorkspaceScope::ownerIdForNewRecord();
            if ($ownerId <= 0) {
                return;
            }

            // Staff saves belong to the company workspace, not the staff login.
            if ($actorId > 0 && ($stamped === 0 || $stamped === $actorId)) {
                $tenant->agent_user_id = $ownerId;
            }
        });

        static::addGlobalScope('agent_workspace', function (Builder $query) {
            $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
            if ($ownerIds === []) {
                return;
            }

            // Super-admin IDs are excluded by AgentWorkspaceScope. Access is
            // granted only by an explicit tenant workspace assignment; null
            // ownership or a linked invoice/lease must not widen visibility.
            if ($ownerIds === [] || ! Schema::hasColumn('pm_tenants', 'agent_user_id')) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->whereIn('pm_tenants.agent_user_id', $ownerIds);
        });
    }

    public static function generatedAccountNumber(int $tenantId): string
    {
        return 'TEN-'.str_pad((string) max(1, $tenantId), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Next Passion Homes collection number: TNT plus the highest existing TNT sequence, padded to 6 digits.
     * Co-op IPN matches this same Ac/No from the payment narration. It does not issue a separate tenant number.
     */
    public static function nextTntAccountNumber(?int $agentUserId = null): string
    {
        $query = static::query()->withoutGlobalScopes()->where('account_number', 'like', 'TNT%');
        if ($agentUserId !== null && $agentUserId > 0 && Schema::hasColumn('pm_tenants', 'agent_user_id')) {
            $query->where('agent_user_id', $agentUserId);
        }

        return self::nextTntFromExisting($query->pluck('account_number')->all());
    }

    /**
     * @param  list<mixed>  $existing
     */
    public static function nextTntFromExisting(array $existing): string
    {
        $max = 0;
        foreach ($existing as $account) {
            if (preg_match('/^TNT0*(\d+)$/i', trim((string) $account), $match) === 1) {
                $max = max($max, (int) $match[1]);
            }
        }

        $next = $max + 1;

        return 'TNT'.str_pad((string) $next, max(6, strlen((string) $next)), '0', STR_PAD_LEFT);
    }

    /** @var array<string, string> */
    public const TYPES = [
        'individual' => 'Individual',
        'company' => 'Company',
        'organization' => 'Organization',
        'government' => 'Government',
    ];

    /** @var array<string, string> */
    public const GENDERS = [
        'male' => 'Male',
        'female' => 'Female',
        'other' => 'Other',
        'unspecified' => 'Prefer not to say',
    ];

    public function photoUrl(): ?string
    {
        $path = trim((string) ($this->photo_path ?? ''));
        if ($path === '') {
            return null;
        }

        return asset('storage/'.$path);
    }

    public function tenantTypeLabel(): string
    {
        $type = (string) ($this->tenant_type ?? '');

        return self::TYPES[$type] ?? ($type !== '' ? ucfirst($type) : '—');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(PmLease::class, 'pm_tenant_id');
    }

    public function activeDisplayLease(): HasOne
    {
        return $this->hasOne(PmLease::class, 'pm_tenant_id')
            ->where('status', PmLease::STATUS_ACTIVE)
            ->ofMany(['start_date' => 'max', 'id' => 'max']);
    }

    public function latestDisplayLease(): HasOne
    {
        return $this->hasOne(PmLease::class, 'pm_tenant_id')
            ->ofMany(['start_date' => 'max', 'id' => 'max']);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(PmInvoice::class, 'pm_tenant_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PmPayment::class, 'pm_tenant_id');
    }

    public function collectionContacts(): HasMany
    {
        return $this->hasMany(PmTenantCollectionContact::class, 'pm_tenant_id');
    }

    public function depositRefunds(): HasMany
    {
        return $this->hasMany(PmTenantDepositRefund::class, 'tenant_id');
    }

    /**
     * ERP-style link: a tenant is connected to units through issued invoices.
     */
    public function units(): BelongsToMany
    {
        return $this->belongsToMany(
            PropertyUnit::class,
            'pm_invoices',
            'pm_tenant_id',
            'property_unit_id'
        )->distinct();
    }

    /**
     * Direct access to invoices' units for reporting joins.
     */
    public function invoiceUnits(): HasManyThrough
    {
        return $this->hasManyThrough(
            PropertyUnit::class,
            PmInvoice::class,
            'pm_tenant_id',
            'id',
            'id',
            'property_unit_id'
        );
    }
}
