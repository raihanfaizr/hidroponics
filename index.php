<?php
// Dashboard satu kebun: index.php?k=ID_KEBUN
require __DIR__ . '/config.php';

$u = require_login();
$kebun = kebun_milik((int)($_GET['k'] ?? 0), (int)$u['id']);
if (!$kebun) {
    if (isset($_GET['k'])) flash('Kebun tidak ditemukan', true);
    redirect('kebun.php');
}
// Data awal langsung dari database supaya halaman tidak kosong saat pertama dibuka
$state = get_state((int)$kebun['id']);

page_head($kebun['nama'] . ' · ' . APP_NAME, $u);
topbar($u, '', $kebun);
?>
<div class="wrap">
<header>
  <div><h1><?= e($kebun['ikon'] . ' ' . $kebun['nama']) ?></h1><p class="sub"><?= e($kebun['deskripsi'] ?: 'Catatan Tumbuh Kembang Hidroponik Rumahan') ?></p></div>
  <div class="clock"><div class="t" id="clk">--:--:--</div><div class="d" id="dt"></div><div class="d" id="sync" style="font-size:12px">Menghubungkan ke server...</div></div>
</header>
<div class="stats" id="stats"></div>
<nav id="nav">
  <button data-v="tabel" class="on">Tabel pertumbuhan</button>
  <button data-v="tmp">Tempat tanam</button>
  <button data-v="kal">Kalender &amp; jadwal</button>
  <button data-v="cat">Catatan tanaman</button>
</nav>

<section id="v-tabel">
  <div class="bar"><h2>Tabel pertumbuhan</h2><button class="btn" id="addP">Tambah tanaman</button></div>
  <div class="filters closed" id="flt">
    <button type="button" class="btn ghost sm" id="f-toggle">Filter</button>
    <div class="frow fr"><span class="fl">Jenis tanaman</span><div class="chips" id="c-jenis"></div></div>
    <div class="frow fr"><span class="fl">Nama tanaman</span><div class="chips" id="c-nama"></div></div>
    <div class="frow fr"><span class="fl">Tempat tanaman</span><div class="chips" id="c-tempat"></div></div>
    <div class="frow fs"><label>Urutkan<select id="f-urut"><option value="">Sesuai urutan input</option><option value="umur-desc">Umur: tertua</option><option value="umur-asc">Umur: termuda</option><option value="pindah">Target pindah tanam: terdekat</option><option value="panen">Target panen: terdekat</option></select></label>
    <button class="btn ghost sm" id="f-reset" hidden>Reset</button></div>
  </div>
  <div class="tw"><table>
    <thead><tr><th>Nama tanaman</th><th>Jenis</th><th>Tempat</th><th>Pindah tanam</th><th>Panen</th><th>Kondisi &amp; catatan</th><th></th></tr></thead>
    <tbody id="tb"></tbody>
  </table></div>
</section>

<section id="v-tmp" hidden>
  <div class="bar"><h2>Tempat tanam <small style="font-weight:400;color:var(--muted);font-size:13px">🔁 = panen berulang</small></h2><button class="btn" id="addT">Tambah tempat</button></div>
  <div class="places" id="places"></div>
  <div class="bar" style="margin-top:24px"><h2>Rencana tanam</h2><button class="btn" id="addR">Tambah rencana</button></div>
  <div class="tw"><table style="min-width:620px"><thead><tr><th>Tanaman</th><th>Jumlah</th><th>Tempat</th><th></th></tr></thead><tbody id="plan"></tbody></table></div>
</section>

<section id="v-kal" hidden>
  <div class="cal-h"><button class="btn ghost sm" id="pv">‹</button><h2 id="mt"></h2><button class="btn ghost sm" id="tdy">Hari ini</button><button class="btn ghost sm" id="nx">›</button></div>
  <div class="grid" id="cg"></div>
  <div class="legend"><span><i class="t-semai"></i>Mulai semai</span><span><i class="t-pindah"></i>Pindah tanam</span><span><i class="t-panen"></i>Panen</span></div>
  <div class="panel" id="dayInfo" hidden></div>
  <div class="cols">
    <div class="panel"><h3>Timeline per tanaman</h3><div id="tl"></div></div>
    <div class="panel"><h3>Agenda mendatang</h3><div id="ag"></div></div>
  </div>
