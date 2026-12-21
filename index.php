<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
requireLogin();

$admin_pages = [
    'dashboard'      => ['title' => 'Dashboard',    'file' => __DIR__ . '/pages/dashboard.php'],
    'staff'          => ['title' => 'Staff',        'file' => __DIR__ . '/pages/staff.php'],
    'menu'           => ['title' => 'Menu',         'file' => __DIR__ . '/pages/menu.php'],
    'pelanggan'      => ['title' => 'Pelanggan',    'file' => __DIR__ . '/pages/pelanggan.php'],
    'pesanan'        => ['title' => 'Pesanan',      'file' => __DIR__ . '/pages/pesanan.php'],
    'detail_pesanan' => ['title' => 'Rincian Item', 'file' => __DIR__ . '/pages/detail_pesanan.php'],
    'pengiriman'     => ['title' => 'Pengiriman',   'file' => __DIR__ . '/pages/pengiriman.php'],
    'keuangan'       => ['title' => 'Keuangan',     'file' => __DIR__ . '/pages/keuangan.php'],
];

$customer_pages = [
    'pesanan_saya' => ['title' => 'Pesanan Saya', 'file' => __DIR__ . '/pages/pesanan_saya.php'],
    'katalog_saya' => ['title' => 'Katalog Menu', 'file' => __DIR__ . '/pages/katalog_saya.php'],
];

$default_page  = isAdmin() ? 'dashboard' : 'pesanan_saya';
$allowed_pages = isAdmin() ? $admin_pages : $customer_pages;

$raw_page = $_GET['page'] ?? '';
$page = (is_string($raw_page) && trim($raw_page) !== '') ? trim($raw_page) : $default_page;

if (!array_key_exists($page, $allowed_pages)) {
    redirectPage($default_page, notif('Halaman tersebut tidak bisa diakses oleh akun ini.', false));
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
    <link rel="stylesheet" href="style.css?v=3">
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
        <?php if (isAdmin()): ?>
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
        <?php else: ?>
            <a href="index.php?page=pesanan_saya" class="<?= navActive('pesanan_saya', $page) ?>">Pesanan Saya</a>
            <a href="index.php?page=katalog_saya" class="<?= navActive('katalog_saya', $page) ?>">Katalog Menu</a>
        <?php endif; ?>
        <span class="nav-sep" aria-hidden="true"></span>
        <a href="logout.php" class="nav-logout" onclick="return confirm('Keluar dari akun ini?');">Keluar</a>
    </div>
</nav>

<main class="container">
    <?php if (!empty($flash_msg)) echo $flash_msg; ?>
    <?= $page_content ?>
</main>

</body>
</html>