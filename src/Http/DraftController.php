<?php

namespace EyeBeam\Http;

use EyeBeam\Drafts\DraftFile;
use EyeBeam\Drafts\DraftInspector;
use EyeBeam\Drafts\DraftRules;
use EyeBeam\SavedFiles\UnreadableSavedFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DraftController
{
    public function __construct(
        private readonly DraftFile $draftFile,
        private readonly DraftInspector $draftInspector,
    ) {}

    public function readDrafts(): JsonResponse
    {
        $fingerprint = $this->draftFile->fingerprint();

        try {
            $drafts = $this->draftFile->read();
        } catch (UnreadableSavedFile $error) {
            return response()->json(['message' => $error->getMessage()], 409);
        }

        return response()->json([
            'drafts' => $drafts,
            'problems' => $this->draftInspector->findProblems($drafts),
            'fingerprint' => $fingerprint,
        ]);
    }

    public function saveDrafts(Request $request): JsonResponse
    {
        // An AI tool can save drafts too, and the page must not overwrite those.
        if ($request->has('basedOn') && $request->input('basedOn') !== $this->draftFile->fingerprint()) {
            return response()->json(['message' => 'Your drafts were changed somewhere else in the meantime, so the map was refreshed. Look at them, then save again.'], 409);
        }

        $drafts = $request->validate(DraftRules::all(), DraftRules::messages());

        $this->draftFile->save($drafts);

        return response()->json([
            'problems' => $this->draftInspector->findProblems($drafts),
            'fingerprint' => $this->draftFile->fingerprint(),
        ]);
    }
}
