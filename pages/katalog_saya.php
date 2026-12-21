<?php
if (!isset($conn)) {
    header('Location: ../login.php');
    exit;
}
requireCustomer();

$id_pelanggan = trim((string)$_SESSION['id_pelanggan']);
$res_diskon = pg_query_params($conn,
    "SELECT persen_diskon FROM member WHERE id_pelanggan = $1",
    array($id_pelanggan)
);
$row_diskon = $res_diskon ? pg_fetch_assoc($res_diskon) : null;

$filter_kat = trim((string)($_GET['kategori'] ?? ''));
$filter_q   = trim((string)($_GET['q'] ?? ''));

$where  = [];
$params = [];
$idx    = 1;

if ($filter_kat !== '' && in_array($filter_kat, $allowed_kategori, true)) {
    $where[]  = "kategori = $" . $idx++;
    $params[] = $filter_kat;
}
if ($filter_q !== '') {
    $where[]  = "nama_menu ILIKE $" . $idx++;
    $params[] = '%' . $filter_q . '%';
}

$sql = "SELECT id_menu, nama_menu, kategori, harga FROM menu";
if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}
$sql .= " ORDER BY kategori ASC, nama_menu ASC";

$menu_res = !empty($params)
    ? pg_query_params($conn, $sql, $params)
    : pg_query($conn, $sql);
?>

<section class="module-card">
    <div class="module-header">
        <h2>Katalog Menu Dapur Sugu</h2>
    </div>

    <div class="panel-note">
        <?php if ($row_diskon && $row_diskon['persen_diskon'] !== null): ?>
            Sebagai member aktif, Anda otomatis mendapatkan diskon <strong><?= number_format((float)$row_diskon['persen_diskon'], 2, '.', '') ?>%</strong> dari total pesanan.
        <?php else: ?>
            Daftar menu dan harga per porsi terbaru yang tersedia di Dapur Sugu.
        <?php endif; ?>
    </div>

    <form method="GET" action="index.php" class="filter-bar">
        <input type="hidden" name="page" value="katalog_saya">
        <input type="text" name="q" value="<?= htmlspecialchars($filter_q) ?>" placeholder="Cari nama menu...">
        <select name="kategori">
            <option value="">Semua Kategori</option>
            <?php foreach ($allowed_kategori as $kat): ?>
                <option value="<?= htmlspecialchars($kat) ?>" <?= ($filter_kat === $kat) ? 'selected' : '' ?>><?= htmlspecialchars($kat) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        <?php if ($filter_kat !== '' || $filter_q !== ''): ?>
            <a href="index.php?page=katalog_saya" class="btn-cancel">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Menu</th>
                    <th>Nama Menu</th>
                    <th>Kategori</th>
                    <th class="num">Harga / Porsi (Rp)</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($menu_res && pg_num_rows($menu_res) > 0): ?>
                <?php while ($row = pg_fetch_assoc($menu_res)): ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars(trim($row['id_menu'])) ?></td>
                    <td><strong><?= htmlspecialchars($row['nama_menu']) ?></strong></td>
                    <td><?= htmlspecialchars($row['kategori']) ?></td>
                    <td class="num"><strong><?= angkaRp($row['harga']) ?></strong></td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4" class="empty-state">Tidak ada menu yang cocok dengan pencarian.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>