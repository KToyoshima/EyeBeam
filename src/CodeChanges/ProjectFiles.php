<?php

namespace EyeBeam\CodeChanges;

use Illuminate\Filesystem\Filesystem;
use ReflectionClass;

/**
 * Knows which files belong to the project, and where a new class has to go.
 */
class ProjectFiles
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly string $projectFolder,
        private readonly string $migrationFolder,
    ) {}

    /**
     * Follows the "autoload" folders in the composer.json of the project.
     *
     * @return string|null The path in the project, or null when the project has no folder for this class.
     */
    public function findPathForNewClass(string $className): ?string
    {
        $composerSettings = json_decode($this->filesystem->get("{$this->projectFolder}/composer.json"), true) ?? [];
        $foldersByNamespace = [
            ...$composerSettings['autoload-dev']['psr-4'] ?? [],
            ...$composerSettings['autoload']['psr-4'] ?? [],
        ];

        // The most specific namespace comes first.
        uksort($foldersByNamespace, fn (string $firstNamespace, string $secondNamespace): int => strlen($secondNamespace) <=> strlen($firstNamespace));

        foreach ($foldersByNamespace as $namespace => $folders) {
            if (str_starts_with($className, $namespace)) {
                $folder = trim(((array) $folders)[0], '/');
                $filePath = str_replace('\\', '/', substr($className, strlen($namespace))).'.php';

                return $folder === '' ? $filePath : "{$folder}/{$filePath}";
            }
        }

        return null;
    }

    /**
     * @param  class-string  $className
     * @return string|null The path in the project, or null when the class is not part of the project's own code.
     */
    public function findPathOfClass(string $className): ?string
    {
        $filePath = realpath((string) (new ReflectionClass($className))->getFileName());
        $folder = realpath($this->projectFolder).DIRECTORY_SEPARATOR;

        if ($filePath === false || ! str_starts_with($filePath, $folder)) {
            return null;
        }

        $pathInProject = str_replace(DIRECTORY_SEPARATOR, '/', substr($filePath, strlen($folder)));

        return str_starts_with($pathInProject, 'vendor/') ? null : $pathInProject;
    }

    public function pathForNewMigration(string $migrationName): string
    {
        return trim(substr($this->migrationFolder, strlen($this->projectFolder)), '/\\')."/{$migrationName}.php";
    }

    public function exists(string $path): bool
    {
        return $this->filesystem->exists("{$this->projectFolder}/{$path}");
    }

    public function read(string $path): string
    {
        return $this->filesystem->get("{$this->projectFolder}/{$path}");
    }

    public function write(string $path, string $content): void
    {
        $this->filesystem->ensureDirectoryExists(dirname("{$this->projectFolder}/{$path}"));

        if ($this->filesystem->put("{$this->projectFolder}/{$path}", $content) !== strlen($content)) {
            throw new CodeChangeProblem("The file {$path} could not be written.");
        }

        // PHP can remember the old code for a few seconds, and the next scan needs the new code.
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate("{$this->projectFolder}/{$path}", true);
        }
    }

    public function delete(string $path): void
    {
        $this->filesystem->delete("{$this->projectFolder}/{$path}");
    }
}
