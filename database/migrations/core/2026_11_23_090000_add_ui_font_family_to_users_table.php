<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'ui_font_family')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('ui_font_family', 32)->default('roboto_condensed');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'ui_font_family')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('ui_font_family');
        });
    }
};
