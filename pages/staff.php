<?php
// Cegah loop hierarki atasan (mis. A jadi atasan B dan B jadi atasan A)
function hasStaffCycle($conn, $id_staff, $candidate_boss) {
    $visited = [$id_staff => true];
    $curr    = $candidate_boss;
    while ($curr !== '') {
        if (isset($visited[$curr])) {
            return true;
        }
        $visited[$curr] = true;
        $res = pg_query_params($conn, "SELECT id_pengelola FROM staff WHERE id_staff = $1", array($curr));
        $row = $res ? pg_fetch_assoc($res) : null;
        $curr = ($row && $row['id_pengelola'] !== null) ? trim($row['id_pengelola']) : '';
    }
    return false;
}

/* =========================================================
   PROSES CRUD STAFF
   ========================================================= */

// CREATE
if (isset($_POST['add_staff'])) {
    $id_staff     = strtoupper(trim((string)($_POST['id_staff'] ?? '')));
    $nama_staff   = trim((string)($_POST['nama_staff'] ?? ''));
    $peran        = trim((string)($_POST['peran'] ?? ''));
    $no_telepon   = trim((string)($_POST['no_telepon'] ?? ''));
    $pengelola_in = strtoupper(trim((string)($_POST['id_pengelola'] ?? '')));
    $id_pengelola = ($pengelola_in === '') ? null : $pengelola_in;

    if ($id_staff === '' || strlen($id_staff) > 5 || $nama_staff === '' || $no_telepon === ''
        || !in_array($peran, $allowed_peran, true)) {
        redirectPage('staff', notif("Input staff belum valid. Pastikan ID maksimal 5 karakter, nama, peran, dan no telepon terisi.", false), 'sec-staff');
    }

    if ($id_pengelola !== null && $id_pengelola === $id_staff) {
        redirectPage('staff', notif("Staff tidak bisa menjadi pengelola untuk dirinya sendiri.", false), 'sec-staff');
    }

    $cek_id = pg_query_params($conn, "SELECT 1 FROM staff WHERE id_staff = $1", array($id_staff));
    if ($cek_id && pg_num_rows($cek_id) > 0) {
        redirectPage('staff', notif("ID Staff $id_staff sudah terdaftar. Pakai ID lain.", false), 'sec-staff');
    }

    $cek_hp = pg_query_params($conn, "SELECT 1 FROM staff WHERE no_telepon = $1", array($no_telepon));
    if ($cek_hp && pg_num_rows($cek_hp) > 0) {
        redirectPage('staff', notif("No Telepon $no_telepon sudah dipakai staff lain.", false), 'sec-staff');
    }

    if ($id_pengelola !== null) {
        $cek_boss = pg_query_params($conn, "SELECT 1 FROM staff WHERE id_staff = $1", array($id_pengelola));
        if (!$cek_boss || pg_num_rows($cek_boss) === 0) {
            redirectPage('staff', notif("ID Pengelola $id_pengelola tidak ditemukan.", false), 'sec-staff');
        }
    }

    $r = @pg_query_params($conn,
        "INSERT INTO staff (id_staff, nama_staff, peran, no_telepon, id_pengelola)
         VALUES ($1, $2, $3, $4, $5)",
        array($id_staff, $nama_staff, $peran, $no_telepon, $id_pengelola)
    );

    if ($r) {
        redirectPage('staff', notif("Staff baru $nama_staff ($id_staff) berhasil ditambahkan."), 'sec-staff');
    }
    redirectPage('staff', notif("Gagal menambah staff: " . formatDbError(pg_last_error($conn)), false), 'sec-staff');
}

