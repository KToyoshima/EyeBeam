<?php

namespace EyeBeam\Simulation;

use EyeBeam\SavedFiles\SavedJsonFile;
use EyeBeam\SavedFiles\UnreadableSavedFile;

/**
 * Keeps the scenarios of a project in a JSON file.
 */
class ScenarioFile
{
    public function __construct(private readonly SavedJsonFile $savedFile) {}

    /**
     * @return list<array<string, mixed>>
     *
     * @throws UnreadableSavedFile
     */
    public function read(): array
    {
        return $this->savedFile->read()['scenarios'] ?? [];
    }

    /**
     * @param  list<array<string, mixed>>  $scenarios
     */
    public function save(array $scenarios): void
    {
        $this->savedFile->save(['scenarios' => $scenarios]);
    }

    public function fingerprint(): string
    {
        return $this->savedFile->fingerprint();
    }
}
