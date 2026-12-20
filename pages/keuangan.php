<?php
/* =========================================================
   PROSES CRUD TRANSAKSI_KEUANGAN, PEMASUKAN, & PENGELUARAN
   ========================================================= */
$now_input = date('Y-m-d\TH:i');

// PEMASUKAN: Create (Insert superclass transaksi_keuangan -> subclass pemasukan)
if (isset($_POST['add_pemasukan'])) {
    $id_transaksi      = strtoupper(trim((string)($_POST['id_transaksi'] ?? '')));
    $id_pesanan        = strtoupper(trim((string)($_POST['id_pesanan'] ?? '')));
    $id_staff          = strtoupper(trim((string)($_POST['id_staff'] ?? '')));
    $tanggal_transaksi = normalizeDateTimeLocal($_POST['tanggal_transaksi'] ?? '');
    $jumlah_nominal    = trim((string)($_POST['jumlah_nominal'] ?? ''));
    $metode_pembayaran = trim((string)($_POST['metode_pembayaran'] ?? ''));
    $status_pelunasan  = trim((string)($_POST['status_pelunasan'] ?? ''));

    if ($id_transaksi === '' || strlen($id_transaksi) > 6 || $id_pesanan === '' || $id_staff === ''
        || $tanggal_transaksi === null || $tanggal_transaksi === false
        || !is_numeric($jumlah_nominal) || (float)$jumlah_nominal <= 0
        || !in_array($metode_pembayaran, $allowed_metode_bayar, true)
        || !in_array($status_pelunasan, $allowed_status_lunas, true)) {
        redirectPage('keuangan', notif("Input pemasukan tidak valid. Pastikan nominal > 0, ID maksimal 6 karakter, dan pilihan dropdown valid.", false), 'sec-pemasukan');
    }

    if (strtotime($tanggal_transaksi) > (time() + 60)) {
        redirectPage('keuangan', notif("Tanggal transaksi tidak boleh melebihi waktu saat ini (" . date('d-m-Y H:i') . " WIB).", false), 'sec-pemasukan');
    }

    $cek_trx = pg_query_params($conn, "SELECT 1 FROM transaksi_keuangan WHERE id_transaksi = $1", array($id_transaksi));
    if ($cek_trx && pg_num_rows($cek_trx) > 0) {
        redirectPage('keuangan', notif("ID Transaksi $id_transaksi sudah dipakai.", false), 'sec-pemasukan');
    }

    $cek_psn = pg_query_params($conn, "SELECT 1 FROM pemasukan WHERE id_pesanan = $1", array($id_pesanan));
    if ($cek_psn && pg_num_rows($cek_psn) > 0) {
        redirectPage('keuangan', notif("Pesanan $id_pesanan sudah punya catatan pemasukan (relasi 1:1).", false), 'sec-pemasukan');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "INSERT INTO transaksi_keuangan (id_transaksi, tanggal_transaksi, jumlah_nominal, metode_pembayaran, id_staff)
         VALUES ($1, $2, $3, $4, $5)",
        array($id_transaksi, $tanggal_transaksi, $jumlah_nominal, $metode_pembayaran, $id_staff)
    );
    $r2 = $r1 ? @pg_query_params($conn,
        "INSERT INTO pemasukan (id_transaksi, status_pelunasan, id_pesanan)
         VALUES ($1, $2, $3)",
        array($id_transaksi, $status_pelunasan, $id_pesanan)
    ) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('keuangan', notif("Pemasukan $id_transaksi untuk pesanan $id_pesanan ($status_pelunasan) berhasil dicatat."), 'sec-pemasukan');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('keuangan', notif("Gagal mencatat pemasukan: " . formatDbError($err), false), 'sec-pemasukan');
}

// PEMASUKAN: Update
if (isset($_POST['update_pemasukan'])) {
    $id_transaksi      = strtoupper(trim((string)($_POST['id_transaksi'] ?? '')));
    $id_staff          = strtoupper(trim((string)($_POST['id_staff'] ?? '')));
    $tanggal_transaksi = normalizeDateTimeLocal($_POST['tanggal_transaksi'] ?? '');
    $jumlah_nominal    = trim((string)($_POST['jumlah_nominal'] ?? ''));
    $metode_pembayaran = trim((string)($_POST['metode_pembayaran'] ?? ''));
    $status_pelunasan  = trim((string)($_POST['status_pelunasan'] ?? ''));

    if ($id_transaksi === '' || $id_staff === '' || $tanggal_transaksi === null || $tanggal_transaksi === false
        || !is_numeric($jumlah_nominal) || (float)$jumlah_nominal <= 0
        || !in_array($metode_pembayaran, $allowed_metode_bayar, true)
        || !in_array($status_pelunasan, $allowed_status_lunas, true)) {
        redirectPage('keuangan', notif("Input update pemasukan tidak valid.", false), 'sec-pemasukan');
    }

    if (strtotime($tanggal_transaksi) > (time() + 60)) {
        redirectPage('keuangan', notif("Tanggal transaksi tidak boleh melebihi waktu saat ini (" . date('d-m-Y H:i') . " WIB).", false), 'sec-pemasukan');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "UPDATE transaksi_keuangan
         SET tanggal_transaksi = $1, jumlah_nominal = $2, metode_pembayaran = $3, id_staff = $4
         WHERE id_transaksi = $5",
        array($tanggal_transaksi, $jumlah_nominal, $metode_pembayaran, $id_staff, $id_transaksi)
    );
    $r2 = $r1 ? @pg_query_params($conn,
        "UPDATE pemasukan SET status_pelunasan = $1 WHERE id_transaksi = $2",
        array($status_pelunasan, $id_transaksi)
    ) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('keuangan', notif("Data pemasukan $id_transaksi berhasil diperbarui."), 'sec-pemasukan');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('keuangan', notif("Gagal memperbarui pemasukan: " . formatDbError($err), false), 'sec-pemasukan');
}

