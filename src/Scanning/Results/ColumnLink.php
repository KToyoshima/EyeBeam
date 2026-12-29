<?php

namespace EyeBeam\Scanning\Results;

/**
 * One step of a relationship: the column that stores a key, and the column that
 * the key points at.
 */
final readonly class ColumnLink
{
    public function __construct(
        public ColumnReference $keyColumn,
        public ColumnReference $referencedColumn,
        public bool $hasForeignKey = false,
    ) {}

    public function withForeignKey(bool $hasForeignKey): self
    {
        return new self($this->keyColumn, $this->referencedColumn, $hasForeignKey);
    }
}
