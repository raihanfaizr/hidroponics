<?php
// Pengaturan aplikasi & koneksi database (default XAMPP: user root tanpa password)
const APP_NAME = 'KM Hidroponics';
const DB_HOST  = 'localhost';
const DB_NAME  = 'km_hidroponics';
const DB_USER  = 'root';
const DB_PASS  = '';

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
