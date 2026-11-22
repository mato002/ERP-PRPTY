<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ops_health_alerts')) {
            return;
        }

        Schema::create('ops_health_alerts', function (Blueprint $table): void {
            $table->id();
            $table->string('alert_key', 120)->unique();
            $table->string('status', 24)->default('active');
            $table->unsignedInteger('occurrences')->default(0);
            $table->json('details')->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_notified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ops_health_alerts');
    }
};
