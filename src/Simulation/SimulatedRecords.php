<?php

namespace EyeBeam\Simulation;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Remembers the records that a scenario created, so that a step works with
 * those and not with rows that a migration added.
 */
class SimulatedRecords
{
    /** @var array<class-string<Model>, array<int|string, true>> */
    private array $keysByModelClass = [];

    private int $numberOfRecords = 0;

    public function __construct(
        private readonly Dispatcher $events,
        private readonly QueryRecorder $queryRecorder,
        private readonly int $mostRecords,
    ) {}

    public function startListening(): void
    {
        $this->events->listen('eloquent.created: *', function (string $eventName, array $eventData): void {
            $this->remember($eventData[0]);
        });
    }

    private function remember(Model $record): void
    {
        if (++$this->numberOfRecords > $this->mostRecords) {
            throw new SimulationProblem("The scenario was stopped, because it created more than {$this->mostRecords} records. You can raise simulation.most_records in config/eyebeam.php.");
        }

        if ($record->getKey() !== null) {
            $this->keysByModelClass[$record::class][$record->getKey()] = true;
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return Collection<int, Model> The records of the model that still exist, oldest first.
     */
    public function existingRecordsOf(string $modelClass): Collection
    {
        $keys = array_keys($this->keysByModelClass[$modelClass] ?? []);

        if ($keys === []) {
            return new Collection;
        }

        return $this->queryRecorder->withoutRecording(
            fn (): Collection => $modelClass::query()->whereKey($keys)->get()
                ->sortBy(fn (Model $record): int|false => array_search($record->getKey(), $keys))
                ->values(),
        );
    }

    /**
     * @return Collection<int, Model>
     */
    public function allExistingRecords(): Collection
    {
        $existingRecords = new Collection;

        foreach (array_keys($this->keysByModelClass) as $modelClass) {
            $existingRecords = $existingRecords->concat($this->existingRecordsOf($modelClass));
        }

        return $existingRecords;
    }
}
