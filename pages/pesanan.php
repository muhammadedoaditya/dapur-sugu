<?php
if (!isset($conn)) {
    header('Location: ../login.php');
    exit;
}
requireAdmin();

/* =========================================================
   PROSES CRUD PESANAN
   ========================================================= */
$today = date('Y-m-d');

// CREATE
if (isset($_POST['add_pesanan'])) {
    $id_pesanan       = strtoupper(trim((string)($_POST['id_pesanan'] ?? '')));
    $id_pelanggan     = strtoupper(trim((string)($_POST['id_pelanggan'] ?? '')));
    $id_staff         = strtoupper(trim((string)($_POST['id_staff'] ?? '')));
    $id_kurir         = strtoupper(trim((string)($_POST['id_kurir'] ?? '')));
    $tanggal_pesan    = trim((string)($_POST['tanggal_pesan'] ?? ''));
    $tanggal_kirim    = normalizeDateTimeLocal($_POST['tanggal_kirim'] ?? '');
    $status_pesanan   = trim((string)($_POST['status_pesanan'] ?? ''));
    $catatan          = trim((string)($_POST['catatan_khusus'] ?? ''));
    $catatan_db       = ($catatan === '') ? null : $catatan;
    $id_menu_awal     = strtoupper(trim((string)($_POST['id_menu_awal'] ?? '')));
    $jumlah_awal      = trim((string)($_POST['jumlah_awal'] ?? ''));

    if ($id_pesanan === '' || strlen($id_pesanan) > 6 || $id_pelanggan === '' || $id_staff === ''
        || !isValidDate($tanggal_pesan) || $tanggal_kirim === null || $tanggal_kirim === false
        || !in_array($status_pesanan, $allowed_status, true)
        || $id_menu_awal === '' || !ctype_digit($jumlah_awal) || (int)$jumlah_awal <= 0) {
        redirectPage('pesanan', notif("Input pesanan tidak valid. Pastikan seluruh kolom wajib (termasuk menu awal & jumlah porsi > 0) terisi.", false), 'sec-pesanan');
    }

    if ($tanggal_pesan > $today) {
        redirectPage('pesanan', notif("Tanggal pesan tidak boleh melebihi hari ini (" . date('d-m-Y') . ").", false), 'sec-pesanan');
    }

    if (strtotime($tanggal_kirim) < strtotime($tanggal_pesan . ' 00:00:00')) {
        redirectPage('pesanan', notif("Jadwal kirim tidak boleh lebih awal dari tanggal pesan ($tanggal_pesan).", false), 'sec-pesanan');
    }

    if (in_array($status_pesanan, ['Dikirim', 'Selesai'], true) && $id_kurir === '') {
        redirectPage('pesanan', notif("Status pesanan '$status_pesanan' wajib memilih Staf Pengantar (Kurir).", false), 'sec-pesanan');
    }

    $cek_id = pg_query_params($conn, "SELECT 1 FROM pesanan WHERE id_pesanan = $1", array($id_pesanan));
    if ($cek_id && pg_num_rows($cek_id) > 0) {
        redirectPage('pesanan', notif("ID Pesanan $id_pesanan sudah terdaftar.", false), 'sec-pesanan');
    }

    $res_menu = pg_query_params($conn, "SELECT harga FROM menu WHERE id_menu = $1", array($id_menu_awal));
    $row_menu = $res_menu ? pg_fetch_assoc($res_menu) : null;
    if (!$row_menu) {
        redirectPage('pesanan', notif("Menu awal yang dipilih tidak ditemukan.", false), 'sec-pesanan');
    }

    $harga_satuan = $row_menu['harga'];
    $subtotal     = (int)$jumlah_awal * (float)$harga_satuan;

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "INSERT INTO pesanan (id_pesanan, tanggal_pesan, tanggal_kirim, status_pesanan, total_harga, catatan_khusus, id_pelanggan, id_staff)
         VALUES ($1, $2, $3, $4, 0, $5, $6, $7)",
        array($id_pesanan, $tanggal_pesan, $tanggal_kirim, $status_pesanan, $catatan_db, $id_pelanggan, $id_staff)
    );
    $r2 = $r1 ? @pg_query_params($conn,
        "INSERT INTO detail_pesanan (id_pesanan, no_item, jumlah, harga_satuan, subtotal, id_menu)
         VALUES ($1, 1, $2, $3, $4, $5)",
        array($id_pesanan, (int)$jumlah_awal, $harga_satuan, $subtotal, $id_menu_awal)
    ) : false;
    $r3 = ($r1 && $r2) ? syncTotalHarga($conn, $id_pesanan) : false;
    $r4 = ($r1 && $r2 && $r3) ? syncPengirimanDariPesanan($conn, $id_pesanan, $status_pesanan, $id_kurir) : false;

    if ($r1 && $r2 && $r3 && $r4) {
        pg_query($conn, "COMMIT");
        $info_kurir = ($id_kurir !== '') ? " & jadwal pengiriman otomatis dibuat" : "";
        redirectPage('pesanan', notif("Pesanan $id_pesanan beserta item menu pertama berhasil ditambahkan$info_kurir."), 'sec-pesanan');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pesanan', notif("Gagal menambahkan pesanan: " . formatDbError($err), false), 'sec-pesanan');
}

