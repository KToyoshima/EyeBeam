<?php

namespace EyeBeam\Http;

use EyeBeam\Drafts\DraftChecker;
use EyeBeam\Drafts\DraftedProject;
use EyeBeam\Drafts\DraftFile;
use EyeBeam\Drafts\DraftProblem;
use EyeBeam\Drafts\DraftRules;
use EyeBeam\Drafts\ProjectDrafts;
use EyeBeam\SavedFiles\UnreadableSavedFile;
use EyeBeam\Scanning\ProjectScanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DraftController
{
    public function __construct(
        private readonly DraftFile $draftFile,
        private readonly DraftChecker $draftChecker,
        private readonly ProjectScanner $projectScanner,
    ) {}

    public function readDrafts(): JsonResponse
    {
        try {
            $drafts = $this->draftFile->read();
        } catch (UnreadableSavedFile $error) {
            return response()->json(['message' => $error->getMessage()], 409);
        }

        return response()->json(['drafts' => $drafts, 'problems' => $this->findProblems($drafts)]);
    }

    public function saveDrafts(Request $request): JsonResponse
    {
        $drafts = $request->validate(DraftRules::all(), DraftRules::messages());

        $this->draftFile->save($drafts);

        return response()->json(['problems' => $this->findProblems($drafts)]);
    }

    /**
     * @param  array<string, mixed>  $drafts
     * @return list<DraftProblem>
     */
    private function findProblems(array $drafts): array
    {
        if (array_filter($drafts) === []) {
            return [];
        }

        return $this->draftChecker->findProblems(new DraftedProject($this->projectScanner->scan(), ProjectDrafts::fromSaved($drafts)));
    }
}
