<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

require __DIR__.'/../vendor/autoload.php';

/** @var Application $application */
$application = require_once __DIR__.'/../bootstrap/app.php';

$application->handleRequest(Request::capture());
