<?php

namespace EyeBeam\CodeChanges;

final readonly class FileChange
{
    /**
     * @param  string  $path  Starts at the folder of the project.
     * @param  string|null  $contentBefore  Null when the file is new.
     */
    public function __construct(
        public string $path,
        public ?string $contentBefore,
        public string $contentAfter,
    ) {}
}
