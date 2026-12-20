<?php
/* =========================================================
   PROSES CRUD PENGIRIMAN (RELASI 1:1 KE PESANAN)
   ========================================================= */

// CREATE
if (isset($_POST['add_pengiriman'])) {
    $id_pengiriman = strtoupper(trim((string)($_POST['id_pengiriman'] ?? '')));
    $id_pesanan    = strtoupper(trim((string)($_POST['id_pesanan'] ?? '')));
    $id_staff      = strtoupper(trim((string)($_POST['id_staff'] ?? '')));
    $waktu_norm    = normalizeDateTimeLocal($_POST['waktu_keberangkatan'] ?? '');
    $status_kirim  = trim((string)($_POST['status_pengiriman'] ?? ''));

    if ($id_pengiriman === '' || strlen($id_pengiriman) > 6 || $id_pesanan === ''
        || $id_staff === '' || !in_array($status_kirim, $allowed_status_kirim, true)
        || $waktu_norm === false) {
        redirectPage('pengiriman', notif("Input pengiriman tidak valid. ID Pengiriman maksimal 6 karakter dan cek format waktu berangkat.", false), 'sec-pengiriman');
    }

    if ($waktu_norm === null && in_array($status_kirim, ['Dalam Perjalanan', 'Tersampaikan'], true)) {
        $waktu_db = date('Y-m-d H:i:s');
    } else {
        $waktu_db = $waktu_norm;
    }

    $cek_krm = pg_query_params($conn, "SELECT 1 FROM pengiriman WHERE id_pengiriman = $1", array($id_pengiriman));
    if ($cek_krm && pg_num_rows($cek_krm) > 0) {
        redirectPage('pengiriman', notif("ID Pengiriman $id_pengiriman sudah terdaftar.", false), 'sec-pengiriman');
    }

    $cek_psn_unik = pg_query_params($conn, "SELECT 1 FROM pengiriman WHERE id_pesanan = $1", array($id_pesanan));
    if ($cek_psn_unik && pg_num_rows($cek_psn_unik) > 0) {
        redirectPage('pengiriman', notif("Pesanan $id_pesanan sudah punya jadwal pengiriman (relasi 1:1).", false), 'sec-pengiriman');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "INSERT INTO pengiriman (id_pengiriman, waktu_keberangkatan, status_pengiriman, id_pesanan, id_staff)
         VALUES ($1, $2, $3, $4, $5)",
        array($id_pengiriman, $waktu_db, $status_kirim, $id_pesanan, $id_staff)
    );

    $r2 = true;
    if ($r1) {
        if ($status_kirim === 'Dalam Perjalanan') {
            $r2 = @pg_query_params($conn, "UPDATE pesanan SET status_pesanan = 'Dikirim' WHERE id_pesanan = $1", array($id_pesanan));
        } elseif ($status_kirim === 'Tersampaikan') {
            $r2 = @pg_query_params($conn, "UPDATE pesanan SET status_pesanan = 'Selesai' WHERE id_pesanan = $1", array($id_pesanan));
        }
    }

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('pengiriman', notif("Jadwal pengiriman $id_pengiriman untuk pesanan $id_pesanan berhasil ditambahkan."), 'sec-pengiriman');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pengiriman', notif("Gagal menambahkan pengiriman: " . formatDbError($err), false), 'sec-pengiriman');
}

// UPDATE
if (isset($_POST['update_pengiriman'])) {
    $id_pengiriman = strtoupper(trim((string)($_POST['id_pengiriman'] ?? '')));
    $id_pesanan    = strtoupper(trim((string)($_POST['id_pesanan'] ?? '')));
    $id_staff      = strtoupper(trim((string)($_POST['id_staff'] ?? '')));
    $waktu_norm    = normalizeDateTimeLocal($_POST['waktu_keberangkatan'] ?? '');
    $status_kirim  = trim((string)($_POST['status_pengiriman'] ?? ''));

    if ($id_pengiriman === '' || $id_staff === '' || !in_array($status_kirim, $allowed_status_kirim, true)
        || $waktu_norm === false) {
        redirectPage('pengiriman', notif("Input update pengiriman tidak valid.", false), 'sec-pengiriman');
    }

    if ($waktu_norm === null && in_array($status_kirim, ['Dalam Perjalanan', 'Tersampaikan'], true)) {
        $waktu_db = date('Y-m-d H:i:s');
    } else {
        $waktu_db = $waktu_norm;
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "UPDATE pengiriman
         SET id_staff = $1, waktu_keberangkatan = $2, status_pengiriman = $3
         WHERE id_pengiriman = $4",
        array($id_staff, $waktu_db, $status_kirim, $id_pengiriman)
    );

    $r2 = true;
    if ($r1 && $id_pesanan !== '') {
        if ($status_kirim === 'Dalam Perjalanan') {
            $r2 = @pg_query_params($conn, "UPDATE pesanan SET status_pesanan = 'Dikirim' WHERE id_pesanan = $1", array($id_pesanan));
        } elseif ($status_kirim === 'Tersampaikan') {
            $r2 = @pg_query_params($conn, "UPDATE pesanan SET status_pesanan = 'Selesai' WHERE id_pesanan = $1", array($id_pesanan));
        } elseif ($status_kirim === 'Menunggu') {
            $r2 = @pg_query_params($conn,
                "UPDATE pesanan SET status_pesanan = 'Diproses'
                 WHERE id_pesanan = $1 AND status_pesanan IN ('Dikirim', 'Selesai')",
                array($id_pesanan)
            );
        }
    }

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('pengiriman', notif("Data pengiriman $id_pengiriman & status pesanan terkait berhasil diperbarui."), 'sec-pengiriman');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pengiriman', notif("Gagal memperbarui pengiriman: " . formatDbError($err), false), 'sec-pengiriman');
}

