<?php

namespace EyeBeam\Simulation;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Events\QueryExecuted;
use Throwable;

/**
 * Lists the queries of a step, without the queries that EyeBeam runs to look at
 * the result.
 */
class QueryRecorder
{
    private const int MOST_LISTED_QUERIES = 100;

    private const int LONGEST_QUERY = 2000;

    private bool $isRecording = false;

    /** @var list<array{sql: string, durationInMilliseconds: float}> */
    private array $queries = [];

    private int $numberOfQueries = 0;

    public function __construct(private readonly Dispatcher $events) {}

    public function startListening(): void
    {
        $this->events->listen(QueryExecuted::class, $this->record(...));
    }

    /**
     * @return array{queries: list<array{sql: string, durationInMilliseconds: float}>, numberOfQueries: int, error: Throwable|null}
     */
    public function recordQueriesOf(Closure $work): array
    {
        $this->queries = [];
        $this->numberOfQueries = 0;
        $this->isRecording = true;
        $error = null;

        try {
            $work();
        } catch (Throwable $thrownError) {
            $error = $thrownError;
        } finally {
            $this->isRecording = false;
        }

        return ['queries' => $this->queries, 'numberOfQueries' => $this->numberOfQueries, 'error' => $error];
    }

    /**
     * @template WorkResult
     *
     * @param  Closure(): WorkResult  $work
     * @return WorkResult
     */
    public function withoutRecording(Closure $work): mixed
    {
        $wasRecording = $this->isRecording;
        $this->isRecording = false;

        try {
            return $work();
        } finally {
            $this->isRecording = $wasRecording;
        }
    }

    private function record(QueryExecuted $executedQuery): void
    {
        if (! $this->isRecording) {
            return;
        }

        $this->numberOfQueries++;

        if (count($this->queries) < self::MOST_LISTED_QUERIES) {
            $this->queries[] = [
                'sql' => mb_strimwidth($executedQuery->toRawSql(), 0, self::LONGEST_QUERY, '...'),
                'durationInMilliseconds' => round((float) $executedQuery->time, 2),
            ];
        }
    }
}
