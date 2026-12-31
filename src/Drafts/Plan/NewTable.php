<?php

namespace EyeBeam\Drafts\Plan;

final readonly class NewTable
{
    /**
     * @param  bool  $isPivotTable  A pivot table has only its two keys. Any other table also has an id and timestamps.
     */
    public function __construct(
        public string $connectionName,
        public string $name,
        public bool $isPivotTable = false,
    ) {}
}
