<?php

namespace EyeBeam\AiTools;

use Composer\InstalledVersions;
use Laravel\Mcp\Server;

class EyeBeamServer extends Server
{
    public const array TOOLS = [
        Tools\GetProjectMap::class,
        Tools\FindMismatches::class,
        Tools\ListDrafts::class,
        Tools\DraftModel::class,
        Tools\DraftFields::class,
        Tools\DraftRelationship::class,
        Tools\DiscardDrafts::class,
        Tools\ListScenarios::class,
        Tools\SaveScenario::class,
        Tools\RunScenario::class,
        Tools\RequestApproval::class,
        Tools\CheckApproval::class,
    ];

    protected string $name = 'EyeBeam';

    protected string $instructions = <<<'TEXT'
        EyeBeam shows the models, tables and relationships of this Laravel project on a map that the person has open in a browser.

        To change the structure of the project:
        1. Read the project with get-project-map.
        2. Draft models, fields and relationships. Drafts appear on the person's map, and change no code and no database.
        3. Try the drafts with run-scenario. It runs sample data through the real models in a separate simulation database, with the drafts included.
        4. Ask the person with request-approval to write the drafts to the code, and after that to update the database. You cannot approve this yourself. The person sees the exact changes on the EyeBeam page and decides there.

        After you ask, tell the person to open the EyeBeam page, and end your turn. Use check-approval when the person comes back.
        Do not write the drafted models or migrations yourself, because EyeBeam writes them after the approval.
        TEXT;

    protected array $tools = self::TOOLS;

    protected function boot(): void
    {
        $this->version = InstalledVersions::getPrettyVersion('ktoyoshima/eyebeam') ?? 'unknown';
    }
}
