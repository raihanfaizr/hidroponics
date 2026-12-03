<?php
// Login admin (1 akun, tabel admin id = 1). Sesi admin terpisah dari sesi user biasa.

function current_admin(): ?array
{
    static $admin = false;
    if ($admin === false) {
        $admin = null;
        if (!empty($_SESSION['admin_id'])) {
            $st = db()->prepare('SELECT id, username, pw_bawaan, updated_at FROM admin WHERE id = ?');
            $st->execute([$_SESSION['admin_id']]);
            $admin = $st->fetch() ?: null;
            if (!$admin) unset($_SESSION['admin_id']);
        }
    }
    return $admin;
}

function admin_login(string $username, string $password): bool
{
    $st = db()->prepare('SELECT id, password_hash FROM admin WHERE username = ?');
    $st->execute([$username]);
    $a = $st->fetch();
    if (!$a || !password_verify($password, $a['password_hash'])) {
        usleep(700000); // perlambat tebakan password
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$a['id'];
    return true;
}

function admin_logout(): void
{
    unset($_SESSION['admin_id']);
    session_regenerate_id(true);
}
