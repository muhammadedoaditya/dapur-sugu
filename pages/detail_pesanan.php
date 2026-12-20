<?php
/* =========================================================
   PROSES CRUD DETAIL_PESANAN (WEAK ENTITY)
   ========================================================= */

// CREATE
if (isset($_POST['add_detail'])) {
    $id_pesanan = strtoupper(trim((string)($_POST['id_pesanan'] ?? '')));
    $id_menu    = strtoupper(trim((string)($_POST['id_menu'] ?? '')));
    $jumlah     = trim((string)($_POST['jumlah'] ?? ''));

    if ($id_pesanan === '' || $id_menu === '' || !ctype_digit($jumlah) || (int)$jumlah <= 0) {
        redirectPage('detail_pesanan', notif("Input item pesanan tidak valid. Pastikan pesanan, menu, dan jumlah porsi > 0 terisi.", false), 'sec-detail');
    }

    $cek_psn = pg_query_params($conn, "SELECT 1 FROM pesanan WHERE id_pesanan = $1", array($id_pesanan));
    if (!$cek_psn || pg_num_rows($cek_psn) === 0) {
        redirectPage('detail_pesanan', notif("Pesanan $id_pesanan tidak ditemukan.", false), 'sec-detail');
    }

    $res_menu = pg_query_params($conn, "SELECT harga FROM menu WHERE id_menu = $1", array($id_menu));
    $row_menu = $res_menu ? pg_fetch_assoc($res_menu) : null;
    if (!$row_menu) {
        redirectPage('detail_pesanan', notif("Menu $id_menu tidak ditemukan.", false), 'sec-detail');
    }

    pg_query($conn, "BEGIN");
    $res_no = pg_query_params($conn,
        "SELECT COALESCE(MAX(no_item), 0) + 1 AS next_no FROM detail_pesanan WHERE id_pesanan = $1",
        array($id_pesanan)
    );
    $no_item      = ($res_no && ($rn = pg_fetch_assoc($res_no))) ? (int)$rn['next_no'] : 1;
    $harga_satuan = $row_menu['harga'];
    $subtotal     = (int)$jumlah * (float)$harga_satuan;

    $r1 = @pg_query_params($conn,
        "INSERT INTO detail_pesanan (id_pesanan, no_item, jumlah, harga_satuan, subtotal, id_menu)
         VALUES ($1, $2, $3, $4, $5, $6)",
        array($id_pesanan, $no_item, (int)$jumlah, $harga_satuan, $subtotal, $id_menu)
    );
    $r2 = $r1 ? syncTotalHarga($conn, $id_pesanan) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('detail_pesanan', notif("Item #$no_item pada pesanan $id_pesanan berhasil ditambahkan & total harga diperbarui."), 'sec-detail');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('detail_pesanan', notif("Gagal menambahkan item pesanan: " . formatDbError($err), false), 'sec-detail');
}

// UPDATE (menjaga harga_satuan historis tetap utuh)
if (isset($_POST['update_detail'])) {
    $id_pesanan = strtoupper(trim((string)($_POST['id_pesanan'] ?? '')));
    $no_item    = trim((string)($_POST['no_item'] ?? ''));
    $jumlah     = trim((string)($_POST['jumlah'] ?? ''));

    if ($id_pesanan === '' || !ctype_digit($no_item) || !ctype_digit($jumlah) || (int)$jumlah <= 0) {
        redirectPage('detail_pesanan', notif("Jumlah porsi harus berupa angka bulat > 0.", false), 'sec-detail');
    }

    $res_det = pg_query_params($conn,
        "SELECT harga_satuan FROM detail_pesanan WHERE id_pesanan = $1 AND no_item = $2",
        array($id_pesanan, (int)$no_item)
    );
    $row_det = $res_det ? pg_fetch_assoc($res_det) : null;
    if (!$row_det) {
        redirectPage('detail_pesanan', notif("Data item #$no_item pada pesanan $id_pesanan tidak ditemukan.", false), 'sec-detail');
    }

    $subtotal = (int)$jumlah * (float)$row_det['harga_satuan'];

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "UPDATE detail_pesanan SET jumlah = $1, subtotal = $2 WHERE id_pesanan = $3 AND no_item = $4",
        array((int)$jumlah, $subtotal, $id_pesanan, (int)$no_item)
    );
    $r2 = $r1 ? syncTotalHarga($conn, $id_pesanan) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('detail_pesanan', notif("Jumlah item #$no_item pada pesanan $id_pesanan diperbarui & total harga dihitung ulang."), 'sec-detail');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('detail_pesanan', notif("Gagal memperbarui item: " . formatDbError($err), false), 'sec-detail');
}