// DELETE
if (isset($_GET['delete_pengiriman'])) {
    $id_pengiriman = strtoupper(trim((string)$_GET['delete_pengiriman']));

    pg_query($conn, "BEGIN");
    $cek_psn = pg_query_params($conn, "SELECT id_pesanan FROM pengiriman WHERE id_pengiriman = $1", array($id_pengiriman));
    $row_psn = $cek_psn ? pg_fetch_assoc($cek_psn) : null;

    $r1 = @pg_query_params($conn, "DELETE FROM pengiriman WHERE id_pengiriman = $1", array($id_pengiriman));
    $r2 = true;
    if ($r1 && $row_psn) {
        $r2 = @pg_query_params($conn,
            "UPDATE pesanan SET status_pesanan = 'Diproses'
             WHERE id_pesanan = $1 AND status_pesanan IN ('Dikirim', 'Selesai')",
            array(trim($row_psn['id_pesanan']))
        );
    }

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('pengiriman', notif("Data pengiriman $id_pengiriman dihapus & status pesanan disesuaikan."), 'sec-pengiriman');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pengiriman', notif("Gagal menghapus pengiriman: " . formatDbError($err), false), 'sec-pengiriman');
}

/* =========================================================
   DATA UNTUK TAMPILAN, FILTER, & FORM
   ========================================================= */
$filter_status = trim((string)($_GET['status_pengiriman'] ?? ''));
$filter_q      = trim((string)($_GET['q'] ?? ''));

$where  = [];
$params = [];
$idx    = 1;

if ($filter_status !== '' && in_array($filter_status, $allowed_status_kirim, true)) {
    $where[]  = "krm.status_pengiriman = $" . $idx++;
    $params[] = $filter_status;
}
if ($filter_q !== '') {
    $where[]  = "(krm.id_pengiriman ILIKE $" . $idx . " OR krm.id_pesanan ILIKE $" . $idx . " OR plg.nama_pelanggan ILIKE $" . $idx . " OR stf.nama_staff ILIKE $" . $idx . ")";
    $params[] = '%' . $filter_q . '%';
    $idx++;
}

$sql_krm = "SELECT krm.*, psn.tanggal_kirim AS jadwal_tiba, plg.nama_pelanggan, plg.alamat,
                   stf.nama_staff AS nama_kurir
            FROM pengiriman krm
            JOIN pesanan psn ON krm.id_pesanan = psn.id_pesanan
            JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
            JOIN staff stf ON krm.id_staff = stf.id_staff";
if (!empty($where)) {
    $sql_krm .= " WHERE " . implode(' AND ', $where);
}
$sql_krm .= " ORDER BY krm.id_pengiriman ASC";

$pengiriman_result = !empty($params)
    ? pg_query_params($conn, $sql_krm, $params)
    : pg_query($conn, $sql_krm);

$kurir_options = [];
$kurir_ids     = [];
$res_kurir = pg_query($conn, "SELECT id_staff, nama_staff FROM staff WHERE peran = 'Pegawai' ORDER BY id_staff ASC");
if ($res_kurir) {
    while ($r = pg_fetch_assoc($res_kurir)) {
        $kurir_options[] = $r;
        $kurir_ids[trim($r['id_staff'])] = true;
    }
}

$psn_belum_kirim = pg_query($conn,
    "SELECT psn.id_pesanan, plg.nama_pelanggan, psn.status_pesanan
     FROM pesanan psn
     JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
     WHERE psn.status_pesanan <> 'Batal'
       AND psn.id_pesanan NOT IN (SELECT id_pesanan FROM pengiriman)
     ORDER BY psn.id_pesanan ASC"
);

