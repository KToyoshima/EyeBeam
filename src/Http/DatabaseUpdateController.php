<?php

namespace EyeBeam\Http;

use EyeBeam\Approvals\ApprovalRequests;
use EyeBeam\DatabaseUpdate\PendingMigrations;
use EyeBeam\Simulation\SimulationProblem;
use EyeBeam\Simulation\SimulationProcess;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

class DatabaseUpdateController
{
    public function __construct(private readonly PendingMigrations $pendingMigrations) {}

    public function listMigrations(): JsonResponse
    {
        try {
            return response()->json(['migrationNames' => array_keys($this->pendingMigrations->find())]);
        } catch (Throwable $error) {
            return response()->json(['message' => "The database could not be read: {$error->getMessage()}"], 409);
        }
    }

    public function preview(SimulationProcess $simulationProcess): JsonResponse
    {
        $migrationFiles = $this->pendingMigrations->find();
        $preview = ['migrations' => [], 'problem' => null];

        if ($migrationFiles !== []) {
            try {
                $preview = $simulationProcess->run('eyebeam:preview-migrations', []);
            } catch (SimulationProblem $problem) {
                $preview['problem'] = $problem->getMessage();
            }
        }

        return response()->json([
            ...$preview,
            'migrationNames' => array_keys($migrationFiles),
            'fingerprint' => $this->pendingMigrations->fingerprint($migrationFiles),
        ]);
    }

    public function updateDatabase(Request $request, Kernel $console, ApprovalRequests $approvalRequests): JsonResponse
    {
        $approvedPreview = $request->validate(['fingerprint' => ['required', 'string']]);
        $fingerprintNow = $this->pendingMigrations->fingerprint($this->pendingMigrations->find());

        // Only migrations that the person has seen are run.
        if ($fingerprintNow !== $approvedPreview['fingerprint']) {
            return response()->json(['message' => 'Your database was not changed, because your migrations changed since you opened this preview. Look at them again.'], 409);
        }

        set_time_limit(0);
        $output = new BufferedOutput;

        try {
            $hasFailed = $console->call('migrate', ['--force' => true], $output) !== 0;
            $explanation = trim($output->fetch());
        } catch (Throwable $error) {
            $hasFailed = true;
            $explanation = $error->getMessage();
        }

        if (! $hasFailed) {
            $approvalRequests->approve(ApprovalRequests::UPDATE_DATABASE);
        }

        return $hasFailed
            ? response()->json(['message' => "A migration failed, and the ones after it did not run. A part of the failed migration can already be in your database.\n{$explanation}"], 409)
            : response()->json(['message' => 'Your database is up to date.']);
    }
}