// PEMASUKAN: Aksi Cepat DP -> Lunas
if (isset($_GET['lunasi_pemasukan'])) {
    $id_transaksi = strtoupper(trim((string)$_GET['lunasi_pemasukan']));
    $r = @pg_query_params($conn,
        "UPDATE pemasukan SET status_pelunasan = 'Lunas' WHERE id_transaksi = $1",
        array($id_transaksi)
    );
    if ($r && pg_affected_rows($r) > 0) {
        redirectPage('keuangan', notif("Status pembayaran $id_transaksi berhasil diubah menjadi Lunas."), 'sec-pemasukan');
    }
    redirectPage('keuangan', notif("Gagal melunasi transaksi $id_transaksi.", false), 'sec-pemasukan');
}

// PENGELUARAN: Create (Insert superclass transaksi_keuangan -> subclass pengeluaran)
if (isset($_POST['add_pengeluaran'])) {
    $id_transaksi         = strtoupper(trim((string)($_POST['id_transaksi'] ?? '')));
    $id_staff             = strtoupper(trim((string)($_POST['id_staff'] ?? '')));
    $tanggal_transaksi    = normalizeDateTimeLocal($_POST['tanggal_transaksi'] ?? '');
    $jumlah_nominal       = trim((string)($_POST['jumlah_nominal'] ?? ''));
    $metode_pembayaran    = trim((string)($_POST['metode_pembayaran'] ?? ''));
    $kategori_pengeluaran = trim((string)($_POST['kategori_pengeluaran'] ?? ''));
    $keterangan_pembelian = trim((string)($_POST['keterangan_pembelian'] ?? ''));

    if ($id_transaksi === '' || strlen($id_transaksi) > 6 || $id_staff === ''
        || $tanggal_transaksi === null || $tanggal_transaksi === false
        || !is_numeric($jumlah_nominal) || (float)$jumlah_nominal <= 0
        || !in_array($metode_pembayaran, $allowed_metode_bayar, true)
        || !in_array($kategori_pengeluaran, $allowed_kategori_keluar, true)
        || $keterangan_pembelian === '') {
        redirectPage('keuangan', notif("Input pengeluaran tidak valid. Pastikan nominal > 0, kategori sesuai, dan keterangan diisi.", false), 'sec-pengeluaran');
    }

    if (strtotime($tanggal_transaksi) > (time() + 60)) {
        redirectPage('keuangan', notif("Tanggal transaksi tidak boleh melebihi waktu saat ini (" . date('d-m-Y H:i') . " WIB).", false), 'sec-pengeluaran');
    }

    $cek_trx = pg_query_params($conn, "SELECT 1 FROM transaksi_keuangan WHERE id_transaksi = $1", array($id_transaksi));
    if ($cek_trx && pg_num_rows($cek_trx) > 0) {
        redirectPage('keuangan', notif("ID Transaksi $id_transaksi sudah dipakai.", false), 'sec-pengeluaran');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "INSERT INTO transaksi_keuangan (id_transaksi, tanggal_transaksi, jumlah_nominal, metode_pembayaran, id_staff)
         VALUES ($1, $2, $3, $4, $5)",
        array($id_transaksi, $tanggal_transaksi, $jumlah_nominal, $metode_pembayaran, $id_staff)
    );
    $r2 = $r1 ? @pg_query_params($conn,
        "INSERT INTO pengeluaran (id_transaksi, kategori_pengeluaran, keterangan_pembelian)
         VALUES ($1, $2, $3)",
        array($id_transaksi, $kategori_pengeluaran, $keterangan_pembelian)
    ) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('keuangan', notif("Pengeluaran $id_transaksi ($kategori_pengeluaran) berhasil dicatat."), 'sec-pengeluaran');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('keuangan', notif("Gagal mencatat pengeluaran: " . formatDbError($err), false), 'sec-pengeluaran');
}

