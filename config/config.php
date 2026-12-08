<?php
declare(strict_types=1);

// Values come from environment variables, then from config/env.php (production: same values for the web server and cron),
// then the defaults, which match the local DDEV setup. config/env.php is never shipped; see deploy/env.php.example.
$local = is_file(__DIR__ . '/env.php') ? (array) require __DIR__ . '/env.php' : [];
$env = static fn(string $k, string $d = ''): string => ($v = getenv($k)) !== false ? $v : (array_key_exists($k, $local) ? (string) $local[$k] : $d);

return [
    'app' => [
        'name'  => 'Incrementum',
        'env'   => $env('APP_ENV', 'local'),
        'debug' => $env('APP_DEBUG', '0') === '1', // off unless APP_DEBUG=1 (DDEV sets it in .ddev/config.yaml)
        'admin_path' => '/humanadminportal',
    ],
    'db' => [
        'host' => $env('DB_HOST', 'db'),
        'port' => $env('DB_PORT', '3306'),
        'name' => $env('DB_NAME', 'db'),
        'user' => $env('DB_USER', 'db'),
        'pass' => $env('DB_PASS', 'db'),
    ],
    'auth' => [
        'max_attempts'   => 5,    // failed logins per email+IP ...
        'lockout_window' => 900,  // ... within this many seconds
        'session_lifetime' => 7200,
    ],
];
