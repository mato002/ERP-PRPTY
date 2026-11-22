<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_maintenance_job_files')) return;

        Schema::create('pm_maintenance_job_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pm_maintenance_job_id')->constrained('pm_maintenance_jobs')->cascadeOnDelete();
            $table->string('role', 32)->default('vendor_receipt');
            $table->string('disk', 32)->default('local');
            $table->string('path', 500);
            $table->string('original_name', 180);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['pm_maintenance_job_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_maintenance_job_files');
    }
};
