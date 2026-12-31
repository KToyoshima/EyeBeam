<?php

namespace EyeBeam\CodeChanges;

use EyeBeam\Drafts\Plan\NewColumn;
use EyeBeam\Drafts\Plan\NewTable;

/**
 * Writes the PHP code of migrations.
 */
class MigrationCode
{
    private const array DELETE_RULES = [
        'cascade' => 'cascadeOnDelete',
        'restrict' => 'restrictOnDelete',
        'set-empty' => 'nullOnDelete',
    ];

    /** These methods of a migration can define the foreign key on the same line. */
    private const array METHODS_FOR_KEYS = ['foreignId', 'foreignUuid', 'foreignUlid'];

    /**
     * @param  list<NewColumn>  $columns
     * @param  string|null  $connectionName  Null for the default connection.
     */
    public function createTable(NewTable $table, array $columns, ?string $connectionName): string
    {
        $schema = $this->schema($connectionName);
        $tableName = $this->text($table->name);
        $lines = $table->isPivotTable ? [] : ['$table->id();'];

        foreach ($columns as $column) {
            array_push($lines, ...$this->defineColumn($column));
        }

        $lines[] = $table->isPivotTable
            ? '$table->primary(['.implode(', ', array_map(fn (NewColumn $column): string => $this->text($column->name), $columns)).']);'
            : '$table->timestamps();';

        return $this->migration(
            $this->blueprint("{$schema}create({$tableName}", $lines),
            "        {$schema}dropIfExists({$tableName});",
        );
    }

    /**
     * @param  list<NewColumn>  $columns
     * @param  string|null  $connectionName  Null for the default connection.
     */
    public function addColumns(string $tableName, array $columns, ?string $connectionName, bool $isSqlite): string
    {
        $openTable = "{$this->schema($connectionName)}table({$this->text($tableName)}";
        $lines = [];
        $linesOfSecondStep = [];
        $linesToRemoveKeys = [];
        $linesToRemoveUniqueRules = [];

        foreach ($columns as $column) {
            $needsSecondStep = $isSqlite && ! $column->canBeEmpty && $column->defaultValue === null;
            array_push($lines, ...$this->defineColumn($column, canBeEmptyForNow: $needsSecondStep));

            if ($needsSecondStep) {
                $linesOfSecondStep[] = $this->columnStart($column).'->nullable(false)->change();';
            }

            if ($column->referencedTableName !== null) {
                $linesToRemoveKeys[] = "\$table->dropForeign([{$this->text($column->name)}]);";
            }

            if ($column->isUnique) {
                $linesToRemoveUniqueRules[] = "\$table->dropUnique([{$this->text($column->name)}]);";
            }
        }

        $upCode = $this->blueprint($openTable, $lines);

        if ($linesOfSecondStep !== []) {
            $upCode .= "\n\n        // SQLite can only add a required column in two steps.\n".$this->blueprint($openTable, $linesOfSecondStep);
        }

        $columnNames = array_map(fn (NewColumn $column): string => $this->text($column->name), $columns);

        return $this->migration($upCode, $this->blueprint($openTable, [
            ...$linesToRemoveKeys,
            ...$linesToRemoveUniqueRules,
            count($columnNames) === 1
                ? "\$table->dropColumn({$columnNames[0]});"
                : '$table->dropColumn(['.implode(', ', $columnNames).']);',
        ]));
    }

    /**
     * @return list<string>
     */
    private function defineColumn(NewColumn $column, bool $canBeEmptyForNow = false): array
    {
        $line = $this->columnStart($column);
        $line .= $column->canBeEmpty || $canBeEmptyForNow ? '->nullable()' : '';
        $line .= $column->defaultValue === null ? '' : '->default('.var_export($column->defaultValue, true).')';
        $line .= $column->isUnique ? '->unique()' : '';

        if ($column->referencedTableName === null) {
            return ["{$line};"];
        }

        $deleteRule = self::DELETE_RULES[$column->whenDeleted];
        $referencedTable = $this->text($column->referencedTableName);
        $referencedColumn = $this->text($column->referencedColumnName);

        if (in_array($column->columnMethod, self::METHODS_FOR_KEYS, true)) {
            $reference = $column->referencedColumnName === 'id' ? $referencedTable : "{$referencedTable}, {$referencedColumn}";

            return ["{$line}->constrained({$reference})->{$deleteRule}();"];
        }

        return [
            "{$line};",
            "\$table->foreign({$this->text($column->name)})->references({$referencedColumn})->on({$referencedTable})->{$deleteRule}();",
        ];
    }

    private function columnStart(NewColumn $column): string
    {
        $arguments = implode(', ', [$this->text($column->name), ...$column->methodArguments]);

        return "\$table->{$column->columnMethod}({$arguments})";
    }

    /**
     * @param  list<string>  $lines
     */
    private function blueprint(string $openTable, array $lines): string
    {
        $indentedLines = implode("\n", array_map(fn (string $line): string => "            {$line}", $lines));

        return "        {$openTable}, function (Blueprint \$table) {\n{$indentedLines}\n        });";
    }

    private function schema(?string $connectionName): string
    {
        return $connectionName === null ? 'Schema::' : "Schema::connection({$this->text($connectionName)})->";
    }

    private function text(string $text): string
    {
        return var_export($text, true);
    }

    private function migration(string $upCode, string $downCode): string
    {
        return <<<PHP
<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
{$upCode}
    }

    public function down(): void
    {
{$downCode}
    }
};

PHP;
    }
}
