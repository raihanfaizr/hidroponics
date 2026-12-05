<?php
// Sesi login, CSRF, dan pesan flash

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
    session_name('kmhidro');
    session_start();
}

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** User yang sedang login (array) atau null */
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            // akun yang dihapus admin, atau sesi dari sebelum reset password, tidak berlaku lagi
            $st = db()->prepare('SELECT id, nama, email, tema, mode, created_at FROM users
                                 WHERE id = ? AND dihapus_at IS NULL AND sesi_versi = ?');
            $st->execute([$_SESSION['user_id'], (int)($_SESSION['user_ver'] ?? 0)]);
            $user = $st->fetch() ?: null;
            if (!$user) unset($_SESSION['user_id'], $_SESSION['user_ver']);
        }
    }
    return $user;
}

/** Halaman yang wajib login: kalau belum, arahkan ke login.php */
function require_login(): array
{
    $u = current_user();
    if (!$u) {
        flash('Silakan masuk terlebih dahulu', true);
        redirect('login.php');
    }
    return $u;
}

function login_user(int $id): void
{
    session_regenerate_id(true);
    $st = db()->prepare('SELECT sesi_versi FROM users WHERE id = ?');
    $st->execute([$id]);
    $_SESSION['user_id'] = $id;
    $_SESSION['user_ver'] = (int)$st->fetchColumn();
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ---- CSRF ----
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function csrf_ok(?string $token): bool
{
    return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}
/** Untuk form POST biasa */
function check_csrf(): void
{
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        flash('Sesi formulir kedaluwarsa, silakan coba lagi', true);
        redirect($_SERVER['REQUEST_URI']);
    }
}

// ---- pesan flash (ditampilkan sebagai notifikasi di halaman berikutnya) ----
function flash(string $msg, bool $err = false): void
{
    $_SESSION['flash'] = ['msg' => $msg, 'err' => $err];
}
function take_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}
