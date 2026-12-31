<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\EyeBeamTool;
use EyeBeam\AiTools\ToolProblem;
use EyeBeam\Approvals\ApprovalRequests;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Tells whether the person has answered the last request for approval.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class CheckApproval extends EyeBeamTool
{
    public function __construct(private readonly ApprovalRequests $approvalRequests) {}

    public function answer(array $arguments): array
    {
        $request = $this->approvalRequests->findLast() ?? throw new ToolProblem('Nothing was asked yet. Use request-approval first.');

        return [
            'approvalId' => $request['id'],
            'kind' => $request['kind'],
            'status' => $request['status'],
            'explanation' => match ($request['status']) {
                'approved' => $request['kind'] === ApprovalRequests::WRITE_TO_CODE
                    ? 'The person approved it, and the drafts are now code. The new migrations have not run yet, unless the person did that too.'
                    : 'The person approved it, and the database is up to date.',
                'declined' => 'The person declined it, and nothing was changed. Ask the person what should be different.',
                default => 'The person has not answered yet. Do not wait in a loop. End your turn, and check again when the person comes back.',
            },
        ];
    }
}