// PENGELUARAN: Update
if (isset($_POST['update_pengeluaran'])) {
    $id_transaksi         = strtoupper(trim((string)($_POST['id_transaksi'] ?? '')));
    $id_staff             = strtoupper(trim((string)($_POST['id_staff'] ?? '')));
    $tanggal_transaksi    = normalizeDateTimeLocal($_POST['tanggal_transaksi'] ?? '');
    $jumlah_nominal       = trim((string)($_POST['jumlah_nominal'] ?? ''));
    $metode_pembayaran    = trim((string)($_POST['metode_pembayaran'] ?? ''));
    $kategori_pengeluaran = trim((string)($_POST['kategori_pengeluaran'] ?? ''));
    $keterangan_pembelian = trim((string)($_POST['keterangan_pembelian'] ?? ''));

    if ($id_transaksi === '' || $id_staff === '' || $tanggal_transaksi === null || $tanggal_transaksi === false
        || !is_numeric($jumlah_nominal) || (float)$jumlah_nominal <= 0
        || !in_array($metode_pembayaran, $allowed_metode_bayar, true)
        || !in_array($kategori_pengeluaran, $allowed_kategori_keluar, true)
        || $keterangan_pembelian === '') {
        redirectPage('keuangan', notif("Input update pengeluaran tidak valid.", false), 'sec-pengeluaran');
    }

    if (strtotime($tanggal_transaksi) > (time() + 60)) {
        redirectPage('keuangan', notif("Tanggal transaksi tidak boleh melebihi waktu saat ini (" . date('d-m-Y H:i') . " WIB).", false), 'sec-pengeluaran');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "UPDATE transaksi_keuangan
         SET tanggal_transaksi = $1, jumlah_nominal = $2, metode_pembayaran = $3, id_staff = $4
         WHERE id_transaksi = $5",
        array($tanggal_transaksi, $jumlah_nominal, $metode_pembayaran, $id_staff, $id_transaksi)
    );
    $r2 = $r1 ? @pg_query_params($conn,
        "UPDATE pengeluaran
         SET kategori_pengeluaran = $1, keterangan_pembelian = $2
         WHERE id_transaksi = $3",
        array($kategori_pengeluaran, $keterangan_pembelian, $id_transaksi)
    ) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('keuangan', notif("Data pengeluaran $id_transaksi berhasil diperbarui."), 'sec-pengeluaran');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('keuangan', notif("Gagal memperbarui pengeluaran: " . formatDbError($err), false), 'sec-pengeluaran');
}

// DELETE TRANSAKSI (induk TRANSAKSI_KEUANGAN -> ON DELETE CASCADE ke PEMASUKAN/PENGELUARAN)
if (isset($_GET['delete_transaksi'])) {
    $id_transaksi = strtoupper(trim((string)$_GET['delete_transaksi']));
    $from         = trim((string)($_GET['from'] ?? 'arus'));
    $anchor       = ($from === 'masuk') ? 'sec-pemasukan' : (($from === 'keluar') ? 'sec-pengeluaran' : 'sec-arus');

    $r = @pg_query_params($conn, "DELETE FROM transaksi_keuangan WHERE id_transaksi = $1", array($id_transaksi));
    if ($r) {
        redirectPage('keuangan', notif("Transaksi $id_transaksi beserta data sub-tabelnya berhasil dihapus (ON DELETE CASCADE)."), $anchor);
    }
    redirectPage('keuangan', notif("Gagal menghapus transaksi $id_transaksi: " . formatDbError(pg_last_error($conn)), false), $anchor);
}

/* =========================================================
   DATA UNTUK RINGKASAN, TABEL, FILTER, & FORM
   ========================================================= */
$sum_res = pg_query($conn,
    "SELECT
        COALESCE((SELECT SUM(tk.jumlah_nominal) FROM transaksi_keuangan tk JOIN pemasukan pm ON tk.id_transaksi = pm.id_transaksi), 0) AS total_masuk,
        (SELECT COUNT(*) FROM pemasukan) AS cnt_masuk,
        (SELECT COUNT(*) FROM pemasukan WHERE status_pelunasan = 'DP') AS cnt_dp,
        COALESCE((SELECT SUM(tk.jumlah_nominal) FROM transaksi_keuangan tk JOIN pengeluaran pg ON tk.id_transaksi = pg.id_transaksi), 0) AS total_keluar,
        (SELECT COUNT(*) FROM pengeluaran) AS cnt_keluar"
);
$sum = $sum_res ? pg_fetch_assoc($sum_res) : [
    'total_masuk' => 0, 'cnt_masuk' => 0, 'cnt_dp' => 0,
    'total_keluar' => 0, 'cnt_keluar' => 0
];
$total_masuk  = (float)$sum['total_masuk'];
$total_keluar = (float)$sum['total_keluar'];
$saldo_bersih = $total_masuk - $total_keluar;

// Filter Arus Kas
$filter_jenis  = trim((string)($_GET['jenis'] ?? ''));
$filter_metode = trim((string)($_GET['metode'] ?? ''));
$filter_q      = trim((string)($_GET['q'] ?? ''));

$where_arus  = [];
$params_arus = [];
$idx         = 1;

if ($filter_jenis === 'Pemasukan') {
    $where_arus[] = "pm.id_transaksi IS NOT NULL";
} elseif ($filter_jenis === 'Pengeluaran') {
    $where_arus[] = "pg.id_transaksi IS NOT NULL";
}
if ($filter_metode !== '' && in_array($filter_metode, $allowed_metode_bayar, true)) {
    $where_arus[]  = "tk.metode_pembayaran = $" . $idx++;
    $params_arus[] = $filter_metode;
}
if ($filter_q !== '') {
    $where_arus[]  = "(tk.id_transaksi ILIKE $" . $idx . " OR stf.nama_staff ILIKE $" . $idx . " OR COALESCE(pm.id_pesanan, '') ILIKE $" . $idx . " OR COALESCE(pg.kategori_pengeluaran, '') ILIKE $" . $idx . " OR COALESCE(pg.keterangan_pembelian, '') ILIKE $" . $idx . ")";
    $params_arus[] = '%' . $filter_q . '%';
    $idx++;
}

