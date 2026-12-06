<?php
declare(strict_types=1);

// Pengaturan koneksi MySQL bawaan XAMPP. Ubah jika password MySQL Anda berbeda.
const DB_HOST = '127.0.0.1';
const DB_NAME = 'martabak_hihu';
const DB_USER = 'root';
const DB_PASS = '';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Semua reset harian mengikuti pergantian tanggal Indonesia (WIB).
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}
