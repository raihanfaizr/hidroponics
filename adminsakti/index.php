<?php
/*
 * Panel admin: /hidroponics/adminsakti/
 *   ?p=ringkasan | tanaman | catatan | akun
 *   - Tanaman: jenis, jenis panen, status, kondisi
 *   - Catatan: kategori
 * Hanya 1 akun admin (tabel admin, id = 1). Username & password bisa diganti di ?p=akun.
 */
require dirname(__DIR__) . '/config.php';

// Pilihan global yang dikelola admin, dikelompokkan per grup (menu)
const PILIHAN = [
    'jenis'    => ['grup' => 'tanaman', 'table' => 'jenis_tanaman', 'label' => 'Jenis tanaman', 'satuan' => 'Jenis', 'max' => 60,
                   'pakai' => ['tanaman', 'jenis_id', 'tanaman'], 'contoh' => 'Contoh: Microgreens',
                   'hint'  => 'Pilihan “Jenis” di form tanaman, juga dipakai untuk filter tabel pertumbuhan.'],
    'panen'    => ['grup' => 'tanaman', 'table' => 'jenis_panen', 'label' => 'Jenis panen', 'satuan' => 'Jenis panen', 'max' => 50,
                   'pakai' => ['tanaman', 'jenis_panen_id', 'tanaman'], 'contoh' => 'Contoh: Panen 3 kali',
                   'hint'  => 'Pilihan “Jenis panen” di form tanaman. Sekali panen: tanaman otomatis masuk “Tanaman selesai” setelah tanggal panen lewat. Berulang: ditandai 🔁 dan tidak otomatis selesai.'],
    'status'   => ['grup' => 'tanaman', 'table' => 'status_tanaman', 'label' => 'Status tanaman', 'satuan' => 'Status', 'max' => 50,
                   'pakai' => ['tanaman', 'status_id', 'tanaman'], 'contoh' => 'Contoh: Pembibitan',
                   'hint'  => 'Pilihan “Status” di form tanaman. Tipe menentukan tanaman tampil di Tabel pertumbuhan (aktif), di kelompok Tanaman selesai (selesai), atau di Rencana tanam (rencana).'],
    'kondisi'  => ['grup' => 'tanaman', 'table' => 'kondisi', 'label' => 'Kondisi tanaman', 'satuan' => 'Kondisi', 'max' => 50,
                   'pakai' => ['tanaman', 'kondisi_id', 'tanaman'], 'contoh' => 'Contoh: Layu',
                   'hint'  => 'Pilihan di kolom “Kondisi & catatan” pada tabel pertumbuhan. Warna dipakai untuk label kondisinya.'],
    'kategori' => ['grup' => 'catatan', 'table' => 'kategori', 'label' => 'Kategori catatan', 'satuan' => 'Kategori', 'max' => 60,
                   'pakai' => ['catatan', 'kategori_id', 'catatan'], 'contoh' => 'Contoh: Benih & bibit',
                   'hint'  => 'Pilihan kategori di menu “Catatan tanaman”, juga dipakai untuk filter catatan.'],
];
const HALAMAN = ['ringkasan' => 'Ringkasan', 'pengguna' => 'Pengguna', 'tanaman' => 'Tanaman', 'catatan' => 'Catatan', 'akun' => 'Akun admin'];
const PER_HAL = 20; // baris per halaman daftar pengguna
const GRUP = [
    'tanaman' => ['🌱', 'Pengaturan tanaman', 'Pilihan yang muncul saat pengguna menambah atau mengubah tanaman.'],
    'catatan' => ['📝', 'Pengaturan catatan', 'Pilihan yang muncul saat pengguna menambah atau mengubah catatan.'],
];
const TIPE_STATUS = ['aktif' => 'Aktif (Tabel pertumbuhan)', 'selesai' => 'Selesai (kelompok Tanaman selesai)', 'rencana' => 'Rencana (Rencana tanam)'];
const BADGE_STATUS = ['aktif' => ['Aktif', 'background:var(--green)'], 'selesai' => ['Selesai', 'background:var(--red)'], 'rencana' => ['Rencana', 'background:var(--muted)']];

$p = isset(HALAMAN[$_GET['p'] ?? '']) ? $_GET['p'] : 'ringkasan';
$admin = current_admin();
$self = 'index.php?p=' . $p;
$loginError = '';
$akunErrors = [];