$sql_arus = "SELECT tk.id_transaksi, tk.tanggal_transaksi, tk.jumlah_nominal, tk.metode_pembayaran,
                    tk.id_staff, stf.nama_staff,
                    CASE WHEN pm.id_transaksi IS NOT NULL THEN 'Pemasukan' ELSE 'Pengeluaran' END AS jenis_transaksi,
                    pm.id_pesanan, pm.status_pelunasan,
                    pg.kategori_pengeluaran, pg.keterangan_pembelian
             FROM transaksi_keuangan tk
             JOIN staff stf ON tk.id_staff = stf.id_staff
             LEFT JOIN pemasukan pm ON tk.id_transaksi = pm.id_transaksi
             LEFT JOIN pengeluaran pg ON tk.id_transaksi = pg.id_transaksi";
if (!empty($where_arus)) {
    $sql_arus .= " WHERE " . implode(' AND ', $where_arus);
}
$sql_arus .= " ORDER BY tk.tanggal_transaksi DESC, tk.id_transaksi DESC";

$arus_result = !empty($params_arus)
    ? pg_query_params($conn, $sql_arus, $params_arus)
    : pg_query($conn, $sql_arus);

$masuk_result = pg_query($conn,
    "SELECT tk.id_transaksi, tk.tanggal_transaksi, tk.jumlah_nominal, tk.metode_pembayaran, tk.id_staff,
            stf.nama_staff,
            pm.id_pesanan, pm.status_pelunasan,
            psn.total_harga, plg.nama_pelanggan
     FROM pemasukan pm
     JOIN transaksi_keuangan tk ON pm.id_transaksi = tk.id_transaksi
     JOIN staff stf ON tk.id_staff = stf.id_staff
     JOIN pesanan psn ON pm.id_pesanan = psn.id_pesanan
     JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
     ORDER BY tk.tanggal_transaksi DESC, tk.id_transaksi DESC"
);

$keluar_result = pg_query($conn,
    "SELECT tk.id_transaksi, tk.tanggal_transaksi, tk.jumlah_nominal, tk.metode_pembayaran, tk.id_staff,
            stf.nama_staff,
            pg.kategori_pengeluaran, pg.keterangan_pembelian
     FROM pengeluaran pg
     JOIN transaksi_keuangan tk ON pg.id_transaksi = tk.id_transaksi
     JOIN staff stf ON tk.id_staff = stf.id_staff
     ORDER BY tk.tanggal_transaksi DESC, tk.id_transaksi DESC"
);

$staff_options = [];
$res_stf = pg_query($conn, "SELECT id_staff, nama_staff, peran FROM staff ORDER BY peran DESC, id_staff ASC");
if ($res_stf) {
    while ($r = pg_fetch_assoc($res_stf)) $staff_options[] = $r;
}

$psn_belum_bayar = pg_query($conn,
    "SELECT psn.id_pesanan, psn.total_harga, psn.status_pesanan, plg.nama_pelanggan
     FROM pesanan psn
     JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
     WHERE psn.status_pesanan <> 'Batal'
       AND psn.id_pesanan NOT IN (SELECT id_pesanan FROM pemasukan)
     ORDER BY psn.id_pesanan ASC"
);

$edit_masuk = null;
if (isset($_GET['edit_pemasukan'])) {
    $res = pg_query_params($conn,
        "SELECT tk.*, pm.id_pesanan, pm.status_pelunasan, plg.nama_pelanggan
         FROM pemasukan pm
         JOIN transaksi_keuangan tk ON pm.id_transaksi = tk.id_transaksi
         JOIN pesanan psn ON pm.id_pesanan = psn.id_pesanan
         JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
         WHERE pm.id_transaksi = $1",
        array(trim((string)$_GET['edit_pemasukan']))
    );
    $edit_masuk = $res ? pg_fetch_assoc($res) : null;
}

$edit_keluar = null;
if (isset($_GET['edit_pengeluaran'])) {
    $res = pg_query_params($conn,
        "SELECT tk.*, pg.kategori_pengeluaran, pg.keterangan_pembelian
         FROM pengeluaran pg
         JOIN transaksi_keuangan tk ON pg.id_transaksi = tk.id_transaksi
         WHERE pg.id_transaksi = $1",
        array(trim((string)$_GET['edit_pengeluaran']))
    );
    $edit_keluar = $res ? pg_fetch_assoc($res) : null;
}

$next_trx_id = generateNextId($conn, 'transaksi');
?>

<div class="quick-pills">
    <a class="quick-pill" href="#sec-arus">Arus Kas Induk</a>
    <a class="quick-pill" href="#sec-pemasukan">Pemasukan Pesanan</a>
    <a class="quick-pill" href="#sec-pengeluaran">Pengeluaran Operasional</a>
</div>

