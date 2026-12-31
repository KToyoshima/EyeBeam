<?php

namespace EyeBeam\CodeChanges;

/**
 * Every file that changes when the drafts are written to the code.
 */
final readonly class PlannedCode
{
    /** Is different as soon as one character of the plan is different. */
    public string $fingerprint;

    /**
     * @param  list<FileChange>  $files
     * @param  list<string>  $notes  What the person has to do by hand.
     */
    public function __construct(
        public array $files,
        public array $notes,
    ) {
        $this->fingerprint = hash('sha256', serialize($files));
    }
}
