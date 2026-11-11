<?php
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/app/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
if ($argc < 4) {
    exit("Usage: php scripts/create_admin.php email password \"Full Name\"\n");
}
$email = $argv[1];
$password = $argv[2];
$name = $argv[3];
if (strlen($password) < 12) exit("Use a password of at least 12 characters.\n");
$role = App\Database::pdo()->query("SELECT id FROM roles WHERE name='Super Admin'")->fetchColumn();
$s = App\Database::pdo()->prepare("INSERT INTO users(name,email,password_hash,role_id,is_active,created_at) VALUES(?,?,?,?,1,NOW())");
$s->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
echo "Admin created: $email\n";
