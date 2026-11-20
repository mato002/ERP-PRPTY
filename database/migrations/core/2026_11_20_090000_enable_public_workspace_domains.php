<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('property_portal_settings')
            && Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            $usedSlugs = DB::table('property_portal_settings')
                ->where('key', 'public_workspace_slug')
                ->pluck('value')
                ->map(fn ($value) => strtolower(trim((string) $value)))
                ->filter()
                ->flip()
                ->all();

            $agents = Schema::hasTable('users')
                ? DB::table('users')->where('property_portal_role', 'agent')->orderBy('id')->get(['id', 'name'])
                : collect();

            foreach ($agents as $agent) {
                $agentId = (int) $agent->id;
                $alreadyConfigured = DB::table('property_portal_settings')
                    ->where('agent_user_id', $agentId)
                    ->where('key', 'public_workspace_slug')
                    ->exists();
                if ($alreadyConfigured) {
                    continue;
                }

                $companyName = DB::table('property_portal_settings')
                    ->where('agent_user_id', $agentId)
                    ->where('key', 'company_name')
                    ->value('value');
                $baseSlug = Str::limit(Str::slug((string) ($companyName ?: $agent->name)), 38, '');
                if ($baseSlug === '') {
                    $baseSlug = 'agency-'.$agentId;
                }

                $slug = $baseSlug;
                if (isset($usedSlugs[$slug])) {
                    $slug = $baseSlug.'-'.$agentId;
                }
                $suffix = 2;
                while (isset($usedSlugs[$slug])) {
                    $slug = $baseSlug.'-'.$agentId.'-'.$suffix;
                    $suffix++;
                }
                $usedSlugs[$slug] = true;

                DB::table('property_portal_settings')->updateOrInsert(
                    ['agent_user_id' => $agentId, 'key' => 'public_workspace_slug'],
                    ['value' => $slug, 'created_at' => now(), 'updated_at' => now()],
                );
            }
        }

        if (Schema::hasTable('subscription_addons')) {
            DB::table('subscription_addons')->where('code', 'custom_domain')->update([
                'name' => 'Custom client domain setup',
                'billing_type' => 'one_time',
                'price_ksh' => 5000,
                'price_max_ksh' => 10000,
                'description' => 'One-time configuration for a verified client subdomain. Domain registration is additional.',
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('subscription_packages')) {
            foreach (['Professional', 'Enterprise'] as $packageName) {
                $package = DB::table('subscription_packages')->where('name', $packageName)->first(['id', 'features']);
                if (! $package) {
                    continue;
                }

                $features = is_array($package->features) ? $package->features : json_decode((string) $package->features, true);
                $features = is_array($features) ? $features : [];
                $label = 'Custom client subdomain available as a paid add-on';
                if (! in_array($label, $features, true)) {
                    $features[] = $label;
                }

                DB::table('subscription_packages')->where('id', $package->id)->update([
                    'features' => json_encode(array_values($features), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('subscription_addons')) {
            DB::table('subscription_addons')->where('code', 'custom_domain')->update([
                'name' => 'Custom domain configuration',
                'billing_type' => 'one_time',
                'price_ksh' => 1500,
                'price_max_ksh' => null,
                'description' => 'Domain registration cost is additional.',
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('subscription_packages')) {
            foreach (['Professional', 'Enterprise'] as $packageName) {
                $package = DB::table('subscription_packages')->where('name', $packageName)->first(['id', 'features']);
                if (! $package) {
                    continue;
                }

                $features = is_array($package->features) ? $package->features : json_decode((string) $package->features, true);
                $features = is_array($features) ? array_values(array_filter($features, fn ($feature) => $feature !== 'Custom client subdomain available as a paid add-on')) : [];
                DB::table('subscription_packages')->where('id', $package->id)->update([
                    'features' => json_encode($features, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};
