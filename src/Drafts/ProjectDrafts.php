<?php

namespace EyeBeam\Drafts;

/**
 * The models, fields and relationships that a person drafted on the map, and
 * that are not in the code of the project yet.
 */
final readonly class ProjectDrafts
{
    /**
     * @param  list<array<string, mixed>>  $models
     * @param  list<array<string, mixed>>  $tableChanges
     * @param  list<DraftedRelationship>  $relationships
     */
    public function __construct(
        public array $models = [],
        public array $tableChanges = [],
        public array $relationships = [],
    ) {}

    /**
     * @param  array<string, mixed>  $savedDrafts
     */
    public static function fromSaved(array $savedDrafts): self
    {
        return new self(
            $savedDrafts['models'] ?? [],
            $savedDrafts['tableChanges'] ?? [],
            array_map(DraftedRelationship::fromSaved(...), $savedDrafts['relationships'] ?? []),
        );
    }
}
