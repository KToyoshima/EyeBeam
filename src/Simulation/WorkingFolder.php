<?php

namespace EyeBeam\Simulation;

use Illuminate\Filesystem\Filesystem;

/**
 * A new folder outside the project for the files of one simulation.
 */
class WorkingFolder
{
    public static function create(Filesystem $filesystem): string
    {
        $workingFolder = sys_get_temp_dir().'/eyebeam-simulation-'.bin2hex(random_bytes(8));
        $filesystem->makeDirectory($workingFolder, 0700);

        return $workingFolder;
    }
}
