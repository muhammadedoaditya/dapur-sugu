<?php
/* =========================================================
   PROSES CRUD MENU
   ========================================================= */

// CREATE
if (isset($_POST['add_menu'])) {
    $id_menu   = strtoupper(trim((string)($_POST['id_menu'] ?? '')));
    $nama_menu = trim((string)($_POST['nama_menu'] ?? ''));
    $kategori  = trim((string)($_POST['kategori'] ?? ''));
    $harga     = trim((string)($_POST['harga'] ?? ''));

    if ($id_menu === '' || strlen($id_menu) > 5 || $nama_menu === ''
        || !in_array($kategori, $allowed_kategori, true) || !is_numeric($harga) || $harga <= 0) {
        redirectPage('menu', notif("Input menu tidak valid. ID maksimal 5 karakter dan harga harus > 0.", false), 'sec-menu');
    }

    $cek_id = pg_query_params($conn, "SELECT 1 FROM menu WHERE id_menu = $1", array($id_menu));
    if ($cek_id && pg_num_rows($cek_id) > 0) {
        redirectPage('menu', notif("ID Menu $id_menu sudah terdaftar.", false), 'sec-menu');
    }

    $cek_nama = pg_query_params($conn, "SELECT 1 FROM menu WHERE nama_menu = $1", array($nama_menu));
    if ($cek_nama && pg_num_rows($cek_nama) > 0) {
        redirectPage('menu', notif("Nama Menu '$nama_menu' sudah ada di katalog.", false), 'sec-menu');
    }

    $r = @pg_query_params($conn,
        "INSERT INTO menu (id_menu, nama_menu, kategori, harga) VALUES ($1, $2, $3, $4)",
        array($id_menu, $nama_menu, $kategori, $harga)
    );
    if ($r) {
        redirectPage('menu', notif("Menu $id_menu ($nama_menu) berhasil ditambahkan."), 'sec-menu');
    }
    redirectPage('menu', notif("Gagal menambahkan menu: " . formatDbError(pg_last_error($conn)), false), 'sec-menu');
}

// UPDATE
if (isset($_POST['update_menu'])) {
    $id_menu   = strtoupper(trim((string)($_POST['id_menu'] ?? '')));
    $nama_menu = trim((string)($_POST['nama_menu'] ?? ''));
    $kategori  = trim((string)($_POST['kategori'] ?? ''));
    $harga     = trim((string)($_POST['harga'] ?? ''));

    if ($id_menu === '' || $nama_menu === ''
        || !in_array($kategori, $allowed_kategori, true) || !is_numeric($harga) || $harga <= 0) {
        redirectPage('menu', notif("Input update menu tidak valid.", false), 'sec-menu');
    }

    $cek_nama = pg_query_params($conn,
        "SELECT 1 FROM menu WHERE nama_menu = $1 AND id_menu <> $2",
        array($nama_menu, $id_menu)
    );
    if ($cek_nama && pg_num_rows($cek_nama) > 0) {
        redirectPage('menu', notif("Nama Menu '$nama_menu' sudah dipakai menu lain.", false), 'sec-menu');
    }

    $r = @pg_query_params($conn,
        "UPDATE menu SET nama_menu = $1, kategori = $2, harga = $3 WHERE id_menu = $4",
        array($nama_menu, $kategori, $harga, $id_menu)
    );
    if ($r) {
        redirectPage('menu', notif("Data menu $id_menu berhasil diperbarui. Harga historis pesanan lama tetap aman."), 'sec-menu');
    }
    redirectPage('menu', notif("Gagal memperbarui menu: " . formatDbError(pg_last_error($conn)), false), 'sec-menu');
}

// DELETE
if (isset($_GET['delete_menu'])) {
    $id_menu = strtoupper(trim((string)$_GET['delete_menu']));
    $r = @pg_query_params($conn, "DELETE FROM menu WHERE id_menu = $1", array($id_menu));
    if ($r) {
        redirectPage('menu', notif("Menu $id_menu berhasil dihapus."), 'sec-menu');
    }
    redirectPage('menu', notif("Gagal menghapus menu $id_menu (masih dipakai di rincian item pesanan). " . formatDbError(pg_last_error($conn)), false), 'sec-menu');
}

/* =========================================================
   DATA UNTUK TAMPILAN & FORM
   ========================================================= */
$filter_kat = trim((string)($_GET['kategori'] ?? ''));
$filter_q   = trim((string)($_GET['q'] ?? ''));

$where  = [];
$params = [];
$idx    = 1;

if ($filter_kat !== '' && in_array($filter_kat, $allowed_kategori, true)) {
    $where[]  = "m.kategori = $" . $idx++;
    $params[] = $filter_kat;
}
if ($filter_q !== '') {
    $where[]  = "(m.id_menu ILIKE $" . $idx . " OR m.nama_menu ILIKE $" . $idx . ")";
    $params[] = '%' . $filter_q . '%';
    $idx++;
}

$sql_menu = "SELECT m.id_menu, m.nama_menu, m.kategori, m.harga,
                    COALESCE((SELECT SUM(dp.jumlah) FROM detail_pesanan dp WHERE dp.id_menu = m.id_menu), 0) AS total_terjual
             FROM menu m";
if (!empty($where)) {
    $sql_menu .= " WHERE " . implode(' AND ', $where);
}
$sql_menu .= " ORDER BY m.id_menu ASC";

