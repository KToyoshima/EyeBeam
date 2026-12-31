<?php

namespace EyeBeam\Simulation;

/**
 * The simulation databases are shared, so only one process at a time can use them.
 */
class SimulationLock
{
    /** @var resource|null */
    private $lockFile = null;

    /**
     * @return bool False when another process has the lock. It is given back when this process ends.
     */
    public function tryToTake(string $projectFolder): bool
    {
        $openedFile = fopen(sys_get_temp_dir().'/eyebeam-simulation-'.md5($projectFolder).'.lock', 'c');
        $this->lockFile = $openedFile === false ? null : $openedFile;

        return $this->lockFile !== null && flock($this->lockFile, LOCK_EX | LOCK_NB);
    }
}
