<?php
require __DIR__ . '/config.php';

if (current_user()) redirect('kebun.php');

$errors = [];
$nama = $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama  = trim((string)($_POST['nama'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password2'] ?? '');

    if (!csrf_ok($_POST['csrf'] ?? null)) $errors[] = 'Sesi formulir kedaluwarsa, silakan coba lagi.';
    if ($nama === '') $errors[] = 'Nama wajib diisi.';
    elseif (mb_strlen($nama) > 100) $errors[] = 'Nama maksimal 100 karakter.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) $errors[] = 'Format email tidak valid.';
    if (strlen($pass) < 8) $errors[] = 'Password minimal 8 karakter.';
    elseif ($pass !== $pass2) $errors[] = 'Konfirmasi password tidak sama.';

    $lama = null;
    if (!$errors) {
        $st = db()->prepare('SELECT id, dihapus_at FROM users WHERE email = ?');
        $st->execute([$email]);
        $lama = $st->fetch();
        if ($lama && $lama['dihapus_at'] === null) $errors[] = 'Email sudah terdaftar. Silakan masuk.';
    }
    if (!$errors) {
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        if ($lama) {
            // akun pernah dihapus admin tapi data kebunnya disimpan -> aktifkan lagi, data kembali
            db()->prepare("UPDATE users SET nama = ?, password_hash = ?, tema = 'hijau', mode = 'auto',
                           dihapus_at = NULL, sesi_versi = sesi_versi + 1 WHERE id = ?")
                ->execute([$nama, $hash, $lama['id']]);
            $st = db()->prepare('SELECT COUNT(*) FROM kebun WHERE user_id = ?');
            $st->execute([$lama['id']]);
            $n = (int)$st->fetchColumn();
            flash($n ? "Registrasi berhasil, $n kebun lama Anda dipulihkan. Silakan login." : 'Registrasi berhasil. Silakan login.');
        } else {
            db()->prepare('INSERT INTO users (nama, email, password_hash) VALUES (?, ?, ?)')
                ->execute([$nama, $email, $hash]);
            flash('Registrasi berhasil. Silakan login.');
        }
        // tidak langsung masuk: pengguna login ulang di halaman login (email sudah terisi)
        $_SESSION['login_email'] = $email;
        redirect('login.php');
    }
}

page_head('Daftar · ' . APP_NAME, null);
?>
<main class="auth">
  <div class="auth-card">
    <div class="auth-logo">🌱</div>
    <h1>Daftar akun</h1>
    <p class="sub">Mulai catat kebun hidroponikmu</p>
    <?php if ($errors): ?><div class="alert"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <label>Nama<input name="nama" value="<?= e($nama) ?>" maxlength="100" required autofocus autocomplete="name"></label>
      <label>Email<input type="email" name="email" value="<?= e($email) ?>" maxlength="150" required autocomplete="email"></label>
      <label>Password<input type="password" name="password" minlength="8" required autocomplete="new-password" placeholder="Minimal 8 karakter"></label>
      <label>Ulangi password<input type="password" name="password2" minlength="8" required autocomplete="new-password"></label>
      <button class="btn">Daftar</button>
    </form>
    <p class="auth-alt">Sudah punya akun? <a href="login.php">Masuk</a></p>
  </div>
</main>
<?php page_foot();
