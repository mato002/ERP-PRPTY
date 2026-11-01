<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_lease_documents')) {
            return;
        }

        Schema::create('pm_lease_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pm_lease_id')->constrained('pm_leases')->cascadeOnDelete();
            $table->string('file_name', 255);
            $table->string('disk', 32)->default('local');
            $table->string('path', 500);
            $table->string('mime_type', 160)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['pm_lease_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_lease_documents');
    }
};