<section class="kpi-grid-3">
    <div class="kpi-card accent-green">
        <div class="kpi-label">Total Pemasukan</div>
        <div class="kpi-value money text-green"><?= rupiah($total_masuk) ?></div>
        <div class="kpi-sub"><?= (int)$sum['cnt_masuk'] ?> transaksi &bull; <?= (int)$sum['cnt_dp'] ?> berstatus DP</div>
    </div>
    <div class="kpi-card accent-red">
        <div class="kpi-label">Total Pengeluaran</div>
        <div class="kpi-value money text-red"><?= rupiah($total_keluar) ?></div>
        <div class="kpi-sub"><?= (int)$sum['cnt_keluar'] ?> transaksi operasional</div>
    </div>
    <div class="kpi-card <?= ($saldo_bersih >= 0) ? 'accent-green' : 'accent-red' ?>">
        <div class="kpi-label">Saldo Bersih</div>
        <div class="kpi-value money <?= ($saldo_bersih >= 0) ? 'text-green' : 'text-red' ?>"><?= rupiah($saldo_bersih) ?></div>
        <div class="kpi-sub">Pemasukan dikurangi pengeluaran</div>
    </div>
</section>

<!-- ==================== BAGIAN 1: ARUS KAS INDUK ==================== -->
<section class="module-card" id="sec-arus">
    <div class="module-header">
        <h2>Rekap Arus Kas (Tabel Induk Keuangan)</h2>
        <span class="table-tag">TRANSAKSI_KEUANGAN</span>
    </div>

    <form method="GET" action="index.php#sec-arus" class="filter-bar">
        <input type="hidden" name="page" value="keuangan">
        <input type="text" name="q" value="<?= htmlspecialchars($filter_q) ?>" placeholder="Cari ID trx, staff, pesanan, atau keterangan...">
        <select name="jenis">
            <option value="">Semua Jenis</option>
            <option value="Pemasukan" <?= ($filter_jenis === 'Pemasukan') ? 'selected' : '' ?>>Pemasukan</option>
            <option value="Pengeluaran" <?= ($filter_jenis === 'Pengeluaran') ? 'selected' : '' ?>>Pengeluaran</option>
        </select>
        <select name="metode">
            <option value="">Semua Metode Bayar</option>
            <?php foreach ($allowed_metode_bayar as $mb): ?>
                <option value="<?= htmlspecialchars($mb) ?>" <?= ($filter_metode === $mb) ? 'selected' : '' ?>><?= htmlspecialchars($mb) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        <?php if ($filter_jenis !== '' || $filter_metode !== '' || $filter_q !== ''): ?>
            <a href="index.php?page=keuangan#sec-arus" class="btn-cancel">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Transaksi</th>
                    <th>Jenis</th>
                    <th>Tanggal Transaksi</th>
                    <th class="num">Nominal (Rp)</th>
                    <th>Metode Bayar</th>
                    <th>Staf Pencatat</th>
                    <th>Rincian Sub-Tabel</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($arus_result && pg_num_rows($arus_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($arus_result)):
                    $idt      = trim($row['id_transaksi']);
                    $is_masuk = ($row['jenis_transaksi'] === 'Pemasukan');
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idt) ?></td>
                    <td><?= badgeStatus($row['jenis_transaksi']) ?></td>
                    <td><?= htmlspecialchars($row['tanggal_transaksi']) ?></td>
                    <td class="num">
                        <strong class="<?= $is_masuk ? 'text-green' : 'text-red' ?>">
                            <?= $is_masuk ? '+' : '-' ?><?= angkaRp($row['jumlah_nominal']) ?>
                        </strong>
                    </td>
                    <td><?= badgeStatus($row['metode_pembayaran']) ?></td>
                    <td><?= htmlspecialchars($row['nama_staff']) ?> <small class="text-muted">(<?= htmlspecialchars(trim($row['id_staff'])) ?>)</small></td>
                    <td>
                        <?php if ($is_masuk): ?>
                            <span class="mono"><?= htmlspecialchars(trim($row['id_pesanan'])) ?></span> &bull; <?= badgeStatus($row['status_pelunasan']) ?>
                        <?php else: ?>
                            <strong><?= htmlspecialchars($row['kategori_pengeluaran']) ?></strong>: <?= htmlspecialchars($row['keterangan_pembelian']) ?>
                        <?php endif; ?>
                    </td>
                    <td class="action-links">
                        <?php if ($is_masuk): ?>
                            <a class="btn-link btn-edit" href="index.php?page=keuangan&edit_pemasukan=<?= urlencode($idt) ?>#panel-edit-masuk">Edit</a>
                        <?php else: ?>
                            <a class="btn-link btn-edit" href="index.php?page=keuangan&edit_pengeluaran=<?= urlencode($idt) ?>#panel-edit-keluar">Edit</a>
                        <?php endif; ?>
                        <a class="btn-link btn-del"
                           href="index.php?page=keuangan&delete_transaksi=<?= urlencode($idt) ?>&from=arus"
                           onclick="return confirm('Hapus transaksi <?= htmlspecialchars($idt) ?>? Data turunannya ikut terhapus (CASCADE).');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="empty-state">Tidak ada transaksi keuangan yang cocok dengan filter.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- ==================== BAGIAN 2: PEMASUKAN ==================== -->
