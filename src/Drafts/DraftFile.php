<?php

namespace EyeBeam\Drafts;

use EyeBeam\SavedFiles\SavedJsonFile;
use EyeBeam\SavedFiles\UnreadableSavedFile;

/**
 * Keeps the drafts of a project in a JSON file.
 */
class DraftFile
{
    public function __construct(private readonly SavedJsonFile $savedFile) {}

    /**
     * @return array{models: list<array<string, mixed>>, tableChanges: list<array<string, mixed>>, relationships: list<array<string, mixed>>}
     *
     * @throws UnreadableSavedFile
     */
    public function read(): array
    {
        $savedDrafts = $this->savedFile->read();

        return [
            'models' => $savedDrafts['models'] ?? [],
            'tableChanges' => $savedDrafts['tableChanges'] ?? [],
            'relationships' => $savedDrafts['relationships'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $drafts
     */
    public function save(array $drafts): void
    {
        $this->savedFile->save($drafts);
    }

    public function fingerprint(): string
    {
        return $this->savedFile->fingerprint();
    }
}