// ================= aksi (POST) =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if (!$admin) {
        // ---- login ----
        if (!csrf_ok($_POST['csrf'] ?? null)) {
            $loginError = 'Sesi formulir kedaluwarsa, silakan coba lagi.';
        } elseif (admin_login(trim((string)($_POST['username'] ?? '')), (string)($_POST['password'] ?? ''))) {
            flash('Berhasil masuk sebagai admin');
            redirect('index.php');
        } else {
            $loginError = 'Username atau password salah.';
        }
    } else {
        check_csrf();
        $pdo = db();

        if ($aksi === 'logout') {
            admin_logout();
            flash('Anda sudah keluar dari panel admin');
            redirect('index.php');
        }

        // ---- tambah / ubah / hapus pilihan ----
        $o = (string)($_POST['o'] ?? '');
        if (isset(PILIHAN[$o]) && in_array($aksi, ['simpan', 'hapus'], true)) {
            $cfg = PILIHAN[$o];
            $t = $cfg['table'];
            $id = (int)($_POST['id'] ?? 0);
            $back = 'index.php?p=' . $cfg['grup'] . '#' . $o;
            $lama = null;
            if ($id) {
                $st = $pdo->prepare("SELECT * FROM $t WHERE id = ?");
                $st->execute([$id]);
                $lama = $st->fetch();
                if (!$lama) { flash('Data tidak ditemukan', true); redirect($back); }
            }
            // status: setiap tipe (aktif, selesai, rencana) harus tetap punya minimal satu pilihan
            $satuSatunya = function (string $tipe) use ($pdo): bool {
                $st = $pdo->prepare('SELECT COUNT(*) FROM status_tanaman WHERE tipe = ?');
                $st->execute([$tipe]);
                return (int)$st->fetchColumn() <= 1;
            };

            if ($aksi === 'simpan') {
                $nama = mb_substr(trim((string)($_POST['nama'] ?? '')), 0, $cfg['max']);
                if ($nama === '') { flash("Nama {$cfg['satuan']} wajib diisi", true); redirect($back); }
                $st = $pdo->prepare("SELECT 1 FROM $t WHERE nama = ? AND id <> ?");
                $st->execute([$nama, $id]);
                if ($st->fetch()) { flash("{$cfg['satuan']} “{$nama}” sudah ada", true); redirect($back); }

                $row = ['nama' => $nama];
                if ($o === 'kondisi') {
                    $warna = strtolower((string)($_POST['warna'] ?? ''));
                    $row['warna'] = preg_match('/^#[0-9a-f]{6}$/', $warna) ? $warna : '#2a9086';
                    $row['perlu_perhatian'] = empty($_POST['perlu']) ? 0 : 1;
                }
                if ($o === 'panen') {
                    $row['berulang'] = empty($_POST['berulang']) ? 0 : 1;
                }
                if ($o === 'status') {
                    $tipe = (string)($_POST['tipe'] ?? '');
                    $row['tipe'] = isset(TIPE_STATUS[$tipe]) ? $tipe : 'aktif';
                    if ($lama && $lama['tipe'] !== $row['tipe'] && $satuSatunya($lama['tipe'])) {
                        flash("Tipe tidak bisa diganti: “{$lama['nama']}” satu-satunya status bertipe {$lama['tipe']}. Tambahkan status {$lama['tipe']} lain dulu", true);
                        redirect($back);
                    }
                }
                if ($id) {
                    $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($row)));
                    $pdo->prepare("UPDATE $t SET $set WHERE id = ?")->execute([...array_values($row), $id]);
                    flash('Data berhasil diubah');
                } else {
                    $cols = implode(', ', array_keys($row));
                    $pdo->prepare("INSERT INTO $t ($cols) VALUES (" . rtrim(str_repeat('?, ', count($row)), ', ') . ')')
                        ->execute(array_values($row));
                    flash('Data berhasil ditambahkan');
                }
            } else {
                [$ut, $uc, $un] = $cfg['pakai'];
                $st = $pdo->prepare("SELECT COUNT(*) FROM $ut WHERE $uc = ?");
                $st->execute([$id]);
                if ($n = (int)$st->fetchColumn()) {
                    flash("Tidak bisa dihapus: masih dipakai $n $un. Ubah namanya saja, atau ganti dulu pilihan di $un tersebut", true);
                } elseif ($o === 'panen' && (int)$pdo->query('SELECT COUNT(*) FROM jenis_panen')->fetchColumn() <= 1) {
                    flash("Tidak bisa dihapus: “{$lama['nama']}” satu-satunya jenis panen", true);
                } elseif ($o === 'status' && $satuSatunya($lama['tipe'])) {
                    flash("Tidak bisa dihapus: “{$lama['nama']}” satu-satunya status bertipe {$lama['tipe']}", true);
                } else {
                    $pdo->prepare("DELETE FROM $t WHERE id = ?")->execute([$id]);
                    flash('Data berhasil dihapus');
                }
            }
            redirect($back);
        }

        // ---- pengguna: reset password / hapus akun ----
        if ($p === 'pengguna' && in_array($aksi, ['user_reset', 'user_hapus'], true)) {
            $back = $_SERVER['REQUEST_URI']; // kembali ke daftar dengan filter yang sama
            $st = $pdo->prepare('SELECT id, nama, dihapus_at FROM users WHERE id = ?');
            $st->execute([(int)($_POST['id'] ?? 0)]);
            $usr = $st->fetch();
            if (!$usr) { flash('Pengguna tidak ditemukan', true); redirect($back); }

            if ($aksi === 'user_reset') {
                $pw = (string)($_POST['password'] ?? '');
                if ($usr['dihapus_at'] !== null) { flash('Akun ini sudah dihapus', true); redirect($back); }
                if (strlen($pw) < 8) { flash('Password baru minimal 8 karakter', true); redirect($back); }
                // sesi_versi naik -> user yang sedang login otomatis keluar
                $pdo->prepare('UPDATE users SET password_hash = ?, sesi_versi = sesi_versi + 1 WHERE id = ?')
                    ->execute([password_hash($pw, PASSWORD_DEFAULT), $usr['id']]);
                flash('Data berhasil diubah');
            } else {
                $mode = $_POST['mode'] ?? '';
                if ($mode === 'simpan' && $usr['dihapus_at'] === null) {
                    // hapus akun saja: data kebun disimpan, kembali kalau email yang sama mendaftar lagi
                    $pdo->prepare('UPDATE users SET dihapus_at = NOW(), password_hash = ?, sesi_versi = sesi_versi + 1 WHERE id = ?')
                        ->execute([password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $usr['id']]);
                    flash('Data berhasil dihapus');
                } elseif ($mode === 'semua') {
                    // hapus akun + semua kebun (tempat, tanaman, catatan ikut terhapus lewat ON DELETE CASCADE)
                    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$usr['id']]);
                    flash('Data berhasil dihapus');
                } else {
                    flash('Pilihan hapus tidak valid', true);
                }
            }
            redirect($back);
        }

        // ---- ganti username / password admin ----
        if ($p === 'akun' && $aksi === 'akun') {
            $username = trim((string)($_POST['username'] ?? ''));
            $lama  = (string)($_POST['lama'] ?? '');
            $baru  = (string)($_POST['baru'] ?? '');
            $ulang = (string)($_POST['ulang'] ?? '');
            $st = $pdo->prepare('SELECT password_hash FROM admin WHERE id = ?');
            $st->execute([$admin['id']]);
            if (!password_verify($lama, (string)$st->fetchColumn())) $akunErrors[] = 'Password saat ini salah.';
            if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) $akunErrors[] = 'Username 3–50 karakter: huruf, angka, titik, minus, atau garis bawah.';
            if ($baru !== '' && strlen($baru) < 8) $akunErrors[] = 'Password baru minimal 8 karakter.';
            elseif ($baru !== $ulang) $akunErrors[] = 'Konfirmasi password baru tidak sama.';
            if (!$akunErrors) {
                if ($baru !== '') {
                    $pdo->prepare('UPDATE admin SET username = ?, password_hash = ?, pw_bawaan = 0 WHERE id = ?')
                        ->execute([$username, password_hash($baru, PASSWORD_DEFAULT), $admin['id']]);
                    session_regenerate_id(true);
                } else {
                    $pdo->prepare('UPDATE admin SET username = ? WHERE id = ?')->execute([$username, $admin['id']]);
                }
                flash('Data berhasil diubah');
                redirect($self);
            }
        }
        if (!$akunErrors) redirect($self);
    }
}

