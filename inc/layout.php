<?php
// Tampilan bersama: tema, kepala halaman, bilah atas, notifikasi

/** Pilihan warna tema: key => [label, warna terang, warna gelap] */
const TEMA = [
    'hijau'      => ['Hijau Daun',    '#2c8a4b', '#4ec279'],
    'biru'       => ['Biru Air',      '#2a6fb5', '#5aa6ec'],
    'toska'      => ['Toska',         '#1f8a80', '#45c4b7'],
    'ungu'       => ['Ungu Lavender', '#6d4bb8', '#a58bf0'],
    'oranye'     => ['Oranye Wortel', '#c4621a', '#f0954d'],
    'merah-muda' => ['Merah Muda',    '#c23a6e', '#f07aa6'],
];
const MODE = ['auto' => 'Ikuti perangkat', 'light' => 'Terang', 'dark' => 'Gelap'];

/** Atribut <html> untuk tema user */
function html_attrs(?array $u): string
{
    $tema = $u && isset(TEMA[$u['tema']]) ? $u['tema'] : 'hijau';
    $mode = $u && isset(MODE[$u['mode']]) ? $u['mode'] : 'auto';
    return 'lang="id" data-accent="' . e($tema) . '"' . ($mode !== 'auto' ? ' data-theme="' . e($mode) . '"' : '');
}

function page_head(string $title, ?array $u, string $bodyClass = '', string $base = ''): void
{
    ?><!DOCTYPE html>
<html <?= html_attrs($u) ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@400;600;800&display=swap">
<link rel="stylesheet" href="<?= $base ?>assets/style.css">
<link rel="stylesheet" href="<?= $base ?>assets/theme.css">
</head>
<body class="<?= e($bodyClass) ?>">
<?php
}

/** Bilah atas untuk halaman yang sudah login */
function topbar(array $u, string $active = '', ?array $kebun = null): void
{
    $inisial = mb_strtoupper(mb_substr(trim($u['nama']), 0, 1)) ?: '?';
    ?>
<div class="topbar"><div class="tb-in">
  <a class="brand" href="kebun.php"><span class="logo">🌱</span><span><?= e(APP_NAME) ?></span></a>
  <?php if ($kebun): ?><span class="crumb">/ <?= e($kebun['ikon'] . ' ' . $kebun['nama']) ?></span><?php endif; ?>
  <nav class="tb-nav">
    <a href="kebun.php" class="<?= $active === 'kebun' ? 'on' : '' ?>">Kebun saya</a>
    <a href="profil.php" class="<?= $active === 'profil' ? 'on' : '' ?>" title="Profil &amp; tampilan"><span class="avatar"><?= e($inisial) ?></span><span class="tb-name"><?= e($u['nama']) ?></span></a>
    <form method="post" action="logout.php"><?= csrf_field() ?><button class="tb-out" title="Keluar">Keluar</button></form>
  </nav>
</div></div>
<?php
}

/** Notifikasi (toast) + script kecil bersama */
function page_foot(bool $closeBody = true): void
{
    $f = take_flash();
    ?>
<div class="toast<?= $f ? ' show' . ($f['err'] ? ' err' : '') : '' ?>" id="toast" role="status" aria-live="polite"><?= $f ? e($f['msg']) : '' ?></div>
<script>
(function(){var t=document.getElementById("toast");if(t.classList.contains("show"))setTimeout(function(){t.classList.remove("show")},t.classList.contains("err")?4500:2500);
document.querySelectorAll("[data-close]").forEach(function(b){b.onclick=function(){b.closest("dialog").close()}});})();
</script>
<?php
    if ($closeBody) echo "</body>\n</html>\n";
}