$edit_pengiriman = null;
if (isset($_GET['edit_pengiriman'])) {
    $res = pg_query_params($conn,
        "SELECT krm.*, plg.nama_pelanggan, stf.nama_staff AS nama_kurir_aktif, stf.peran AS peran_kurir_aktif
         FROM pengiriman krm
         JOIN pesanan psn ON krm.id_pesanan = psn.id_pesanan
         JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
         JOIN staff stf ON krm.id_staff = stf.id_staff
         WHERE krm.id_pengiriman = $1",
        array(trim((string)$_GET['edit_pengiriman']))
    );
    $edit_pengiriman = $res ? pg_fetch_assoc($res) : null;
}

$next_krm_id = generateNextId($conn, 'pengiriman');
?>

<section class="module-card" id="sec-pengiriman">
    <div class="module-header">
        <h2>Data Pengiriman &amp; Penugasan Kurir</h2>
        <span class="table-tag">PENGIRIMAN (1:1 PESANAN)</span>
    </div>

    <div class="panel-note">
        Atribut <strong>Waktu Keberangkatan</strong> boleh kosong (<code>NULL</code>) saat status masih <strong>Menunggu</strong>, lalu terisi otomatis ketika status berubah jadi <strong>Dalam Perjalanan</strong> atau <strong>Tersampaikan</strong>.
        Status pengiriman ikut tersinkron otomatis dua arah dengan tabel <code>PESANAN</code>.
    </div>

    <form method="GET" action="index.php" class="filter-bar">
        <input type="hidden" name="page" value="pengiriman">
        <input type="text" name="q" value="<?= htmlspecialchars($filter_q) ?>" placeholder="Cari ID kirim, pesanan, pelanggan, atau kurir...">
        <select name="status_pengiriman">
            <option value="">Semua Status</option>
            <?php foreach ($allowed_status_kirim as $sk): ?>
                <option value="<?= htmlspecialchars($sk) ?>" <?= ($filter_status === $sk) ? 'selected' : '' ?>><?= htmlspecialchars($sk) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        <?php if ($filter_status !== '' || $filter_q !== ''): ?>
            <a href="index.php?page=pengiriman" class="btn-cancel">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Kirim</th>
                    <th>ID Pesanan</th>
                    <th>Pelanggan &amp; Alamat Tujuan</th>
                    <th>Kurir Pengantar</th>
                    <th>Waktu Berangkat</th>
                    <th>Jadwal Tiba</th>
                    <th>Status Kirim</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($pengiriman_result && pg_num_rows($pengiriman_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($pengiriman_result)):
                    $idk = trim($row['id_pengiriman']);
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idk) ?></td>
                    <td class="mono"><?= htmlspecialchars(trim($row['id_pesanan'])) ?></td>
                    <td>
                        <strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong><br>
                        <small class="text-muted"><?= htmlspecialchars($row['alamat']) ?></small>
                    </td>
                    <td>
                        <?= htmlspecialchars($row['nama_kurir']) ?>
                        <small class="text-muted">(<?= htmlspecialchars(trim($row['id_staff'])) ?>)</small>
                    </td>
                    <td>
                        <?php if (!empty($row['waktu_keberangkatan'])): ?>
                            <?= htmlspecialchars($row['waktu_keberangkatan']) ?>
                        <?php else: ?>
                            <span class="badge badge-gray">NULL (Belum Berangkat)</span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($row['jadwal_tiba']) ?></td>
                    <td><?= badgeStatus($row['status_pengiriman']) ?></td>
                    <td class="action-links">
                        <a class="btn-link btn-edit" href="index.php?page=pengiriman&edit_pengiriman=<?= urlencode($idk) ?>#panel-edit">Edit</a>
                        <a class="btn-link btn-del"
                           href="index.php?page=pengiriman&delete_pengiriman=<?= urlencode($idk) ?>"
                           onclick="return confirm('Hapus jadwal pengiriman <?= htmlspecialchars($idk) ?>?');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="empty-state">Tidak ada jadwal pengiriman yang cocok dengan filter.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <details class="form-accordion">
        <summary class="accordion-trigger">
            <span>+ Jadwalkan Pengiriman Baru</span>
            <span class="accordion-hint">Klik untuk isi form</span>
        </summary>
        <div class="accordion-body">
            <?php if ($psn_belum_kirim && pg_num_rows($psn_belum_kirim) > 0): ?>
                <form method="POST" action="index.php?page=pengiriman" class="form-grid">
                    <div class="field">
                        <label>ID Pengiriman (maks. 6)</label>
                        <input type="text" name="id_pengiriman" value="<?= htmlspecialchars($next_krm_id) ?>" maxlength="6" required>
                    </div>
                    <div class="field">
                        <label>Pesanan Belum Dijadwalkan</label>
                        <select name="id_pesanan" required>
                            <option value="">-- Pilih Pesanan --</option>
                            <?php while ($pb = pg_fetch_assoc($psn_belum_kirim)): ?>
                                <option value="<?= htmlspecialchars(trim($pb['id_pesanan'])) ?>">
                                    <?= htmlspecialchars(trim($pb['id_pesanan'])) ?> - <?= htmlspecialchars($pb['nama_pelanggan']) ?> (<?= htmlspecialchars($pb['status_pesanan']) ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Kurir Pengantar</label>
                        <select name="id_staff" required>
                            <option value="">-- Pilih Kurir --</option>
                            <?php foreach ($kurir_options as $kr): ?>
                                <option value="<?= htmlspecialchars(trim($kr['id_staff'])) ?>">
                                    <?= htmlspecialchars(trim($kr['id_staff'])) ?> - <?= htmlspecialchars($kr['nama_staff']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Waktu Berangkat (Opsional)</label>
                        <input type="datetime-local" name="waktu_keberangkatan">
                    </div>
                    <div class="field">
                        <label>Status Pengiriman</label>
                        <select name="status_pengiriman" required>
                            <?php foreach ($allowed_status_kirim as $sk): ?>
                                <option value="<?= htmlspecialchars($sk) ?>"><?= htmlspecialchars($sk) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="add_pengiriman" class="btn-primary">Simpan Jadwal</button>
                    </div>
                </form>
            <?php else: ?>
                <p class="text-muted" style="margin:0;">Semua pesanan aktif saat ini sudah punya jadwal pengiriman.</p>
            <?php endif; ?>
        </div>
    </details>

    <?php if ($edit_pengiriman):
        $ek_id     = trim($edit_pengiriman['id_pengiriman']);
        $ek_psn    = trim($edit_pengiriman['id_pesanan']);
        $ek_staff  = trim($edit_pengiriman['id_staff']);
        $waktu_val = !empty($edit_pengiriman['waktu_keberangkatan'])
            ? date('Y-m-d\TH:i', strtotime($edit_pengiriman['waktu_keberangkatan']))
            : '';
    ?>
    <div class="form-panel edit-mode" id="panel-edit">
        <h3>Edit Pengiriman — <?= htmlspecialchars($ek_id) ?> (Pesanan <?= htmlspecialchars($ek_psn) ?>: <?= htmlspecialchars($edit_pengiriman['nama_pelanggan']) ?>)</h3>
        <form method="POST" action="index.php?page=pengiriman" class="form-grid">
            <input type="hidden" name="id_pengiriman" value="<?= htmlspecialchars($ek_id) ?>">
            <input type="hidden" name="id_pesanan" value="<?= htmlspecialchars($ek_psn) ?>">
            <div class="field">
                <label>Kurir Pengantar</label>
                <select name="id_staff" required>
                    <?php if (!isset($kurir_ids[$ek_staff])): ?>
                        <option value="<?= htmlspecialchars($ek_staff) ?>" selected>
                            <?= htmlspecialchars($ek_staff) ?> - <?= htmlspecialchars($edit_pengiriman['nama_kurir_aktif']) ?> (<?= htmlspecialchars($edit_pengiriman['peran_kurir_aktif']) ?>)
                        </option>
                    <?php endif; ?>
                    <?php foreach ($kurir_options as $kr):
                        $kr_id = trim($kr['id_staff']);
                    ?>
                        <option value="<?= htmlspecialchars($kr_id) ?>" <?= ($kr_id === $ek_staff) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($kr_id) ?> - <?= htmlspecialchars($kr['nama_staff']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Waktu Keberangkatan (Kosongkan bila Menunggu)</label>
                <input type="datetime-local" name="waktu_keberangkatan" value="<?= htmlspecialchars($waktu_val) ?>">
            </div>
            <div class="field">
                <label>Status Pengiriman</label>
                <select name="status_pengiriman" required>
                    <?php foreach ($allowed_status_kirim as $sk): ?>
                        <option value="<?= htmlspecialchars($sk) ?>" <?= ($sk === $edit_pengiriman['status_pengiriman']) ? 'selected' : '' ?>><?= htmlspecialchars($sk) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-actions">
                <button type="submit" name="update_pengiriman" class="btn-primary">Update Pengiriman</button>
                <a href="index.php?page=pengiriman#sec-pengiriman" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</section>