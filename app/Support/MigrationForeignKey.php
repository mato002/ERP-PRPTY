<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;

/**
 * Builds migration foreign-key columns using the referenced table's actual ID
 * type. This keeps new tables compatible with older installations whose IDs
 * may predate Laravel's current unsigned BIGINT defaults.
 */
final class MigrationForeignKey
{
    public static function idColumn(
        Blueprint $blueprint,
        string $column,
        string $referencedTable,
        bool $nullable = false,
        ?string $after = null,
    ): ColumnDefinition {
        $driver = Schema::getConnection()->getDriverName();
        $isMysql = in_array($driver, ['mysql', 'mariadb'], true);
        $type = Schema::hasTable($referencedTable) && Schema::hasColumn($referencedTable, 'id')
            ? strtolower(Schema::getColumnType($referencedTable, 'id', true))
            : 'bigint unsigned';

        if (! $isMysql) {
            $definition = $blueprint->foreignId($column);
        } else {
            $unsigned = str_contains($type, 'unsigned');
            $definition = match (true) {
                str_contains($type, 'bigint') => $blueprint->bigInteger($column, false, $unsigned),
                str_contains($type, 'mediumint') => $blueprint->mediumInteger($column, false, $unsigned),
                str_contains($type, 'smallint') => $blueprint->smallInteger($column, false, $unsigned),
                str_contains($type, 'tinyint') => $blueprint->tinyInteger($column, false, $unsigned),
                default => $blueprint->integer($column, false, $unsigned),
            };
        }

        if ($nullable) {
            $definition->nullable();
        }
        if ($after !== null) {
            $definition->after($after);
        }

        return $definition;
    }

    public static function constrain(
        Blueprint $blueprint,
        string $column,
        string $referencedTable,
        string $constraintName,
        string $onDelete = 'cascade',
    ): void {
        $foreign = $blueprint->foreign($column, $constraintName)
            ->references('id')
            ->on($referencedTable);

        match ($onDelete) {
            'set null' => $foreign->nullOnDelete(),
            'restrict' => $foreign->restrictOnDelete(),
            default => $foreign->cascadeOnDelete(),
        };
    }
}
