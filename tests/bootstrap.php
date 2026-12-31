<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

// Test classes: explicit prefix map (directory names are lowercase per project structure).
spl_autoload_register(static function (string $class): void {
    $map = [
        'OpenWealth\\Tests\\Framework\\' => __DIR__ . '/framework/',
        'OpenWealth\\Tests\\Unit\\' => __DIR__ . '/unit/',
        'OpenWealth\\Tests\\Integration\\' => __DIR__ . '/integration/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $path = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($path)) {
                require $path;
            }
            return;
        }
    }
}, true, true);
