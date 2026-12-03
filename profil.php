<?php
require __DIR__ . '/config.php';

$u = require_login();
$uid = (int)$u['id'];
$errors = [];
$form = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $form = $_POST['aksi'] ?? '';

    if ($form === 'profil') {
        $nama  = trim((string)($_POST['nama'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        if ($nama === '' || mb_strlen($nama) > 100) $errors[] = 'Nama wajib diisi (maksimal 100 karakter).';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) $errors[] = 'Format email tidak valid.';
        if (!$errors) {
            $st = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
            $st->execute([$email, $uid]);
            if ($st->fetch()) $errors[] = 'Email sudah dipakai akun lain.';
        }
        if (!$errors) {
            db()->prepare('UPDATE users SET nama = ?, email = ? WHERE id = ?')->execute([$nama, $email, $uid]);
            flash('Data berhasil diubah');
            redirect('profil.php');
        }
    } elseif ($form === 'password') {
        $lama = (string)($_POST['lama'] ?? '');
        $baru = (string)($_POST['baru'] ?? '');
        $ulang = (string)($_POST['ulang'] ?? '');
        $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$uid]);
        if (!password_verify($lama, (string)$st->fetchColumn())) $errors[] = 'Password lama salah.';
        elseif (strlen($baru) < 8) $errors[] = 'Password baru minimal 8 karakter.';
        elseif ($baru !== $ulang) $errors[] = 'Konfirmasi password baru tidak sama.';
        if (!$errors) {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($baru, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
            flash('Data berhasil diubah');
            redirect('profil.php');
        }
    } elseif ($form === 'tampilan') {
        $tema = (string)($_POST['tema'] ?? '');
        $mode = (string)($_POST['mode'] ?? '');
        if (!isset(TEMA[$tema])) $errors[] = 'Pilihan warna tema tidak valid.';
        if (!isset(MODE[$mode])) $errors[] = 'Pilihan mode tidak valid.';
        if (!$errors) {
            db()->prepare('UPDATE users SET tema = ?, mode = ? WHERE id = ?')->execute([$tema, $mode, $uid]);
            flash('Data berhasil diubah');
            redirect('profil.php');
        }
    }
}

$st = db()->prepare("SELECT COUNT(*) FROM kebun WHERE user_id = ?");
$st->execute([$uid]);
$nKebun = (int)$st->fetchColumn();
$st = db()->prepare("SELECT COUNT(*) FROM tanaman t JOIN kebun k ON k.id = t.kebun_id JOIN status_tanaman s ON s.id = t.status_id WHERE k.user_id = ? AND s.tipe = 'aktif'");
$st->execute([$uid]);
$nTanaman = (int)$st->fetchColumn();

$err = fn(string $f) => $form === $f && $errors ? '<div class="alert" style="margin-bottom:12px">' . implode('<br>', array_map('e', $errors)) . '</div>' : '';
$val = fn(string $k, string $def) => $form === 'profil' && $errors ? (string)($_POST[$k] ?? '') : $def;

page_head('Profil · ' . APP_NAME, $u);
topbar($u, 'profil');
?>
<div class="wrap">
  <div class="page-h"><div><h1>Profil &amp; tampilan</h1><p class="sub">Atur data akun dan warna aplikasi sesuai seleramu.</p></div></div>

  <div class="prof">
    <aside class="prof-card">
      <div class="avatar"><?= e(mb_strtoupper(mb_substr(trim($u['nama']), 0, 1))) ?></div>
      <h2><?= e($u['nama']) ?></h2>
      <p><?= e($u['email']) ?></p>
      <p style="margin-top:10px"><?= $nKebun ?> kebun · <?= $nTanaman ?> tanaman aktif</p>
      <p>Bergabung <?= e(date('j/n/Y', strtotime($u['created_at']))) ?></p>
    </aside>

    <div>
      <section class="prof-sec">
        <h3>🎨 Tampilan</h3>
        <p class="hint">Pilih warna tema dan mode terang/gelap. Pratinjau langsung terlihat sebelum disimpan.</p>
        <?= $err('tampilan') ?>
        <form method="post" id="f-tema">
          <?= csrf_field() ?><input type="hidden" name="aksi" value="tampilan">
          <div class="swatches">
            <?php foreach (TEMA as $key => [$label, $terang, $gelap]): ?>
              <label class="sw-opt"><input type="radio" name="tema" value="<?= e($key) ?>" <?= $u['tema'] === $key ? 'checked' : '' ?>>
                <span><i style="background:linear-gradient(135deg,<?= $terang ?> 50%,<?= $gelap ?> 50%)"></i><?= e($label) ?></span></label>
            <?php endforeach; ?>
          </div>
          <p class="hint" style="margin:16px 0 8px">Mode</p>
          <div class="modes">
            <?php foreach (MODE as $key => $label): ?>
              <label class="sw-opt"><input type="radio" name="mode" value="<?= e($key) ?>" <?= $u['mode'] === $key ? 'checked' : '' ?>>
                <span><?= ['auto' => '🖥️', 'light' => '☀️', 'dark' => '🌙'][$key] ?> <?= e($label) ?></span></label>
            <?php endforeach; ?>
          </div>
          <div class="acts"><button class="btn">Simpan tampilan</button></div>
        </form>
      </section>

      <section class="prof-sec">
        <h3>👤 Data profil</h3>
        <p class="hint">Nama tampil di bilah atas, email dipakai untuk masuk.</p>
        <?= $err('profil') ?>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="aksi" value="profil">
          <div class="f">
            <div><label>Nama<input name="nama" value="<?= e($val('nama', $u['nama'])) ?>" maxlength="100" required></label></div>
            <div><label>Email<input type="email" name="email" value="<?= e($val('email', $u['email'])) ?>" maxlength="150" required></label></div>
          </div>
          <div class="acts"><button class="btn">Simpan profil</button></div>
        </form>
      </section>

      <section class="prof-sec">
        <h3>🔒 Ganti password</h3>
        <p class="hint">Minimal 8 karakter.</p>
        <?= $err('password') ?>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="aksi" value="password">
          <div class="f">
            <div class="w"><label>Password lama<input type="password" name="lama" required autocomplete="current-password"></label></div>
            <div><label>Password baru<input type="password" name="baru" minlength="8" required autocomplete="new-password"></label></div>
            <div><label>Ulangi password baru<input type="password" name="ulang" minlength="8" required autocomplete="new-password"></label></div>
          </div>
          <div class="acts"><button class="btn">Ganti password</button></div>
        </form>
      </section>
    </div>
  </div>
</div>

<script>
// pratinjau tema langsung saat memilih
document.getElementById("f-tema").addEventListener("change",e=>{
  const r=document.documentElement;
  if(e.target.name==="tema")r.dataset.accent=e.target.value;
  if(e.target.name==="mode"){if(e.target.value==="auto")delete r.dataset.theme;else r.dataset.theme=e.target.value}
});
</script>
<?php page_foot();
