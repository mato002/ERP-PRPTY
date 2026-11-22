<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_message_templates')) return;
        Schema::table('pm_message_templates', function (Blueprint $table): void {
            if (! Schema::hasColumn('pm_message_templates', 'whatsapp_template_name')) $table->string('whatsapp_template_name', 128)->nullable();
            if (! Schema::hasColumn('pm_message_templates', 'whatsapp_language_code')) $table->string('whatsapp_language_code', 16)->default('en');
            if (! Schema::hasColumn('pm_message_templates', 'whatsapp_meta_approved')) $table->boolean('whatsapp_meta_approved')->default(false);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_message_templates')) return;
        Schema::table('pm_message_templates', function (Blueprint $table): void {
            foreach (['whatsapp_meta_approved', 'whatsapp_language_code', 'whatsapp_template_name'] as $column) {
                if (Schema::hasColumn('pm_message_templates', $column)) $table->dropColumn($column);
            }
        });
    }
};