// UPDATE
if (isset($_POST['update_pesanan'])) {
    $id_pesanan     = strtoupper(trim((string)($_POST['id_pesanan'] ?? '')));
    $id_staff       = strtoupper(trim((string)($_POST['id_staff'] ?? '')));
    $id_kurir       = strtoupper(trim((string)($_POST['id_kurir'] ?? '')));
    $tanggal_pesan  = trim((string)($_POST['tanggal_pesan'] ?? ''));
    $tanggal_kirim  = normalizeDateTimeLocal($_POST['tanggal_kirim'] ?? '');
    $status_pesanan = trim((string)($_POST['status_pesanan'] ?? ''));
    $catatan        = trim((string)($_POST['catatan_khusus'] ?? ''));
    $catatan_db     = ($catatan === '') ? null : $catatan;

    if ($id_pesanan === '' || $id_staff === '' || !isValidDate($tanggal_pesan)
        || $tanggal_kirim === null || $tanggal_kirim === false
        || !in_array($status_pesanan, $allowed_status, true)) {
        redirectPage('pesanan', notif("Input update pesanan tidak valid.", false), 'sec-pesanan');
    }

    if ($tanggal_pesan > $today) {
        redirectPage('pesanan', notif("Tanggal pesan tidak boleh melebihi hari ini (" . date('d-m-Y') . ").", false), 'sec-pesanan');
    }

    if (strtotime($tanggal_kirim) < strtotime($tanggal_pesan . ' 00:00:00')) {
        redirectPage('pesanan', notif("Jadwal kirim tidak boleh lebih awal dari tanggal pesan ($tanggal_pesan).", false), 'sec-pesanan');
    }

    if (in_array($status_pesanan, ['Dikirim', 'Selesai'], true) && $id_kurir === '') {
        redirectPage('pesanan', notif("Status '$status_pesanan' mewajibkan pemilihan Staf Pengantar (Kurir).", false), 'sec-pesanan');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "UPDATE pesanan
         SET id_staff = $1, tanggal_pesan = $2, tanggal_kirim = $3, status_pesanan = $4, catatan_khusus = $5
         WHERE id_pesanan = $6",
        array($id_staff, $tanggal_pesan, $tanggal_kirim, $status_pesanan, $catatan_db, $id_pesanan)
    );
    $r2 = $r1 ? syncPengirimanDariPesanan($conn, $id_pesanan, $status_pesanan, $id_kurir) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('pesanan', notif("Pesanan $id_pesanan & data pengiriman terkait berhasil diperbarui."), 'sec-pesanan');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pesanan', notif("Gagal memperbarui pesanan: " . formatDbError($err), false), 'sec-pesanan');
}

