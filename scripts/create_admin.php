<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$email = strtolower(trim($argv[1] ?? ''));
$password = (string)($argv[2] ?? '');
if (!$email || strlen($password) < 10) {
    fwrite(STDERR, "Usage: php scripts/create_admin.php admin@example.com 'long-password'\n"); exit(1);
}
$hash = password_hash($password, PASSWORD_DEFAULT);
db()->prepare('INSERT INTO users(email_norm,password_hash,role,active) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash), role="admin", active=1, session_version=session_version+1')
    ->execute([$email,$hash,'admin']);
echo "Admin ready: $email\n";
