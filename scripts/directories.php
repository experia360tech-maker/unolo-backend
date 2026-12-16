<?php

// Git does not retain empty runtime directories on a fresh checkout.
foreach (['bootstrap/cache', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/app/public'] as $directory) {
    $path = dirname(__DIR__).'/'.$directory;
    if (! is_dir($path) && ! mkdir($path, 0775, true) && ! is_dir($path)) {
        throw new RuntimeException("Cannot create $directory");
    }
}
