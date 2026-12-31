<?php

namespace EyeBeam\Simulation;

use EyeBeam\Scanning\Results\ScannedColumn;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Makes a value that fits a column, from the column's name and type.
 */
class SampleValueMaker
{
    private int $numberOfValuesMade = 0;

    /**
     * @param  string|null  $cast  How the model converts the column, such as "array" or the name of an enum.
     */
    public function makeValue(ScannedColumn $column, ?string $cast = null): mixed
    {
        $valueNumber = ++$this->numberOfValuesMade;
        $columnType = strtolower($column->type);
        $typeName = strtok($columnType, '( ');

        if ($cast !== null) {
            if (enum_exists($cast)) {
                /** @var class-string<UnitEnum> $cast */
                return $cast::cases()[0];
            }

            if (in_array(strtok($cast, ':'), ['array', 'json', 'object', 'collection', 'encrypted'], true)) {
                return $cast === 'encrypted' ? "Sample {$valueNumber}" : [];
            }
        }

        return match (true) {
            $columnType === 'tinyint(1)', str_starts_with($typeName, 'bool') => true,
            $typeName === 'tinyint' => $valueNumber % 100 + 1,
            str_contains($typeName, 'int') => $valueNumber,
            $typeName === 'year' => (int) date('Y'),
            in_array($typeName, ['decimal', 'numeric', 'float', 'double', 'real'], true) => $valueNumber % 9 + 0.5,
            $typeName === 'date' => date('Y-m-d'),
            $typeName === 'time' => date('H:i:s'),
            in_array($typeName, ['datetime', 'timestamp'], true) => date('Y-m-d H:i:s'),
            in_array($typeName, ['enum', 'set'], true) => $this->firstAllowedValue($column->type),
            str_starts_with($typeName, 'json') => '{}',
            $typeName === 'uuid', $columnType === 'char(36)' => (string) Str::uuid(),
            $columnType === 'char(26)' => (string) Str::ulid(),
            default => $this->makeText($column, $valueNumber),
        };
    }

    private function firstAllowedValue(string $columnType): string
    {
        preg_match("/'((?:[^']|'')*)'/", $columnType, $matches);

        return str_replace("''", "'", $matches[1] ?? '');
    }

    private function makeText(ScannedColumn $column, int $valueNumber): string
    {
        $text = match (true) {
            str_contains($column->name, 'email') => "person{$valueNumber}@example.com",
            preg_match('/(^|_)(url|link|website)$/', $column->name) === 1 => "https://example.com/{$valueNumber}",
            str_contains($column->name, 'slug') => "sample-{$valueNumber}",
            default => Str::headline($column->name)." {$valueNumber}",
        };

        preg_match('/\((\d+)\)/', $column->type, $matches);
        $longestText = (int) ($matches[1] ?? 255);

        // The number at the end keeps short values different from each other.
        return strlen($text) <= $longestText ? $text : substr($text, -$longestText);
    }
}
