<?php
require __DIR__ . '/../config/app.php';

$config = require __DIR__ . '/../config/app.php';

if (!is_array($config) || !isset($config['database']['password'])) {
    fwrite(STDERR, "Configuration did not load correctly.\n");
    exit(1);
}

if ($config['database']['password'] !== '') {
    fwrite(STDERR, "Expected empty database password from local environment to be accepted.\n");
    exit(1);
}

fwrite(STDOUT, "Environment configuration test passed.\n");
