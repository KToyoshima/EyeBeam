<?php

namespace EyeBeam\Simulation;

/**
 * Describes what a scenario may contain. Whether its models and relationships
 * exist is only known when it runs.
 */
class ScenarioRules
{
    public const int MOST_RECORDS_PER_FIELD = 50;

    /**
     * @param  string  $scenarioKey  Where the scenario is in the checked data, such as "scenarios.*.".
     * @return array<string, list<string>>
     */
    public static function forScenarioAt(string $scenarioKey): array
    {
        $recordCount = ['integer', 'min:1', 'max:'.self::MOST_RECORDS_PER_FIELD];
        $stepKey = "{$scenarioKey}steps.*.";
        $expectationKey = "{$stepKey}expectations.*.";

        return [
            "{$scenarioKey}id" => ['required', 'string', 'max:100'],
            "{$scenarioKey}name" => ['required', 'string', 'max:100'],
            "{$scenarioKey}steps" => ['present', 'list', 'max:50'],
            "{$stepKey}id" => ['required', 'string', 'max:100'],
            "{$stepKey}action" => ['required', 'in:create,attach,load,delete'],
            "{$stepKey}modelClass" => ['required', 'string', 'max:500'],
            "{$stepKey}count" => ["required_if:{$stepKey}action,create,attach", ...$recordCount],
            "{$stepKey}relatedRecords" => ['list', 'max:20'],
            "{$stepKey}relatedRecords.*.relationshipName" => ['required', 'string', 'max:200'],
            "{$stepKey}relatedRecords.*.count" => ['required', ...$recordCount],
            "{$stepKey}relationshipName" => ["required_if:{$stepKey}action,attach", 'string', 'max:200'],
            "{$stepKey}relationshipPaths" => ["required_if:{$stepKey}action,load", 'list', 'max:20'],
            "{$stepKey}relationshipPaths.*" => ['string', 'max:500'],
            "{$stepKey}howMany" => ["required_if:{$stepKey}action,delete", 'in:first,all'],
            "{$stepKey}expectations" => ['present', 'list', 'max:20'],
            "{$expectationKey}kind" => ['required', 'in:row-count,related-count,no-records-left-behind,is-refused'],
            "{$expectationKey}connectionName" => ["required_if:{$expectationKey}kind,row-count", 'string', 'max:200'],
            "{$expectationKey}tableName" => ["required_if:{$expectationKey}kind,row-count", 'string', 'max:200'],
            "{$expectationKey}modelClass" => ["required_if:{$expectationKey}kind,related-count", 'string', 'max:500'],
            "{$expectationKey}relationshipName" => ["required_if:{$expectationKey}kind,related-count", 'string', 'max:200'],
            "{$expectationKey}count" => ["required_if:{$expectationKey}kind,row-count,related-count", 'integer', 'min:0', 'max:1000000'],
        ];
    }
}
