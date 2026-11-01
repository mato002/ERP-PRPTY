<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pm_conversations', function (Blueprint $table) {
            $table->string('contact_type', 32)->default('tenant')->after('pm_tenant_id');
            $table->unsignedBigInteger('contact_id')->nullable()->after('contact_type');
            $table->string('contact_name')->nullable()->after('contact_id');
            $table->string('contact_address')->nullable()->after('contact_name');
            $table->timestamp('last_inbound_at')->nullable()->after('last_message_at');
            $table->timestamp('first_response_at')->nullable()->after('last_inbound_at');
            $table->index(['contact_type', 'contact_id']);
            $table->index(['status', 'last_inbound_at']);
        });

        DB::table('pm_conversations')->whereNotNull('pm_tenant_id')->update([
            'contact_type' => 'tenant',
            'contact_id' => DB::raw('pm_tenant_id'),
        ]);

        Schema::create('pm_portal_announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('property_id')->nullable()->constrained('properties')->cascadeOnDelete();
            $table->string('audience', 32)->default('all_portal_users');
            $table->string('title', 180);
            $table->longText('body');
            $table->string('severity', 16)->default('info');
            $table->boolean('requires_acknowledgement')->default(false);
            $table->string('status', 16)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'audience', 'published_at']);
            $table->index(['workspace_agent_id', 'status', 'published_at'], 'pm_announcement_workspace_publish_idx');
            $table->index(['property_id', 'expires_at']);
        });

        Schema::create('pm_portal_announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained('pm_portal_announcements')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
            $table->unique(['announcement_id', 'user_id'], 'pm_announcement_user_unique');
            $table->index(['user_id', 'acknowledged_at']);
        });

        Schema::create('pm_communication_automation_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('trigger_key', 48);
            $table->string('audience', 24)->default('tenant');
            $table->string('channel', 24)->default('email');
            $table->unsignedSmallInteger('days_offset')->default(0);
            $table->foreignId('template_id')->nullable()->constrained('pm_message_templates')->nullOnDelete();
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
            $table->index(['is_active', 'trigger_key']);
        });

        Schema::create('pm_communication_automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('pm_communication_automation_rules')->cascadeOnDelete();
            $table->string('subject_type', 32);
            $table->unsignedBigInteger('subject_id');
            $table->string('occurrence_key', 100);
            $table->foreignId('message_id')->nullable()->constrained('pm_messages')->nullOnDelete();
            $table->string('status', 24)->default('queued');
            $table->text('error')->nullable();
            $table->timestamps();
            $table->unique(['rule_id', 'subject_type', 'subject_id', 'occurrence_key'], 'pm_communication_rule_run_unique');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_communication_automation_runs');
        Schema::dropIfExists('pm_communication_automation_rules');
        Schema::dropIfExists('pm_portal_announcement_reads');
        Schema::dropIfExists('pm_portal_announcements');
        Schema::table('pm_conversations', function (Blueprint $table) {
            $table->dropIndex(['contact_type', 'contact_id']);
            $table->dropIndex(['status', 'last_inbound_at']);
            $table->dropColumn(['contact_type', 'contact_id', 'contact_name', 'contact_address', 'last_inbound_at', 'first_response_at']);
        });
    }
};
