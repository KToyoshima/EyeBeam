<?php

namespace EyeBeam\CodeChanges;

use Throwable;

/**
 * Saves planned code in the files of the project: either all of it, or nothing.
 */
class CodeWriter
{
    public function __construct(private readonly ProjectFiles $projectFiles) {}

    /**
     * @throws CodeChangeProblem
     */
    public function write(PlannedCode $plannedCode): void
    {
        foreach ($plannedCode->files as $file) {
            $contentNow = $this->projectFiles->exists($file->path) ? $this->projectFiles->read($file->path) : null;

            if ($contentNow !== $file->contentBefore) {
                throw new CodeChangeProblem("Nothing was written, because {$file->path} has just changed. Look at the changes again.");
            }
        }

        $startedFiles = [];

        try {
            foreach ($plannedCode->files as $file) {
                $startedFiles[] = $file;
                $this->projectFiles->write($file->path, $file->contentAfter);
            }
        } catch (Throwable $error) {
            $this->restore($startedFiles);

            throw new CodeChangeProblem("Your code could not be written, so every file was put back as it was. {$error->getMessage()}", previous: $error);
        }
    }

    /**
     * @param  list<FileChange>  $files
     */
    private function restore(array $files): void
    {
        foreach ($files as $file) {
            try {
                if ($file->contentBefore !== null) {
                    $this->projectFiles->write($file->path, $file->contentBefore);
                } elseif ($this->projectFiles->exists($file->path)) {
                    $this->projectFiles->delete($file->path);
                }
            } catch (Throwable) {
                // The file that could not be written cannot be restored either, and did not change.
            }
        }
    }
}
