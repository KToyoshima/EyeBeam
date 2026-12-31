<?php

namespace EyeBeam\Simulation\Results;

final readonly class ScenarioResult
{
    /**
     * @param  string  $status  "passed", "failed" or "could-not-run".
     * @param  string|null  $explanation  Why the scenario could not run.
     * @param  list<StepResult>  $steps
     */
    public function __construct(
        public string $status,
        public ?string $explanation = null,
        public array $steps = [],
    ) {}
}
