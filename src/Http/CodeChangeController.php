<?php

namespace EyeBeam\Http;

use DateTimeImmutable;
use EyeBeam\CodeChanges\CodeChangeProblem;
use EyeBeam\CodeChanges\CodePlanner;
use EyeBeam\CodeChanges\CodeWriter;
use EyeBeam\CodeChanges\PlannedCode;
use EyeBeam\DatabaseUpdate\PendingMigrations;
use EyeBeam\Drafts\DraftedProject;
use EyeBeam\Drafts\DraftFile;
use EyeBeam\Drafts\DraftRules;
use EyeBeam\Drafts\ProjectDrafts;
use EyeBeam\SavedFiles\UnreadableSavedFile;
use EyeBeam\Scanning\ProjectScanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CodeChangeController
{
    private const string TIME_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private readonly DraftFile $draftFile,
        private readonly ProjectScanner $projectScanner,
        private readonly CodePlanner $codePlanner,
        private readonly CodeWriter $codeWriter,
        private readonly PendingMigrations $pendingMigrations,
    ) {}

    public function preview(): JsonResponse
    {
        $plannedAt = now()->toDateTimeImmutable();

        try {
            $plannedCode = $this->planCode($plannedAt);
        } catch (CodeChangeProblem|UnreadableSavedFile $problem) {
            return response()->json(['message' => $problem->getMessage()], 409);
        }

        return response()->json([
            'plannedAt' => $plannedAt->format(self::TIME_FORMAT),
            'fingerprint' => $plannedCode->fingerprint,
            'files' => $plannedCode->files,
            'notes' => $plannedCode->notes,
        ]);
    }

    public function write(Request $request): JsonResponse
    {
        $approvedPreview = $request->validate([
            'plannedAt' => ['required', 'date_format:'.self::TIME_FORMAT],
            'fingerprint' => ['required', 'string'],
        ]);

        try {
            $plannedCode = $this->planCode(DateTimeImmutable::createFromFormat(self::TIME_FORMAT, $approvedPreview['plannedAt']));

            // Only code that the person has seen is written.
            if ($plannedCode->fingerprint !== $approvedPreview['fingerprint']) {
                throw new CodeChangeProblem('Nothing was written, because your drafts or your code changed since you opened this preview. Look at the changes again.');
            }

            $this->codeWriter->write($plannedCode);
        } catch (CodeChangeProblem|UnreadableSavedFile $problem) {
            return response()->json(['message' => $problem->getMessage()], 409);
        }

        $this->draftFile->save(['models' => [], 'tableChanges' => [], 'relationships' => []]);

        return response()->json(['message' => 'Your drafts are now code.']);
    }

    private function planCode(DateTimeImmutable $plannedAt): PlannedCode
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
