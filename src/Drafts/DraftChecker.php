<?php

namespace EyeBeam\Drafts;

use Illuminate\Database\Eloquent\Model;
use PhpToken;

/**
 * Compares drafts with the project and with each other, and explains what does
 * not fit.
 */
class DraftChecker
{
    private const array COLUMNS_OF_EVERY_NEW_TABLE = ['id', 'created_at', 'updated_at'];

    private const array NAMES_THAT_PHP_RESERVES = [
        'bool', 'false', 'float', 'int', 'iterable', 'mixed', 'model', 'never', 'null', 'object', 'parent', 'self', 'static', 'string', 'true', 'void',
    ];

    /** @var list<DraftProblem> */
    private array $problems = [];

    private DraftedProject $project;

    /**
     * @param  list<string>  $skippedTables
     */
    public function __construct(private readonly array $skippedTables) {}

    /**
     * @return list<DraftProblem>
     */
    public function findProblems(DraftedProject $project): array
    {
        $this->project = $project;
        $this->problems = [];

        $this->checkModels();
        $this->checkFields();
        $this->checkRelationships();

        return $this->problems;
    }

    private function report(string $draftId, string $explanation, bool $isBlocking = true): void
    {
        $this->problems[] = new DraftProblem($draftId, $explanation, $isBlocking);
    }

    private function checkModels(): void
    {
        $usedModelClasses = [];
        $usedTableNames = [];

        foreach ($this->project->drafts->models as $draftedModel) {
            $modelClass = $draftedModel['modelClass'];
            $modelName = class_basename($modelClass);
            $tableId = strtolower("{$draftedModel['connectionName']}:{$draftedModel['tableName']}");

            if ($this->isReservedByPhp($modelName)) {
                $this->report($draftedModel['id'], "A model cannot be called {$modelName}, because PHP uses that word itself.");
            } elseif (class_exists($modelClass) || isset($usedModelClasses[strtolower($modelClass)])) {
                $this->report($draftedModel['id'], "There is already a class called {$modelClass}.");
            }

            if ($this->project->findExistingTable($draftedModel['connectionName'], $draftedModel['tableName']) !== null
                || in_array($draftedModel['tableName'], $this->skippedTables, true)
                || isset($usedTableNames[$tableId])) {
                $this->report($draftedModel['id'], "There is already a table called {$draftedModel['tableName']}.");
            }

            $usedModelClasses[strtolower($modelClass)] = true;
            $usedTableNames[$tableId] = true;
        }
    }

    private function isReservedByPhp(string $name): bool
    {
        return in_array(strtolower($name), self::NAMES_THAT_PHP_RESERVES, true)
            || ! PhpToken::tokenize("<?php {$name}")[1]->is(T_STRING);
    }

