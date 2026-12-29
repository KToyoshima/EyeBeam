<?php

namespace EyeBeam\MapLayout;

use EyeBeam\SavedFiles\SavedJsonFile;
use EyeBeam\SavedFiles\UnreadableSavedFile;

/**
 * Keeps the positions, groups and highlights of the map in a JSON file.
 */
class MapLayoutFile
{
    public function __construct(private readonly SavedJsonFile $savedFile) {}

    /**
     * @return array<string, mixed>
     *
     * @throws UnreadableSavedFile
     */
    public function read(): array
    {
        $savedLayout = $this->savedFile->read();

        return $this->withObjects([
            'cardPositions' => $savedLayout['cardPositions'] ?? [],
            'groups' => $savedLayout['groups'] ?? [],
            'highlights' => $savedLayout['highlights'] ?? [],
            'showsOnlyKeyColumns' => $savedLayout['showsOnlyKeyColumns'] ?? false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $layout
     */
    public function save(array $layout): void
    {
        // A fixed order keeps the changes in Git small.
        ksort($layout);
        ksort($layout['cardPositions']);

        $this->savedFile->save($this->withObjects($layout));
    }

    /**
     * PHP would write an empty list of positions as [] instead of {}.
     *
     * @param  array<string, mixed>  $layout
     * @return array<string, mixed>
     */
    private function withObjects(array $layout): array
    {
        return [...$layout, 'cardPositions' => (object) $layout['cardPositions']];
    }
}
