<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
        $hasUserIdReference = Schema::hasTable('users') && Schema::hasColumn('users', 'id');
        $userIdDefinition = $isMysql && $hasUserIdReference
            ? strtolower(Schema::getColumnType('users', 'id', true))
            : 'bigint unsigned';
        $userIdIsBig = str_contains($userIdDefinition, 'bigint');
        $userIdIsUnsigned = str_contains($userIdDefinition, 'unsigned');
        $addUserId = static function (Blueprint $table, string $column, bool $nullable = false) use ($isMysql, $userIdIsBig, $userIdIsUnsigned): void {
            $definition = $isMysql
                ? ($userIdIsBig ? $table->bigInteger($column, false, $userIdIsUnsigned) : $table->integer($column, false, $userIdIsUnsigned))
                : $table->foreignId($column);

            if ($nullable) {
                $definition->nullable();
            }
        };

        Schema::create('report_exports', function (Blueprint $table) use ($isMysql, $hasUserIdReference, $addUserId): void {
            if ($isMysql) {
                $table->engine = 'InnoDB';
            }

            $table->id();
            $addUserId($table, 'user_id');
            if ($hasUserIdReference) {
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            }
            $table->string('title');
            $table->string('format', 12);
            $table->json('filters')->nullable();
            $table->string('status', 20)->default('queued')->index();
            $table->string('disk', 30)->default('local');
            $table->string('path')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            // Export workers populate this when they enqueue a file. Keep the
            // schema migration valid on MySQL, which rejects a NOT NULL
            // timestamp without a default on strict installations.
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('report_export_audits', function (Blueprint $table) use ($isMysql, $hasUserIdReference, $addUserId): void {
            if ($isMysql) {
                $table->engine = 'InnoDB';
            }

            $table->id();
            $table->foreignId('report_export_id')->nullable()->constrained('report_exports')->nullOnDelete();
            $addUserId($table, 'user_id', nullable: true);
            if ($hasUserIdReference) {
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            }
            $table->string('action', 40);
            $table->string('ip_address', 45)->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_export_audits');
        Schema::dropIfExists('report_exports');
    }
};