// DELETE
if (isset($_GET['del_det_psn']) && isset($_GET['del_det_item'])) {
    $id_pesanan = strtoupper(trim((string)$_GET['del_det_psn']));
    $no_item    = trim((string)$_GET['del_det_item']);

    if (!ctype_digit($no_item)) {
        redirectPage('detail_pesanan', notif("Nomor item tidak valid.", false), 'sec-detail');
    }

    $cek_jml = pg_query_params($conn,
        "SELECT COUNT(*) AS cnt FROM detail_pesanan WHERE id_pesanan = $1",
        array($id_pesanan)
    );
    $row_jml = $cek_jml ? pg_fetch_assoc($cek_jml) : null;

    if ($row_jml && (int)$row_jml['cnt'] <= 1) {
        redirectPage('detail_pesanan', notif("Gagal menghapus: setiap pesanan wajib punya minimal 1 menu. Hapus pesanan $id_pesanan di menu Pesanan jika ingin membatalkan.", false), 'sec-detail');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "DELETE FROM detail_pesanan WHERE id_pesanan = $1 AND no_item = $2",
        array($id_pesanan, (int)$no_item)
    );
    $r2 = $r1 ? syncTotalHarga($conn, $id_pesanan) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('detail_pesanan', notif("Item #$no_item dari pesanan $id_pesanan berhasil dihapus & total harga diperbarui."), 'sec-detail');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('detail_pesanan', notif("Gagal menghapus item: " . formatDbError($err), false), 'sec-detail');
}

/* =========================================================
   DATA UNTUK TAMPILAN, FILTER, & FORM
   ========================================================= */
$filter_psn = strtoupper(trim((string)($_GET['id_pesanan'] ?? '')));
$filter_q   = trim((string)($_GET['q'] ?? ''));

$where  = [];
$params = [];
$idx    = 1;

if ($filter_psn !== '') {
    $where[]  = "dp.id_pesanan = $" . $idx++;
    $params[] = $filter_psn;
}
if ($filter_q !== '') {
    $where[]  = "(dp.id_pesanan ILIKE $" . $idx . " OR mn.nama_menu ILIKE $" . $idx . " OR plg.nama_pelanggan ILIKE $" . $idx . ")";
    $params[] = '%' . $filter_q . '%';
    $idx++;
}

$sql_det = "SELECT dp.*, mn.nama_menu, mn.harga AS harga_katalog_kini, plg.nama_pelanggan
            FROM detail_pesanan dp
            JOIN menu mn ON dp.id_menu = mn.id_menu
            JOIN pesanan psn ON dp.id_pesanan = psn.id_pesanan
            JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan";
if (!empty($where)) {
    $sql_det .= " WHERE " . implode(' AND ', $where);
}
$sql_det .= " ORDER BY dp.id_pesanan ASC, dp.no_item ASC";

$detail_result = !empty($params)
    ? pg_query_params($conn, $sql_det, $params)
    : pg_query($conn, $sql_det);

$psn_options = [];
$res_psn_opt = pg_query($conn,
    "SELECT psn.id_pesanan, plg.nama_pelanggan, psn.status_pesanan
     FROM pesanan psn
     JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
     ORDER BY psn.id_pesanan ASC"
);
if ($res_psn_opt) {
    while ($r = pg_fetch_assoc($res_psn_opt)) $psn_options[] = $r;
}

$menu_options = [];
$res_mn_opt = pg_query($conn, "SELECT id_menu, nama_menu, harga FROM menu ORDER BY id_menu ASC");
if ($res_mn_opt) {
    while ($r = pg_fetch_assoc($res_mn_opt)) $menu_options[] = $r;
}

$edit_detail = null;
if (isset($_GET['edit_det_psn']) && isset($_GET['edit_det_item']) && ctype_digit((string)$_GET['edit_det_item'])) {
    $res = pg_query_params($conn,
        "SELECT dp.*, mn.nama_menu
         FROM detail_pesanan dp
         JOIN menu mn ON dp.id_menu = mn.id_menu
         WHERE dp.id_pesanan = $1 AND dp.no_item = $2",
        array(trim((string)$_GET['edit_det_psn']), (int)$_GET['edit_det_item'])
    );
    $edit_detail = $res ? pg_fetch_assoc($res) : null;
}
?>

