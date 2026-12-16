<?php

require __DIR__.'/directories.php';

$root = dirname(__DIR__);
$env = $root.'/.env';
if (! is_file($env)) {
    $template = file_get_contents($root.'/.env.example');
    $key = 'base64:'.base64_encode(random_bytes(32));
    $contents = preg_replace('/^APP_KEY=\r?$/m', 'APP_KEY='.$key, $template, 1, $count);
    if ($count !== 1 || file_put_contents($env, $contents, LOCK_EX) === false) {
        throw new RuntimeException('Could not initialize .env from .env.example.');
    }
    echo "Created .env with a new local application key.\n";
} else {
    echo "Using existing .env and application key.\n";
}
$database = $root.'/database/database.sqlite';
if (! file_exists($database) && ! touch($database)) {
    throw new RuntimeException('Could not create the local SQLite database file.');
}