// DELETE (CASCADE ke detail_pesanan & pengiriman, RESTRICT jika sudah tercatat di pemasukan)
if (isset($_GET['delete_pesanan'])) {
    $id_pesanan = strtoupper(trim((string)$_GET['delete_pesanan']));

    $r = @pg_query_params($conn, "DELETE FROM pesanan WHERE id_pesanan = $1", array($id_pesanan));
    if ($r) {
        redirectPage('pesanan', notif("Pesanan $id_pesanan beserta rincian item dan jadwal pengirimannya berhasil dihapus."), 'sec-pesanan');
    }
    redirectPage('pesanan', notif("Gagal menghapus pesanan $id_pesanan (sudah memiliki catatan pembayaran di tabel Pemasukan). " . formatDbError(pg_last_error($conn)), false), 'sec-pesanan');
}

/* =========================================================
   DATA UNTUK TAMPILAN, FILTER, & DROPDOWN
   ========================================================= */
$filter_status = trim((string)($_GET['status_pesanan'] ?? ''));
$filter_q      = trim((string)($_GET['q'] ?? ''));

$where  = [];
$params = [];
$idx    = 1;

if ($filter_status !== '' && in_array($filter_status, $allowed_status, true)) {
    $where[]  = "psn.status_pesanan = $" . $idx++;
    $params[] = $filter_status;
}
if ($filter_q !== '') {
    $where[]  = "(psn.id_pesanan ILIKE $" . $idx . " OR plg.nama_pelanggan ILIKE $" . $idx . " OR COALESCE(psn.catatan_khusus, '') ILIKE $" . $idx . ")";
    $params[] = '%' . $filter_q . '%';
    $idx++;
}

$sql_psn = "SELECT psn.*,
                   plg.nama_pelanggan,
                   plg.status_member,
                   m.persen_diskon AS diskon_member_aktif,
                   COALESCE(sub.total_kotor, 0) AS total_kotor,
                   pemroses.nama_staff AS staf_pemroses,
                   kurir.nama_staff AS staf_pengantar,
                   krm.status_pengiriman,
                   pm.status_pelunasan
            FROM pesanan psn
            JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
            LEFT JOIN member m ON plg.id_pelanggan = m.id_pelanggan
            LEFT JOIN (
                SELECT id_pesanan, SUM(subtotal) AS total_kotor
                FROM detail_pesanan
                GROUP BY id_pesanan
            ) sub ON psn.id_pesanan = sub.id_pesanan
            JOIN staff pemroses ON psn.id_staff = pemroses.id_staff
            LEFT JOIN pengiriman krm ON psn.id_pesanan = krm.id_pesanan
            LEFT JOIN staff kurir ON krm.id_staff = kurir.id_staff
            LEFT JOIN pemasukan pm ON psn.id_pesanan = pm.id_pesanan";
if (!empty($where)) {
    $sql_psn .= " WHERE " . implode(' AND ', $where);
}
$sql_psn .= " ORDER BY psn.id_pesanan ASC";

$pesanan_result = !empty($params)
    ? pg_query_params($conn, $sql_psn, $params)
    : pg_query($conn, $sql_psn);

$pelanggan_options = [];
$res_plg = pg_query($conn, "SELECT id_pelanggan, nama_pelanggan, status_member FROM pelanggan ORDER BY id_pelanggan ASC");
if ($res_plg) {
    while ($r = pg_fetch_assoc($res_plg)) $pelanggan_options[] = $r;
}

$staff_options = [];
$res_stf = pg_query($conn, "SELECT id_staff, nama_staff, peran FROM staff ORDER BY peran DESC, id_staff ASC");
if ($res_stf) {
    while ($r = pg_fetch_assoc($res_stf)) $staff_options[] = $r;
}

$kurir_options = [];
$kurir_ids     = [];
$res_kurir = pg_query($conn, "SELECT id_staff, nama_staff, peran FROM staff WHERE peran = 'Pegawai' ORDER BY id_staff ASC");
if ($res_kurir) {
    while ($r = pg_fetch_assoc($res_kurir)) {
        $kurir_options[] = $r;
        $kurir_ids[trim($r['id_staff'])] = true;
    }
}

$menu_options = [];
$res_mn_opt = pg_query($conn, "SELECT id_menu, nama_menu, harga FROM menu ORDER BY id_menu ASC");
if ($res_mn_opt) {
    while ($r = pg_fetch_assoc($res_mn_opt)) $menu_options[] = $r;
}

