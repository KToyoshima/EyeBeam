<?php

namespace EyeBeam\Simulation\Results;

final readonly class LoadedRecords
{
    /**
     * @param  string|null  $relationshipPath  Such as "orders.products". Null for the records the step started from.
     */
    public function __construct(
        public string $modelClass,
        public ?string $relationshipPath,
        public int $numberOfRecords,
    ) {}
}
