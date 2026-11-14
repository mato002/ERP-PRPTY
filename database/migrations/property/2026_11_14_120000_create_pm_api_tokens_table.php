<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_api_tokens')) {
            return;
        }

        Schema::create('pm_api_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('agent_user_id')->index();
            $table->string('name', 100);
            $table->string('token_hash', 64)->unique();
            $table->string('token_prefix', 20);
            $table->json('abilities');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['agent_user_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_api_tokens');
    }
};
