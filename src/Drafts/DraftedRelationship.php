<?php

namespace EyeBeam\Drafts;

/**
 * A relationship as the person described it, seen from one of its two models.
 */
final readonly class DraftedRelationship
{
    /**
     * @param  string  $type  "HasOne", "HasMany", "BelongsTo" or "BelongsToMany".
     * @param  string|null  $inverseName  The name on the related model. Null when that side is not wanted.
     * @param  string|null  $pivotTableName  Only for "BelongsToMany".
     * @param  string|null  $relatedKeyColumnName  The pivot table's key of the related model. Only for "BelongsToMany".
     * @param  string  $whenDeleted  What happens to rows with a key when the row they point at is deleted: "cascade", "restrict" or "set-empty".
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $modelClass,
        public string $relatedModelClass,
        public string $relationshipName,
        public ?string $inverseName,
        public string $keyColumnName,
        public ?string $pivotTableName,
        public ?string $relatedKeyColumnName,
        public bool $keyCanBeEmpty,
        public string $whenDeleted,
    ) {}

    /**
     * @param  array<string, mixed>  $savedRelationship
     */
    public static function fromSaved(array $savedRelationship): self
    {
        return new self(
            id: $savedRelationship['id'],
            type: $savedRelationship['type'],
            modelClass: $savedRelationship['modelClass'],
            relatedModelClass: $savedRelationship['relatedModelClass'],
            relationshipName: $savedRelationship['relationshipName'],
            inverseName: $savedRelationship['inverseName'] ?? null,
            keyColumnName: $savedRelationship['keyColumnName'],
            pivotTableName: $savedRelationship['pivotTableName'] ?? null,
            relatedKeyColumnName: $savedRelationship['relatedKeyColumnName'] ?? null,
            keyCanBeEmpty: $savedRelationship['keyCanBeEmpty'],
            whenDeleted: $savedRelationship['whenDeleted'],
        );
    }

    public function usesPivotTable(): bool
    {
        return $this->type === 'BelongsToMany';
    }

    /**
     * The model whose table stores the key.
     */
    public function modelClassWithKey(): string
    {
        return $this->type === 'BelongsTo' ? $this->modelClass : $this->relatedModelClass;
    }

    /**
     * The model that the key points at.
     */
    public function referencedModelClass(): string
    {
        return $this->type === 'BelongsTo' ? $this->relatedModelClass : $this->modelClass;
    }

    /**
     * The type of the relationship when it is seen from the related model.
     */
    public function inverseType(): string
    {
        return match ($this->type) {
            'BelongsTo' => 'HasMany',
            'BelongsToMany' => 'BelongsToMany',
            default => 'BelongsTo',
        };
    }
}
