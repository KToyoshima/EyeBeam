<?php

namespace EyeBeam\AiTools;

use EyeBeam\Drafts\DraftFile;
use EyeBeam\Drafts\DraftInspector;
use EyeBeam\Drafts\DraftProblem;
use EyeBeam\Drafts\DraftRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Changes the saved drafts for an AI tool. What a person drafted stays as it is.
 */
class DraftEditor
{
    /** Marks what an AI tool drafted. The page never writes such a draft without a preview. */
    public const string ID_START = 'ai-';

    public function __construct(
        private readonly DraftFile $draftFile,
        private readonly DraftInspector $draftInspector,
    ) {}

    public function createId(): string
    {
        return self::ID_START.Str::random(12);
    }

    /**
     * @param  array<string, mixed>  $draftedModel
     * @return array<string, mixed>
     */
    public function saveModel(array $draftedModel): array
    {
        $drafts = $this->draftFile->read();
        $drafts['models'] = $this->replaceOrAdd(
            $drafts['models'],
            $draftedModel,
            fn (array $otherModel): bool => $otherModel['modelClass'] === $draftedModel['modelClass'],
        );

        return $this->save($drafts);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    public function saveFields(string $connectionName, string $tableName, array $fields): array
    {
        $drafts = $this->draftFile->read();
        $position = array_find_key(
            $drafts['tableChanges'],
            fn (array $tableChange): bool => $tableChange['connectionName'] === $connectionName && $tableChange['tableName'] === $tableName,
        );

        if ($position === null) {
            $drafts['tableChanges'][] = ['id' => $this->createId(), 'connectionName' => $connectionName, 'tableName' => $tableName, 'fields' => $fields];

            return $this->save($drafts);
        }

        foreach ($fields as $field) {
            $drafts['tableChanges'][$position]['fields'] = $this->replaceOrAdd(
                $drafts['tableChanges'][$position]['fields'],
                $field,
                fn (array $otherField): bool => $otherField['name'] === $field['name'],
            );
        }

        return $this->save($drafts);
    }

    /**
     * @param  array<string, mixed>  $relationship
     * @return array<string, mixed>
     */
    public function saveRelationship(array $relationship): array
    {
        $drafts = $this->draftFile->read();
        $drafts['relationships'] = $this->replaceOrAdd(
            $drafts['relationships'],
            $relationship,
            fn (array $otherRelationship): bool => $otherRelationship['modelClass'] === $relationship['modelClass']
                && $otherRelationship['relationshipName'] === $relationship['relationshipName'],
        );

        return $this->save($drafts);
    }

    /**
     * @param  list<string>|null  $draftIds  Null discards everything that an AI tool drafted.
     * @return array<string, mixed>
     */
    public function discard(?array $draftIds): array
    {
        foreach ($draftIds ?? [] as $draftId) {
            if (! str_starts_with($draftId, self::ID_START)) {
                throw new ToolProblem("The draft {$draftId} was made by the person, who can discard it on the EyeBeam page.");
            }
        }

        $isKept = fn (array $draft): bool => $draftIds === null
            ? ! str_starts_with($draft['id'], self::ID_START)
            : ! in_array($draft['id'], $draftIds, true);

        $drafts = $this->draftFile->read();
        $drafts['models'] = array_values(array_filter($drafts['models'], $isKept));
        $drafts['relationships'] = array_values(array_filter($drafts['relationships'], $isKept));
        $changesThatStay = [];

        foreach ($drafts['tableChanges'] as $tableChange) {
            // A person can add fields to a draft of an AI tool, and the other way around.
            $discardsWholeDraft = $draftIds !== null && ! $isKept($tableChange);
            $tableChange['fields'] = array_values(array_filter(
                $tableChange['fields'],
                fn (array $field): bool => $isKept($field) && ! ($discardsWholeDraft && str_starts_with($field['id'], self::ID_START)),
            ));

            if ($tableChange['fields'] !== []) {
                $changesThatStay[] = $tableChange;
            }
        }

        $drafts['tableChanges'] = $changesThatStay;

        return $this->save($drafts);
    }

    /**
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        return $this->describeDrafts($this->draftFile->read());
    }

    /**
     * @param  list<array<string, mixed>>  $list
     * @param  array<string, mixed>  $newItem
     * @param  callable(array<string, mixed>): bool  $isSameItem
     * @return list<array<string, mixed>>
     */
    private function replaceOrAdd(array $list, array $newItem, callable $isSameItem): array
    {
        $position = array_find_key($list, $isSameItem);

        if ($position === null) {
            return [...$list, $newItem];
        }

        if (! str_starts_with($list[$position]['id'], self::ID_START)) {
            throw new ToolProblem('The person already drafted this, so you cannot replace it. Ask the person to change or discard that draft on the EyeBeam page.');
        }

        $list[$position] = [...$newItem, 'id' => $list[$position]['id']];

        return $list;
    }

    /**
     * @param  array<string, mixed>  $drafts
     * @return array<string, mixed>
     */
    private function save(array $drafts): array
    {
        Validator::make($drafts, DraftRules::all(), DraftRules::messages())->validate();
        $this->draftFile->save($drafts);

        return $this->describeDrafts($drafts);
    }

    /**
     * @param  array<string, mixed>  $drafts
     * @return array<string, mixed>
     */
    private function describeDrafts(array $drafts): array
    {
        $describeProblem = fn (DraftProblem $problem): array => [
            'draftId' => $problem->draftId,
            'explanation' => $problem->explanation,
            'mustBeFixed' => $problem->isBlocking,
        ];

        return ['drafts' => $drafts, 'problems' => array_map($describeProblem, $this->draftInspector->findProblems($drafts))];
    }
}
