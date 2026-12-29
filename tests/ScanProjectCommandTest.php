<?php

namespace EyeBeam\Tests;

use App\Models\GiftCard;
use Illuminate\Support\Facades\Artisan;

class ScanProjectCommandTest extends TestCase
{
    public function test_it_lists_models_tables_relationships_and_mismatches(): void
    {
        $this->artisan('eyebeam:scan')
            ->expectsOutputToContain('9 models')
            ->expectsOutputToContain('10 tables')
            ->expectsOutputToContain('20 relationships')
            ->expectsOutputToContain(GiftCard::class.' uses the table "gift_cards"')
            ->assertSuccessful();
    }

    public function test_it_prints_the_full_result_as_json(): void
    {
        $exitCode = Artisan::call('eyebeam:scan', ['--json' => true]);
        $decodedResult = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(0, $exitCode);
        $this->assertCount(9, $decodedResult['models']);
        $this->assertCount(10, $decodedResult['tables']);
        $this->assertCount(4, $decodedResult['problems']);
    }

    public function test_it_fails_when_the_database_cannot_be_read(): void
    {
        $usualConnectionName = config('database.default');

        config()->set('database.connections.unreachable', [
            'driver' => 'sqlite',
            'database' => '/folder/that/does/not/exist/database.sqlite',
        ]);
        config()->set('database.default', 'unreachable');

        $this->artisan('eyebeam:scan')
            ->expectsOutputToContain('could not be read')
            ->assertFailed();

        config()->set('database.default', $usualConnectionName);
    }
}