    private function checkFields(): void
    {
        foreach ($this->project->drafts->models as $draftedModel) {
            $this->checkFieldsOf($draftedModel, self::COLUMNS_OF_EVERY_NEW_TABLE, tableHasRows: false);
        }

        $changedTableIds = [];

        foreach ($this->project->drafts->tableChanges as $tableChange) {
            $table = $this->project->findExistingTable($tableChange['connectionName'], $tableChange['tableName']);
            $tableId = "{$tableChange['connectionName']}:{$tableChange['tableName']}";

            if ($table === null) {
                $this->report($tableChange['id'], "The table {$tableChange['tableName']} does not exist.");
            } elseif (isset($changedTableIds[$tableId])) {
                $this->report($tableChange['id'], "There is more than one draft that adds fields to {$tableChange['tableName']}.");
            } else {
                $this->checkFieldsOf($tableChange, array_column($table->columns, 'name'), tableHasRows: true);
            }

            $changedTableIds[$tableId] = true;
        }
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  list<string>  $existingColumnNames
     */
    private function checkFieldsOf(array $draft, array $existingColumnNames, bool $tableHasRows): void
    {
        $usedNames = array_map(strtolower(...), $existingColumnNames);

        foreach ($draft['fields'] as $field) {
            $fieldName = $field['name'];
            $fieldType = FieldType::from($field['type']);
            $defaultValue = $field['defaultValue'];

            if (in_array(strtolower($fieldName), $usedNames, true)) {
                $this->report($draft['id'], "{$draft['tableName']} already has a field called {$fieldName}.");
            }

            if ($defaultValue !== null && ! $fieldType->canHaveDefault()) {
                $this->report($draft['id'], "{$fieldName} cannot have a default, because the database does not allow it for this type.");
            } elseif ($defaultValue !== null && ! $fieldType->acceptsDefault($defaultValue)) {
                $this->report($draft['id'], "The default of {$fieldName} has to be {$fieldType->describeDefault()}.");
            }

            if ($field['isUnique'] && ! $fieldType->canBeUnique()) {
                $this->report($draft['id'], "{$fieldName} cannot be unique, because the database does not allow it for this type.");
            }

            if ($tableHasRows && ! $field['canBeEmpty'] && $defaultValue === null) {
                $this->report($draft['id'], "Rows that {$draft['tableName']} already has will have no value for {$fieldName}. Give it a default, or let it be empty.", isBlocking: false);
            }

            $usedNames[] = strtolower($fieldName);
        }
    }

    private function checkRelationships(): void
    {
        $usedMethodNames = [];
        $usedKeyColumns = [];
        $usedPivotTables = [];

        foreach ($this->project->drafts->relationships as $relationship) {
            $canCheckTables = true;

            foreach (array_unique([$relationship->modelClass, $relationship->relatedModelClass]) as $modelClass) {
                if ($this->project->findTableOfModel($modelClass) === null) {
                    $this->report($relationship->id, "There is no model {$modelClass}.");
                    $canCheckTables = false;
                } elseif ($this->project->findPrimaryKey($modelClass) === null) {
                    $this->report($relationship->id, 'The table of '.class_basename($modelClass).' does not exist or has no single primary key, so nothing can point at it.');
                    $canCheckTables = false;
                }
            }

            $this->checkMethodName($relationship, $relationship->modelClass, $relationship->relationshipName, $usedMethodNames);

            if ($relationship->inverseName !== null) {
                $this->checkMethodName($relationship, $relationship->relatedModelClass, $relationship->inverseName, $usedMethodNames);
            }

            if (! $canCheckTables) {
                continue;
            }

            if ($this->project->findTableOfModel($relationship->modelClass)['connectionName']
                !== $this->project->findTableOfModel($relationship->relatedModelClass)['connectionName']) {
                $this->report($relationship->id, 'These two models use different database connections, and a foreign key cannot cross them.');
            } elseif ($relationship->usesPivotTable()) {
                $this->checkPivotTable($relationship, $usedPivotTables);
            } else {
                $this->checkKeyColumn($relationship, $usedKeyColumns);
            }
        }
    }

    /**
     * @param  array<string, true>  $usedMethodNames
     */
    private function checkMethodName(DraftedRelationship $relationship, string $modelClass, string $methodName, array &$usedMethodNames): void
    {
        $modelName = class_basename($modelClass);
        $methodId = strtolower("{$modelClass}::{$methodName}");

        if (method_exists(class_exists($modelClass) ? $modelClass : Model::class, $methodName) || isset($usedMethodNames[$methodId])) {
            $this->report($relationship->id, "{$modelName} already has a method called {$methodName}().");
        } elseif (in_array($methodName, $this->listColumnNames($modelClass), true)) {
            $this->report($relationship->id, "{$modelName} already has a field called {$methodName}, so a relationship cannot have that name.");
        }

        $usedMethodNames[$methodId] = true;
    }

    /**
     * @return list<string>
     */
    private function listColumnNames(string $modelClass): array
    {
        $tableOfModel = $this->project->findTableOfModel($modelClass);

        if ($tableOfModel === null) {
            return [];
        }

        $existingTable = $this->project->findExistingTable($tableOfModel['connectionName'], $tableOfModel['tableName']);

        return [
            ...($existingTable === null ? self::COLUMNS_OF_EVERY_NEW_TABLE : array_column($existingTable->columns, 'name')),
            ...$this->listDraftedFieldNames($tableOfModel['connectionName'], $tableOfModel['tableName']),
        ];
    }

    /**
     * @return list<string>
     */
    private function listDraftedFieldNames(string $connectionName, string $tableName): array
    {
        $fieldNames = [];

        foreach ([...$this->project->drafts->models, ...$this->project->drafts->tableChanges] as $draft) {
            if ($draft['connectionName'] === $connectionName && $draft['tableName'] === $tableName) {
                array_push($fieldNames, ...array_column($draft['fields'], 'name'));
            }
        }

        return $fieldNames;
    }

    /**
     * @param  array<string, true>  $usedKeyColumns
     */
    private function checkKeyColumn(DraftedRelationship $relationship, array &$usedKeyColumns): void
    {
        ['connectionName' => $connectionName, 'tableName' => $tableName] = $this->project->findTableOfModel($relationship->modelClassWithKey());
        $keyColumnName = $relationship->keyColumnName;
        $columnId = strtolower("{$connectionName}:{$tableName}.{$keyColumnName}");
        $existingTable = $this->project->findExistingTable($connectionName, $tableName);
        $keyColumnExists = $existingTable?->hasColumn($keyColumnName) ?? false;

        if (in_array($keyColumnName, $this->listDraftedFieldNames($connectionName, $tableName), true)
            || ($existingTable === null && in_array($keyColumnName, self::COLUMNS_OF_EVERY_NEW_TABLE, true))
            || isset($usedKeyColumns[$columnId])) {
            $this->report($relationship->id, "{$tableName} already gets a field called {$keyColumnName}. Choose another key, or remove that field.");
        }

        $usedKeyColumns[$columnId] = true;

        if ($keyColumnExists) {
            $this->report($relationship->id, "This uses the field {$tableName}.{$keyColumnName}, which already exists. EyeBeam will not change it.", isBlocking: false);

            return;
        }

        if ($relationship->whenDeleted === 'set-empty' && ! $relationship->keyCanBeEmpty) {
            $this->report($relationship->id, "{$keyColumnName} has to be allowed to be empty before it can be emptied on delete.");
        }

        if ($existingTable !== null && ! $relationship->keyCanBeEmpty) {
            $this->report($relationship->id, "Rows that {$tableName} already has will have no value for {$keyColumnName}, so this only works while the table has no rows. Let the key be empty to avoid that.", isBlocking: false);
        }
    }

    /**
     * @param  array<string, true>  $usedPivotTables
     */
    private function checkPivotTable(DraftedRelationship $relationship, array &$usedPivotTables): void
    {
        $connectionName = $this->project->findTableOfModel($relationship->modelClass)['connectionName'];
        $pivotTableName = $relationship->pivotTableName;
        $pivotTable = $this->project->findExistingTable($connectionName, $pivotTableName);
        $isDraftedTable = false;

        foreach ($this->project->drafts->models as $draftedModel) {
            $isDraftedTable = $isDraftedTable || ($draftedModel['connectionName'] === $connectionName && $draftedModel['tableName'] === $pivotTableName);
        }

        if ($relationship->keyColumnName === $relationship->relatedKeyColumnName) {
            $this->report($relationship->id, 'The two keys in the pivot table need different names.');
        }

        if ($isDraftedTable
            || isset($usedPivotTables[strtolower($pivotTableName)])
            || in_array($pivotTableName, $this->skippedTables, true)) {
            $this->report($relationship->id, "The table {$pivotTableName} is already used for something else.");
        }

        $usedPivotTables[strtolower($pivotTableName)] = true;

        if ($pivotTable === null) {
            return;
        }

        foreach ([$relationship->keyColumnName, $relationship->relatedKeyColumnName] as $keyColumnName) {
            if (! $pivotTable->hasColumn($keyColumnName)) {
                $this->report($relationship->id, "The table {$pivotTableName} already exists, but it has no field {$keyColumnName}.");
            }
        }
    }
}
