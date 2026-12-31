<?php

namespace EyeBeam\AiTools;

use EyeBeam\Simulation\SimulationProblem;
use EyeBeam\Simulation\SimulationProcess;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * One thing that an AI tool can ask EyeBeam to do.
 *
 * The MCP server keeps running while the project changes, and PHP cannot load a
 * class twice. Each request is therefore answered in a new process, which sees
 * the code of the project as it is at that moment.
 */
abstract class EyeBeamTool extends Tool
{
    /** The simulation has a time limit of its own, and its message is more useful. */
    private const int EXTRA_SECONDS = 10;

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     *
     * @throws ToolProblem
     */
    abstract public function answer(array $arguments): array;

    public function handle(Request $request, SimulationProcess $process): Response
    {
        try {
            $result = $process->run('eyebeam:answer-ai-tool', [
                'toolName' => $this->name(),
                'arguments' => $request->all(),
            ], self::EXTRA_SECONDS);
        } catch (SimulationProblem $problem) {
            return Response::error($problem->getMessage());
        }

        return $result['problem'] === null ? Response::json($result['answer']) : Response::error($result['problem']);
    }
}
