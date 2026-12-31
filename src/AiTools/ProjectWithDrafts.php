<?php

namespace EyeBeam\AiTools;

use EyeBeam\Drafts\DraftFile;
use EyeBeam\Scanning\ProjectScanner;
use EyeBeam\Scanning\Results\ScanResult;

/**
 * Finds the models and tables that an AI tool names, both those in the code and
 * those that are only drafted.
 */
class ProjectWithDrafts
{
    private ?ScanResult $scanResult = null;

    public function __construct(
        private readonly ProjectScanner $projectScanner,
        private readonly DraftFile $draftFile,
    ) {}

    public function scanResult(): ScanResult
    {
        return $this->scanResult ??= $this->projectScanner->scan();
    }

    /**
     * @param  string  $modelName  With or without its namespace.
     *
     * @throws ToolProblem
     */
    public function findModelClass(string $modelName): string
    {
        $modelName = ltrim($modelName, '\\');
        $modelClasses = [
            ...array_column($this->scanResult()->models, 'modelClass'),
            ...array_column($this->draftFile->read()['models'], 'modelClass'),
        ];
        $matches = array_values(array_filter(
            $modelClasses,
            fn (string $modelClass): bool => $modelClass === $modelName || class_basename($modelClass) === $modelName,
        ));

        return match (true) {
            in_array($modelName, $matches, true) => $modelName,
            count($matches) === 1 => $matches[0],
            $matches === [] => throw new ToolProblem("There is no model called {$modelName}. The models are: ".implode(', ', $modelClasses).'.'),
            default => throw new ToolProblem("More than one model is called {$modelName}. Use the full name: ".implode(', ', $matches).'.'),
        };
    }

    /**
     * New models go where most models of the project are.
     */
    public function usualModelNamespace(): string
    {
        $numberOfModelsByNamespace = array_count_values(array_map(
            fn (string $modelClass): string => substr($modelClass, 0, (int) strrpos($modelClass, '\\')),
            array_column($this->scanResult()->models, 'modelClass'),
        ));
        arsort($numberOfModelsByNamespace);

        return array_key_first($numberOfModelsByNamespace) ?: 'App\\Models';
    }

    /**
     * @return string The connection of the table.
     *
     * @throws ToolProblem
     */
    public function findConnectionOfTable(string $tableName, ?string $connectionName): string
    {
        $connectionNames = [];

        foreach ($this->scanResult()->tables as $table) {
            if ($table->name === $tableName && ($connectionName ?? $table->connectionName) === $table->connectionName) {
                $connectionNames[] = $table->connectionName;
            }
        }

        return match (count($connectionNames)) {
            1 => $connectionNames[0],
            0 => throw new ToolProblem("The database has no table called {$tableName}."),
            default => throw new ToolProblem("More than one database has a table called {$tableName}. Add a connectionName: ".implode(', ', $connectionNames).'.'),
        };
    }
}
