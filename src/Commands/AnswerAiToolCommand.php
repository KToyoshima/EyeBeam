<?php

namespace EyeBeam\Commands;

use EyeBeam\AiTools\EyeBeamServer;
use EyeBeam\AiTools\EyeBeamTool;
use EyeBeam\AiTools\ToolProblem;
use EyeBeam\SavedFiles\UnreadableSavedFile;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Validation\ValidationException;
use Throwable;

class AnswerAiToolCommand extends Command
{
    protected $signature = 'eyebeam:answer-ai-tool {--working-folder= : Where the MCP server leaves the request and receives the answer}';

    protected $description = 'Answer one request of an AI tool';

    protected $hidden = true;

    public function handle(Filesystem $filesystem): int
    {
        $workingFolder = $this->option('working-folder');

        if ($workingFolder === null) {
            $this->components->error('This command is used by the MCP server of EyeBeam. Start it with "php artisan mcp:start eyebeam".');

            return self::FAILURE;
        }

        $request = json_decode($filesystem->get("{$workingFolder}/input.json"), true, flags: JSON_THROW_ON_ERROR);
        $result = ['answer' => null, 'problem' => null];

        try {
            $result['answer'] = $this->findTool($request['toolName'])->answer($request['arguments']);
        } catch (ValidationException $error) {
            $result['problem'] = implode("\n", $error->validator->errors()->all());
        } catch (ToolProblem|UnreadableSavedFile $problem) {
            $result['problem'] = $problem->getMessage();
        } catch (Throwable $error) {
            $result['problem'] = class_basename($error).": {$error->getMessage()}";
        }

        $filesystem->put("{$workingFolder}/result.json", json_encode($result, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));

        return self::SUCCESS;
    }

    private function findTool(string $toolName): EyeBeamTool
    {
        foreach (EyeBeamServer::TOOLS as $toolClass) {
            $tool = $this->laravel->make($toolClass);

            if ($tool->name() === $toolName) {
                return $tool;
            }
        }

        throw new ToolProblem("EyeBeam has no tool called {$toolName}.");
    }
}