</section>

<section id="v-cat" hidden>
  <div class="bar"><h2>Catatan tanaman</h2><button class="btn" id="addN">Tambah catatan</button></div>
  <div class="chips" id="chips" style="margin-bottom:12px"></div>
  <div class="notes" id="notes"></div>
</section>
</div>

<dialog id="dp"><form method="dialog" id="fp">
  <h3 id="dpt">Tambah tanaman</h3>
  <div class="f">
    <div class="w"><label>Nama tanaman<input id="p-nama" required placeholder="Contoh: Selada Hijau A"></label></div>
    <div><label>Jenis<select id="p-jenis"></select></label></div>
    <div><label>Tempat tanam<select id="p-tempat"></select></label></div>
    
    <div><label>Jenis panen<select id="p-jp"></select></label></div>
    <div><label>Jumlah (lubang/pot)<input id="p-jml" type="number" min="0"></label></div>
    <div><label>Status<select id="p-st"></select></label></div>
    <div><label>Nanti pindah ke (opsional)<select id="p-pk"></select></label></div>
    <div><label>Tanggal mulai semai<input id="p-semai" type="date"></label></div>
    <div><label>Lama semai (hari)<input id="p-ls" type="number" min="0" required value="10"></label></div>
    <div><label>Lama sampai panen (hari)<input id="p-lp" type="number" min="1" required value="30"><small>Dihitung dari hari pindah tanam</small></label></div>
    <div class="w"><label>Tanggal pindah tanam (opsional)<input id="p-pm" type="date"><small>Kosongkan agar dihitung otomatis dari lama semai</small></label></div>
    <div class="w"><label>Tanggal panen (opsional)<input id="p-pn" type="date"><small>Kosongkan agar dihitung dari pindah tanam + lama panen</small></label></div>
    <div><label>Kondisi<select id="p-k"></select></label></div>
    <div><label>Catatan kondisi<input id="p-kn" placeholder="Daun menguning di tepi"></label></div>
  </div>
  <div class="acts"><button type="button" class="btn ghost" data-close>Batal</button><button class="btn" id="saveP" value="ok">Simpan</button></div>
</form></dialog>

<dialog id="dtm"><form method="dialog" id="ft">
  <h3 id="dtt">Tambah tempat</h3>
  <div class="f">
    <div class="w"><label>Nama tempat<input id="t-nama" required placeholder="Contoh: Rak growlight"></label></div>
    <div class="w"><label>Logo (emoji)<input id="t-ikon" maxlength="4" placeholder="🌿"></label></div>
    <div class="w"><label>Keterangan<input id="t-ket" placeholder="Opsional"></label></div>
  </div>
  <div class="acts"><button type="button" class="btn ghost" data-close>Batal</button><button class="btn" value="ok">Simpan</button></div>
</form></dialog>

<dialog id="dc"><form method="dialog"><p id="dc-m" style="margin:0 0 4px"></p><div class="acts"><button class="btn ghost" id="dc-no" value="no">Batal</button><button class="btn" id="dc-ok" value="ok">Hapus</button></div></form></dialog>

<dialog id="dn"><form method="dialog" id="fn">
  <h3 id="dnt">Tambah catatan</h3>
  <div class="f">
    <div class="w"><label>Judul / tanaman terkait<input id="n-j" required placeholder="Contoh: Kutu daun pada selada"></label></div>
    <div class="w"><label>Kategori<select id="n-k"></select></label></div>
    <div class="w"><label>Isi catatan<textarea id="n-i" rows="6" placeholder="Gejala, pestisida/pengendalian yang cocok, dosis, dll"></textarea></label></div>
  </div>
  <div class="acts"><button type="button" class="btn ghost" data-close>Batal</button><button class="btn" id="saveN" value="ok">Simpan</button></div>
</form></dialog>

<?php page_foot(false); ?>
<script>
window.INITIAL_STATE = <?= json_encode($state, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
window.KEBUN_ID = <?= (int)$kebun['id'] ?>;
window.CSRF = <?= json_encode(csrf_token()) ?>;
</script>
<script src="assets/app.js"></script>
</body>
</html>
