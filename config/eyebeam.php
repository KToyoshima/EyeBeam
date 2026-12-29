<?php

return [

    /*
     * EyeBeam only switches on in these environments. It shows how a project is
     * built, so it should never run in production.
     */
    'allowed_environments' => ['local', 'testing'],

    /*
     * The address of the EyeBeam page in this project.
     */
    'page_address' => 'eyebeam',

    /*
     * The folder where EyeBeam saves the layout of the map and your scenarios.
     * Commit it to Git to share them with your team.
     */
    'saved_files_folder' => base_path('eyebeam'),

    /*
     * The folders that are searched for models, including their subfolders.
     */
    'model_folders' => [
        app_path('Models'),
    ],

    /*
     * Models that are left out of the scan. To learn the keys of a relationship,
     * EyeBeam calls its method on an empty model. List a model here if calling
     * its methods could do something you do not want.
     */
    'skipped_models' => [
        // App\Models\Example::class,
    ],

    /*
     * Tables that Laravel uses for itself.
     */
    'skipped_tables' => [
        'cache',
        'cache_locks',
        'failed_jobs',
        'job_batches',
        'jobs',
        'migrations',
        'password_reset_tokens',
        'sessions',
    ],

    /*
     * A simulation runs in databases of its own, named after yours with
     * "_eyebeam_simulation" at the end. It is stopped at these limits.
     */
    'simulation' => [
        'time_limit_in_seconds' => 50,
        'most_records' => 1000,
    ],

];
