<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\EyeBeamTool;
use EyeBeam\DatabaseUpdate\PendingMigrations;
use EyeBeam\Scanning\ProjectScanner;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Finds where the models and the database of this project do not match, and lists the migrations that have not run yet.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class FindMismatches extends EyeBeamTool
{
    public function __construct(
        private readonly ProjectScanner $projectScanner,
        private readonly PendingMigrations $pendingMigrations,
    ) {}

    public function answer(array $arguments): array
    {
        return [
            'mismatches' => array_column($this->projectScanner->scan()->problems, 'explanation'),
            'migrationsThatHaveNotRun' => array_keys($this->pendingMigrations->find()),
        ];
    }
}
