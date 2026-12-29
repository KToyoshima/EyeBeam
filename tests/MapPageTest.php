<?php

namespace EyeBeam\Tests;

use Illuminate\Support\Facades\File;

class MapPageTest extends TestCase
{
    private string $savedFilesFolder;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $this->savedFilesFolder = sys_get_temp_dir().'/eyebeam-tests-'.bin2hex(random_bytes(8));

        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('eyebeam.saved_files_folder', $this->savedFilesFolder);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->savedFilesFolder);

        parent::tearDown();
    }

    public function test_the_page_loads_its_style_and_script_from_the_package(): void
    {
        $pageContent = $this->get('/eyebeam')->assertOk()->getContent();

        preg_match_all('/(?:href|src)="(\/eyebeam\/files\/[^"]+)"/', $pageContent, $matches);

        $this->assertCount(2, $matches[1]);

        foreach ($matches[1] as $fileAddress) {
            $this->get(html_entity_decode($fileAddress))->assertOk();
        }
    }

    public function test_other_files_cannot_be_read(): void
    {
        $this->get('/eyebeam/files/composer.json')->assertNotFound();
        $this->get('/eyebeam/files/..%2Fcomposer.json')->assertNotFound();
    }

    public function test_it_returns_the_scan(): void
    {
        $this->getJson('/eyebeam/scan')
            ->assertOk()
            ->assertJsonCount(9, 'models')
            ->assertJsonCount(10, 'tables');
    }

    public function test_a_saved_layout_can_be_read_back(): void
    {
        $layout = $this->exampleLayout();

        $this->putJson('/eyebeam/layout', $layout)->assertOk();

        $this->getJson('/eyebeam/layout')->assertOk()->assertExactJson($layout);
        $this->assertFileExists($this->savedFilesFolder.'/map-layout.json');
    }

    public function test_the_layout_is_empty_before_the_first_save(): void
    {
        $response = $this->getJson('/eyebeam/layout')->assertOk();

        $this->assertStringContainsString('"cardPositions":{}', $response->getContent());
        $this->assertFileDoesNotExist($this->savedFilesFolder.'/map-layout.json');
    }

    public function test_an_invalid_layout_is_not_saved(): void
    {
        $layout = $this->exampleLayout();
        $layout['cardPositions']['table:mysql:orders']['x'] = 'somewhere';

        $this->putJson('/eyebeam/layout', $layout)->assertUnprocessable();

        $this->assertFileDoesNotExist($this->savedFilesFolder.'/map-layout.json');
    }

    public function test_a_damaged_layout_file_is_reported_and_kept(): void
    {
        File::ensureDirectoryExists($this->savedFilesFolder);
        File::put($this->savedFilesFolder.'/map-layout.json', '{ damaged');

        $this->getJson('/eyebeam/layout')
            ->assertConflict()
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'not valid JSON'));

        $this->assertStringEqualsFile($this->savedFilesFolder.'/map-layout.json', '{ damaged');
    }

    /**
     * @return array<string, mixed>
     */
    private function exampleLayout(): array
    {
        return [
            'cardPositions' => [
                'table:mysql:archive.orders' => ['x' => -20.5, 'y' => 40],
                'table:mysql:orders' => ['x' => 100, 'y' => 200],
            ],
            'groups' => [[
                'id' => 'group-1',
                'name' => 'Billing',
                'colorName' => 'green',
                'isCollapsed' => false,
                'cardIds' => ['table:mysql:orders'],
            ]],
            'highlights' => [[
                'id' => 'highlight-1',
                'name' => 'Checkout',
                'cardIds' => ['table:mysql:orders'],
            ]],
            'showsOnlyKeyColumns' => true,
        ];
    }
}
