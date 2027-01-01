<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_packages', function (Blueprint $table): void {
            if (! Schema::hasColumn('subscription_packages', 'included_units')) {
                $table->unsignedInteger('included_units')->default(1)->after('max_units');
            }
            if (! Schema::hasColumn('subscription_packages', 'extra_unit_price_ksh')) {
                $table->decimal('extra_unit_price_ksh', 10, 2)->default(0)->after('annual_price_ksh');
            }
        });

        $plans = [
            'Micro' => ['min_units' => 1, 'max_units' => 10, 'included_units' => 10, 'monthly_price_ksh' => 1000, 'annual_price_ksh' => 10000, 'extra_unit_price_ksh' => 50, 'description' => 'Core property operations for portfolios of 1–10 rentable units.', 'sort_order' => 1, 'features' => ['Property and tenant records', 'Rent invoicing', 'Payment recording', 'Basic expenses', 'Tenant statements', 'Basic reports']],
            'Starter' => ['min_units' => 11, 'max_units' => 50, 'included_units' => 50, 'monthly_price_ksh' => 2500, 'annual_price_ksh' => 25000, 'extra_unit_price_ksh' => 35, 'description' => 'Essential tools for growing property managers with 11–50 units.', 'sort_order' => 2, 'features' => ['All Micro features', 'Landlord statements', 'Utility billing', 'Arrears tracking', 'Maintenance requests', 'Tenant notifications']],
            'Business' => ['min_units' => 51, 'max_units' => 250, 'included_units' => 250, 'monthly_price_ksh' => 6000, 'annual_price_ksh' => 60000, 'extra_unit_price_ksh' => 25, 'description' => 'Portfolio operations and team tools for 51–250 units.', 'sort_order' => 3, 'features' => ['All Starter features', 'Multiple properties', 'Staff accounts and permissions', 'Payment reconciliation', 'Advanced financial reports', 'Bulk communication tools', 'Property performance reports']],
            'Professional' => ['min_units' => 251, 'max_units' => 500, 'included_units' => 500, 'monthly_price_ksh' => 12000, 'annual_price_ksh' => 120000, 'extra_unit_price_ksh' => 18, 'description' => 'Advanced management for portfolios of 251–500 units.', 'sort_order' => 4, 'features' => ['All Business features', 'Multiple branches', 'Advanced user management', 'Custom reports', 'Portfolio analytics', 'API access where available', 'Priority support']],
            'Enterprise' => ['min_units' => 501, 'max_units' => null, 'included_units' => 501, 'monthly_price_ksh' => 25000, 'annual_price_ksh' => null, 'extra_unit_price_ksh' => 12.5, 'description' => 'Custom allowance, integrations and service levels for 501+ units.', 'sort_order' => 5, 'features' => ['Custom unit allowance', 'Multiple branches and teams', 'Custom integrations', 'Dedicated onboarding', 'Advanced reporting', 'Negotiated service-level agreement']],
        ];
        if (Schema::hasTable('subscription_packages')) {
            // Move the two old bands first to avoid collisions on the unique range index.
            foreach (['Professional', 'Business', 'Starter', 'Enterprise'] as $name) {
                if (! isset($plans[$name])) continue;
                $plan = $plans[$name];
                $existing = DB::table('subscription_packages')->where('name', $name)->first();
                $values = [...$plan, 'features' => json_encode($plan['features']), 'is_active' => true, 'updated_at' => now()];
                unset($plan['features']);
                if ($existing) DB::table('subscription_packages')->where('id', $existing->id)->update($values);
                elseif ($name === 'Enterprise') DB::table('subscription_packages')->insert([...$values, 'name' => $name, 'created_at' => now()]);
            }
            if (! DB::table('subscription_packages')->where('name', 'Micro')->exists()) {
                $plan = $plans['Micro'];
                DB::table('subscription_packages')->insert([...$plan, 'features' => json_encode($plan['features']), 'name' => 'Micro', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (! Schema::hasTable('subscription_addons')) {
            Schema::create('subscription_addons', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('code')->unique();
                $table->text('description')->nullable();
                $table->string('billing_type', 24); // one_time, monthly, usage, quoted
                $table->decimal('price_ksh', 10, 2)->nullable();
                $table->decimal('price_max_ksh', 10, 2)->nullable();
                $table->boolean('is_active')->default(true);
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('subscription_addons')) {
            $addons = [
                ['name' => 'Setup and onboarding', 'code' => 'onboarding', 'billing_type' => 'one_time', 'price_ksh' => 5000, 'price_max_ksh' => 15000, 'description' => 'Starting estimate; final fee depends on onboarding scope.'],
                ['name' => 'Data migration', 'code' => 'data_migration', 'billing_type' => 'one_time', 'price_ksh' => 3000, 'price_max_ksh' => 20000, 'description' => 'Price depends on source format and migration scope.'],
                ['name' => 'Custom domain configuration', 'code' => 'custom_domain', 'billing_type' => 'one_time', 'price_ksh' => 1500, 'price_max_ksh' => null, 'description' => 'Domain registration cost is additional.'],
                ['name' => 'Additional staff account', 'code' => 'staff_account', 'billing_type' => 'monthly', 'price_ksh' => 200, 'price_max_ksh' => null, 'description' => 'Per additional staff user per month.'],
                ['name' => 'SMS bundle', 'code' => 'sms_bundle', 'billing_type' => 'usage', 'price_ksh' => null, 'price_max_ksh' => null, 'description' => 'Usage based; do not offer unlimited SMS.'],
                ['name' => 'Bulk email', 'code' => 'bulk_email', 'billing_type' => 'usage', 'price_ksh' => null, 'price_max_ksh' => null, 'description' => 'Usage based.'],
                ['name' => 'Custom financial reports', 'code' => 'custom_reports', 'billing_type' => 'quoted', 'price_ksh' => 2000, 'price_max_ksh' => null, 'description' => 'Starting price.'],
                ['name' => 'Dedicated support', 'code' => 'dedicated_support', 'billing_type' => 'monthly', 'price_ksh' => 5000, 'price_max_ksh' => null, 'description' => 'Starting monthly price.'],
            ];
            foreach ($addons as $addon) {
                DB::table('subscription_addons')->updateOrInsert(['code' => $addon['code']], [...$addon, 'is_active' => true, 'updated_at' => now(), 'created_at' => now()]);
            }
        }

        if (! Schema::hasTable('subscription_usage')) {
            Schema::create('subscription_usage', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('agent_subscription_id')->constrained()->cascadeOnDelete();
                $table->string('metric', 64);
                $table->unsignedBigInteger('quantity')->default(0);
                $table->date('period_start');
                $table->date('period_end');
                $table->json('metadata')->nullable();
                $table->timestamps();
                $table->unique(['agent_subscription_id', 'metric', 'period_start', 'period_end'], 'subscription_usage_period_unique');
            });
        }

        if (! Schema::hasTable('subscription_invoices')) {
            Schema::create('subscription_invoices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('agent_subscription_id')->nullable()->constrained()->nullOnDelete();
                $table->string('invoice_number')->unique();
                $table->string('status', 24)->default('draft');
                $table->string('currency', 3)->default('KES');
                $table->date('period_start')->nullable();
                $table->date('period_end')->nullable();
                $table->date('due_at')->nullable();
                $table->decimal('subtotal_ksh', 12, 2)->default(0);
                $table->decimal('total_ksh', 12, 2)->default(0);
                $table->json('items_snapshot');
                $table->timestamp('issued_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'status', 'due_at']);
            });
        }

        if (! Schema::hasTable('subscription_payments')) {
            Schema::create('subscription_payments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('subscription_invoice_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('provider', 32);
                $table->string('provider_reference')->nullable()->unique();
                $table->decimal('amount_ksh', 12, 2);
                $table->string('currency', 3)->default('KES');
                $table->string('status', 24)->default('pending');
                $table->json('metadata')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'status']);
            });
        }

        if (! Schema::hasTable('subscription_events')) {
            Schema::create('subscription_events', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('agent_subscription_id')->nullable()->constrained()->nullOnDelete();
                $table->string('event_type', 64);
                $table->json('payload')->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();
                $table->index(['user_id', 'event_type', 'occurred_at'], 'subscription_events_user_type_time_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscription_usage');
        Schema::dropIfExists('subscription_addons');
        Schema::table('subscription_packages', function (Blueprint $table): void {
            if (Schema::hasColumn('subscription_packages', 'extra_unit_price_ksh')) $table->dropColumn('extra_unit_price_ksh');
            if (Schema::hasColumn('subscription_packages', 'included_units')) $table->dropColumn('included_units');
        });
    }
};
