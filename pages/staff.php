<?php
if (!isset($conn)) {
    header('Location: ../login.php');
    exit;
}
requireAdmin();

// Cegah loop hierarki atasan (mis. A jadi atasan B dan B jadi atasan A)
function hasStaffCycle($conn, $id_staff, $candidate_boss) {
    $visited = [strtoupper(trim($id_staff)) => true];
    $curr    = strtoupper(trim($candidate_boss));
    while ($curr !== '') {
        if (isset($visited[$curr])) {
            return true;
        }
        $visited[$curr] = true;
        $res  = pg_query_params($conn, "SELECT id_pengelola FROM staff WHERE id_staff = $1", array($curr));
        $row  = $res ? pg_fetch_assoc($res) : null;
        $curr = ($row && $row['id_pengelola'] !== null) ? strtoupper(trim($row['id_pengelola'])) : '';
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

    if (!ctype_digit($no_telepon) || strlen($no_telepon) > 15) {
        redirectPage('staff', notif("Nomor telepon hanya boleh berisi angka (maksimal 15 digit).", false), 'sec-staff');
    }

    if ($peran === 'Pegawai' && $id_pengelola === null) {
        redirectPage('staff', notif("Staff dengan peran Pegawai wajib memiliki atasan (Pengelola).", false), 'sec-staff');
    }

    if ($id_pengelola !== null) {
        if ($id_pengelola === $id_staff) {
            redirectPage('staff', notif("Staff tidak dapat menjadi atasan bagi dirinya sendiri.", false), 'sec-staff');
        }
        $cek_atasan = pg_query_params($conn, "SELECT peran FROM staff WHERE id_staff = $1", array($id_pengelola));
        $row_atasan = $cek_atasan ? pg_fetch_assoc($cek_atasan) : null;
        if (!$row_atasan || $row_atasan['peran'] !== 'Pengelola') {
            redirectPage('staff', notif("Atasan harus dipilih dari staff dengan peran Pengelola.", false), 'sec-staff');
        }
    }

    $cek_id = pg_query_params($conn, "SELECT 1 FROM staff WHERE id_staff = $1", array($id_staff));
    if ($cek_id && pg_num_rows($cek_id) > 0) {
        redirectPage('staff', notif("ID Staff $id_staff sudah terdaftar. Pakai ID lain.", false), 'sec-staff');
    }

    $cek_hp = pg_query_params($conn, "SELECT 1 FROM staff WHERE no_telepon = $1", array($no_telepon));
    if ($cek_hp && pg_num_rows($cek_hp) > 0) {
        redirectPage('staff', notif("No Telepon $no_telepon sudah dipakai staff lain.", false), 'sec-staff');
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

    if ($id_staff === '' || strlen($id_staff) > 5 || $nama_staff === '' || $no_telepon === ''
        || !in_array($peran, $allowed_peran, true)) {
        redirectPage('staff', notif("Input update staff tidak valid.", false), 'sec-staff');
    }

    if (!ctype_digit($no_telepon) || strlen($no_telepon) > 15) {
        redirectPage('staff', notif("Nomor telepon hanya boleh berisi angka (maksimal 15 digit).", false), 'sec-staff');
    }

    if ($peran === 'Pegawai' && $id_pengelola === null) {
        redirectPage('staff', notif("Staff dengan peran Pegawai wajib memiliki atasan (Pengelola).", false), 'sec-staff');
    }

    if ($id_pengelola !== null) {
        if ($id_pengelola === $id_staff) {
            redirectPage('staff', notif("Staff tidak dapat menjadi atasan bagi dirinya sendiri.", false), 'sec-staff');
        }
        $cek_atasan = pg_query_params($conn, "SELECT peran FROM staff WHERE id_staff = $1", array($id_pengelola));
        $row_atasan = $cek_atasan ? pg_fetch_assoc($cek_atasan) : null;
        if (!$row_atasan || $row_atasan['peran'] !== 'Pengelola') {
            redirectPage('staff', notif("Atasan harus dipilih dari staff dengan peran Pengelola.", false), 'sec-staff');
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

// DELETE
if (isset($_GET['delete_staff'])) {
    $id_staff = strtoupper(trim((string)$_GET['delete_staff']));

    $cnt_res = pg_query_params($conn, "SELECT COUNT(*) AS cnt FROM staff WHERE id_pengelola = $1", array($id_staff));$jml_bawahan = ($cnt_res && ($rc = pg_fetch_assoc($cnt_res))) ? (int)$rc['cnt'] : 0;

    $r = @pg_query_params($conn, "DELETE FROM staff WHERE id_staff = $1", array($id_staff));
    if ($r) {
        $info_null = ($jml_bawahan > 0)
            ? " $jml_bawahan bawahan otomatis berubah menjadi tanpa atasan."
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
$params = [];$idx    = 1;

if ($filter_peran !== '' && in_array($filter_peran, $allowed_peran, true)) {$where[]  = "s.peran = $" . $idx++;
    $params[] =$filter_peran;
}
if ($filter_q !== '') {$where[]  = "(s.id_staff ILIKE $" . $idx . " OR s.nama_staff ILIKE $" . $idx . " OR s.no_telepon ILIKE $" . $idx . ")";
    $params[] = '%' . $filter_q . '%';$idx++;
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
    ? pg_query_params($conn, $sql_staff,$params)
    : pg_query($conn,$sql_staff);

// Opsi dropdown pengelola (khusus peran Pengelola)
$pengelola_opts = [];$pengelola_ids  = [];
$opt_res = pg_query($conn, "SELECT id_staff, nama_staff, peran FROM staff WHERE peran = 'Pengelola' ORDER BY id_staff ASC");
if ($opt_res) {
    while ($ro = pg_fetch_assoc($opt_res)) {
        $pengelola_opts[] =$ro;
        $pengelola_ids[trim($ro['id_staff'])] = true;
    }
}

$edit_staff = null;
if (isset($_GET['edit_staff'])) {
    $er = pg_query_params($conn,
        "SELECT s.*, b.nama_staff AS nama_pengelola_aktif, b.peran AS peran_pengelola_aktif
         FROM staff s
         LEFT JOIN staff b ON s.id_pengelola = b.id_staff
         WHERE s.id_staff = $1",
        array(strtoupper(trim((string)$_GET['edit_staff'])))
    );
    $edit_staff = $er ? pg_fetch_assoc($er) : null;
}

$next_staff_id = generateNextId($conn, 'staff');
?>

<section class="module-card" id="sec-staff">
    <div class="module-header">
        <h2>Data Staff &amp; Hierarki Pengelola</h2>
    </div>

    <div class="panel-note">
        Kelola daftar staf, peran kerja, dan atasan langsungnya. Riwayat pesanan dan transaksi tetap aman jika ada perubahan tim.
    </div>

    <form method="GET" action="index.php" class="filter-bar">
        <input type="hidden" name="page" value="staff">
        <input type="text" name="q" value="<?= htmlspecialchars($filter_q) ?>" placeholder="Cari ID, nama, atau no HP...">
        <select name="peran">
            <option value="">Semua Peran</option>
            <?php foreach ($allowed_peran as$pr): ?>
                <option value="<?= htmlspecialchars($pr) ?>" <?= ($filter_peran === $pr) ? 'selected' : '' ?>><?= htmlspecialchars($pr) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        <?php if ($filter_peran !== '' ||$filter_q !== ''): ?>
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
                    $ids       = trim($row['id_staff']);
                    $id_b      = trim((string)($row['id_pengelola'] ?? ''));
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
                            <span class="badge badge-gray">Tanpa Atasan</span>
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
                           onclick="return confirm('Yakin ingin menghapus staff <?= htmlspecialchars($ids, ENT_QUOTES) ?>? Jika punya bawahan, kolom atasannya akan otomatis dikosongkan.');">Hapus</a>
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
                    <select name="peran" id="peran_add" required>
                        <?php foreach ($allowed_peran as$pr): ?>
                            <option value="<?= htmlspecialchars($pr) ?>"><?= htmlspecialchars($pr) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>No Telepon</label>
                    <input type="text" name="no_telepon" inputmode="numeric" pattern="[0-9]+" maxlength="15" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="081234567890" required>
                </div>
                <div class="field">
                    <label id="label_pengelola_add">Pengelola / Atasan (Opsional untuk Pengelola)</label>
                    <select name="id_pengelola" id="pengelola_add">
                        <option value="">-- Tanpa Atasan --</option>
                        <?php foreach ($pengelola_opts as$opt): ?>
                            <option value="<?= htmlspecialchars(trim($opt['id_staff'])) ?>">
                                <?= htmlspecialchars(trim($opt['id_staff'])) ?> - <?= htmlspecialchars($opt['nama_staff']) ?>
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
        $edit_id   = trim($edit_staff['id_staff']);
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
                <select name="peran" id="peran_edit" required>
                    <?php foreach ($allowed_peran as$pr): ?>
                        <option value="<?= htmlspecialchars($pr) ?>" <?= ($pr === $edit_staff['peran']) ? 'selected' : '' ?>><?= htmlspecialchars($pr) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>No Telepon</label>
                <input type="text" name="no_telepon" value="<?= htmlspecialchars($edit_staff['no_telepon']) ?>" inputmode="numeric" pattern="[0-9]+" maxlength="15" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="081234567890" required>
            </div>
            <div class="field">
                <label id="label_pengelola_edit">Pengelola / Atasan</label>
                <select name="id_pengelola" id="pengelola_edit">
                    <option value="">-- Tanpa Atasan --</option>
                    <?php if ($edit_boss !== '' && !isset($pengelola_ids[$edit_boss]) && $edit_boss !==$edit_id): ?>
                        <option value="<?= htmlspecialchars($edit_boss) ?>" selected>
                            <?= htmlspecialchars($edit_boss) ?> - <?= htmlspecialchars($edit_staff['nama_pengelola_aktif'] ?? $edit_boss) ?> (<?= htmlspecialchars($edit_staff['peran_pengelola_aktif'] ?? '') ?>)
                        </option>
                    <?php endif; ?>
                    <?php foreach ($pengelola_opts as$opt):
                        $opt_id = trim($opt['id_staff']);
                        if ($opt_id ===$edit_id) continue;
                    ?>
                        <option value="<?= htmlspecialchars($opt_id) ?>" <?= ($opt_id ===$edit_boss) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($opt_id) ?> - <?= htmlspecialchars($opt['nama_staff']) ?>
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

<script>
function syncWajibAtasan(peranId, pengelolaId, labelId) {
    const peranEl  = document.getElementById(peranId);
    const atasanEl = document.getElementById(pengelolaId);
    const labelEl  = document.getElementById(labelId);
    if (!peranEl || !atasanEl) return;

    const applyRule = () => {
        const wajib = (peranEl.value === 'Pegawai');
        atasanEl.required = wajib;
        if (labelEl) {
            labelEl.textContent = wajib
                ? 'Pengelola / Atasan (Wajib untuk Pegawai)'
                : 'Pengelola / Atasan (Opsional untuk Pengelola)';
        }
    };
    peranEl.addEventListener('change', applyRule);
    applyRule();
}
syncWajibAtasan('peran_add', 'pengelola_add', 'label_pengelola_add');
syncWajibAtasan('peran_edit', 'pengelola_edit', 'label_pengelola_edit');
</script>