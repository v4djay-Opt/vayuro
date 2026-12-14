<?php
declare(strict_types=1);

final class AuthService
{
    public static function user(): ?array
    {
        if (empty($_SESSION['user_id'])) return null;
        $st=db()->prepare('SELECT * FROM users WHERE id=? AND active=1'); $st->execute([(int)$_SESSION['user_id']]); $u=$st->fetch();
        if (!$u || (int)$u['session_version'] !== (int)($_SESSION['session_version'] ?? -1)) { self::logout(); return null; }
        if ($u['role']==='creator') {
            $st=db()->prepare('SELECT * FROM creators WHERE user_id=?'); $st->execute([(int)$u['id']]); $c=$st->fetch();
            if (!$c || !(int)$c['active']) { self::logout(); return null; }
            $u['creator']=$c;
        }
        return $u;
    }
    public static function login(string $email, string $password, string $role): bool
    {
        $key='login_'.sha1($email.$role); $_SESSION[$key] = $_SESSION[$key] ?? []; $_SESSION[$key]=array_filter($_SESSION[$key],fn($t)=>$t>time()-900);
        if (count($_SESSION[$key])>=8) return false;
        $st=db()->prepare('SELECT * FROM users WHERE email_norm=? AND role=? AND active=1'); $st->execute([strtolower(trim($email)),$role]); $u=$st->fetch();
        $_SESSION[$key][]=time();
        if (!$u || !password_verify($password,$u['password_hash'])) return false;
        if ($role==='creator') {
            $st=db()->prepare('SELECT active FROM creators WHERE user_id=?'); $st->execute([(int)$u['id']]); $c=$st->fetch();
            if (!$c || !(int)$c['active']) return false;
        }
        session_regenerate_id(true); $_SESSION['user_id']=(int)$u['id']; $_SESSION['session_version']=(int)$u['session_version']; return true;
    }
    public static function logout(): void { unset($_SESSION['user_id'],$_SESSION['session_version']); }
    public static function requireAdmin(): array { $u=self::user(); if(!$u || $u['role']!=='admin') redirect('/login/admin'); return $u; }
    public static function requireCreator(): array { $u=self::user(); if(!$u || $u['role']!=='creator') redirect('/login/creator'); return $u; }
    public static function issueInvite(int $creatorId, int $adminId): string
    {
        $token=bin2hex(random_bytes(32)); $hash=hash('sha256',$token);
        db()->beginTransaction();
        db()->prepare('UPDATE invites SET revoked_at=UTC_TIMESTAMP() WHERE creator_id=? AND consumed_at IS NULL AND revoked_at IS NULL')->execute([$creatorId]);
        db()->prepare('INSERT INTO invites(creator_id,token_hash,expires_at,issued_by) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 48 HOUR),?)')->execute([$creatorId,$hash,$adminId]);
        db()->commit();
        return app_url('/invite/'.$token);
    }
    public static function acceptInvite(string $token, string $password): bool
    {
        if (strlen($password)<10) return false;
        $hash=hash('sha256',$token); db()->beginTransaction();
        $st=db()->prepare('SELECT i.*,c.user_id FROM invites i JOIN creators c ON c.id=i.creator_id WHERE i.token_hash=? AND i.consumed_at IS NULL AND i.revoked_at IS NULL AND i.expires_at>UTC_TIMESTAMP() FOR UPDATE');
        $st->execute([$hash]); $inv=$st->fetch();
        if(!$inv){db()->rollBack();return false;}
        db()->prepare('UPDATE invites SET consumed_at=UTC_TIMESTAMP() WHERE id=? AND consumed_at IS NULL')->execute([(int)$inv['id']]);
        db()->prepare('UPDATE users SET password_hash=?, active=1, session_version=session_version+1 WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),(int)$inv['user_id']]);
        db()->commit(); audit(null,'invite_accepted','creator',(string)$inv['creator_id'],[]); return true;
    }
    public static function pauseCreator(int $creatorId, bool $active): void
    {
        db()->prepare('UPDATE creators SET active=? WHERE id=?')->execute([$active?1:0,$creatorId]);
        db()->prepare('UPDATE users u JOIN creators c ON c.user_id=u.id SET u.session_version=u.session_version+1 WHERE c.id=?')->execute([$creatorId]);
        audit(null,$active?'creator_reactivated':'creator_paused','creator',(string)$creatorId,[]);
    }
}
