<?php

namespace EyeBeam\DatabaseUpdate;

final readonly class MigrationPreview
{
    /**
     * @param  list<string>  $queries  The queries that change the database.
     * @param  string|null  $error  Null when the migration works on an empty database.
     */
    public function __construct(
        public string $name,
        public array $queries,
        public ?string $error,
    ) {}
}