// UPDATE
if (isset($_POST['update_staff'])) {
    $id_staff     = strtoupper(trim((string)($_POST['id_staff'] ?? '')));
    $nama_staff   = trim((string)($_POST['nama_staff'] ?? ''));
    $peran        = trim((string)($_POST['peran'] ?? ''));
    $no_telepon   = trim((string)($_POST['no_telepon'] ?? ''));
    $pengelola_in = strtoupper(trim((string)($_POST['id_pengelola'] ?? '')));
    $id_pengelola = ($pengelola_in === '') ? null : $pengelola_in;

    if ($id_staff === '' || $nama_staff === '' || $no_telepon === '' || !in_array($peran, $allowed_peran, true)) {
        redirectPage('staff', notif("Input update staff tidak valid.", false), 'sec-staff');
    }

    if ($id_pengelola !== null) {
        if ($id_pengelola === $id_staff) {
            redirectPage('staff', notif("Staff tidak bisa menjadi pengelola untuk dirinya sendiri.", false), 'sec-staff');
        }
        $cek_boss = pg_query_params($conn, "SELECT 1 FROM staff WHERE id_staff = $1", array($id_pengelola));
        if (!$cek_boss || pg_num_rows($cek_boss) === 0) {
            redirectPage('staff', notif("Pengelola $id_pengelola tidak ditemukan.", false), 'sec-staff');
        }
        if (hasStaffCycle($conn, $id_staff, $id_pengelola)) {
            redirectPage('staff', notif("Relasi atasan tidak valid karena membentuk lingkaran hierarki.", false), 'sec-staff');
        }
    }

    $cek_hp = pg_query_params($conn,
        "SELECT 1 FROM staff WHERE no_telepon = $1 AND id_staff <> $2",
        array($no_telepon, $id_staff)
    );
    if ($cek_hp && pg_num_rows($cek_hp) > 0) {
        redirectPage('staff', notif("No Telepon $no_telepon sudah dipakai staff lain.", false), 'sec-staff');
    }

    $r = @pg_query_params($conn,
        "UPDATE staff
         SET nama_staff = $1, peran = $2, no_telepon = $3, id_pengelola = $4
         WHERE id_staff = $5",
        array($nama_staff, $peran, $no_telepon, $id_pengelola, $id_staff)
    );

    if ($r) {
        redirectPage('staff', notif("Data staff $id_staff ($nama_staff) berhasil diperbarui."), 'sec-staff');
    }
    redirectPage('staff', notif("Gagal memperbarui staff: " . formatDbError(pg_last_error($conn)), false), 'sec-staff');
}

// DELETE (mendemokan ON DELETE SET NULL pada bawahan dan ON DELETE RESTRICT pada riwayat transaksi)
if (isset($_GET['delete_staff'])) {
    $id_staff = strtoupper(trim((string)$_GET['delete_staff']));

    $cnt_res = pg_query_params($conn, "SELECT COUNT(*) AS cnt FROM staff WHERE id_pengelola = $1", array($id_staff));
    $jml_bawahan = ($cnt_res && ($rc = pg_fetch_assoc($cnt_res))) ? (int)$rc['cnt'] : 0;

    $r = @pg_query_params($conn, "DELETE FROM staff WHERE id_staff = $1", array($id_staff));
    if ($r) {
        $info_null = ($jml_bawahan > 0)
            ? " $jml_bawahan bawahan otomatis berubah menjadi tanpa pengelola (ON DELETE SET NULL)."
            : "";
        redirectPage('staff', notif("Data staff $id_staff berhasil dihapus.$info_null"), 'sec-staff');
    }
    redirectPage('staff', notif("Gagal menghapus staff $id_staff (kemungkinan sudah tercatat di pesanan, pengiriman, atau transaksi keuangan). " . formatDbError(pg_last_error($conn)), false), 'sec-staff');
}

/* =========================================================
   DATA UNTUK TAMPILAN & FORM
   ========================================================= */
$filter_peran = trim((string)($_GET['peran'] ?? ''));
$filter_q     = trim((string)($_GET['q'] ?? ''));

$where  = [];
$params = [];
$idx    = 1;

if ($filter_peran !== '' && in_array($filter_peran, $allowed_peran, true)) {
    $where[]  = "s.peran = $" . $idx++;
    $params[] = $filter_peran;
}
if ($filter_q !== '') {
    $where[]  = "(s.id_staff ILIKE $" . $idx . " OR s.nama_staff ILIKE $" . $idx . " OR s.no_telepon ILIKE $" . $idx . ")";
    $params[] = '%' . $filter_q . '%';
    $idx++;
}

$sql_staff = "SELECT s.id_staff, s.nama_staff, s.peran, s.no_telepon, s.id_pengelola,
                     b.nama_staff AS nama_pengelola,
                     (SELECT COUNT(*) FROM staff sub WHERE sub.id_pengelola = s.id_staff) AS jml_bawahan,
                     (SELECT COUNT(*) FROM pesanan p WHERE p.id_staff = s.id_staff) AS jml_pesanan,
                     (SELECT COUNT(*) FROM pengiriman k WHERE k.id_staff = s.id_staff) AS jml_kirim,
                     (SELECT COUNT(*) FROM transaksi_keuangan t WHERE t.id_staff = s.id_staff) AS jml_trx
              FROM staff s
              LEFT JOIN staff b ON s.id_pengelola = b.id_staff";
