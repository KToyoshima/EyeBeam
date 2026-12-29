<?php

namespace EyeBeam\MapLayout;

use Illuminate\Filesystem\Filesystem;
use JsonException;

/**
 * Keeps the positions, groups and highlights of the map in a JSON file.
 */
class MapLayoutFile
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly string $folderPath,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws UnreadableMapLayout
     */
    public function read(): array
    {
        $savedLayout = [];

        if ($this->filesystem->exists($this->filePath())) {
            try {
                $savedLayout = json_decode($this->filesystem->get($this->filePath()), true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $savedLayout = null;
            }

            if (! is_array($savedLayout)) {
                throw new UnreadableMapLayout("The saved layout in {$this->filePath()} is not valid JSON. Fix or delete the file, then reload this page.");
            }
        }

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

        $this->filesystem->ensureDirectoryExists($this->folderPath);
        $this->filesystem->replace($this->filePath(), json_encode(
            $this->withObjects($layout),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        )."\n");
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

    private function filePath(): string
    {
        return $this->folderPath.'/map-layout.json';
    }
}
