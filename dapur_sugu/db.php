<?php
$host     = 'localhost';
$dbname   = 'dapur_sugu';
$user     = 'postgres';
$password = 'edoadit68';

$conn = pg_connect("host=$host dbname=$dbname user=$user password=$password");

if (!$conn) {
    die("Koneksi gagal: " . pg_last_error());
}

// Set search_path ke skema public
pg_query($conn, "SET search_path TO public");
?>