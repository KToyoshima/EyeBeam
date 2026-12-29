<?php

namespace EyeBeam\Scanning\Results;

final readonly class ScannedRelationship
{
    /**
     * @param  string  $type  Laravel's name for the relationship, such as "HasMany".
     * @param  string|null  $relatedModelClass  Null when the related model is only known per record.
     * @param  list<ColumnLink>  $columnLinks
     * @param  ColumnReference|null  $modelTypeColumn  The column that stores which model a record belongs to.
     * @param  ColumnReference|null  $modelKeyColumn  The column that goes with the type column, when the related model is only known per record.
     */
    public function __construct(
        public string $methodName,
        public string $type,
        public ?string $relatedModelClass,
        public array $columnLinks,
        public ?string $pivotTableName = null,
        public ?string $throughModelClass = null,
        public ?ColumnReference $modelTypeColumn = null,
        public ?ColumnReference $modelKeyColumn = null,
    ) {}

    /**
     * @param  list<ColumnLink>  $columnLinks
     */
    public function withColumnLinks(array $columnLinks): self
    {
        return new self(
            $this->methodName,
            $this->type,
            $this->relatedModelClass,
            $columnLinks,
            $this->pivotTableName,
            $this->throughModelClass,
            $this->modelTypeColumn,
            $this->modelKeyColumn,
        );
    }

    /**
     * Every column that has to exist for this relationship to work.
     *
     * @return list<ColumnReference>
     */
    public function requiredColumns(): array
    {
        $requiredColumns = [];

        foreach ($this->columnLinks as $columnLink) {
            $requiredColumns[] = $columnLink->keyColumn;
            $requiredColumns[] = $columnLink->referencedColumn;
        }

        return array_values(array_filter([
            ...$requiredColumns,
            $this->modelTypeColumn,
            $this->modelKeyColumn,
        ]));
    }
}
