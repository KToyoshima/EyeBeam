<?php

namespace EyeBeam\CodeChanges;

use EyeBeam\Drafts\FieldType;
use EyeBeam\Drafts\Plan\NewColumn;

/**
 * Writes the PHP code of model factories.
 */
class FactoryCode
{
    /**
     * @return string A factory without any values yet.
     */
    public function write(string $factoryClass, string $modelClass): string
    {
        $factoryName = class_basename($factoryClass);
        $modelName = class_basename($modelClass);
        $namespace = substr($factoryClass, 0, -strlen($factoryName) - 1);

        return <<<PHP
<?php

namespace {$namespace};

use {$modelClass};
use Illuminate\\Database\\Eloquent\\Factories\\Factory;

/**
 * @extends Factory<{$modelName}>
 */
class {$factoryName} extends Factory
{
    protected \$model = {$modelName}::class;

    public function definition(): array
    {
        return [
        ];
    }
}

PHP;
    }

    /**
     * The code that makes a sample value for a new field.
     */
    public function sampleValue(NewColumn $column): string
    {
        $words = explode('_', strtolower($column->name));
        $sampleMethod = match (FieldType::from($column->columnMethod)) {
            FieldType::ShortText => match (true) {
                in_array('email', $words, true) => 'safeEmail()',
                in_array('phone', $words, true) => 'phoneNumber()',
                in_array('url', $words, true) => 'url()',
                default => 'words(3, true)',
            },
            FieldType::LongText => 'paragraph()',
            FieldType::WholeNumber, FieldType::LargeWholeNumber => 'numberBetween(1, 1000)',
            FieldType::DecimalNumber => 'randomFloat(2, 1, 1000)',
            FieldType::YesOrNo => 'boolean()',
            FieldType::Date => 'date()',
            FieldType::DateAndTime => 'dateTime()',
            FieldType::Json => 'words()',
        };

        return ($column->isUnique ? 'fake()->unique()->' : 'fake()->').$sampleMethod;
    }
}