// ================= tampilan: login =================
if (!$admin) {
    page_head('Admin · ' . APP_NAME, null, '', '../');
    ?>
<main class="auth">
  <div class="auth-card">
    <div class="auth-logo">🛡️</div>
    <h1>Panel Admin</h1>
    <p class="sub"><?= e(APP_NAME) ?></p>
    <?php if ($loginError): ?><div class="alert"><?= e($loginError) ?></div><?php endif; ?>
    <form method="post" action="index.php" novalidate>
      <?= csrf_field() ?>
      <label>Username<input name="username" required autofocus autocomplete="username"></label>
      <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
      <button class="btn">Masuk</button>
    </form>
  </div>
</main>
<?php
    page_foot();
    exit;
}

// ================= tampilan: panel =================
$pdo = db();

/** Satu blok pilihan (tabel + tombol tambah) */
function blok_pilihan(string $o): void
{
    $cfg = PILIHAN[$o];
    [$ut, $uc, $un] = $cfg['pakai'];
    $rows = db()->query("SELECT x.*, (SELECT COUNT(*) FROM $ut WHERE $ut.$uc = x.id) dipakai FROM {$cfg['table']} x ORDER BY x.id")->fetchAll();
    $ekstra = ['kondisi' => 'Statistik', 'status' => 'Tipe', 'panen' => 'Panen'][$o] ?? '';
    if ($o === 'status') { // urut: aktif, selesai, rencana
        $urut = array_flip(array_keys(TIPE_STATUS));
        usort($rows, fn($a, $b) => [$urut[$a['tipe']], $a['id']] <=> [$urut[$b['tipe']], $b['id']]);
    }
    ?>
  <section class="adm-sec" id="<?= $o ?>" data-o="<?= $o ?>" data-satuan="<?= e(mb_strtolower($cfg['satuan'])) ?>" data-un="<?= e($un) ?>" data-contoh="<?= e($cfg['contoh']) ?>" data-max="<?= $cfg['max'] ?>">
    <div class="bar"><h2><?= e($cfg['label']) ?> <span class="fase">(<?= count($rows) ?>)</span></h2><button class="btn sm" data-a="add">Tambah <?= e(mb_strtolower($cfg['satuan'])) ?></button></div>
    <p class="fase" style="margin:-6px 0 10px"><?= e($cfg['hint']) ?></p>
    <div class="tw"><table style="min-width:480px">
      <thead><tr><th><?= e($cfg['satuan']) ?></th><?= $ekstra ? '<th>' . $ekstra . '</th>' : '' ?><th>Dipakai</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr data-id="<?= (int)$r['id'] ?>" data-nama="<?= e($r['nama']) ?>" data-warna="<?= e($r['warna'] ?? '') ?>" data-perlu="<?= (int)($r['perlu_perhatian'] ?? 0) ?>" data-tipe="<?= e($r['tipe'] ?? '') ?>" data-berulang="<?= (int)($r['berulang'] ?? 0) ?>" data-dipakai="<?= (int)$r['dipakai'] ?>">
            <td><?= $o === 'kondisi' ? '<span class="badge" style="background:' . e($r['warna']) . '">' . e($r['nama']) . '</span>' : '<span class="nm">' . e($r['nama']) . '</span>' ?></td>
            <?php if ($o === 'kondisi'): ?><td class="fase"><?= $r['perlu_perhatian'] ? 'Dihitung “perlu perhatian”' : '-' ?></td><?php endif; ?>
            <?php if ($o === 'status'): [$bl, $bs] = BADGE_STATUS[$r['tipe']] ?? BADGE_STATUS['aktif']; ?><td><span class="badge" style="<?= $bs ?>"><?= $bl ?></span></td><?php endif; ?>
            <?php if ($o === 'panen'): ?><td class="fase"><?= $r['berulang'] ? '🔁 Berulang' : 'Sekali, lalu otomatis selesai' ?></td><?php endif; ?>
            <td><?= (int)$r['dipakai'] ?> <?= e($un) ?></td>
            <td style="white-space:nowrap;text-align:right"><button class="btn ghost sm" data-a="edit">Ubah</button> <button class="btn ghost sm" data-a="del">Hapus</button></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="4" class="empty">Belum ada pilihan. Klik “Tambah”.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
<?php
}

