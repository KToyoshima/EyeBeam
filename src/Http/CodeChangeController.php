<?php

namespace EyeBeam\Http;

use DateTimeImmutable;
use EyeBeam\Approvals\ApprovalRequests;
use EyeBeam\CodeChanges\CodeChangeProblem;
use EyeBeam\CodeChanges\CodeWriter;
use EyeBeam\CodeChanges\DraftsToCode;
use EyeBeam\Drafts\DraftFile;
use EyeBeam\SavedFiles\UnreadableSavedFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CodeChangeController
{
    private const string TIME_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private readonly DraftFile $draftFile,
        private readonly DraftsToCode $draftsToCode,
        private readonly CodeWriter $codeWriter,
        private readonly ApprovalRequests $approvalRequests,
    ) {}

    public function preview(): JsonResponse
    {
        $plannedAt = now()->toDateTimeImmutable();

        try {
            $plannedCode = $this->draftsToCode->plan($plannedAt);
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
            $plannedCode = $this->draftsToCode->plan(DateTimeImmutable::createFromFormat(self::TIME_FORMAT, $approvedPreview['plannedAt']));

            // Only code that the person has seen is written.
            if ($plannedCode->fingerprint !== $approvedPreview['fingerprint']) {
                throw new CodeChangeProblem('Nothing was written, because your drafts or your code changed since you opened this preview. Look at the changes again.');
            }

            $this->codeWriter->write($plannedCode);
        } catch (CodeChangeProblem|UnreadableSavedFile $problem) {
            return response()->json(['message' => $problem->getMessage()], 409);
        }

        $this->draftFile->save(['models' => [], 'tableChanges' => [], 'relationships' => []]);
        $this->approvalRequests->approve(ApprovalRequests::WRITE_TO_CODE);

        return response()->json(['message' => 'Your drafts are now code.']);
    }
}
