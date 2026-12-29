<?php

namespace EyeBeam\Commands;

use EyeBeam\Scanning\ProjectScanner;
use EyeBeam\Scanning\Results\ScannedModel;
use EyeBeam\Scanning\Results\ScannedRelationship;
use EyeBeam\Scanning\Results\ScannedTable;
use EyeBeam\Scanning\Results\ScanProblem;
use EyeBeam\Scanning\Results\ScanResult;
use Illuminate\Console\Command;

class ScanProjectCommand extends Command
{
    protected $signature = 'eyebeam:scan {--json : Print the full result as JSON}';

    protected $description = 'List the models, tables and relationships of this project';

    public function handle(ProjectScanner $projectScanner): int
    {
        $scanResult = $projectScanner->scan();

        if ($this->option('json')) {
            $this->output->writeln(json_encode($scanResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } else {
            $this->printModels($scanResult);
            $this->printTables($scanResult);
            $this->printRelationships($scanResult);
            $this->printProblems($scanResult);
        }

        return $scanResult->isIncomplete() ? self::FAILURE : self::SUCCESS;
    }

    private function printModels(ScanResult $scanResult): void
    {
        $this->components->info(count($scanResult->models).' models');

        $this->table(['Model', 'Table', 'Relationships'], array_map(fn (ScannedModel $model): array => [
            $model->modelClass,
            $model->tableName,
            count($model->relationships),
        ], $scanResult->models));
    }

    private function printTables(ScanResult $scanResult): void
    {
        $this->components->info(count($scanResult->tables).' tables');

        $this->table(['Table', 'Connection', 'Columns', 'Foreign keys'], array_map(fn (ScannedTable $table): array => [
            $table->name,
            $table->connectionName,
            count($table->columns),
            count($table->foreignKeys),
        ], $scanResult->tables));
    }

    private function printRelationships(ScanResult $scanResult): void
    {
        $relationshipRows = [];

        foreach ($scanResult->models as $model) {
            foreach ($model->relationships as $relationship) {
                $relationshipRows[] = [
                    class_basename($model->modelClass).'::'.$relationship->methodName.'()',
                    $relationship->type,
                    $relationship->relatedModelClass === null ? 'any model' : class_basename($relationship->relatedModelClass),
                    $this->describeColumns($relationship),
                ];
            }
        }

        $this->components->info(count($relationshipRows).' relationships');
        $this->table(['Relationship', 'Type', 'Related model', 'Columns'], $relationshipRows);
    }

    private function describeColumns(ScannedRelationship $relationship): string
    {
        $descriptions = [];

        foreach ($relationship->columnLinks as $columnLink) {
            $descriptions[] = "{$columnLink->keyColumn->describe()} -> {$columnLink->referencedColumn->describe()}";
        }

        if ($relationship->modelKeyColumn !== null) {
            $descriptions[] = $relationship->modelKeyColumn->describe();
        }

        if ($relationship->modelTypeColumn !== null) {
            $descriptions[] = "type in {$relationship->modelTypeColumn->describe()}";
        }

        return implode("\n", $descriptions);
    }

    private function printProblems(ScanResult $scanResult): void
    {
        if ($scanResult->problems === []) {
            $this->components->info('The models and the database match.');

            return;
        }

        $this->components->warn(count($scanResult->problems).' things to look at');
        $this->components->bulletList(array_map(
            fn (ScanProblem $problem): string => $problem->explanation,
            $scanResult->problems,
        ));
    }
}
