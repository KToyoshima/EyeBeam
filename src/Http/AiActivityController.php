<?php

namespace EyeBeam\Http;

use EyeBeam\Approvals\ApprovalRequests;
use EyeBeam\Drafts\DraftFile;
use EyeBeam\Simulation\ScenarioFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lets the page notice what an AI tool did while the page was open.
 */
class AiActivityController
{
    public function showActivity(DraftFile $draftFile, ScenarioFile $scenarioFile, ApprovalRequests $approvalRequests): JsonResponse
    {
        $lastRequest = $approvalRequests->findLast();

        return response()->json([
            'draftsFingerprint' => $draftFile->fingerprint(),
            'scenariosFingerprint' => $scenarioFile->fingerprint(),
            'approvalRequest' => ($lastRequest['status'] ?? null) === 'waiting' ? $lastRequest : null,
        ]);
    }

    public function declineRequest(Request $request, ApprovalRequests $approvalRequests): JsonResponse
    {
        $approvalRequests->decline($request->validate(['id' => ['required', 'string']])['id']);

        return response()->json(['message' => 'The request is declined.']);
    }
}
