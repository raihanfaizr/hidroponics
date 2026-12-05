# Membuat paket siap upload ke InfinityFree (atau hosting PHP lain).
#
# Jalankan dari PowerShell:
#   powershell -ExecutionPolicy Bypass -File C:\xampp\htdocs\hidroponics\deploy\buat-paket.ps1
#
# Hasil (di folder deploy\paket):
#   htdocs\                      -> isi folder ini yang di-upload ke folder htdocs di hosting
#   kmhidroponics-htdocs.zip     -> isi yang sama dalam bentuk zip (upload lalu extract)
#   database_hosting.sql         -> import lewat phpMyAdmin hosting (database KOSONG, tanpa data lokal)
#   migrasi-*.sql                -> hanya untuk database hosting yang SUDAH ada (lihat panduan, bagian Update)
#
# Yang sengaja TIDAK ikut: Kebun G5.html (desain acuan), README.md, database.sql, folder .git & deploy,
# dan config.db.php (pengaturan database hosting dibuat sendiri, supaya tidak tertimpa saat update).

$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$out  = Join-Path $PSScriptRoot 'paket'
$web  = Join-Path $out 'htdocs'

# File & folder aplikasi yang di-upload
$items = @(
  '.htaccess', 'index.php', 'kebun.php', 'profil.php', 'login.php', 'register.php', 'logout.php',
  'api.php', 'config.php', 'config.db.example.php', 'inc', 'assets', 'adminsakti'
)

if (Test-Path $out) { Remove-Item $out -Recurse -Force }
New-Item -ItemType Directory -Force $web | Out-Null

foreach ($i in $items) {
  $src = Join-Path $root $i
  if (-not (Test-Path $src)) { throw "File tidak ditemukan: $i" }
  Copy-Item $src -Destination $web -Recurse -Force
}

# database_hosting.sql = database.sql tanpa CREATE DATABASE / USE
# (di hosting gratis database dibuat lewat panel, lalu file ini di-import ke database tersebut)
$sql = Get-Content (Join-Path $root 'database.sql') -Encoding UTF8 |
  Where-Object { $_ -notmatch '^\s*(CREATE DATABASE|USE)\s' }
$header = @(
  '-- Versi hosting: import file ini lewat phpMyAdmin ke database yang sudah dibuat di panel hosting.',
  '-- Login admin awal: admin / admin12345  -> segera ganti di /adminsakti menu "Akun admin".',
  ''
)
$utf8 = New-Object System.Text.UTF8Encoding($false)   # UTF-8 tanpa BOM
[System.IO.File]::WriteAllLines((Join-Path $out 'database_hosting.sql'), [string[]]($header + $sql), $utf8)

# File migrasi (untuk update database yang sudah terisi, tanpa menghapus data)
Get-ChildItem (Join-Path $PSScriptRoot 'migrasi-*.sql') | Copy-Item -Destination $out

# Zip memakai tar.exe bawaan Windows 10/11 (path di dalam zip memakai "/", aman untuk server Linux)
$zip = Join-Path $out 'kmhidroponics-htdocs.zip'
Push-Location $web
try {
  & tar.exe -a -c -f $zip @items
  if ($LASTEXITCODE -ne 0) { throw 'Gagal membuat zip' }
} finally { Pop-Location }

Write-Host ''
Write-Host 'Paket siap:' -ForegroundColor Green
Write-Host "  Folder upload : $web"
Write-Host "  Zip           : $zip"
Write-Host "  Database      : $(Join-Path $out 'database_hosting.sql')"
Write-Host "  Migrasi       : $out\migrasi-*.sql (hanya untuk database yang sudah ada)"
Write-Host ''
Write-Host 'Langkah berikutnya: baca deploy\PANDUAN-INFINITYFREE.md'
