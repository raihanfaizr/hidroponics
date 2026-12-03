<?php
require __DIR__ . '/config.php';

// Keluar hanya lewat POST + token CSRF (supaya tidak bisa dipicu tautan dari situs lain)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok($_POST['csrf'] ?? null)) {
    logout_user();
    session_start();
    flash('Anda sudah keluar');
}
redirect('login.php');
