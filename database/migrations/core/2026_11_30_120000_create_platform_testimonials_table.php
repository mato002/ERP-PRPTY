<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_testimonials', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('role', 160)->nullable();
            $table->string('company', 160)->nullable();
            $table->unsignedInteger('portfolio_units')->nullable();
            $table->text('quote');
            $table->string('email', 255)->nullable();
            $table->boolean('consent_to_publish')->default(false);
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_testimonials');
    }
};
