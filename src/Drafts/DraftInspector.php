<?php

namespace EyeBeam\Drafts;

use EyeBeam\Scanning\ProjectScanner;

/**
 * Finds the problems of saved drafts in the project as it is now.
 */
class DraftInspector
{
    public function __construct(
        private readonly ProjectScanner $projectScanner,
        private readonly DraftChecker $draftChecker,
    ) {}

    /**
     * @param  array<string, mixed>  $drafts
     * @return list<DraftProblem>
     */
    public function findProblems(array $drafts): array
    {
        if (array_filter($drafts) === []) {
            return [];
        }

        return $this->draftChecker->findProblems(new DraftedProject($this->projectScanner->scan(), ProjectDrafts::fromSaved($drafts)));
    }
}
