<?php
$databaseUrl = getenv('DATABASE_URL');

if ($databaseUrl) {
    $parts    = parse_url($databaseUrl);
    $host     = $parts['host'] ?? 'localhost';
    $port     = $parts['port'] ?? '5432';
    $dbname   = isset($parts['path']) ? ltrim($parts['path'], '/') : 'railway';
    $user     = $parts['user'] ?? 'postgres';
    $password = $parts['pass'] ?? '';
} else {
    $host     = getenv('PGHOST') ?: 'localhost';
    $port     = getenv('PGPORT') ?: '5432';
    $dbname   = getenv('PGDATABASE') ?: 'dapur_sugu';
    $user     = getenv('PGUSER') ?: 'postgres';
    $password = getenv('PGPASSWORD') ?: '';
}

$conn = pg_connect("host=$host port=$port dbname=$dbname user=$user password=$password");

if (!$conn) {
    die("Koneksi ke database PostgreSQL gagal.");
}

// Sinkronkan zona waktu sesi PostgreSQL ke WIB
pg_query($conn, "SET TIME ZONE 'Asia/Jakarta'");