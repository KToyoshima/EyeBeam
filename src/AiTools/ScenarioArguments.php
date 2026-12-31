<?php

namespace EyeBeam\AiTools;

use EyeBeam\Simulation\ScenarioRules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\ArrayType;
use Illuminate\Support\Facades\Validator;

/**
 * Describes the steps of a scenario to an AI tool, and turns its answer into a
 * scenario.
 */
class ScenarioArguments
{
    public function __construct(
        private readonly ProjectWithDrafts $project,
        private readonly DraftEditor $draftEditor,
    ) {}

    public static function schema(JsonSchema $schema): ArrayType
    {
        $count = fn (string $description) => $schema->integer()->min(1)->max(ScenarioRules::MOST_RECORDS_PER_FIELD)->description($description);

        return $schema->array()->description('The steps run in this order, and each one works with the records of the steps before it.')->items($schema->object([
            'action' => $schema->string()->enum(['create', 'attach', 'load', 'delete'])->required(),
            'modelClass' => $schema->string()->description('The model that the step works with, such as "Customer".')->required(),
            'count' => $count('For create: how many records. For attach: how many related records to attach to each record.'),
            'relatedRecords' => $schema->array()->description('For create: records to create through relationships of each new record.')->items($schema->object([
                'relationshipName' => $schema->string()->required(),
                'count' => $count('How many for each new record.')->required(),
            ])),
            'relationshipName' => $schema->string()->description('For attach: a "belongs to many" relationship.'),
            'relationshipPaths' => $schema->array()->items($schema->string())->description('For load: such as ["orders.products"].'),
            'howMany' => $schema->string()->enum(['first', 'all'])->description('For delete.'),
            'expectations' => $schema->array()->description('What has to be true after the step.')->items($schema->object([
                'kind' => $schema->string()->enum(['row-count', 'related-count', 'no-records-left-behind', 'is-refused'])->description('"is-refused" expects that the database refuses the step.')->required(),
                'tableName' => $schema->string()->description('For row-count.'),
                'modelClass' => $schema->string()->description('For related-count.'),
                'relationshipName' => $schema->string()->description('For related-count.'),
                'count' => $schema->integer()->min(0)->description('For row-count and related-count.'),
            ])),
        ]));
    }

    /**
     * @param  mixed  $steps  Not checked yet.
     * @return array<string, mixed>
     */
    public function read(string $scenarioName, mixed $steps): array
    {
        $scenario = ['id' => $this->draftEditor->createId(), 'name' => $scenarioName, 'steps' => is_array($steps) ? $steps : null];

        foreach ($scenario['steps'] ?? [] as $stepPosition => $step) {
            if (! is_array($step) || ! is_string($step['modelClass'] ?? null)) {
                throw new ToolProblem('Every step needs an action and a modelClass.');
            }

            $scenario['steps'][$stepPosition] = [
                'id' => $this->draftEditor->createId(),
                ...(($step['action'] ?? null) === 'create' ? ['count' => 1, 'relatedRecords' => []] : []),
                ...$step,
                'modelClass' => $this->project->findModelClass($step['modelClass']),
                'expectations' => array_map($this->completeExpectation(...), $step['expectations'] ?? []),
            ];
        }

        return Validator::make($scenario, ScenarioRules::forScenarioAt(''))->validate();
    }

    /**
     * @param  array<string, mixed>  $expectation
     * @return array<string, mixed>
     */
    private function completeExpectation(array $expectation): array
    {
        if (is_string($expectation['modelClass'] ?? null)) {
            $expectation['modelClass'] = $this->project->findModelClass($expectation['modelClass']);
        }

        return ['connectionName' => $this->project->scanResult()->defaultConnectionName, ...$expectation];
    }
}
