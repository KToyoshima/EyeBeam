<?php

namespace EyeBeam\Drafts;

/**
 * Writes the PHP code of a drafted model.
 */
class DraftedModelCode
{
    /**
     * @param  array<string, mixed>  $draftedModel  Its names have passed the DraftRules, so they are safe to put in code.
     */
    public function write(array $draftedModel): string
    {
        $modelName = class_basename($draftedModel['modelClass']);
        $namespace = substr($draftedModel['modelClass'], 0, -strlen($modelName) - 1);
        $fillableNames = implode(', ', array_map(
            fn (array $field): string => "'{$field['name']}'",
            $draftedModel['fields'],
        ));
        $castLines = '';

        foreach ($draftedModel['fields'] as $field) {
            $cast = FieldType::from($field['type'])->cast();

            if ($cast !== null) {
                $castLines .= "            '{$field['name']}' => '{$cast}',\n";
            }
        }

        $castsMethod = $castLines === '' ? '' : <<<PHP


    protected function casts(): array
    {
        return [
{$castLines}        ];
    }
PHP;

        return <<<PHP
<?php

namespace {$namespace};

use Illuminate\\Database\\Eloquent\\Model;

class {$modelName} extends Model
{
    protected \$table = '{$draftedModel['tableName']}';

    protected \$fillable = [{$fillableNames}];{$castsMethod}
}

PHP;
    }
}
