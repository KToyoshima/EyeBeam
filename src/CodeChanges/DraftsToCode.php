<?php

namespace EyeBeam\CodeChanges;

use DateTimeImmutable;
use EyeBeam\DatabaseUpdate\PendingMigrations;
use EyeBeam\Drafts\DraftedProject;
use EyeBeam\Drafts\DraftFile;
use EyeBeam\Drafts\DraftRules;
use EyeBeam\Drafts\ProjectDrafts;
use EyeBeam\SavedFiles\UnreadableSavedFile;
use EyeBeam\Scanning\ProjectScanner;
use Illuminate\Support\Facades\Validator;

/**
 * Plans the code for the drafts that are saved now.
 */
class DraftsToCode
{
    public function __construct(
        private readonly DraftFile $draftFile,
        private readonly ProjectScanner $projectScanner,
        private readonly CodePlanner $codePlanner,
        private readonly PendingMigrations $pendingMigrations,
    ) {}

    /**
     * @throws CodeChangeProblem
     * @throws UnreadableSavedFile
     */
    public function plan(DateTimeImmutable $plannedAt): PlannedCode
    {
        $drafts = $this->draftFile->read();
        $validator = Validator::make($drafts, DraftRules::all(), DraftRules::messages());

        // Names in the drafts become code, and a person can edit the file by hand.
        if ($validator->fails()) {
            throw new CodeChangeProblem('The saved drafts are not valid. '.implode(' ', $validator->errors()->all()));
        }

        if (array_filter($drafts) === []) {
            throw new CodeChangeProblem('There are no drafts to write.');
        }

        // The drafts are compared with the database, so it has to match the code first.
        if ($this->pendingMigrations->find() !== []) {
            throw new CodeChangeProblem('Your project has migrations that have not run yet. Update your database first, then write these drafts to your code.');
        }

        return $this->codePlanner->plan(new DraftedProject($this->projectScanner->scan(), ProjectDrafts::fromSaved($drafts)), $plannedAt);
    }
}
