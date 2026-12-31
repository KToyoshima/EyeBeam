<?php

/*
 * Lets the demo shop's database user create the simulation databases of
 * EyeBeam. It runs at every start, so that a database that was made by an older
 * version of this setup works too.
 */

$databaseHost = getenv('DB_HOST') ?: 'mysql';
$administratorConnection = new PDO("mysql:host={$databaseHost}", 'root', 'demo_shop');
$administratorConnection->exec("GRANT ALL PRIVILEGES ON `%\\_eyebeam\\_simulation`.* TO 'demo_shop'@'%'");