$menu_result = !empty($params)
    ? pg_query_params($conn, $sql_menu, $params)
    : pg_query($conn, $sql_menu);

$edit_menu = null;
if (isset($_GET['edit_menu'])) {
    $res = pg_query_params($conn, "SELECT * FROM menu WHERE id_menu = $1", array(trim((string)$_GET['edit_menu'])));
    $edit_menu = $res ? pg_fetch_assoc($res) : null;
}

$next_menu_id = generateNextId($conn, 'menu');
?>

<section class="module-card" id="sec-menu">
    <div class="module-header">
        <h2>Data Katalog Menu</h2>
        <span class="table-tag">MENU</span>
    </div>

    <div class="panel-note">
        Perubahan harga di katalog hanya berlaku buat item pesanan yang baru ditambahkan. Harga transaksi lama tetap aman tersimpan di <code>DETAIL_PESANAN.Harga_Satuan</code>.
    </div>

    <form method="GET" action="index.php" class="filter-bar">
        <input type="hidden" name="page" value="menu">
        <input type="text" name="q" value="<?= htmlspecialchars($filter_q) ?>" placeholder="Cari ID atau nama menu...">
        <select name="kategori">
            <option value="">Semua Kategori</option>
            <?php foreach ($allowed_kategori as $kat): ?>
                <option value="<?= htmlspecialchars($kat) ?>" <?= ($filter_kat === $kat) ? 'selected' : '' ?>><?= htmlspecialchars($kat) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        <?php if ($filter_kat !== '' || $filter_q !== ''): ?>
            <a href="index.php?page=menu" class="btn-cancel">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Menu</th>
                    <th>Nama Menu</th>
                    <th>Kategori</th>
                    <th class="num">Harga Satuan (Rp)</th>
                    <th class="num">Total Terjual</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($menu_result && pg_num_rows($menu_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($menu_result)):
                    $idm = trim($row['id_menu']);
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idm) ?></td>
                    <td><strong><?= htmlspecialchars($row['nama_menu']) ?></strong></td>
                    <td><span class="badge badge-gray"><?= htmlspecialchars($row['kategori']) ?></span></td>
                    <td class="num"><?= angkaRp($row['harga']) ?></td>
                    <td class="num"><?= (int)$row['total_terjual'] ?> porsi</td>
                    <td class="action-links">
                        <a class="btn-link btn-edit" href="index.php?page=menu&edit_menu=<?= urlencode($idm) ?>#panel-edit">Edit</a>
                        <a class="btn-link btn-del"
                           href="index.php?page=menu&delete_menu=<?= urlencode($idm) ?>"
                           onclick="return confirm('Yakin ingin menghapus menu <?= htmlspecialchars($idm) ?>?');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" class="empty-state">Tidak ada menu yang cocok dengan filter.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <details class="form-accordion">
        <summary class="accordion-trigger">
            <span>+ Tambah Menu Baru</span>
            <span class="accordion-hint">Klik untuk isi form</span>
        </summary>
        <div class="accordion-body">
            <form method="POST" action="index.php?page=menu" class="form-grid">
                <div class="field">
                    <label>ID Menu (maks. 5)</label>
                    <input type="text" name="id_menu" value="<?= htmlspecialchars($next_menu_id) ?>" maxlength="5" required>
                </div>
                <div class="field">
                    <label>Nama Menu</label>
                    <input type="text" name="nama_menu" placeholder="Nasi Box Ayam Geprek" required>
                </div>
                <div class="field">
                    <label>Kategori</label>
                    <select name="kategori" required>
                        <?php foreach ($allowed_kategori as $kat): ?>
                            <option value="<?= htmlspecialchars($kat) ?>"><?= htmlspecialchars($kat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Harga Satuan (Rp)</label>
                    <input type="number" name="harga" placeholder="25000" min="0.01" step="0.01" required>
                </div>
                <div class="form-actions">
                    <button type="submit" name="add_menu" class="btn-primary">Simpan Menu</button>
                </div>
            </form>
        </div>
    </details>

    <?php if ($edit_menu):
        $em_id = trim($edit_menu['id_menu']);
    ?>
    <div class="form-panel edit-mode" id="panel-edit">
        <h3>Edit Data Menu — <?= htmlspecialchars($em_id) ?></h3>
        <form method="POST" action="index.php?page=menu" class="form-grid">
            <input type="hidden" name="id_menu" value="<?= htmlspecialchars($em_id) ?>">
            <div class="field">
                <label>Nama Menu</label>
                <input type="text" name="nama_menu" value="<?= htmlspecialchars($edit_menu['nama_menu']) ?>" required>
            </div>
            <div class="field">
                <label>Kategori</label>
                <select name="kategori" required>
                    <?php foreach ($allowed_kategori as $kat): ?>
                        <option value="<?= htmlspecialchars($kat) ?>" <?= ($kat === $edit_menu['kategori']) ? 'selected' : '' ?>><?= htmlspecialchars($kat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Harga Satuan (Rp)</label>
                <input type="number" name="harga" value="<?= htmlspecialchars($edit_menu['harga']) ?>" min="0.01" step="0.01" required>
            </div>
            <div class="form-actions">
                <button type="submit" name="update_menu" class="btn-primary">Update Menu</button>
                <a href="index.php?page=menu" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</section>