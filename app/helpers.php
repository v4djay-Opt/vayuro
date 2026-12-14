<?php
declare(strict_types=1);

function e(?string $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function money(int $paise): string { return '₹' . number_format($paise / 100, $paise % 100 ? 2 : 0); }
function now(): string { return gmdate('Y-m-d H:i:s'); }
function app_url(string $path = ''): string { return rtrim(env('APP_URL', 'http://localhost:8080'), '/') . '/' . ltrim($path, '/'); }
function redirect(string $path): never { header('Location: ' . (str_starts_with($path, 'http') ? $path : app_url($path))); exit; }
function csrf_token(): string { if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32)); return $_SESSION['_csrf']; }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function require_csrf(): void { if (!hash_equals($_SESSION['_csrf'] ?? '', $_POST['_csrf'] ?? '')) { http_response_code(419); exit('Invalid CSRF token'); } }
function flash(string $key, ?string $value = null): ?string { if ($value !== null) { $_SESSION['_flash'][$key] = $value; return null; } $v = $_SESSION['_flash'][$key] ?? null; unset($_SESSION['_flash'][$key]); return $v; }
function setting(string $key, mixed $default = null): mixed { $st=db()->prepare('SELECT setting_value FROM settings WHERE setting_key=?'); $st->execute([$key]); $v=$st->fetchColumn(); return $v===false ? env(strtoupper($key), $default) : $v; }
function set_setting(string $key, string $value): void { db()->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute([$key, $value]); }
function intv(mixed $v): int { return (int)$v; }
function audit(?int $actor, string $action, string $type, ?string $id, array $details = []): void { db()->prepare('INSERT INTO audit_log(actor_user_id,action,resource_type,resource_id,details) VALUES(?,?,?,?,?)')->execute([$actor,$action,$type,$id,json_encode($details,JSON_UNESCAPED_SLASHES)]); }
function paginate_limit(): int { return 25; }
function round_half_up(float $n): int { return (int)floor($n + 0.5); }
function display_datetime(?string $utc): string { if(!$utc) return 'Pending'; $d=new DateTimeImmutable($utc.' UTC'); return $d->setTimezone(new DateTimeZone((string)env('APP_TIMEZONE','Asia/Kolkata')))->format('d M Y, g:i A'); }

function client_ip_hash(): string { return hash('sha256',(string)($_SERVER['REMOTE_ADDR'] ?? 'cli')); }
function rate_limit_exceeded(string $action,string $subject,int $maxAttempts,int $windowSeconds): bool
{
    $key=hash('sha256',$action.'|'.$subject.'|'.client_ip_hash());
    db()->beginTransaction();
    db()->prepare('INSERT IGNORE INTO rate_limits(rate_key,window_started_at,attempts) VALUES(?,UTC_TIMESTAMP(),0)')->execute([$key]);
    $st=db()->prepare('SELECT * FROM rate_limits WHERE rate_key=? FOR UPDATE');$st->execute([$key]);$row=$st->fetch();
    $elapsed=time()-strtotime((string)$row['window_started_at'].' UTC');
    $attempts=(int)$row['attempts'];
    if($elapsed>=$windowSeconds){$attempts=0;db()->prepare('UPDATE rate_limits SET window_started_at=UTC_TIMESTAMP(),attempts=0 WHERE rate_key=?')->execute([$key]);}
    $attempts++;
    db()->prepare('UPDATE rate_limits SET attempts=? WHERE rate_key=?')->execute([$attempts,$key]);
    db()->commit();
    return $attempts>$maxAttempts;
}
function enforce_rate_limit(string $action,string $subject,int $maxAttempts,int $windowSeconds): void
{
    if(rate_limit_exceeded($action,$subject,$maxAttempts,$windowSeconds)){http_response_code(429);page('Try again later','<div class="error"><h1>Too many attempts</h1><p>Please wait a few minutes and try again.</p></div>');exit;}
}
