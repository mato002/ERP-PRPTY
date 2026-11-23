<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('property_workspace_custom_field_values')) {
            return;
        }

        Schema::create('property_workspace_custom_field_values', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('agent_user_id')->index();
            $table->string('module', 48);
            $table->string('record_type', 100);
            $table->unsignedBigInteger('record_id');
            $table->string('field_key', 100);
            $table->string('field_label', 120);
            $table->string('field_type', 20)->default('text');
            $table->longText('field_value')->nullable();
            $table->timestamps();

            $table->unique(
                ['agent_user_id', 'module', 'record_type', 'record_id', 'field_key'],
                'property_custom_fields_record_key_unique'
            );
            $table->index(['agent_user_id', 'module', 'record_type', 'record_id'], 'property_custom_fields_record_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_workspace_custom_field_values');
    }
};
