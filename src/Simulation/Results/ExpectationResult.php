<?php

namespace EyeBeam\Simulation\Results;

final readonly class ExpectationResult
{
    public function __construct(
        public bool $isMet,
        public string $explanation,
    ) {}
}
