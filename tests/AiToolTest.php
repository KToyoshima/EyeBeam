<?php

namespace EyeBeam\Tests;

use EyeBeam\AiTools\EyeBeamServer;
use EyeBeam\AiTools\ToolProblem;
use EyeBeam\AiTools\Tools\CheckApproval;
use EyeBeam\AiTools\Tools\DiscardDrafts;
use EyeBeam\AiTools\Tools\DraftFields;
use EyeBeam\AiTools\Tools\DraftModel;
use EyeBeam\AiTools\Tools\DraftRelationship;
use EyeBeam\AiTools\Tools\GetProjectMap;
use EyeBeam\AiTools\Tools\RequestApproval;
use EyeBeam\AiTools\Tools\SaveScenario;
use EyeBeam\Approvals\ApprovalRequests;
use EyeBeam\Simulation\SimulationProcess;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

class AiToolTest extends TestCase
{
    private string $savedFilesFolder;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $this->savedFilesFolder = sys_get_temp_dir().'/eyebeam-ai-tools-'.bin2hex(random_bytes(6));
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('eyebeam.saved_files_folder', $this->savedFilesFolder);
        $app->useStoragePath($this->savedFilesFolder.'/storage');
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Laravel writes its compiled pages and sessions there.
        File::makeDirectory($this->savedFilesFolder.'/storage/framework/views', recursive: true);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        (new Filesystem)->deleteDirectory($this->savedFilesFolder);
    }

    public function test_the_map_has_the_structure_and_no_rows(): void
    {
        $map = $this->useTool(GetProjectMap::class, ['tableNames' => ['reviews']]);

        $this->assertSame(['reviews'], array_column($map['tables'], 'name'));
        $this->assertStringContainsString('customer_id', implode(' ', $map['tables'][0]['fields']));
        $this->assertSame(['defaultConnectionName', 'tables', 'models'], array_keys($map));
        $this->assertStringContainsString('no foreign key', json_encode($map['models'][0]['relationships']));
    }

    public function test_drafts_get_the_names_that_laravel_expects(): void
    {
        $this->useTool(DraftModel::class, ['modelName' => 'Supplier', 'fields' => [['name' => 'name', 'type' => 'string']]]);
        $answer = $this->useTool(DraftRelationship::class, ['type' => 'HasMany', 'modelClass' => 'Supplier', 'relatedModelClass' => 'Product']);

        $this->assertSame([], $answer['problems']);
        $this->assertSame('suppliers', $answer['drafts']['models'][0]['tableName']);
        $this->assertStringEndsWith('\\Models\\Supplier', $answer['drafts']['models'][0]['modelClass']);
        $this->assertSame(
            ['products', 'supplier', 'supplier_id', true],
            array_values(array_intersect_key($answer['drafts']['relationships'][0], array_flip(['relationshipName', 'inverseName', 'keyColumnName', 'keyCanBeEmpty']))),
        );
        $this->getJson('/eyebeam/drafts')->assertJsonPath('drafts', $answer['drafts']);
    }

    public function test_names_that_are_not_code_are_refused(): void
    {
        $this->expectException(ValidationException::class);

        $this->useTool(DraftModel::class, ['modelName' => 'Supplier { }', 'fields' => []]);
    }

    public function test_drafts_of_the_person_stay_as_they_are(): void
    {
        $fieldOfThePerson = ['id' => 'field-1', 'name' => 'notes', 'type' => 'text', 'canBeEmpty' => true, 'isUnique' => false, 'defaultValue' => null];
        $this->putJson('/eyebeam/drafts', [
            'models' => [],
            'tableChanges' => [['id' => 'fields-1', 'connectionName' => config('database.default'), 'tableName' => 'customers', 'fields' => [$fieldOfThePerson]]],
            'relationships' => [],
        ])->assertOk();

        $drafts = $this->useTool(DraftFields::class, ['tableName' => 'customers', 'fields' => [['name' => 'points', 'type' => 'integer', 'defaultValue' => '0']]])['drafts'];
        $this->assertSame(['notes', 'points'], array_column($drafts['tableChanges'][0]['fields'], 'name'));

        $this->assertRefuses(DraftFields::class, ['tableName' => 'customers', 'fields' => [['name' => 'notes', 'type' => 'string']]], 'The person already drafted this');
        $this->assertRefuses(DiscardDrafts::class, ['draftIds' => ['fields-1']], 'made by the person');

        $drafts = $this->useTool(DiscardDrafts::class)['drafts'];
        $this->assertSame([$fieldOfThePerson], $drafts['tableChanges'][0]['fields']);
    }

    public function test_a_scenario_of_the_person_is_not_replaced(): void
    {
        $steps = [['action' => 'create', 'modelClass' => 'Customer']];
        $this->putJson('/eyebeam/scenarios', ['scenarios' => [['id' => 'scenario-1', 'name' => 'Mine', 'steps' => []]]])->assertOk();

        $this->assertRefuses(SaveScenario::class, ['name' => 'Mine', 'steps' => $steps], 'Choose another name');
        $this->useTool(SaveScenario::class, ['name' => 'New', 'steps' => $steps]);
        $this->useTool(SaveScenario::class, ['name' => 'New', 'steps' => $steps]);

        $scenarios = $this->getJson('/eyebeam/scenarios')->json('scenarios');
        $this->assertSame(['Mine', 'New'], array_column($scenarios, 'name'));
        $this->assertStringEndsWith('\\Customer', $scenarios[1]['steps'][0]['modelClass']);
    }

    public function test_only_the_page_answers_a_request(): void
    {
        $this->assertRefuses(RequestApproval::class, ['kind' => 'write-to-code', 'reason' => 'Because'], 'There are no drafts to write.');
        $this->useTool(DraftModel::class, ['modelName' => 'Supplier', 'fields' => []]);

        $request = $this->useTool(RequestApproval::class, ['kind' => 'write-to-code', 'reason' => 'Because']);
        $this->assertContains('waiting', $request);
        $this->assertNotEmpty($request['filesThatWillChange']);
        $this->getJson('/eyebeam/ai-activity')->assertJsonPath('approvalRequest.reason', 'Because');

        $this->postJson('/eyebeam/approval-request/decline', ['id' => 'an-older-request'])->assertOk();
        $this->assertSame('waiting', $this->useTool(CheckApproval::class)['status']);

        $this->postJson('/eyebeam/approval-request/decline', ['id' => $request['approvalId']])->assertOk();
        $this->assertSame('declined', $this->useTool(CheckApproval::class)['status']);
        $this->getJson('/eyebeam/ai-activity')->assertJsonPath('approvalRequest', null);

        // A declined request cannot become approved later.
        $this->app->make(ApprovalRequests::class)->approve('write-to-code');
        $this->assertSame('declined', $this->useTool(CheckApproval::class)['status']);
    }

    public function test_the_page_does_not_overwrite_what_an_ai_tool_saved(): void
    {
        $emptyDrafts = ['models' => [], 'tableChanges' => [], 'relationships' => []];
        $fingerprints = $this->getJson('/eyebeam/ai-activity')->json();
        $this->useTool(DraftModel::class, ['modelName' => 'Supplier', 'fields' => []]);
        $this->useTool(SaveScenario::class, ['name' => 'New', 'steps' => [['action' => 'create', 'modelClass' => 'Customer']]]);

        $this->putJson('/eyebeam/drafts', [...$emptyDrafts, 'basedOn' => $fingerprints['draftsFingerprint']])->assertConflict();
        $this->putJson('/eyebeam/scenarios', ['scenarios' => [], 'basedOn' => $fingerprints['scenariosFingerprint']])->assertConflict();

        $newFingerprint = $this->getJson('/eyebeam/drafts')->assertJsonCount(1, 'drafts.models')->json('fingerprint');
        $this->putJson('/eyebeam/drafts', [...$emptyDrafts, 'basedOn' => $newFingerprint])->assertOk();
    }

    public function test_the_server_passes_on_answers_and_problems(): void
    {
        $this->mock(SimulationProcess::class)->shouldReceive('run')
            ->with('eyebeam:answer-ai-tool', ['toolName' => 'check-approval', 'arguments' => []], 10)
            ->andReturn(['answer' => ['status' => 'waiting'], 'problem' => null], ['answer' => null, 'problem' => 'Nothing was asked yet.']);

        EyeBeamServer::tool(CheckApproval::class)->assertOk()->assertSee('waiting');
        EyeBeamServer::tool(CheckApproval::class)->assertHasErrors(['Nothing was asked yet.']);
    }

    public function test_a_request_is_answered_through_files(): void
    {
        File::put("{$this->savedFilesFolder}/input.json", json_encode(['toolName' => 'draft-model', 'arguments' => ['modelName' => 'not a name', 'fields' => []]]));
        $this->artisan('eyebeam:answer-ai-tool', ['--working-folder' => $this->savedFilesFolder])->assertSuccessful();

        $result = File::json("{$this->savedFilesFolder}/result.json");
        $this->assertNull($result['answer']);
        $this->assertStringContainsString('A model name starts with a capital letter', $result['problem']);
    }

    /**
     * @param  class-string  $toolClass
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function useTool(string $toolClass, array $arguments = []): array
    {
        return $this->app->make($toolClass)->answer($arguments);
    }

    /**
     * @param  class-string  $toolClass
     * @param  array<string, mixed>  $arguments
     */
    private function assertRefuses(string $toolClass, array $arguments, string $explanation): void
    {
        try {
            $this->useTool($toolClass, $arguments);
        } catch (ToolProblem $problem) {
            $this->assertStringContainsString($explanation, $problem->getMessage());

            return;
        }

        $this->fail("The tool did not refuse. Expected: {$explanation}");
    }
}