page_head(HALAMAN[$p] . ' · Admin · ' . APP_NAME, null, '', '../');
?>
<div class="topbar"><div class="tb-in">
  <a class="brand" href="index.php"><span class="logo">🛡️</span><span>Admin <?= e(APP_NAME) ?></span></a>
  <nav class="tb-nav">
    <a href="../" target="_blank" rel="noopener">Buka aplikasi ↗</a>
    <span class="tb-name" style="color:var(--muted);font-size:14px;padding:0 6px"><?= e($admin['username']) ?></span>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="logout"><button class="tb-out">Keluar</button></form>
  </nav>
</div></div>

<div class="wrap">
  <nav class="adm-nav">
    <?php foreach (HALAMAN as $key => $label): ?>
      <a href="index.php?p=<?= $key ?>" class="<?= $p === $key ? 'on' : '' ?>"><?= isset(GRUP[$key]) ? GRUP[$key][0] . ' ' : '' ?><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($admin['pw_bawaan']): ?>
    <div class="alert" style="margin-bottom:16px">⚠️ Akun admin masih memakai password bawaan. <a class="link" href="index.php?p=akun">Ganti username &amp; password sekarang</a>.</div>
  <?php endif; ?>

<?php if ($p === 'ringkasan'):
    $n = $pdo->prepare("SELECT
        (SELECT COUNT(*) FROM users WHERE dihapus_at IS NULL) u, (SELECT COUNT(*) FROM kebun) k,
        (SELECT COUNT(*) FROM tanaman t " . SQL_JOIN_TANAMAN . " WHERE s.tipe <> 'rencana' AND NOT " . sql_selesai() . ") t,
        (SELECT COUNT(*) FROM catatan) c");
    $n->execute(['hari_ini' => date('Y-m-d')]);
    $n = $n->fetch();
    $users = $pdo->query("SELECT u.nama, u.email, u.created_at,
        (SELECT COUNT(*) FROM kebun k WHERE k.user_id = u.id) n_kebun
        FROM users u WHERE u.dihapus_at IS NULL ORDER BY u.id DESC LIMIT 5")->fetchAll();
    ?>
  <div class="stats">
    <div class="stat"><b><?= (int)$n['u'] ?></b><span>Pengguna aktif</span></div>
    <div class="stat"><b><?= (int)$n['k'] ?></b><span>Kebun</span></div>
    <div class="stat"><b><?= (int)$n['t'] ?></b><span>Tanaman sedang ditanam</span></div>
    <div class="stat"><b><?= (int)$n['c'] ?></b><span>Catatan</span></div>
  </div>
  <div class="cols" style="margin-top:0">
    <?php foreach (GRUP as $g => [$ikon, $judul]): ?>
      <div class="panel">
        <h3><?= $ikon ?> <a class="link" href="index.php?p=<?= $g ?>"><?= e($judul) ?></a></h3>
        <?php foreach (PILIHAN as $o => $cfg): if ($cfg['grup'] !== $g) continue; $rows = pilihan($cfg['table']); ?>
          <div class="rh" style="margin:10px 0 6px"><?= e($cfg['label']) ?> (<?= count($rows) ?>)</div>
          <div class="chips">
            <?php foreach ($rows as $r): ?>
              <span class="badge" style="background:<?= e($r['warna'] ?? 'var(--green)') ?>"><?= e($r['nama']) ?></span>
            <?php endforeach; ?>
            <?php if (!$rows): ?><span class="fase">Belum ada pilihan</span><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="bar" style="margin-top:24px"><h2>Pengguna terbaru</h2><a class="btn ghost sm" href="index.php?p=pengguna">Kelola semua pengguna</a></div>
  <div class="tw"><table style="min-width:480px">
    <thead><tr><th>Nama</th><th>Email</th><th>Kebun</th><th>Bergabung</th></tr></thead>
    <tbody>
      <?php foreach ($users as $r): ?>
        <tr><td class="nm"><?= e($r['nama']) ?></td><td><?= e($r['email']) ?></td><td><?= (int)$r['n_kebun'] ?></td><td><?= e(date('j/n/Y', strtotime($r['created_at']))) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$users): ?><tr><td colspan="4" class="empty">Belum ada pengguna terdaftar.</td></tr><?php endif; ?>
    </tbody>
  </table></div>

<?php elseif ($p === 'pengguna'):
    // ---- filter & pencarian ----
    $q   = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
    $sf  = in_array($_GET['s'] ?? '', ['aktif', 'dihapus'], true) ? $_GET['s'] : 'semua';
    $hal = max(1, (int)($_GET['hal'] ?? 1));
    $where = [];
    $args = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(u.nama LIKE ? OR u.email LIKE ?)';
        array_push($args, $like, $like);
    }
    if ($sf === 'aktif') $where[] = 'u.dihapus_at IS NULL';
    if ($sf === 'dihapus') $where[] = 'u.dihapus_at IS NOT NULL';
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $st = $pdo->prepare("SELECT COUNT(*) FROM users u $w");
    $st->execute($args);
    $total = (int)$st->fetchColumn();
    $jmlHal = max(1, (int)ceil($total / PER_HAL));
    $hal = min($hal, $jmlHal);
    $st = $pdo->prepare("SELECT u.id, u.nama, u.email, u.created_at, u.dihapus_at,
        (SELECT COUNT(*) FROM kebun k WHERE k.user_id = u.id) n_kebun,
        (SELECT COUNT(*) FROM tanaman t JOIN kebun k ON k.id = t.kebun_id WHERE k.user_id = u.id) n_tanaman
        FROM users u $w ORDER BY u.dihapus_at IS NOT NULL, u.id DESC LIMIT " . PER_HAL . ' OFFSET ' . (($hal - 1) * PER_HAL));
    $st->execute($args);
    $rows = $st->fetchAll();
    $jml = $pdo->query('SELECT SUM(dihapus_at IS NULL) a, SUM(dihapus_at IS NOT NULL) d, COUNT(*) s FROM users')->fetch();
    $url = fn(array $x) => 'index.php?' . http_build_query(array_filter(['p' => 'pengguna', 'q' => $q, 's' => $sf === 'semua' ? '' : $sf] + $x, fn($v) => $v !== '' && $v !== null));
    ?>
  <div class="bar"><h2>Pengguna</h2></div>
  <form class="filters" method="get" action="index.php" style="gap:10px">
    <input type="hidden" name="p" value="pengguna">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau email..." style="flex:1;min-width:200px;width:auto">
    <select name="s" style="width:auto">
      <option value="semua" <?= $sf === 'semua' ? 'selected' : '' ?>>Semua (<?= (int)$jml['s'] ?>)</option>
      <option value="aktif" <?= $sf === 'aktif' ? 'selected' : '' ?>>Aktif (<?= (int)$jml['a'] ?>)</option>
      <option value="dihapus" <?= $sf === 'dihapus' ? 'selected' : '' ?>>Dihapus, data disimpan (<?= (int)$jml['d'] ?>)</option>
    </select>
    <button class="btn sm">Cari</button>
    <?php if ($q !== '' || $sf !== 'semua'): ?><a class="btn ghost sm" href="index.php?p=pengguna">Reset</a><?php endif; ?>
  </form>
  <p class="fase" style="margin:-4px 0 10px"><?= $total ?> pengguna<?= $q !== '' ? ' cocok dengan “' . e($q) . '”' : '' ?></p>

  <div class="tw"><table style="min-width:720px">
    <thead><tr><th>Pengguna</th><th>Kebun</th><th>Tanaman</th><th>Bergabung</th><th>Status</th><th></th></tr></thead>
    <tbody id="users">
      <?php foreach ($rows as $r): $del = $r['dihapus_at'] !== null; ?>
        <tr data-id="<?= (int)$r['id'] ?>" data-nama="<?= e($r['nama']) ?>" data-email="<?= e($r['email']) ?>" data-kebun="<?= (int)$r['n_kebun'] ?>" data-tanaman="<?= (int)$r['n_tanaman'] ?>" data-del="<?= $del ? 1 : 0 ?>">
          <td><span class="nm"><?= e($r['nama']) ?></span><small><?= e($r['email']) ?></small></td>
          <td><?= (int)$r['n_kebun'] ?></td>
          <td><?= (int)$r['n_tanaman'] ?></td>
          <td><?= e(date('j/n/Y', strtotime($r['created_at']))) ?></td>
          <td><?= $del
                ? '<span class="badge" style="background:var(--muted)">Dihapus</span><small>Data disimpan sejak ' . e(date('j/n/Y', strtotime($r['dihapus_at']))) . '</small>'
                : '<span class="badge" style="background:var(--green)">Aktif</span>' ?></td>
          <td style="white-space:nowrap;text-align:right">
            <?php if (!$del): ?><button class="btn ghost sm" data-a="reset">Reset password</button><?php endif; ?>
            <button class="btn ghost sm" data-a="del"><?= $del ? 'Hapus permanen' : 'Hapus' ?></button>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="empty"><?= $q !== '' ? 'Tidak ada pengguna yang cocok.' : 'Belum ada pengguna.' ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>

  <?php if ($jmlHal > 1): ?>
    <div class="pager">
      <?php if ($hal > 1): ?><a class="btn ghost sm" href="<?= e($url(['hal' => $hal - 1])) ?>">‹ Sebelumnya</a><?php endif; ?>
      <span class="fase">Halaman <?= $hal ?> dari <?= $jmlHal ?></span>
      <?php if ($hal < $jmlHal): ?><a class="btn ghost sm" href="<?= e($url(['hal' => $hal + 1])) ?>">Berikutnya ›</a><?php endif; ?>
    </div>
  <?php endif; ?>

  <dialog id="dR"><form method="post">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="user_reset"><input type="hidden" name="id" id="r-id">
    <h3>Reset password</h3>
    <p class="fase" id="r-m" style="margin:-6px 0 12px"></p>
    <div class="f">
      <div class="w"><label>Password baru<input name="password" id="r-pw" required minlength="8" autocomplete="off" spellcheck="false" style="font-family:ui-monospace,Consolas,monospace"></label>
        <small style="color:var(--muted)">Minimal 8 karakter. Catat dan berikan ke pengguna; pengguna yang sedang login akan otomatis keluar.</small></div>
    </div>
    <div class="acts" style="justify-content:space-between">
      <span><button type="button" class="btn ghost sm" id="r-acak">Acak</button> <button type="button" class="btn ghost sm" id="r-salin">Salin</button></span>
      <span><button type="button" class="btn ghost" data-close>Batal</button> <button class="btn">Simpan password</button></span>
    </div>
  </form></dialog>

  <dialog id="dD"><form method="post">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="user_hapus"><input type="hidden" name="id" id="d-id">
    <h3 id="d-t">Hapus akun</h3>
    <p id="d-m" style="margin:-4px 0 12px"></p>
    <div class="opsi">
      <label class="opsi-i" id="d-simpan"><input type="radio" name="mode" value="simpan">
        <span><b>Hapus akun, simpan data kebun</b><small>Pengguna tidak bisa masuk lagi. Kalau mendaftar lagi dengan email yang sama, semua data kebunnya kembali.</small></span></label>
      <label class="opsi-i"><input type="radio" name="mode" value="semua">
        <span><b>Hapus akun beserta semua data kebun</b><small id="d-semua-k">Semua kebun, tempat, tanaman, dan catatan ikut terhapus permanen dan tidak bisa dikembalikan.</small></span></label>
    </div>
    <div class="acts"><button type="button" class="btn ghost" data-close>Batal</button><button class="btn" style="background:var(--red)">Hapus</button></div>
  </form></dialog>

  <script>
  (function(){
    const $=s=>document.querySelector(s);
    const acak=()=>{const c="abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789",a=new Uint32Array(12);crypto.getRandomValues(a);return Array.from(a,x=>c[x%c.length]).join("")};
    $("#r-acak").onclick=()=>{$("#r-pw").value=acak()};
    $("#r-salin").onclick=async()=>{try{await navigator.clipboard.writeText($("#r-pw").value);$("#r-salin").textContent="Tersalin ✓"}catch(e){$("#r-pw").select()}};
    $("#users").addEventListener("click",e=>{const a=e.target.dataset.a,r=e.target.closest("tr");if(!a||!r)return;const d=r.dataset;
      if(a==="reset"){$("#r-id").value=d.id;$("#r-m").textContent=d.nama+" · "+d.email;$("#r-pw").value=acak();$("#r-salin").textContent="Salin";$("#dR").showModal();return}
      const del=d.del==="1";
      $("#d-id").value=d.id;$("#d-t").textContent=del?"Hapus permanen":"Hapus akun";
      $("#d-m").textContent=d.nama+" ("+d.email+") punya "+d.kebun+" kebun dan "+d.tanaman+" tanaman.";
      $("#d-simpan").hidden=del;
      document.querySelector(del?'#dD input[value="semua"]':'#dD input[value="simpan"]').checked=true;
      $("#dD").showModal()});
  })();
  </script>

<?php elseif (isset(GRUP[$p])): [$ikon, $judul, $ket] = GRUP[$p]; ?>
  <div class="page-h" style="margin-top:0"><div><h1 style="font-size:24px"><?= $ikon ?> <?= e($judul) ?></h1><p class="sub"><?= e($ket) ?> Berlaku untuk semua kebun semua pengguna.</p></div></div>
  <?php foreach (PILIHAN as $o => $cfg) if ($cfg['grup'] === $p) blok_pilihan($o); ?>

  <dialog id="dO"><form method="post">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="o" id="o-o"><input type="hidden" name="id" id="o-id">
    <h3 id="o-t">Tambah</h3>
    <div class="f">
      <div class="w"><label>Nama<input name="nama" id="o-nama" required></label></div>
      <div class="w" data-only="status"><label>Tipe<select name="tipe" id="o-tipe">
        <?php foreach (TIPE_STATUS as $v => $l): ?><option value="<?= $v ?>"><?= e($l) ?></option><?php endforeach; ?>
      </select><small>Aktif: tampil di Tabel pertumbuhan, kalender &amp; statistik. Selesai: tampil di kelompok “Tanaman selesai” di bawah tabel (tombol “Selesai” memakai status selesai pertama). Rencana: tampil di daftar Rencana tanam.</small></label></div>
      <div class="w" data-only="panen"><label class="chk"><input type="checkbox" name="berulang" value="1" id="o-berulang"> Panen berulang (ditandai 🔁, tidak otomatis selesai setelah tanggal panen)</label></div>
      <div data-only="kondisi"><label>Warna label<input type="color" name="warna" id="o-warna" value="#2a9086" style="height:38px;padding:3px"></label></div>
      <div data-only="kondisi"><label class="chk"><input type="checkbox" name="perlu" value="1" id="o-perlu"> Hitung sebagai “perlu perhatian atau sakit”</label></div>
    </div>
    <div class="acts"><button type="button" class="btn ghost" data-close>Batal</button><button class="btn">Simpan</button></div>
  </form></dialog>

  <dialog id="dH"><form method="post">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="o" id="h-o"><input type="hidden" name="id" id="h-id">
    <p id="h-m" style="margin:0 0 4px"></p>
    <div class="acts"><button type="button" class="btn ghost" data-close>Batal</button><button class="btn" id="h-ok" style="background:var(--red)">Hapus</button></div>
  </form></dialog>

  <script>
  (function(){
    const $=s=>document.querySelector(s);
    function openO(sec,r){
      const o=sec.dataset.o,s=sec.dataset.satuan;
      $("#o-t").textContent=(r?"Ubah ":"Tambah ")+s;$("#o-o").value=o;$("#o-id").value=r?r.dataset.id:"";
      $("#o-nama").value=r?r.dataset.nama:"";$("#o-nama").placeholder=sec.dataset.contoh;$("#o-nama").maxLength=+sec.dataset.max;
      document.querySelectorAll("#dO [data-only]").forEach(el=>{el.hidden=el.dataset.only!==o;el.querySelectorAll("input,select").forEach(i=>i.disabled=el.hidden)});
      $("#o-warna").value=r&&r.dataset.warna?r.dataset.warna:"#2a9086";$("#o-perlu").checked=!!(r&&r.dataset.perlu==="1");
      $("#o-tipe").value=r&&r.dataset.tipe?r.dataset.tipe:"aktif";$("#o-berulang").checked=!!(r&&r.dataset.berulang==="1");
      $("#dO").showModal()}
    document.querySelectorAll(".adm-sec").forEach(sec=>sec.addEventListener("click",e=>{
      const a=e.target.dataset.a;if(!a)return;
      if(a==="add")return openO(sec);
      const r=e.target.closest("tr");if(!r)return;
      if(a==="edit")return openO(sec,r);
      const n=+r.dataset.dipakai;$("#h-o").value=sec.dataset.o;$("#h-id").value=r.dataset.id;
      $("#h-m").textContent=n?"“"+r.dataset.nama+"” masih dipakai "+n+" "+sec.dataset.un+", jadi belum bisa dihapus. Ubah namanya saja, atau minta pengguna mengganti pilihannya dulu.":"Hapus "+sec.dataset.satuan+" “"+r.dataset.nama+"”?";
      $("#h-ok").hidden=!!n;$("#dH").showModal()}));
  })();
  </script>

<?php else: /* akun */ ?>
  <div class="prof-sec" style="max-width:620px">
    <h3>🔐 Akun admin</h3>
    <p class="hint">Hanya ada satu akun admin. Masukkan password saat ini untuk menyimpan perubahan. Kosongkan password baru kalau hanya ingin mengganti username.</p>
    <?php if ($akunErrors): ?><div class="alert" style="margin-bottom:12px"><?= implode('<br>', array_map('e', $akunErrors)) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="aksi" value="akun">
      <div class="f">
        <div class="w"><label>Username<input name="username" value="<?= e($akunErrors ? ($_POST['username'] ?? '') : $admin['username']) ?>" required maxlength="50" autocomplete="username"></label></div>
        <div><label>Password baru<input type="password" name="baru" minlength="8" autocomplete="new-password" placeholder="Kosongkan jika tidak diganti"></label></div>
        <div><label>Ulangi password baru<input type="password" name="ulang" autocomplete="new-password"></label></div>
        <div class="w"><label>Password saat ini<input type="password" name="lama" required autocomplete="current-password"></label></div>
      </div>
      <div class="acts"><button class="btn">Simpan akun</button></div>
    </form>
    <p class="fase" style="margin:12px 0 0">Terakhir diubah: <?= e(date('j/n/Y H:i', strtotime($admin['updated_at']))) ?></p>
  </div>
<?php endif; ?>
</div>
<?php page_foot();
