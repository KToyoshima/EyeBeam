<?php

namespace EyeBeam\Scanning\Results;

final readonly class ScannedModel
{
    /**
     * @param  list<string>  $fillableColumnNames
     * @param  list<string>  $hiddenColumnNames
     * @param  array<string, string>  $castsByColumnName
     * @param  list<ScannedRelationship>  $relationships
     */
    public function __construct(
        public string $modelClass,
        public string $filePath,
        public string $connectionName,
        public string $tableName,
        public array $fillableColumnNames,
        public array $hiddenColumnNames,
        public array $castsByColumnName,
        public array $relationships,
    ) {}

    /**
     * @param  list<ScannedRelationship>  $relationships
     */
    public function withRelationships(array $relationships): self
    {
        return new self(
            $this->modelClass,
            $this->filePath,
            $this->connectionName,
            $this->tableName,
            $this->fillableColumnNames,
            $this->hiddenColumnNames,
            $this->castsByColumnName,
            $relationships,
        );
    }
}
