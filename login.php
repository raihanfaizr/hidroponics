<?php
require __DIR__ . '/config.php';

if (current_user()) redirect('kebun.php');

$error = '';
// email dari halaman daftar (setelah registrasi berhasil) langsung terisi
$email = (string)($_SESSION['login_email'] ?? '');
unset($_SESSION['login_email']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = 'Sesi formulir kedaluwarsa, silakan coba lagi.';
    } elseif ($email === '' || $pass === '') {
        $error = 'Email dan password wajib diisi.';
    } else {
        $st = db()->prepare('SELECT id, password_hash FROM users WHERE email = ? AND dihapus_at IS NULL');
        $st->execute([$email]);
        $u = $st->fetch();
        if ($u && password_verify($pass, $u['password_hash'])) {
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            }
            login_user((int)$u['id']);
            flash('Login berhasil. Selamat datang!');
            redirect('kebun.php');
        }
        $error = 'Email atau password salah.';
    }
}

page_head('Masuk · ' . APP_NAME, null);
?>
<main class="auth">
  <div class="auth-card">
    <div class="auth-logo">🌱</div>
    <h1>Masuk</h1>
    <p class="sub">Catatan tumbuh kembang hidroponik rumahan</p>
    <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <label>Email<input type="email" name="email" value="<?= e($email) ?>" required <?= $email === '' ? 'autofocus' : '' ?> autocomplete="email"></label>
      <label>Password<input type="password" name="password" required <?= $email !== '' ? 'autofocus' : '' ?> autocomplete="current-password"></label>
      <button class="btn">Masuk</button>
    </form>
    <p class="auth-alt">Belum punya akun? <a href="register.php">Daftar sekarang</a></p>
  </div>
</main>
<?php page_foot();
