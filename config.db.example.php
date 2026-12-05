<?php
// Contoh pengaturan database untuk hosting.
// 1. Salin / ganti nama file ini menjadi  config.db.php
// 2. Isi dengan data dari panel InfinityFree (menu "MySQL Databases")
// 3. Upload ke folder htdocs (sejajar dengan config.php)
//
// File config.db.php TIDAK ikut di paket upload, jadi tidak tertimpa saat Anda upload versi baru.

define('DB_HOST', 'sqlXXX.infinityfree.com'); // "MySQL Host Name", contoh: sql301.infinityfree.com
define('DB_NAME', 'if0_00000000_hidro');      // "MySQL DB Name",   contoh: if0_37123456_hidro
define('DB_USER', 'if0_00000000');            // "MySQL User Name", contoh: if0_37123456
define('DB_PASS', 'password-vpanel-anda');    // "MySQL Password" (sama dengan password akun hosting / vPanel)

// Opsional: nama aplikasi yang tampil di halaman
// define('APP_NAME', 'KM Hidroponics');
