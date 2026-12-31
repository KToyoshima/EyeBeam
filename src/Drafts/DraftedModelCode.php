<?php

namespace EyeBeam\Drafts;

use Illuminate\Support\Str;

/**
 * Writes the PHP code of a drafted model.
 */
class DraftedModelCode
{
    /**
     * @param  array<string, mixed>  $draftedModel  Its names have passed the DraftRules, so they are safe to put in code.
     * @param  string|null  $factoryClass  Null when the model has no factory.
     */
    public function write(array $draftedModel, string $defaultConnectionName, ?string $factoryClass = null): string
    {
        $modelName = class_basename($draftedModel['modelClass']);
        $namespace = substr($draftedModel['modelClass'], 0, -strlen($modelName) - 1);
        $imports = ['Illuminate\Database\Eloquent\Model'];
        $members = [];

        if ($factoryClass !== null) {
            $factoryName = class_basename($factoryClass);
            $imports = [$factoryClass, 'Illuminate\Database\Eloquent\Factories\HasFactory', ...$imports];
            $members[] = "    /** @use HasFactory<{$factoryName}> */\n    use HasFactory;";
        }

        if ($draftedModel['connectionName'] !== $defaultConnectionName) {
            $members[] = '    protected $connection = '.var_export($draftedModel['connectionName'], true).';';
        }

        // Laravel finds a table with the usual name by itself.
        if ($draftedModel['tableName'] !== Str::snake(Str::pluralStudly($modelName))) {
            $members[] = "    protected \$table = '{$draftedModel['tableName']}';";
        }

        $members[] = '    protected $fillable = ['.implode(', ', array_map(
            fn (array $field): string => "'{$field['name']}'",
            $draftedModel['fields'],
        )).'];';

        $castLines = [];

        foreach ($draftedModel['fields'] as $field) {
            $cast = FieldType::from($field['type'])->cast();

            if ($cast !== null) {
                $castLines[] = "            '{$field['name']}' => '{$cast}',";
            }
        }

        if ($castLines !== []) {
            $members[] = "    protected function casts(): array\n    {\n        return [\n".implode("\n", $castLines)."\n        ];\n    }";
        }

        sort($imports);
        $importLines = implode("\n", array_map(fn (string $className): string => "use {$className};", $imports));
        $memberCode = implode("\n\n", $members);

        return <<<PHP
<?php

namespace {$namespace};

{$importLines}

class {$modelName} extends Model
{
{$memberCode}
}

PHP;
    }
}
