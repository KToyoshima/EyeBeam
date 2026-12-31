<?php

namespace EyeBeam\SavedFiles;

use Illuminate\Filesystem\Filesystem;
use JsonException;

/**
 * Reads and writes one of the JSON files that EyeBeam keeps in a project.
 */
class SavedJsonFile
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly string $filePath,
    ) {}

    /**
     * @return array<string, mixed> Empty when the file does not exist yet.
     *
     * @throws UnreadableSavedFile
     */
    public function read(): array
    {
        if (! $this->filesystem->exists($this->filePath)) {
            return [];
        }

        try {
            $content = json_decode($this->filesystem->get($this->filePath), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $content = null;
        }

        if (! is_array($content)) {
            throw new UnreadableSavedFile("The file {$this->filePath} is not valid JSON. Fix or delete it, then reload this page.");
        }

        return $content;
    }

    /**
     * Is different as soon as the file changes.
     */
    public function fingerprint(): string
    {
        return hash('sha256', $this->filesystem->exists($this->filePath) ? $this->filesystem->get($this->filePath) : '');
    }

    /**
     * @param  array<string, mixed>  $content
     */
    public function save(array $content): void
    {
        $this->filesystem->ensureDirectoryExists(dirname($this->filePath));
        $this->filesystem->replace($this->filePath, json_encode(
            $content,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        )."\n");
    }
}
