<?php

namespace EyeBeam\Simulation;

use EyeBeam\Scanning\Results\ScannedModel;
use EyeBeam\Scanning\Results\ScannedRelationship;
use EyeBeam\Scanning\Results\ScannedTable;
use EyeBeam\Scanning\Results\ScanResult;
use EyeBeam\Scanning\TableLookup;

/**
 * Looks up the models, relationships and tables of the project as they are in
 * the simulation.
 */
class SimulatedProject
{
    private readonly TableLookup $tableLookup;

    public function __construct(public readonly ScanResult $scanResult)
    {
        $this->tableLookup = new TableLookup($scanResult->tables);
    }

    public function findModel(string $modelClass): ScannedModel
    {
        return $this->tryToFindModel($modelClass)
            ?? throw new SimulationProblem("This project has no model {$modelClass}.");
    }

    public function tryToFindModel(string $modelClass): ?ScannedModel
    {
        foreach ($this->scanResult->models as $model) {
            if ($model->modelClass === $modelClass) {
                return $model;
            }
        }

        return null;
    }

    public function findRelationship(string $modelClass, string $relationshipName): ScannedRelationship
    {
        foreach ($this->findModel($modelClass)->relationships as $relationship) {
            if ($relationship->methodName === $relationshipName) {
                return $relationship;
            }
        }

        throw new SimulationProblem('The '.class_basename($modelClass)." model has no relationship {$relationshipName}().");
    }

    public function findTable(string $connectionName, string $tableName): ?ScannedTable
    {
        return $this->tableLookup->find($connectionName, $tableName);
    }

    /**
     * @return class-string|null
     */
    public function findModelClassOfTable(string $connectionName, string $tableName): ?string
    {
        foreach ($this->scanResult->models as $model) {
            if ($model->connectionName === $connectionName && $model->tableName === $tableName) {
                return $model->modelClass;
            }
        }

        return null;
    }
}
