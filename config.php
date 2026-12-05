<?php
// Pengaturan aplikasi & koneksi database
//
// Di hosting: buat file config.db.php (salin dari config.db.example.php) berisi data database
// dari panel hosting. File itu dibaca lebih dulu, jadi nilai di bawah hanya dipakai kalau
// config.db.php tidak ada (default XAMPP lokal: user root tanpa password).
if (is_file(__DIR__ . '/config.db.php')) require __DIR__ . '/config.db.php';

defined('APP_NAME') || define('APP_NAME', 'KM Hidroponics');
defined('DB_HOST')  || define('DB_HOST', 'localhost');
defined('DB_NAME')  || define('DB_NAME', 'km_hidroponics');
defined('DB_USER')  || define('DB_USER', 'root');
defined('DB_PASS')  || define('DB_PASS', '');

date_default_timezone_set('Asia/Jakarta');

// Pesan ramah kalau database belum dibuat / MySQL belum jalan
set_exception_handler(function (Throwable $e) {
    error_log('[km-hidroponics] ' . $e);
    http_response_code(500);
    $msg = $e instanceof PDOException
        ? 'Database belum siap. Pastikan MySQL di XAMPP sudah jalan dan file database.sql sudah di-import.'
        : 'Terjadi kesalahan di server.';
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Kesalahan</title>'
       . '<p style="font-family:system-ui;max-width:560px;margin:15vh auto;padding:0 16px;line-height:1.5">'
       . htmlspecialchars($msg) . '</p>';
});

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $pdo;
}

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/data.php';
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/admin.php';
