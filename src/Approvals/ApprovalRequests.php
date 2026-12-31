<?php

namespace EyeBeam\Approvals;

use EyeBeam\SavedFiles\SavedJsonFile;
use EyeBeam\SavedFiles\UnreadableSavedFile;
use Illuminate\Support\Str;

/**
 * Keeps the last question of an AI tool to the person. Only the EyeBeam page
 * answers it: an AI tool can ask, and read the answer.
 */
class ApprovalRequests
{
    public const string WRITE_TO_CODE = 'write-to-code';

    public const string UPDATE_DATABASE = 'update-database';

    public function __construct(private readonly SavedJsonFile $savedFile) {}

    /**
     * @return array{id: string, kind: string, reason: string, status: string} The new request, which replaces an older one.
     */
    public function ask(string $kind, string $reason): array
    {
        return $this->save(['id' => Str::random(12), 'kind' => $kind, 'reason' => $reason, 'status' => 'waiting']);
    }

    /**
     * @return array{id: string, kind: string, reason: string, status: string}|null
     */
    public function findLast(): ?array
    {
        try {
            return $this->savedFile->read() ?: null;
        } catch (UnreadableSavedFile) {
            return null;
        }
    }

    /**
     * Runs after the person did what the request asked for.
     */
    public function approve(string $kind): void
    {
        $request = $this->findLast();

        if ($request !== null && $request['kind'] === $kind && $request['status'] === 'waiting') {
            $this->save([...$request, 'status' => 'approved']);
        }
    }

    public function decline(string $requestId): void
    {
        $request = $this->findLast();

        if ($request !== null && $request['id'] === $requestId && $request['status'] === 'waiting') {
            $this->save([...$request, 'status' => 'declined']);
        }
    }

    /**
     * @param  array{id: string, kind: string, reason: string, status: string}  $request
     * @return array{id: string, kind: string, reason: string, status: string}
     */
    private function save(array $request): array
    {
        $this->savedFile->save($request);

        return $request;
    }
}
