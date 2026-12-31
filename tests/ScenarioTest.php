<?php

namespace EyeBeam\Tests;

use App\Models\Customer;
use EyeBeam\Simulation\SimulationProblem;
use EyeBeam\Simulation\SimulationProcess;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Mockery\MockInterface;

class ScenarioTest extends SimulationTestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    protected function modelFolder(): string
    {
        return dirname(__DIR__).'/demo-shop/app/Models';
    }

    protected function migrationFolder(): string
    {
        return dirname(__DIR__).'/demo-shop/database/migrations';
    }

    public function test_saved_scenarios_can_be_read_back(): void
    {
        $this->getJson('/eyebeam/scenarios')->assertOk()->assertJsonPath('scenarios', []);

        $content = ['scenarios' => [$this->exampleScenario()]];

        $this->putJson('/eyebeam/scenarios', $content)->assertOk();
        $this->getJson('/eyebeam/scenarios')->assertOk()->assertJsonPath('scenarios', $content['scenarios']);
        $this->assertFileExists($this->projectFolder.'/eyebeam/scenarios.json');
    }

    public function test_an_invalid_scenario_is_neither_saved_nor_run(): void
    {
        $this->mock(SimulationProcess::class, fn (MockInterface $simulationProcess) => $simulationProcess->shouldNotReceive('run'));

        $scenario = $this->exampleScenario();
        $scenario['steps'][0]['count'] = 5000;

        $this->putJson('/eyebeam/scenarios', ['scenarios' => [$scenario]])->assertUnprocessable();
        $this->postJson('/eyebeam/simulations', $scenario)->assertUnprocessable();
        $this->assertFileDoesNotExist($this->projectFolder.'/eyebeam/scenarios.json');
    }

    public function test_the_page_receives_the_result_of_a_run(): void
    {
        $scenario = $this->exampleScenario();

        $this->mock(SimulationProcess::class, fn (MockInterface $simulationProcess) => $simulationProcess
            ->shouldReceive('run')->once()->with('eyebeam:simulate', $scenario)->andReturn(['status' => 'passed']));

        $this->postJson('/eyebeam/simulations', $scenario)->assertOk()->assertJsonPath('status', 'passed');
    }

    public function test_a_process_that_gives_no_result_is_explained(): void
    {
        // There is no artisan file in this folder.
        $this->app->setBasePath($this->projectFolder);

        $this->postJson('/eyebeam/simulations', $this->exampleScenario())->assertOk()
            ->assertJsonPath('status', 'could-not-run')
            ->assertJsonPath('explanation', fn (string $explanation): bool => str_contains($explanation, 'stopped unexpectedly'));
    }

    public function test_a_run_that_takes_too_long_is_stopped(): void
    {
        File::put($this->projectFolder.'/artisan', '<?php sleep(20);');
        $simulationProcess = new SimulationProcess(new Filesystem, $this->projectFolder, timeLimitInSeconds: 1);

        $this->expectException(SimulationProblem::class);
        $this->expectExceptionMessage('stopped after 1 seconds');
        $simulationProcess->run('eyebeam:simulate', $this->exampleScenario());
    }

    public function test_only_one_simulation_runs_at_a_time(): void
    {
        $this->putJson('/eyebeam/scenarios', ['scenarios' => [$this->exampleScenario()]])->assertOk();
        $lockFile = fopen(sys_get_temp_dir().'/eyebeam-simulation-'.md5(base_path()).'.lock', 'c');
        flock($lockFile, LOCK_EX);

        $this->artisan('eyebeam:simulate', ['scenarioName' => 'New customers'])
            ->expectsOutputToContain('still running')
            ->assertFailed();
    }

    public function test_a_saved_scenario_runs_from_the_terminal(): void
    {
        $this->putJson('/eyebeam/scenarios', ['scenarios' => [$this->exampleScenario()]])->assertOk();

        $this->artisan('eyebeam:simulate', ['scenarioName' => 'New customers'])
            ->expectsOutputToContain('customers has 2 rows.')
            ->expectsOutputToContain('The scenario passed.')
            ->assertSuccessful();
    }

    public function test_the_terminal_lists_the_scenarios_when_the_name_is_unknown(): void
    {
        $this->putJson('/eyebeam/scenarios', ['scenarios' => [$this->exampleScenario()]])->assertOk();

        $this->artisan('eyebeam:simulate', ['scenarioName' => 'Something else'])
            ->expectsOutputToContain('New customers')
            ->assertFailed();
    }

    /**
     * @return array<string, mixed>
     */
    private function exampleScenario(): array
    {
        return [
            'id' => 'scenario-1',
            'name' => 'New customers',
            'steps' => [[
                'id' => 'step-1',
                'action' => 'create',
                'modelClass' => Customer::class,
                'count' => 2,
                'relatedRecords' => [],
                'expectations' => [[
                    'kind' => 'row-count',
                    'connectionName' => $this->connectionName(),
                    'tableName' => 'customers',
                    'count' => 2,
                ]],
            ]],
        ];
    }
}