$edit_pesanan = null;
if (isset($_GET['edit_pesanan'])) {
    $res = pg_query_params($conn,
        "SELECT psn.*, plg.nama_pelanggan, krm.id_staff AS id_kurir, kurir.nama_staff AS nama_kurir_aktif, kurir.peran AS peran_kurir_aktif
         FROM pesanan psn
         JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
         LEFT JOIN pengiriman krm ON psn.id_pesanan = krm.id_pesanan
         LEFT JOIN staff kurir ON krm.id_staff = kurir.id_staff
         WHERE psn.id_pesanan = $1",
        array(trim((string)$_GET['edit_pesanan']))
    );
    $edit_pesanan = $res ? pg_fetch_assoc($res) : null;
}

$next_psn_id = generateNextId($conn, 'pesanan');
?>

<section class="module-card" id="sec-pesanan">
    <div class="module-header">
        <h2>Data Pesanan Katering</h2>
    </div>

    <div class="panel-note">
        Catat pesanan masuk, jadwal kirim, dan status pengerjaan. Total harga dihitung otomatis dari menu yang dipesan serta diskon member.
    </div>

    <form method="GET" action="index.php" class="filter-bar">
        <input type="hidden" name="page" value="pesanan">
        <input type="text" name="q" value="<?= htmlspecialchars($filter_q) ?>" placeholder="Cari ID pesanan, pelanggan, atau catatan...">
        <select name="status_pesanan">
            <option value="">Semua Status</option>
            <?php foreach ($allowed_status as $st): ?>
                <option value="<?= htmlspecialchars($st) ?>" <?= ($filter_status === $st) ? 'selected' : '' ?>><?= htmlspecialchars($st) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        <?php if ($filter_status !== '' || $filter_q !== ''): ?>
            <a href="index.php?page=pesanan" class="btn-cancel">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Pesanan</th>
                    <th>Pelanggan</th>
                    <th>Staf Pemroses</th>
                    <th>Staf Pengantar</th>
                    <th>Tgl Pesan</th>
                    <th>Jadwal Kirim</th>
                    <th class="num">Total Harga (Rp)</th>
                    <th class="num">Diskon</th>
                    <th>Catatan</th>
                    <th>Status</th>
                    <th>Kirim</th>
                    <th>Bayar</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($pesanan_result && pg_num_rows($pesanan_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($pesanan_result)):
                    $idp = trim($row['id_pesanan']);

                    $tampil_diskon = '-';
                    if ($row['status_member'] === 'Member') {
                        if (in_array($row['status_pesanan'], ['Pending', 'Diproses'], true) && $row['diskon_member_aktif'] !== null) {
                            $tampil_diskon = number_format((float)$row['diskon_member_aktif'], 2, '.', '') . '%';
                        } elseif ((float)$row['total_kotor'] > 0) {
                            $hist_disc = round((1 - ((float)$row['total_harga'] / (float)$row['total_kotor'])) * 100, 2);
                            $tampil_diskon = number_format(max(0, $hist_disc), 2, '.', '') . '%';
                        }
                    }
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idp) ?></td>
                    <td>
                        <strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong><br>
                        <small class="text-muted"><?= htmlspecialchars(trim($row['id_pelanggan'])) ?> &bull; <?= htmlspecialchars($row['status_member']) ?></small>
                    </td>
                    <td><?= htmlspecialchars($row['staf_pemroses']) ?></td>
                    <td><?= htmlspecialchars($row['staf_pengantar'] ?? 'Belum Ditugaskan') ?></td>
                    <td><?= htmlspecialchars($row['tanggal_pesan']) ?></td>
                    <td><?= htmlspecialchars($row['tanggal_kirim']) ?></td>
                    <td class="num"><strong><?= angkaRp($row['total_harga']) ?></strong></td>
                    <td class="num"><?= htmlspecialchars($tampil_diskon) ?></td>
                    <td><?= ($row['catatan_khusus'] !== null && $row['catatan_khusus'] !== '') ? htmlspecialchars($row['catatan_khusus']) : '<span class="text-muted">-</span>' ?></td>
                    <td><?= badgeStatus($row['status_pesanan']) ?></td>
                    <td><?= badgeStatus($row['status_pengiriman'] ?? 'Belum Dijadwalkan') ?></td>
                    <td>
                        <?php if (!empty($row['status_pelunasan'])): ?>
                            <?= badgeStatus($row['status_pelunasan']) ?>
                        <?php else: ?>
                            <span class="badge badge-gray">Belum</span>
                        <?php endif; ?>
                    </td>
                    <td class="action-links">
                        <a class="btn-link btn-edit" href="index.php?page=pesanan&edit_pesanan=<?= urlencode($idp) ?>#panel-edit">Edit</a>
                        <a class="btn-link btn-warn" href="index.php?page=detail_pesanan&id_pesanan=<?= urlencode($idp) ?>">Item</a>
                        <a class="btn-link btn-del"
                           href="index.php?page=pesanan&delete_pesanan=<?= urlencode($idp) ?>"
                           onclick="return confirm('Hapus pesanan <?= htmlspecialchars($idp) ?> beserta rincian item dan jadwal pengirimannya?');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="13" class="empty-state">Tidak ada data pesanan yang cocok dengan filter.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <details class="form-accordion">
        <summary class="accordion-trigger">
            <span>+ Tambah Pesanan Baru (Wajib Minimal 1 Menu)</span>
            <span class="accordion-hint">Klik untuk isi form</span>
        </summary>
        <div class="accordion-body">
            <form method="POST" action="index.php?page=pesanan" class="form-grid">
                <div class="field">
                    <label>ID Pesanan (maks. 6)</label>
                    <input type="text" name="id_pesanan" value="<?= htmlspecialchars($next_psn_id) ?>" maxlength="6" required>
                </div>
                <div class="field">
                    <label>Pelanggan</label>
                    <select name="id_pelanggan" required>
                        <option value="">-- Pilih Pelanggan --</option>
                        <?php foreach ($pelanggan_options as $pl): ?>
                            <option value="<?= htmlspecialchars(trim($pl['id_pelanggan'])) ?>">
                                <?= htmlspecialchars(trim($pl['id_pelanggan'])) ?> - <?= htmlspecialchars($pl['nama_pelanggan']) ?> (<?= htmlspecialchars($pl['status_member']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Staf Pemroses</label>
                    <select name="id_staff" required>
                        <option value="">-- Pilih Staf Pemroses --</option>
                        <?php foreach ($staff_options as $sf): ?>
                            <option value="<?= htmlspecialchars(trim($sf['id_staff'])) ?>">
                                <?= htmlspecialchars(trim($sf['id_staff'])) ?> - <?= htmlspecialchars($sf['nama_staff']) ?> (<?= htmlspecialchars($sf['peran']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Staf Pengantar (Kurir)</label>
                    <select name="id_kurir">
                        <option value="">-- Belum Ditentukan --</option>
                        <?php foreach ($kurir_options as $kr): ?>
                            <option value="<?= htmlspecialchars(trim($kr['id_staff'])) ?>">
                                <?= htmlspecialchars(trim($kr['id_staff'])) ?> - <?= htmlspecialchars($kr['nama_staff']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Tanggal Pesan (maks. hari ini)</label>
                    <input type="date" name="tanggal_pesan" value="<?= $today ?>" max="<?= $today ?>" required>
                </div>
                <div class="field">
                    <label>Jadwal Kirim</label>
                    <input type="datetime-local" name="tanggal_kirim" required>
                </div>
                <div class="field">
                    <label>Status Pesanan</label>
                    <select name="status_pesanan" required>
                        <?php foreach ($allowed_status as $st): ?>
                            <option value="<?= htmlspecialchars($st) ?>"><?= htmlspecialchars($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Menu Pertama (Wajib)</label>
                    <select name="id_menu_awal" required>
                        <option value="">-- Pilih Menu --</option>
                        <?php foreach ($menu_options as $m): ?>
                            <option value="<?= htmlspecialchars(trim($m['id_menu'])) ?>">
                                <?= htmlspecialchars(trim($m['id_menu'])) ?> - <?= htmlspecialchars($m['nama_menu']) ?> (<?= rupiah($m['harga']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Jumlah Porsi Awal</label>
                    <input type="number" name="jumlah_awal" placeholder="20" min="1" required>
                </div>
                <div class="field span-2">
                    <label>Catatan Khusus (Opsional)</label>
                    <input type="text" name="catatan_khusus" placeholder="Mis. sambal dipisah, tanpa kacang...">
                </div>
                <div class="form-actions">
                    <button type="submit" name="add_pesanan" class="btn-primary">Simpan Pesanan</button>
                </div>
            </form>
        </div>
    </details>

    <?php if ($edit_pesanan):
        $ep_id          = trim($edit_pesanan['id_pesanan']);
        $ep_staff       = trim($edit_pesanan['id_staff']);
        $ep_kurir       = trim((string)($edit_pesanan['id_kurir'] ?? ''));
        $tgl_kirim_val  = date('Y-m-d\TH:i', strtotime($edit_pesanan['tanggal_kirim']));
    ?>
    <div class="form-panel edit-mode" id="panel-edit">
        <h3>Edit Pesanan — <?= htmlspecialchars($ep_id) ?> (<?= htmlspecialchars($edit_pesanan['nama_pelanggan']) ?>)</h3>
        <form method="POST" action="index.php?page=pesanan" class="form-grid">
            <input type="hidden" name="id_pesanan" value="<?= htmlspecialchars($ep_id) ?>">
            <div class="field">
                <label>Staf Pemroses</label>
                <select name="id_staff" required>
                    <?php foreach ($staff_options as $sf):
                        $sf_id = trim($sf['id_staff']);
                    ?>
                        <option value="<?= htmlspecialchars($sf_id) ?>" <?= ($sf_id === $ep_staff) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sf_id) ?> - <?= htmlspecialchars($sf['nama_staff']) ?> (<?= htmlspecialchars($sf['peran']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Staf Pengantar (Kurir)</label>
                <select name="id_kurir">
                    <option value="">-- Belum Ditentukan --</option>
                    <?php if ($ep_kurir !== '' && !isset($kurir_ids[$ep_kurir])): ?>
                        <option value="<?= htmlspecialchars($ep_kurir) ?>" selected>
                            <?= htmlspecialchars($ep_kurir) ?> - <?= htmlspecialchars($edit_pesanan['nama_kurir_aktif'] ?? '') ?> (<?= htmlspecialchars($edit_pesanan['peran_kurir_aktif'] ?? '') ?>)
                        </option>
                    <?php endif; ?>
                    <?php foreach ($kurir_options as $kr):
                        $kr_id = trim($kr['id_staff']);
                    ?>
                        <option value="<?= htmlspecialchars($kr_id) ?>" <?= ($kr_id === $ep_kurir) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($kr_id) ?> - <?= htmlspecialchars($kr['nama_staff']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Tanggal Pesan (maks. hari ini)</label>
                <input type="date" name="tanggal_pesan" value="<?= htmlspecialchars($edit_pesanan['tanggal_pesan']) ?>" max="<?= $today ?>" required>
            </div>
            <div class="field">
                <label>Jadwal Kirim</label>
                <input type="datetime-local" name="tanggal_kirim" value="<?= htmlspecialchars($tgl_kirim_val) ?>" required>
            </div>
            <div class="field">
                <label>Status Pesanan</label>
                <select name="status_pesanan" required>
                    <?php foreach ($allowed_status as $st): ?>
                        <option value="<?= htmlspecialchars($st) ?>" <?= ($st === $edit_pesanan['status_pesanan']) ? 'selected' : '' ?>><?= htmlspecialchars($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field span-2">
                <label>Catatan Khusus (Opsional)</label>
                <input type="text" name="catatan_khusus" value="<?= htmlspecialchars((string)($edit_pesanan['catatan_khusus'] ?? '')) ?>" placeholder="Kosongkan jika NULL">
            </div>
            <div class="form-actions">
                <button type="submit" name="update_pesanan" class="btn-primary">Update Pesanan</button>
                <a href="index.php?page=pesanan#sec-pesanan" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</section>