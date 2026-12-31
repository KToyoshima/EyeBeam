<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\EyeBeamTool;
use EyeBeam\AiTools\ToolProblem;
use EyeBeam\Approvals\ApprovalRequests;
use EyeBeam\CodeChanges\CodeChangeProblem;
use EyeBeam\CodeChanges\DraftsToCode;
use EyeBeam\DatabaseUpdate\PendingMigrations;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('Asks the person to approve writing the drafts to the code of the project, or running its new migrations on the database. The person sees the exact changes on the EyeBeam page and decides there. You cannot approve this yourself.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class RequestApproval extends EyeBeamTool
{
    public function __construct(
        private readonly ApprovalRequests $approvalRequests,
        private readonly DraftsToCode $draftsToCode,
        private readonly PendingMigrations $pendingMigrations,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum([ApprovalRequests::WRITE_TO_CODE, ApprovalRequests::UPDATE_DATABASE])->required(),
            'reason' => $schema->string()->max(500)->description('One or two sentences for the person: what changes, and why.')->required(),
        ];
    }

    public function answer(array $arguments): array
    {
        $request = Validator::make($arguments, [
            'kind' => ['required', 'in:'.ApprovalRequests::WRITE_TO_CODE.','.ApprovalRequests::UPDATE_DATABASE],
            'reason' => ['required', 'string', 'max:500'],
        ])->validate();

        $changes = $request['kind'] === ApprovalRequests::WRITE_TO_CODE
            ? ['filesThatWillChange' => $this->listChangedFiles()]
            : ['migrationsThatWillRun' => $this->listMigrations()];

        return [
            'approvalId' => $this->approvalRequests->ask($request['kind'], $request['reason'])['id'],
            'status' => 'waiting',
            ...$changes,
            'nextStep' => 'Tell the person to answer on the EyeBeam page, which is at /'.trim(config('eyebeam.page_address'), '/').' on the address of the project. Then end your turn.',
        ];
    }

    /**
     * Finds problems now, instead of after the person opens the page.
     *
     * @return list<string>
     */
    private function listChangedFiles(): array
    {
        try {
            return array_column($this->draftsToCode->plan(now()->toDateTimeImmutable())->files, 'path');
        } catch (CodeChangeProblem $problem) {
            throw new ToolProblem($problem->getMessage(), previous: $problem);
        }
    }

    /**
     * @return list<string>
     */
    private function listMigrations(): array
    {
        return array_keys($this->pendingMigrations->find()) ?: throw new ToolProblem('Every migration of this project has already run.');
    }
}
