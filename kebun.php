<?php
require __DIR__ . '/config.php';

$u = require_login();
$uid = (int)$u['id'];

// ---- tambah / ubah / hapus kebun ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $aksi = $_POST['aksi'] ?? '';
    $id   = (int)($_POST['id'] ?? 0);
    $nama = mb_substr(trim((string)($_POST['nama'] ?? '')), 0, 100);
    $ikon = mb_substr(trim((string)($_POST['ikon'] ?? '')), 0, 16) ?: '🌱';
    $desk = mb_substr(trim((string)($_POST['deskripsi'] ?? '')), 0, 255);

    if ($aksi === 'tambah') {
        if ($nama === '') { flash('Nama kebun wajib diisi', true); redirect('kebun.php'); }
        buat_kebun($uid, $nama, $ikon, $desk, !empty($_POST['contoh']));
        flash('Data berhasil ditambahkan');
    } elseif ($aksi === 'ubah') {
        if (!kebun_milik($id, $uid)) { flash('Kebun tidak ditemukan', true); redirect('kebun.php'); }
        if ($nama === '') { flash('Nama kebun wajib diisi', true); redirect('kebun.php'); }
        db()->prepare('UPDATE kebun SET nama = ?, ikon = ?, deskripsi = ? WHERE id = ? AND user_id = ?')
            ->execute([$nama, $ikon, $desk, $id, $uid]);
        flash('Data berhasil diubah');
    } elseif ($aksi === 'hapus') {
        hapus_kebun($id, $uid) ? flash('Data berhasil dihapus') : flash('Kebun tidak ditemukan', true);
    }
    redirect('kebun.php');
}

$list = daftar_kebun($uid);
$jam = (int)date('G');
$salam = $jam < 11 ? 'Selamat pagi' : ($jam < 15 ? 'Selamat siang' : ($jam < 19 ? 'Selamat sore' : 'Selamat malam'));

page_head('Kebun saya · ' . APP_NAME, $u);
topbar($u, 'kebun');
?>
<div class="wrap">
  <div class="page-h">
    <div><h1><?= e($salam) ?>, <?= e(explode(' ', trim($u['nama']))[0]) ?> 👋</h1>
      <p class="sub">Pilih kebun untuk membuka dashboard-nya.</p></div>
    <?php if ($list): ?><button class="btn" id="addK">Tambah kebun</button><?php endif; ?>
  </div>

  <div class="kebun-grid">
    <?php foreach ($list as $k): ?>
      <div class="kebun-card" data-id="<?= (int)$k['id'] ?>" data-nama="<?= e($k['nama']) ?>" data-ikon="<?= e($k['ikon']) ?>" data-desk="<?= e($k['deskripsi']) ?>">
        <div class="ki"><?= e($k['ikon']) ?></div>
        <div>
          <h3><a href="index.php?k=<?= (int)$k['id'] ?>"><?= e($k['nama']) ?></a></h3>
          <p class="desc"><?= e($k['deskripsi'] ?: 'Tanpa deskripsi') ?></p>
        </div>
        <div class="meta">
          <span><?= (int)$k['n_aktif'] ?> tanaman</span>
          <span><?= (int)$k['n_rencana'] ?> rencana</span>
          <?php if ($k['n_selesai']): ?><span><?= (int)$k['n_selesai'] ?> selesai</span><?php endif; ?>
          <span><?= (int)$k['n_tempat'] ?> tempat</span>
          <span><?= (int)$k['n_catatan'] ?> catatan</span>
        </div>
        <div class="ka">
          <a class="btn sm" href="index.php?k=<?= (int)$k['id'] ?>">Buka</a>
          <button class="btn ghost sm" data-a="edit">Ubah</button>
          <button class="btn ghost sm" data-a="del">Hapus</button>
        </div>
      </div>
    <?php endforeach; ?>
    <button class="kebun-card kebun-new" id="addK2"><b>+</b><?= $list ? 'Tambah kebun' : 'Buat kebun pertamamu' ?></button>
  </div>
</div>

<dialog id="dk"><form method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="aksi" id="k-aksi" value="tambah">
  <input type="hidden" name="id" id="k-id">
  <h3 id="k-t">Tambah kebun</h3>
  <div class="f">
    <div class="w"><label>Nama kebun<input name="nama" id="k-nama" required maxlength="100" placeholder="Contoh: Kebun G5"></label></div>
    <div><label>Logo (emoji)<input name="ikon" id="k-ikon" maxlength="4" placeholder="🌱"></label></div>
    <div class="w"><label>Deskripsi<input name="deskripsi" id="k-desk" maxlength="255" placeholder="Contoh: Rooftop rumah, 3 rak NFT"></label></div>
    <div class="w" id="k-contoh-w"><label class="chk"><input type="checkbox" name="contoh" value="1" id="k-contoh" <?= $list ? '' : 'checked' ?>> Isi dengan data contoh (tempat, tanaman &amp; catatan)</label></div>
  </div>
  <div class="acts"><button type="button" class="btn ghost" data-close>Batal</button><button class="btn">Simpan</button></div>
</form></dialog>

<dialog id="dh"><form method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="aksi" value="hapus">
  <input type="hidden" name="id" id="h-id">
  <p id="h-m" style="margin:0 0 4px"></p>
  <div class="acts"><button type="button" class="btn ghost" data-close>Batal</button><button class="btn" style="background:var(--red)">Hapus</button></div>
</form></dialog>

<script>
(function(){
  const $=s=>document.querySelector(s);
  function openK(c){
    $("#k-t").textContent=c?"Ubah kebun":"Tambah kebun";
    $("#k-aksi").value=c?"ubah":"tambah";$("#k-id").value=c?c.dataset.id:"";
    $("#k-nama").value=c?c.dataset.nama:"";$("#k-ikon").value=c?c.dataset.ikon:"";$("#k-desk").value=c?c.dataset.desk:"";
    $("#k-contoh-w").hidden=!!c;$("#dk").showModal()}
  document.querySelectorAll("#addK,#addK2").forEach(b=>b.onclick=()=>openK());
  document.querySelector(".kebun-grid").addEventListener("click",e=>{const a=e.target.dataset.a;if(!a)return;
    const c=e.target.closest(".kebun-card");
    if(a==="edit")return openK(c);
    $("#h-id").value=c.dataset.id;
    $("#h-m").textContent="Hapus kebun “"+c.dataset.nama+"”? Semua tempat, tanaman, dan catatan di dalamnya ikut terhapus dan tidak bisa dikembalikan.";
    $("#dh").showModal()});
})();
</script>
<?php page_foot();