if (!empty($where)) {
    $sql_staff .= " WHERE " . implode(' AND ', $where);
}
$sql_staff .= " ORDER BY s.peran DESC, s.id_staff ASC";

$staff_result = !empty($params)
    ? pg_query_params($conn, $sql_staff, $params)
    : pg_query($conn, $sql_staff);

// Opsi dropdown pengelola
$all_staff_opts = [];
$opt_res = pg_query($conn, "SELECT id_staff, nama_staff, peran FROM staff ORDER BY peran DESC, id_staff ASC");
if ($opt_res) {
    while ($ro = pg_fetch_assoc($opt_res)) {
        $all_staff_opts[] = $ro;
    }
}

$edit_staff = null;
if (isset($_GET['edit_staff'])) {
    $er = pg_query_params($conn, "SELECT * FROM staff WHERE id_staff = $1", array(trim((string)$_GET['edit_staff'])));
    $edit_staff = $er ? pg_fetch_assoc($er) : null;
}

$next_staff_id = generateNextId($conn, 'staff');
?>

<section class="module-card" id="sec-staff">
    <div class="module-header">
        <h2>Data Staff &amp; Hierarki Pengelola</h2>
        <span class="table-tag">STAFF (REKURSIF)</span>
    </div>

    <div class="panel-note">
        Kolom <strong>ID Pengelola</strong> bersifat rekursif ke tabel <code>STAFF</code> dan boleh kosong untuk pimpinan tertinggi.
        Saat seorang pengelola dihapus, kolom pengelola bawahannya otomatis berubah jadi <code>NULL</code> (<code>ON DELETE SET NULL</code>) selama belum terikat riwayat transaksi.
    </div>

    <form method="GET" action="index.php" class="filter-bar">
        <input type="hidden" name="page" value="staff">
        <input type="text" name="q" value="<?= htmlspecialchars($filter_q) ?>" placeholder="Cari ID, nama, atau no HP...">
        <select name="peran">
            <option value="">Semua Peran</option>
            <?php foreach ($allowed_peran as $pr): ?>
                <option value="<?= htmlspecialchars($pr) ?>" <?= ($filter_peran === $pr) ? 'selected' : '' ?>><?= htmlspecialchars($pr) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        <?php if ($filter_peran !== '' || $filter_q !== ''): ?>
            <a href="index.php?page=staff" class="btn-cancel">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Staff</th>
                    <th>Nama Staff</th>
                    <th>Peran</th>
                    <th>No Telepon</th>
                    <th>Pengelola / Atasan</th>
                    <th class="num">Bawahan</th>
                    <th>Aktivitas Tercatat</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($staff_result && pg_num_rows($staff_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($staff_result)):
                    $ids   = trim($row['id_staff']);
                    $id_b  = trim((string)($row['id_pengelola'] ?? ''));
                    $total_akt = (int)$row['jml_pesanan'] + (int)$row['jml_kirim'] + (int)$row['jml_trx'];
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($ids) ?></td>
                    <td><strong><?= htmlspecialchars($row['nama_staff']) ?></strong></td>
                    <td><?= badgeStatus($row['peran']) ?></td>
                    <td><?= htmlspecialchars($row['no_telepon']) ?></td>
                    <td>
                        <?php if ($id_b !== ''): ?>
                            <strong><?= htmlspecialchars($row['nama_pengelola'] ?? $id_b) ?></strong>
                            <small class="text-muted">(<?= htmlspecialchars($id_b) ?>)</small>
                        <?php else: ?>
                            <span class="badge badge-gray">NULL (Tanpa Atasan)</span>
                        <?php endif; ?>
                    </td>
                    <td class="num"><?= (int)$row['jml_bawahan'] ?></td>
                    <td>
                        <?php if ($total_akt > 0): ?>
                            <small>
                                <?= (int)$row['jml_pesanan'] ?> psn &bull;
                                <?= (int)$row['jml_kirim'] ?> krm &bull;
                                <?= (int)$row['jml_trx'] ?> trx
                            </small>
                        <?php else: ?>
                            <small class="text-muted">Belum ada transaksi</small>
                        <?php endif; ?>
                    </td>
                    <td class="action-links">
                        <a class="btn-link btn-edit" href="index.php?page=staff&edit_staff=<?= urlencode($ids) ?>#panel-edit">Edit</a>
                        <a class="btn-link btn-del"
                           href="index.php?page=staff&delete_staff=<?= urlencode($ids) ?>"
                           onclick="return confirm('Yakin ingin menghapus staff <?= htmlspecialchars($ids) ?>? Jika punya bawahan, kolom pengelolanya akan diset NULL.');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="empty-state">Tidak ada data staff yang cocok dengan filter.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <details class="form-accordion">
        <summary class="accordion-trigger">
            <span>+ Tambah Staff Baru</span>
            <span class="accordion-hint">Klik untuk isi form</span>
        </summary>
        <div class="accordion-body">
            <form method="POST" action="index.php?page=staff" class="form-grid">
                <div class="field">
                    <label>ID Staff (maks. 5)</label>
                    <input type="text" name="id_staff" value="<?= htmlspecialchars($next_staff_id) ?>" maxlength="5" required>
                </div>
                <div class="field">
                    <label>Nama Staff</label>
                    <input type="text" name="nama_staff" placeholder="Nama lengkap staff" required>
                </div>
                <div class="field">
                    <label>Peran</label>
                    <select name="peran" required>
                        <?php foreach ($allowed_peran as $pr): ?>
                            <option value="<?= htmlspecialchars($pr) ?>"><?= htmlspecialchars($pr) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>No Telepon</label>
                    <input type="text" name="no_telepon" placeholder="0812xxxxxxxx" maxlength="15" required>
                </div>
                <div class="field">
                    <label>Pengelola / Atasan (Opsional)</label>
                    <select name="id_pengelola">
                        <option value="">-- Tanpa Atasan (NULL) --</option>
                        <?php foreach ($all_staff_opts as $opt): ?>
                            <option value="<?= htmlspecialchars(trim($opt['id_staff'])) ?>">
                                <?= htmlspecialchars(trim($opt['id_staff'])) ?> - <?= htmlspecialchars($opt['nama_staff']) ?> (<?= htmlspecialchars($opt['peran']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="submit" name="add_staff" class="btn-primary">Simpan Staff</button>
                </div>
            </form>
        </div>
    </details>

    <?php if ($edit_staff):
        $edit_id = trim($edit_staff['id_staff']);
        $edit_boss = trim((string)($edit_staff['id_pengelola'] ?? ''));
    ?>
    <div class="form-panel edit-mode" id="panel-edit">
        <h3>Edit Data Staff — <?= htmlspecialchars($edit_id) ?></h3>
        <form method="POST" action="index.php?page=staff" class="form-grid">
            <input type="hidden" name="id_staff" value="<?= htmlspecialchars($edit_id) ?>">
            <div class="field">
                <label>Nama Staff</label>
                <input type="text" name="nama_staff" value="<?= htmlspecialchars($edit_staff['nama_staff']) ?>" required>
            </div>
            <div class="field">
                <label>Peran</label>
                <select name="peran" required>
                    <?php foreach ($allowed_peran as $pr): ?>
                        <option value="<?= htmlspecialchars($pr) ?>" <?= ($pr === $edit_staff['peran']) ? 'selected' : '' ?>><?= htmlspecialchars($pr) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>No Telepon</label>
                <input type="text" name="no_telepon" value="<?= htmlspecialchars($edit_staff['no_telepon']) ?>" maxlength="15" required>
            </div>
            <div class="field">
                <label>Pengelola / Atasan</label>
                <select name="id_pengelola">
                    <option value="">-- Tanpa Atasan (NULL) --</option>
                    <?php foreach ($all_staff_opts as $opt):
                        $opt_id = trim($opt['id_staff']);
                        if ($opt_id === $edit_id) continue;
                    ?>
                        <option value="<?= htmlspecialchars($opt_id) ?>" <?= ($opt_id === $edit_boss) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($opt_id) ?> - <?= htmlspecialchars($opt['nama_staff']) ?> (<?= htmlspecialchars($opt['peran']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-actions">
                <button type="submit" name="update_staff" class="btn-primary">Update Staff</button>
                <a href="index.php?page=staff" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</section>