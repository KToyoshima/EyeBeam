<?php

namespace EyeBeam\Scanning\Results;

final readonly class ScannedColumn
{
    public function __construct(
        public string $name,
        public string $type,
        public bool $canBeEmpty,
        public ?string $defaultValue,
        public bool $isPrimaryKey,
        public bool $isUnique,
        public bool $increasesAutomatically,
    ) {}
}
