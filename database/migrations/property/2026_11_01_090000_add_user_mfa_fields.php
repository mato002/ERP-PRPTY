<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'mfa_secret')) {
                $table->text('mfa_secret')->nullable();
            }
            if (! Schema::hasColumn('users', 'mfa_enabled_at')) {
                $table->timestamp('mfa_enabled_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'mfa_recovery_codes')) {
                $table->json('mfa_recovery_codes')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $columns = array_values(array_filter([
                Schema::hasColumn('users', 'mfa_secret') ? 'mfa_secret' : null,
                Schema::hasColumn('users', 'mfa_enabled_at') ? 'mfa_enabled_at' : null,
                Schema::hasColumn('users', 'mfa_recovery_codes') ? 'mfa_recovery_codes' : null,
            ]));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