<section class="module-card" id="sec-pemasukan">
    <div class="module-header">
        <h2>Data Pemasukan Pembayaran Pesanan</h2>
        <span class="table-tag">TRANSAKSI_KEUANGAN &rarr; PEMASUKAN</span>
    </div>

    <div class="panel-note">
        Kolom <strong>ID Pesanan</strong> diberi constraint <code>UNIQUE</code> (relasi <strong>1:1</strong>), jadi satu pesanan tidak bisa tercatat dibayar dua kali.
        Gunakan tombol <strong>Lunasi</strong> untuk mengubah pembayaran <strong>DP</strong> menjadi <strong>Lunas</strong> dalam sekali klik.
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Transaksi</th>
                    <th>Pesanan &amp; Pelanggan</th>
                    <th>Tanggal Transaksi</th>
                    <th class="num">Total Pesanan</th>
                    <th class="num">Nominal Masuk</th>
                    <th>Metode Bayar</th>
                    <th>Pelunasan</th>
                    <th>Staf Pencatat</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($masuk_result && pg_num_rows($masuk_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($masuk_result)):
                    $idt = trim($row['id_transaksi']);
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idt) ?></td>
                    <td>
                        <span class="mono"><?= htmlspecialchars(trim($row['id_pesanan'])) ?></span> &mdash;
                        <strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong>
                    </td>
                    <td><?= htmlspecialchars($row['tanggal_transaksi']) ?></td>
                    <td class="num"><?= angkaRp($row['total_harga']) ?></td>
                    <td class="num"><strong class="text-green"><?= angkaRp($row['jumlah_nominal']) ?></strong></td>
                    <td><?= badgeStatus($row['metode_pembayaran']) ?></td>
                    <td><?= badgeStatus($row['status_pelunasan']) ?></td>
                    <td><?= htmlspecialchars($row['nama_staff']) ?></td>
                    <td class="action-links">
                        <?php if ($row['status_pelunasan'] === 'DP'): ?>
                            <a class="btn-link btn-warn"
                               href="index.php?page=keuangan&lunasi_pemasukan=<?= urlencode($idt) ?>"
                               onclick="return confirm('Ubah status pembayaran <?= htmlspecialchars($idt) ?> menjadi Lunas?');">Lunasi</a>
                        <?php endif; ?>
                        <a class="btn-link btn-edit" href="index.php?page=keuangan&edit_pemasukan=<?= urlencode($idt) ?>#panel-edit-masuk">Edit</a>
                        <a class="btn-link btn-del"
                           href="index.php?page=keuangan&delete_transaksi=<?= urlencode($idt) ?>&from=masuk"
                           onclick="return confirm('Hapus pemasukan <?= htmlspecialchars($idt) ?>?');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="9" class="empty-state">Belum ada data pemasukan tercatat.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <details class="form-accordion">
        <summary class="accordion-trigger">
            <span>+ Catat Pemasukan Pesanan Baru</span>
            <span class="accordion-hint">Klik untuk isi form</span>
        </summary>
        <div class="accordion-body">
            <?php if ($psn_belum_bayar && pg_num_rows($psn_belum_bayar) > 0): ?>
                <form method="POST" action="index.php?page=keuangan" class="form-grid">
                    <div class="field">
                        <label>ID Transaksi (maks. 6)</label>
                        <input type="text" name="id_transaksi" value="<?= htmlspecialchars($next_trx_id) ?>" maxlength="6" required>
                    </div>
                    <div class="field span-2">
                        <label>Pesanan Belum Tercatat Pembayaran</label>
                        <select name="id_pesanan" required onchange="var o=this.options[this.selectedIndex]; var t=o.getAttribute('data-total'); if(t){this.form.jumlah_nominal.value=t;}">
                            <option value="">-- Pilih Pesanan --</option>
                            <?php while ($pb = pg_fetch_assoc($psn_belum_bayar)): ?>
                                <option value="<?= htmlspecialchars(trim($pb['id_pesanan'])) ?>"
                                        data-total="<?= number_format((float)$pb['total_harga'], 2, '.', '') ?>">
                                    <?= htmlspecialchars(trim($pb['id_pesanan'])) ?> - <?= htmlspecialchars($pb['nama_pelanggan']) ?> (<?= rupiah($pb['total_harga']) ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Nominal Masuk (Rp)</label>
                        <input type="number" name="jumlah_nominal" placeholder="500000" min="0.01" step="0.01" required>
                    </div>
                    <div class="field">
                        <label>Status Pelunasan</label>
                        <select name="status_pelunasan" required>
                            <?php foreach ($allowed_status_lunas as $sl): ?>
                                <option value="<?= htmlspecialchars($sl) ?>"><?= htmlspecialchars($sl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Metode Pembayaran</label>
                        <select name="metode_pembayaran" required>
                            <?php foreach ($allowed_metode_bayar as $mb): ?>
                                <option value="<?= htmlspecialchars($mb) ?>"><?= htmlspecialchars($mb) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Tanggal Transaksi (maks. saat ini)</label>
                        <input type="datetime-local" name="tanggal_transaksi" value="<?= $now_input ?>" max="<?= $now_input ?>" required>
                    </div>
                    <div class="field">
                        <label>Staf Pencatat</label>
                        <select name="id_staff" required>
                            <option value="">-- Pilih Staff --</option>
                            <?php foreach ($staff_options as $sf): ?>
                                <option value="<?= htmlspecialchars(trim($sf['id_staff'])) ?>">
                                    <?= htmlspecialchars(trim($sf['id_staff'])) ?> - <?= htmlspecialchars($sf['nama_staff']) ?> (<?= htmlspecialchars($sf['peran']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="add_pemasukan" class="btn-primary">Simpan Pemasukan</button>
                    </div>
                </form>
            <?php else: ?>
                <p class="text-muted" style="margin:0;">Semua pesanan aktif sudah memiliki catatan pemasukan.</p>
            <?php endif; ?>
        </div>
    </details>

    <?php if ($edit_masuk):
        $em_id  = trim($edit_masuk['id_transaksi']);
        $em_stf = trim($edit_masuk['id_staff']);
        $em_tgl = date('Y-m-d\TH:i', strtotime($edit_masuk['tanggal_transaksi']));
    ?>
    <div class="form-panel edit-mode" id="panel-edit-masuk">
        <h3>Edit Pemasukan — <?= htmlspecialchars($em_id) ?> (Pesanan <?= htmlspecialchars(trim($edit_masuk['id_pesanan'])) ?>: <?= htmlspecialchars($edit_masuk['nama_pelanggan']) ?>)</h3>
        <form method="POST" action="index.php?page=keuangan" class="form-grid">
            <input type="hidden" name="id_transaksi" value="<?= htmlspecialchars($em_id) ?>">
            <div class="field">
                <label>Nominal Masuk (Rp)</label>
                <input type="number" name="jumlah_nominal" value="<?= htmlspecialchars($edit_masuk['jumlah_nominal']) ?>" min="0.01" step="0.01" required>
            </div>
            <div class="field">
                <label>Status Pelunasan</label>
                <select name="status_pelunasan" required>
                    <?php foreach ($allowed_status_lunas as $sl): ?>
                        <option value="<?= htmlspecialchars($sl) ?>" <?= ($sl === $edit_masuk['status_pelunasan']) ? 'selected' : '' ?>><?= htmlspecialchars($sl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Metode Pembayaran</label>
                <select name="metode_pembayaran" required>
                    <?php foreach ($allowed_metode_bayar as $mb): ?>
                        <option value="<?= htmlspecialchars($mb) ?>" <?= ($mb === $edit_masuk['metode_pembayaran']) ? 'selected' : '' ?>><?= htmlspecialchars($mb) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Tanggal Transaksi (maks. saat ini)</label>
                <input type="datetime-local" name="tanggal_transaksi" value="<?= htmlspecialchars($em_tgl) ?>" max="<?= $now_input ?>" required>
            </div>
            <div class="field">
                <label>Staf Pencatat</label>
                <select name="id_staff" required>
                    <?php foreach ($staff_options as $sf):
                        $sf_id = trim($sf['id_staff']);
                    ?>
                        <option value="<?= htmlspecialchars($sf_id) ?>" <?= ($sf_id === $em_stf) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sf_id) ?> - <?= htmlspecialchars($sf['nama_staff']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-actions">
                <button type="submit" name="update_pemasukan" class="btn-primary">Update Pemasukan</button>
                <a href="index.php?page=keuangan#sec-pemasukan" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</section>

<!-- ==================== BAGIAN 3: PENGELUARAN ==================== -->
<section class="module-card" id="sec-pengeluaran">
    <div class="module-header">
        <h2>Data Pengeluaran Operasional Dapur</h2>
        <span class="table-tag">TRANSAKSI_KEUANGAN &rarr; PENGELUARAN</span>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Transaksi</th>
                    <th>Kategori</th>
                    <th>Keterangan Pembelian</th>
                    <th>Tanggal Transaksi</th>
                    <th class="num">Nominal Keluar</th>
                    <th>Metode Bayar</th>
                    <th>Staf Pencatat</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($keluar_result && pg_num_rows($keluar_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($keluar_result)):
                    $idt = trim($row['id_transaksi']);
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idt) ?></td>
                    <td><span class="badge badge-amber"><?= htmlspecialchars($row['kategori_pengeluaran']) ?></span></td>
                    <td><?= htmlspecialchars($row['keterangan_pembelian']) ?></td>
                    <td><?= htmlspecialchars($row['tanggal_transaksi']) ?></td>
                    <td class="num"><strong class="text-red"><?= angkaRp($row['jumlah_nominal']) ?></strong></td>
                    <td><?= badgeStatus($row['metode_pembayaran']) ?></td>
                    <td><?= htmlspecialchars($row['nama_staff']) ?></td>
                    <td class="action-links">
                        <a class="btn-link btn-edit" href="index.php?page=keuangan&edit_pengeluaran=<?= urlencode($idt) ?>#panel-edit-keluar">Edit</a>
                        <a class="btn-link btn-del"
                           href="index.php?page=keuangan&delete_transaksi=<?= urlencode($idt) ?>&from=keluar"
                           onclick="return confirm('Hapus pengeluaran <?= htmlspecialchars($idt) ?>?');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="empty-state">Belum ada data pengeluaran tercatat.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <details class="form-accordion">
        <summary class="accordion-trigger">
            <span>+ Catat Pengeluaran Operasional Baru</span>
            <span class="accordion-hint">Klik untuk isi form</span>
        </summary>
        <div class="accordion-body">
            <form method="POST" action="index.php?page=keuangan" class="form-grid">
                <div class="field">
                    <label>ID Transaksi (maks. 6)</label>
                    <input type="text" name="id_transaksi" value="<?= htmlspecialchars($next_trx_id) ?>" maxlength="6" required>
                </div>
                <div class="field">
                    <label>Kategori Pengeluaran</label>
                    <select name="kategori_pengeluaran" required>
                        <?php foreach ($allowed_kategori_keluar as $kk): ?>
                            <option value="<?= htmlspecialchars($kk) ?>"><?= htmlspecialchars($kk) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Nominal Keluar (Rp)</label>
                    <input type="number" name="jumlah_nominal" placeholder="150000" min="0.01" step="0.01" required>
                </div>
                <div class="field">
                    <label>Metode Pembayaran</label>
                    <select name="metode_pembayaran" required>
                        <?php foreach ($allowed_metode_bayar as $mb): ?>
                            <option value="<?= htmlspecialchars($mb) ?>"><?= htmlspecialchars($mb) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Tanggal Transaksi (maks. saat ini)</label>
                    <input type="datetime-local" name="tanggal_transaksi" value="<?= $now_input ?>" max="<?= $now_input ?>" required>
                </div>
                <div class="field">
                    <label>Staf Pencatat</label>
                    <select name="id_staff" required>
                        <option value="">-- Pilih Staff --</option>
                        <?php foreach ($staff_options as $sf): ?>
                            <option value="<?= htmlspecialchars(trim($sf['id_staff'])) ?>">
                                <?= htmlspecialchars(trim($sf['id_staff'])) ?> - <?= htmlspecialchars($sf['nama_staff']) ?> (<?= htmlspecialchars($sf['peran']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field full">
                    <label>Keterangan Pembelian</label>
                    <textarea name="keterangan_pembelian" placeholder="Mis. Belanja ayam fillet 10 kg dan beras 25 kg di Pasar Anyar..." required></textarea>
                </div>
                <div class="form-actions">
                    <button type="submit" name="add_pengeluaran" class="btn-primary">Simpan Pengeluaran</button>
                </div>
            </form>
        </div>
    </details>

    <?php if ($edit_keluar):
        $ek_id  = trim($edit_keluar['id_transaksi']);
        $ek_stf = trim($edit_keluar['id_staff']);
        $ek_tgl = date('Y-m-d\TH:i', strtotime($edit_keluar['tanggal_transaksi']));
    ?>
    <div class="form-panel edit-mode" id="panel-edit-keluar">
        <h3>Edit Pengeluaran — <?= htmlspecialchars($ek_id) ?></h3>
        <form method="POST" action="index.php?page=keuangan" class="form-grid">
            <input type="hidden" name="id_transaksi" value="<?= htmlspecialchars($ek_id) ?>">
            <div class="field">
                <label>Kategori Pengeluaran</label>
                <select name="kategori_pengeluaran" required>
                    <?php foreach ($allowed_kategori_keluar as $kk): ?>
                        <option value="<?= htmlspecialchars($kk) ?>" <?= ($kk === $edit_keluar['kategori_pengeluaran']) ? 'selected' : '' ?>><?= htmlspecialchars($kk) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Nominal Keluar (Rp)</label>
                <input type="number" name="jumlah_nominal" value="<?= htmlspecialchars($edit_keluar['jumlah_nominal']) ?>" min="0.01" step="0.01" required>
            </div>
            <div class="field">
                <label>Metode Pembayaran</label>
                <select name="metode_pembayaran" required>
                    <?php foreach ($allowed_metode_bayar as $mb): ?>
                        <option value="<?= htmlspecialchars($mb) ?>" <?= ($mb === $edit_keluar['metode_pembayaran']) ? 'selected' : '' ?>><?= htmlspecialchars($mb) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Tanggal Transaksi (maks. saat ini)</label>
                <input type="datetime-local" name="tanggal_transaksi" value="<?= htmlspecialchars($ek_tgl) ?>" max="<?= $now_input ?>" required>
            </div>
            <div class="field">
                <label>Staf Pencatat</label>
                <select name="id_staff" required>
                    <?php foreach ($staff_options as $sf):
                        $sf_id = trim($sf['id_staff']);
                    ?>
                        <option value="<?= htmlspecialchars($sf_id) ?>" <?= ($sf_id === $ek_stf) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sf_id) ?> - <?= htmlspecialchars($sf['nama_staff']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field full">
                <label>Keterangan Pembelian</label>
                <textarea name="keterangan_pembelian" required><?= htmlspecialchars($edit_keluar['keterangan_pembelian']) ?></textarea>
            </div>
            <div class="form-actions">
                <button type="submit" name="update_pengeluaran" class="btn-primary">Update Pengeluaran</button>
                <a href="index.php?page=keuangan#sec-pengeluaran" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</section>