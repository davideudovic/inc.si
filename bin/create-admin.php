<?php
declare(strict_types=1);
// Usage: ddev exec php bin/create-admin.php <email> <password> [name]
// Creates the user, or resets the password if the email already exists.

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
App\Core\Config::load(BASE_PATH . '/config/config.php');

[$_, $email, $password, $name] = $argv + [null, null, null, null];
if (!$email || !$password || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php bin/create-admin.php <email> <password> [name]\n");
    exit(1);
}

$email = mb_strtolower(trim($email));
App\Core\Database::connection()->prepare(
    'INSERT INTO users (email, password_hash, name, role) VALUES (?, ?, ?, "admin")
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), is_active = 1'
)->execute([$email, password_hash($password, PASSWORD_DEFAULT), $name]);

echo "Admin ready: {$email}\n";
