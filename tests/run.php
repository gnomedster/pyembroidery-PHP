<?php

declare(strict_types=1);

use PyEmbroidery\Tests\T;

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/harness.php';
require __DIR__ . '/pattern_for_tests.php';

$files = glob(__DIR__ . '/test_*.php') ?: [];
sort($files);
foreach ($files as $file) {
    require $file;
}

exit(T::summary());
