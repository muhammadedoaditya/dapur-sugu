<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

$allowed_pages = [
    'dashboard'      => ['title' => 'Dashboard',    'file' => __DIR__ . '/pages/dashboard.php'],
    'staff'          => ['title' => 'Staff',        'file' => __DIR__ . '/pages/staff.php'],
    'menu'           => ['title' => 'Menu',         'file' => __DIR__ . '/pages/menu.php'],
    'pelanggan'      => ['title' => 'Pelanggan',    'file' => __DIR__ . '/pages/pelanggan.php'],
    'pesanan'        => ['title' => 'Pesanan',      'file' => __DIR__ . '/pages/pesanan.php'],
    'detail_pesanan' => ['title' => 'Rincian Item', 'file' => __DIR__ . '/pages/detail_pesanan.php'],
    'pengiriman'     => ['title' => 'Pengiriman',   'file' => __DIR__ . '/pages/pengiriman.php'],
    'keuangan'       => ['title' => 'Keuangan',     'file' => __DIR__ . '/pages/keuangan.php'],
];

$page = $_GET['page'] ?? 'dashboard';
if (!array_key_exists($page, $allowed_pages)) {
    $page = 'dashboard';
}

// Jalankan modul aktif sebelum HTML dicetak supaya redirect PRG bebas error header
ob_start();
require $allowed_pages[$page]['file'];
$page_content = ob_get_clean();

$flash_msg = $_SESSION['flash_msg'] ?? '';
unset($_SESSION['flash_msg']);

function navActive($target, $current) {
    return ($target === $current) ? 'active' : '';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($allowed_pages[$page]['title']) ?> – Dashboard Dapur Sugu</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="topbar">
    <div class="topbar-inner">
        <div class="brand-center">
            <div class="logo-frame">
                <img src="logo dapur sugu.jpg" alt="Logo Dapur Sugu">
            </div>
            <div class="brand-title">
                <h1>Dashboard Manajemen Katering – Dapur Sugu</h1>
                <p>Paralel 5 - Kelompok 11 &bull; Basis Data KOM2206</p>
            </div>
        </div>
    </div>
</header>

<nav class="subnav">
    <div class="subnav-inner">
        <a href="index.php?page=dashboard" class="<?= navActive('dashboard', $page) ?>">Dashboard</a>
        <span class="nav-sep" aria-hidden="true"></span>
        <a href="index.php?page=staff" class="<?= navActive('staff', $page) ?>">Staff</a>
        <a href="index.php?page=menu" class="<?= navActive('menu', $page) ?>">Katalog Menu</a>
        <a href="index.php?page=pelanggan" class="<?= navActive('pelanggan', $page) ?>">Pelanggan</a>
        <span class="nav-sep" aria-hidden="true"></span>
        <a href="index.php?page=pesanan" class="<?= navActive('pesanan', $page) ?>">Pesanan</a>
        <a href="index.php?page=detail_pesanan" class="<?= navActive('detail_pesanan', $page) ?>">Rincian Item</a>
        <a href="index.php?page=pengiriman" class="<?= navActive('pengiriman', $page) ?>">Pengiriman</a>
        <span class="nav-sep" aria-hidden="true"></span>
        <a href="index.php?page=keuangan" class="<?= navActive('keuangan', $page) ?>">Keuangan</a>
    </div>
</nav>

<main class="container">
    <?php if (!empty($flash_msg)) echo $flash_msg; ?>
    <?= $page_content ?>
</main>

<footer class="footer-bar">
    Dapur Sugu &bull; PostgreSQL &amp; PHP Native &bull; Seluruh 11 Tabel Relasional Aktif (3NF)
</footer>

</body>
</html>