<section class="module-card" id="sec-detail">
    <div class="module-header">
        <h2>Data Rincian Item Pesanan</h2>
        <span class="table-tag">DETAIL_PESANAN (WEAK ENTITY)</span>
    </div>

    <div class="panel-note">
        Menggunakan <strong>Primary Key komposit</strong> <code>(ID_Pesanan, No_Item)</code>.
        Nilai <strong>Harga Satuan</strong> otomatis disalin dari <code>MENU.Harga</code> saat item dibuat, jadi perubahan harga katalog nanti tidak mengubah nota transaksi lama.
    </div>

    <form method="GET" action="index.php" class="filter-bar">
        <input type="hidden" name="page" value="detail_pesanan">
        <input type="text" name="q" value="<?= htmlspecialchars($filter_q) ?>" placeholder="Cari menu atau pelanggan...">
        <select name="id_pesanan">
            <option value="">Semua Pesanan</option>
            <?php foreach ($psn_options as $po):
                $po_id = trim($po['id_pesanan']);
            ?>
                <option value="<?= htmlspecialchars($po_id) ?>" <?= ($filter_psn === $po_id) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($po_id) ?> - <?= htmlspecialchars($po['nama_pelanggan']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        <?php if ($filter_psn !== '' || $filter_q !== ''): ?>
            <a href="index.php?page=detail_pesanan" class="btn-cancel">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Pesanan</th>
                    <th>No Item</th>
                    <th>Pelanggan</th>
                    <th>Menu Dipesan</th>
                    <th class="num">Jumlah</th>
                    <th class="num">Harga Satuan (Rp)</th>
                    <th class="num">Subtotal (Rp)</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($detail_result && pg_num_rows($detail_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($detail_result)):
                    $idp  = trim($row['id_pesanan']);
                    $item = (int)$row['no_item'];
                    $beda_harga = (abs((float)$row['harga_satuan'] - (float)$row['harga_katalog_kini']) > 0.001);
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idp) ?></td>
                    <td class="mono">#<?= $item ?></td>
                    <td><?= htmlspecialchars($row['nama_pelanggan']) ?></td>
                    <td>
                        <span class="mono"><?= htmlspecialchars(trim($row['id_menu'])) ?></span> &mdash; <?= htmlspecialchars($row['nama_menu']) ?>
                    </td>
                    <td class="num"><?= (int)$row['jumlah'] ?> porsi</td>
                    <td class="num">
                        <?= angkaRp($row['harga_satuan']) ?>
                        <?php if ($beda_harga): ?>
                            <br><small class="text-muted">Katalog kini: <?= angkaRp($row['harga_katalog_kini']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="num"><strong><?= angkaRp($row['subtotal']) ?></strong></td>
                    <td class="action-links">
                        <a class="btn-link btn-edit" href="index.php?page=detail_pesanan&edit_det_psn=<?= urlencode($idp) ?>&edit_det_item=<?= $item ?>#panel-edit">Edit</a>
                        <a class="btn-link btn-del"
                           href="index.php?page=detail_pesanan&del_det_psn=<?= urlencode($idp) ?>&del_det_item=<?= $item ?>"
                           onclick="return confirm('Hapus item #<?= $item ?> pada pesanan <?= htmlspecialchars($idp) ?>?');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="empty-state">Tidak ada rincian item yang cocok dengan filter.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <details class="form-accordion">
        <summary class="accordion-trigger">
            <span>+ Tambah Item Tambahan ke Pesanan</span>
            <span class="accordion-hint">Klik untuk isi form</span>
        </summary>
        <div class="accordion-body">
            <form method="POST" action="index.php?page=detail_pesanan" class="form-grid">
                <div class="field">
                    <label>ID Pesanan</label>
                    <select name="id_pesanan" required>
                        <option value="">-- Pilih ID Pesanan --</option>
                        <?php foreach ($psn_options as $po):
                            $po_id = trim($po['id_pesanan']);
                        ?>
                            <option value="<?= htmlspecialchars($po_id) ?>" <?= ($filter_psn === $po_id) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($po_id) ?> - <?= htmlspecialchars($po['nama_pelanggan']) ?> (<?= htmlspecialchars($po['status_pesanan']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field span-2">
                    <label>Menu Tambahan</label>
                    <select name="id_menu" required>
                        <option value="">-- Pilih Menu --</option>
                        <?php foreach ($menu_options as $m): ?>
                            <option value="<?= htmlspecialchars(trim($m['id_menu'])) ?>">
                                <?= htmlspecialchars(trim($m['id_menu'])) ?> - <?= htmlspecialchars($m['nama_menu']) ?> (<?= rupiah($m['harga']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Jumlah Porsi</label>
                    <input type="number" name="jumlah" placeholder="10" min="1" required>
                </div>
                <div class="form-actions">
                    <button type="submit" name="add_detail" class="btn-primary">Simpan Item</button>
                </div>
            </form>
        </div>
    </details>

    <?php if ($edit_detail):
        $ed_psn  = trim($edit_detail['id_pesanan']);
        $ed_item = (int)$edit_detail['no_item'];
    ?>
    <div class="form-panel edit-mode" id="panel-edit">
        <h3>Edit Jumlah Item — <?= htmlspecialchars($ed_psn) ?> #<?= $ed_item ?> (<?= htmlspecialchars($edit_detail['nama_menu']) ?>)</h3>
        <form method="POST" action="index.php?page=detail_pesanan" class="form-grid">
            <input type="hidden" name="id_pesanan" value="<?= htmlspecialchars($ed_psn) ?>">
            <input type="hidden" name="no_item" value="<?= $ed_item ?>">
            <div class="field">
                <label>Harga Satuan Historis (Terkunci)</label>
                <input type="text" value="<?= htmlspecialchars(rupiah($edit_detail['harga_satuan'])) ?>" disabled>
            </div>
            <div class="field">
                <label>Jumlah Porsi Baru</label>
                <input type="number" name="jumlah" value="<?= (int)$edit_detail['jumlah'] ?>" min="1" required>
            </div>
            <div class="form-actions">
                <button type="submit" name="update_detail" class="btn-primary">Update Item</button>
                <a href="index.php?page=detail_pesanan#sec-detail" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</section>