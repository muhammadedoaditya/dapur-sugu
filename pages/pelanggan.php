<?php
if (!isset($conn)) {
    header('Location: ../login.php');
    exit;
}
requireAdmin();

$today = date('Y-m-d');
$allowed_status_member = ['Member', 'Non_Member'];

function syncPesananAktifPelanggan($conn, $id_pelanggan) {
    $res = pg_query_params($conn,
        "SELECT id_pesanan FROM pesanan
         WHERE id_pelanggan = $1 AND status_pesanan IN ('Pending', 'Diproses')",
        array($id_pelanggan)
    );
    if (!$res) {
        return false;
    }
    while ($r = pg_fetch_assoc($res)) {
        if (!syncTotalHarga($conn, $r['id_pesanan'])) {
            return false;
        }
    }
    return true;
}

/* =========================================================
   PROSES CRUD PELANGGAN, MEMBER, & PELANGGAN_UMUM
   ========================================================= */

// CREATE MEMBER (Insert pelanggan -> member)
if (isset($_POST['add_member'])) {
    $id_pelanggan   = strtoupper(trim((string)($_POST['id_pelanggan'] ?? '')));
    $nama_pelanggan = trim((string)($_POST['nama_pelanggan'] ?? ''));
    $no_telepon     = trim((string)($_POST['no_telepon'] ?? ''));
    $alamat         = trim((string)($_POST['alamat'] ?? ''));
    $kode_member    = strtoupper(trim((string)($_POST['kode_member'] ?? '')));
    $tanggal_daftar = trim((string)($_POST['tanggal_daftar'] ?? ''));
    $poin_loyalitas = trim((string)($_POST['poin_loyalitas'] ?? '0'));
    $persen_diskon  = trim((string)($_POST['persen_diskon'] ?? '5.00'));

    if ($id_pelanggan === '' || strlen($id_pelanggan) > 6 || $nama_pelanggan === '' || $no_telepon === ''
        || $alamat === '' || $kode_member === '' || strlen($kode_member) > 8
        || !isValidDate($tanggal_daftar)
        || !ctype_digit($poin_loyalitas)
        || !is_numeric($persen_diskon) || (float)$persen_diskon < 0 || (float)$persen_diskon > 100) {
        redirectPage('pelanggan', notif("Input member belum valid. Pastikan seluruh kolom terisi, ID maksimal 6 karakter, kode member maksimal 8 karakter, dan diskon 0-100%.", false), 'sec-member');
    }

    if (!ctype_digit($no_telepon) || strlen($no_telepon) > 15) {
        redirectPage('pelanggan', notif("Nomor telepon hanya boleh berisi angka (maksimal 15 digit).", false), 'sec-member');
    }

    if ($tanggal_daftar > $today) {
        redirectPage('pelanggan', notif("Tanggal daftar tidak boleh melebihi hari ini (" . date('d-m-Y') . ").", false), 'sec-member');
    }

    $cek_id = pg_query_params($conn, "SELECT 1 FROM pelanggan WHERE id_pelanggan = $1", array($id_pelanggan));
    if ($cek_id && pg_num_rows($cek_id) > 0) {
        redirectPage('pelanggan', notif("ID Pelanggan $id_pelanggan sudah terdaftar.", false), 'sec-member');
    }

    $cek_hp = pg_query_params($conn, "SELECT 1 FROM pelanggan WHERE no_telepon = $1", array($no_telepon));
    if ($cek_hp && pg_num_rows($cek_hp) > 0) {
        redirectPage('pelanggan', notif("No Telepon $no_telepon sudah dipakai pelanggan lain.", false), 'sec-member');
    }

    $cek_kode = pg_query_params($conn, "SELECT 1 FROM member WHERE kode_member = $1", array($kode_member));
    if ($cek_kode && pg_num_rows($cek_kode) > 0) {
        redirectPage('pelanggan', notif("Kode Member $kode_member sudah dipakai.", false), 'sec-member');
    }

    $diskon_db = number_format((float)$persen_diskon, 2, '.', '');

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "INSERT INTO pelanggan (id_pelanggan, nama_pelanggan, no_telepon, alamat, status_member)
         VALUES ($1, $2, $3, $4, 'Member')",
        array($id_pelanggan, $nama_pelanggan, $no_telepon, $alamat)
    );
    $r2 = $r1 ? @pg_query_params($conn,
        "INSERT INTO member (id_pelanggan, kode_member, tanggal_daftar, poin_loyalitas, persen_diskon)
         VALUES ($1, $2, $3, $4, $5)",
        array($id_pelanggan, $kode_member, $tanggal_daftar, (int)$poin_loyalitas, $diskon_db)
    ) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('pelanggan', notif("Member baru $nama_pelanggan ($kode_member) berhasil ditambahkan."), 'sec-member');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pelanggan', notif("Gagal menambah member: " . formatDbError($err), false), 'sec-member');
}

// CREATE PELANGGAN UMUM (Insert pelanggan -> pelanggan_umum)
if (isset($_POST['add_umum'])) {
    $id_pelanggan     = strtoupper(trim((string)($_POST['id_pelanggan'] ?? '')));
    $nama_pelanggan   = trim((string)($_POST['nama_pelanggan'] ?? ''));
    $no_telepon       = trim((string)($_POST['no_telepon'] ?? ''));
    $alamat           = trim((string)($_POST['alamat'] ?? ''));
    $sumber_informasi = trim((string)($_POST['sumber_informasi'] ?? ''));
    $sumber_db        = ($sumber_informasi === '') ? null : $sumber_informasi;

    if ($id_pelanggan === '' || strlen($id_pelanggan) > 6 || $nama_pelanggan === '' || $no_telepon === ''
        || $alamat === '' || strlen($sumber_informasi) > 50) {
        redirectPage('pelanggan', notif("Input pelanggan umum belum valid. Pastikan ID maksimal 6 karakter dan seluruh kolom wajib terisi.", false), 'sec-umum');
    }

    if (!ctype_digit($no_telepon) || strlen($no_telepon) > 15) {
        redirectPage('pelanggan', notif("Nomor telepon hanya boleh berisi angka (maksimal 15 digit).", false), 'sec-umum');
    }

    $cek_id = pg_query_params($conn, "SELECT 1 FROM pelanggan WHERE id_pelanggan = $1", array($id_pelanggan));
    if ($cek_id && pg_num_rows($cek_id) > 0) {
        redirectPage('pelanggan', notif("ID Pelanggan $id_pelanggan sudah terdaftar.", false), 'sec-umum');
    }

    $cek_hp = pg_query_params($conn, "SELECT 1 FROM pelanggan WHERE no_telepon = $1", array($no_telepon));
    if ($cek_hp && pg_num_rows($cek_hp) > 0) {
        redirectPage('pelanggan', notif("No Telepon $no_telepon sudah dipakai pelanggan lain.", false), 'sec-umum');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "INSERT INTO pelanggan (id_pelanggan, nama_pelanggan, no_telepon, alamat, status_member)
         VALUES ($1, $2, $3, $4, 'Non_Member')",
        array($id_pelanggan, $nama_pelanggan, $no_telepon, $alamat)
    );
    $r2 = $r1 ? @pg_query_params($conn,
        "INSERT INTO pelanggan_umum (id_pelanggan, sumber_informasi)
         VALUES ($1, $2)",
        array($id_pelanggan, $sumber_db)
    ) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('pelanggan', notif("Pelanggan umum $nama_pelanggan ($id_pelanggan) berhasil ditambahkan."), 'sec-umum');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pelanggan', notif("Gagal menambah pelanggan umum: " . formatDbError($err), false), 'sec-umum');
}

// UPDATE MEMBER
if (isset($_POST['update_member'])) {
    $id_pelanggan   = strtoupper(trim((string)($_POST['id_pelanggan'] ?? '')));
    $nama_pelanggan = trim((string)($_POST['nama_pelanggan'] ?? ''));
    $no_telepon     = trim((string)($_POST['no_telepon'] ?? ''));
    $alamat         = trim((string)($_POST['alamat'] ?? ''));
    $kode_member    = strtoupper(trim((string)($_POST['kode_member'] ?? '')));
    $tanggal_daftar = trim((string)($_POST['tanggal_daftar'] ?? ''));
    $poin_loyalitas = trim((string)($_POST['poin_loyalitas'] ?? '0'));
    $persen_diskon  = trim((string)($_POST['persen_diskon'] ?? '0'));

    if ($id_pelanggan === '' || $nama_pelanggan === '' || $no_telepon === '' || $alamat === ''
        || $kode_member === '' || strlen($kode_member) > 8
        || !isValidDate($tanggal_daftar)
        || !ctype_digit($poin_loyalitas)
        || !is_numeric($persen_diskon) || (float)$persen_diskon < 0 || (float)$persen_diskon > 100) {
        redirectPage('pelanggan', notif("Input update member tidak valid.", false), 'sec-member');
    }

    if (!ctype_digit($no_telepon) || strlen($no_telepon) > 15) {
        redirectPage('pelanggan', notif("Nomor telepon hanya boleh berisi angka (maksimal 15 digit).", false), 'sec-member');
    }

    if ($tanggal_daftar > $today) {
        redirectPage('pelanggan', notif("Tanggal daftar tidak boleh melebihi hari ini (" . date('d-m-Y') . ").", false), 'sec-member');
    }

    $cek_member = pg_query_params($conn, "SELECT 1 FROM member WHERE id_pelanggan = $1", array($id_pelanggan));
    if (!$cek_member || pg_num_rows($cek_member) === 0) {
        redirectPage('pelanggan', notif("Data member $id_pelanggan tidak ditemukan.", false), 'sec-member');
    }

    $cek_hp = pg_query_params($conn,
        "SELECT 1 FROM pelanggan WHERE no_telepon = $1 AND id_pelanggan <> $2",
        array($no_telepon, $id_pelanggan)
    );
    if ($cek_hp && pg_num_rows($cek_hp) > 0) {
        redirectPage('pelanggan', notif("No Telepon $no_telepon sudah dipakai pelanggan lain.", false), 'sec-member');
    }

    $cek_kode = pg_query_params($conn,
        "SELECT 1 FROM member WHERE kode_member = $1 AND id_pelanggan <> $2",
        array($kode_member, $id_pelanggan)
    );
    if ($cek_kode && pg_num_rows($cek_kode) > 0) {
        redirectPage('pelanggan', notif("Kode Member $kode_member sudah dipakai member lain.", false), 'sec-member');
    }

    $diskon_db = number_format((float)$persen_diskon, 2, '.', '');

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "UPDATE pelanggan SET nama_pelanggan = $1, no_telepon = $2, alamat = $3 WHERE id_pelanggan = $4",
        array($nama_pelanggan, $no_telepon, $alamat, $id_pelanggan)
    );
    $r2 = $r1 ? @pg_query_params($conn,
        "UPDATE member SET kode_member = $1, tanggal_daftar = $2, poin_loyalitas = $3, persen_diskon = $4 WHERE id_pelanggan = $5",
        array($kode_member, $tanggal_daftar, (int)$poin_loyalitas, $diskon_db, $id_pelanggan)
    ) : false;
    $r3 = ($r1 && $r2) ? syncPesananAktifPelanggan($conn, $id_pelanggan) : false;

    if ($r1 && $r2 && $r3) {
        pg_query($conn, "COMMIT");
        redirectPage('pelanggan', notif("Data member $nama_pelanggan ($id_pelanggan) berhasil diperbarui."), 'sec-member');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pelanggan', notif("Gagal memperbarui member: " . formatDbError($err), false), 'sec-member');
}

// UPDATE PELANGGAN UMUM
if (isset($_POST['update_umum'])) {
    $id_pelanggan     = strtoupper(trim((string)($_POST['id_pelanggan'] ?? '')));
    $nama_pelanggan   = trim((string)($_POST['nama_pelanggan'] ?? ''));
    $no_telepon       = trim((string)($_POST['no_telepon'] ?? ''));
    $alamat           = trim((string)($_POST['alamat'] ?? ''));
    $sumber_informasi = trim((string)($_POST['sumber_informasi'] ?? ''));
    $sumber_db        = ($sumber_informasi === '') ? null : $sumber_informasi;

    if ($id_pelanggan === '' || $nama_pelanggan === '' || $no_telepon === '' || $alamat === ''
        || strlen($sumber_informasi) > 50) {
        redirectPage('pelanggan', notif("Input update pelanggan umum tidak valid.", false), 'sec-umum');
    }

    if (!ctype_digit($no_telepon) || strlen($no_telepon) > 15) {
        redirectPage('pelanggan', notif("Nomor telepon hanya boleh berisi angka (maksimal 15 digit).", false), 'sec-umum');
    }

    $cek_umum = pg_query_params($conn, "SELECT 1 FROM pelanggan_umum WHERE id_pelanggan = $1", array($id_pelanggan));
    if (!$cek_umum || pg_num_rows($cek_umum) === 0) {
        redirectPage('pelanggan', notif("Data pelanggan umum $id_pelanggan tidak ditemukan.", false), 'sec-umum');
    }

    $cek_hp = pg_query_params($conn,
        "SELECT 1 FROM pelanggan WHERE no_telepon = $1 AND id_pelanggan <> $2",
        array($no_telepon, $id_pelanggan)
    );
    if ($cek_hp && pg_num_rows($cek_hp) > 0) {
        redirectPage('pelanggan', notif("No Telepon $no_telepon sudah dipakai pelanggan lain.", false), 'sec-umum');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "UPDATE pelanggan SET nama_pelanggan = $1, no_telepon = $2, alamat = $3 WHERE id_pelanggan = $4",
        array($nama_pelanggan, $no_telepon, $alamat, $id_pelanggan)
    );
    $r2 = $r1 ? @pg_query_params($conn,
        "UPDATE pelanggan_umum SET sumber_informasi = $1 WHERE id_pelanggan = $2",
        array($sumber_db, $id_pelanggan)
    ) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('pelanggan', notif("Data pelanggan umum $nama_pelanggan ($id_pelanggan) berhasil diperbarui."), 'sec-umum');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pelanggan', notif("Gagal memperbarui pelanggan umum: " . formatDbError($err), false), 'sec-umum');
}

// UPGRADE PELANGGAN UMUM -> MEMBER
if (isset($_POST['upgrade_member'])) {
    $id_pelanggan   = strtoupper(trim((string)($_POST['id_pelanggan'] ?? '')));
    $kode_member    = strtoupper(trim((string)($_POST['kode_member'] ?? '')));
    $tanggal_daftar = trim((string)($_POST['tanggal_daftar'] ?? ''));
    $poin_loyalitas = trim((string)($_POST['poin_loyalitas'] ?? '0'));
    $persen_diskon  = trim((string)($_POST['persen_diskon'] ?? '5.00'));

    if ($id_pelanggan === '' || $kode_member === '' || strlen($kode_member) > 8
        || !isValidDate($tanggal_daftar)
        || !ctype_digit($poin_loyalitas)
        || !is_numeric($persen_diskon) || (float)$persen_diskon < 0 || (float)$persen_diskon > 100) {
        redirectPage('pelanggan', notif("Input upgrade member tidak valid. Cek kode member, tanggal daftar, poin, dan diskon.", false), 'sec-umum');
    }

    if ($tanggal_daftar > $today) {
        redirectPage('pelanggan', notif("Tanggal daftar tidak boleh melebihi hari ini (" . date('d-m-Y') . ").", false), 'sec-umum');
    }

    $cek_plg = pg_query_params($conn, "SELECT status_member FROM pelanggan WHERE id_pelanggan = $1", array($id_pelanggan));
    $row_plg = $cek_plg ? pg_fetch_assoc($cek_plg) : null;
    if (!$row_plg || $row_plg['status_member'] === 'Member') {
        redirectPage('pelanggan', notif("Pelanggan $id_pelanggan tidak ditemukan atau sudah berstatus Member.", false), 'sec-member');
    }

    $cek_kode = pg_query_params($conn, "SELECT 1 FROM member WHERE kode_member = $1", array($kode_member));
    if ($cek_kode && pg_num_rows($cek_kode) > 0) {
        redirectPage('pelanggan', notif("Kode Member $kode_member sudah dipakai.", false), 'sec-umum');
    }

    $diskon_db = number_format((float)$persen_diskon, 2, '.', '');

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn, "DELETE FROM pelanggan_umum WHERE id_pelanggan = $1", array($id_pelanggan));
    $r2 = $r1 ? @pg_query_params($conn, "UPDATE pelanggan SET status_member = 'Member' WHERE id_pelanggan = $1", array($id_pelanggan)) : false;
    $r3 = $r2 ? @pg_query_params($conn,
        "INSERT INTO member (id_pelanggan, kode_member, tanggal_daftar, poin_loyalitas, persen_diskon)
         VALUES ($1, $2, $3, $4, $5)",
        array($id_pelanggan, $kode_member, $tanggal_daftar, (int)$poin_loyalitas, $diskon_db)
    ) : false;
    $r4 = ($r1 && $r2 && $r3) ? syncPesananAktifPelanggan($conn, $id_pelanggan) : false;

    if ($r1 && $r2 && $r3 && $r4) {
        pg_query($conn, "COMMIT");
        redirectPage('pelanggan', notif("Pelanggan $id_pelanggan berhasil ditingkatkan menjadi Member ($kode_member)."), 'sec-member');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pelanggan', notif("Gagal upgrade member: " . formatDbError($err), false), 'sec-umum');
}

// DOWNGRADE / CABUT MEMBER -> PELANGGAN UMUM
if (isset($_GET['downgrade_member'])) {
    $id_pelanggan = strtoupper(trim((string)$_GET['downgrade_member']));

    $cek_mem = pg_query_params($conn, "SELECT 1 FROM member WHERE id_pelanggan = $1", array($id_pelanggan));
    if (!$cek_mem || pg_num_rows($cek_mem) === 0) {
        redirectPage('pelanggan', notif("Data member $id_pelanggan tidak ditemukan.", false), 'sec-member');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn, "DELETE FROM member WHERE id_pelanggan = $1", array($id_pelanggan));
    $r2 = $r1 ? @pg_query_params($conn, "UPDATE pelanggan SET status_member = 'Non_Member' WHERE id_pelanggan = $1", array($id_pelanggan)) : false;
    $r3 = $r2 ? @pg_query_params($conn,
        "INSERT INTO pelanggan_umum (id_pelanggan, sumber_informasi) VALUES ($1, 'Eks-Member')",
        array($id_pelanggan)
    ) : false;
    $r4 = ($r1 && $r2 && $r3) ? syncPesananAktifPelanggan($conn, $id_pelanggan) : false;

    if ($r1 && $r2 && $r3 && $r4) {
        pg_query($conn, "COMMIT");
        redirectPage('pelanggan', notif("Status member $id_pelanggan berhasil dicabut dan dipindahkan ke Pelanggan Umum."), 'sec-umum');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pelanggan', notif("Gagal mencabut status member: " . formatDbError($err), false), 'sec-member');
}

// DELETE PELANGGAN (induk pelanggan)
if (isset($_GET['delete_pelanggan'])) {
    $id_pelanggan = strtoupper(trim((string)$_GET['delete_pelanggan']));
    $from         = trim((string)($_GET['from'] ?? 'pelanggan'));
    $anchor       = ($from === 'member') ? 'sec-member' : (($from === 'umum') ? 'sec-umum' : 'sec-pelanggan');

    $r = @pg_query_params($conn, "DELETE FROM pelanggan WHERE id_pelanggan = $1", array($id_pelanggan));
    if ($r) {
        redirectPage('pelanggan', notif("Data pelanggan $id_pelanggan berhasil dihapus."), $anchor);
    }
    redirectPage('pelanggan', notif("Gagal menghapus pelanggan $id_pelanggan (masih memiliki riwayat pesanan). " . formatDbError(pg_last_error($conn)), false), $anchor);
}

/* =========================================================
   DATA UNTUK TAMPILAN, FILTER, & FORM
   ========================================================= */
$filter_status = trim((string)($_GET['status_member'] ?? ''));
$filter_q      = trim((string)($_GET['q'] ?? ''));

$where  = [];
$params = [];
$idx    = 1;

if ($filter_status !== '' && in_array($filter_status, $allowed_status_member, true)) {
    $where[]  = "plg.status_member = $" . $idx++;
    $params[] = $filter_status;
}
if ($filter_q !== '') {
    $where[]  = "(plg.id_pelanggan ILIKE $" . $idx . " OR plg.nama_pelanggan ILIKE $" . $idx . " OR plg.no_telepon ILIKE $" . $idx . " OR plg.alamat ILIKE $" . $idx . ")";
    $params[] = '%' . $filter_q . '%';
    $idx++;
}

$sql_plg = "SELECT plg.*,
                   m.kode_member, m.tanggal_daftar, m.poin_loyalitas, m.persen_diskon,
                   pu.sumber_informasi,
                   (SELECT COUNT(*) FROM pesanan psn WHERE psn.id_pelanggan = plg.id_pelanggan) AS jml_pesanan
            FROM pelanggan plg
            LEFT JOIN member m ON plg.id_pelanggan = m.id_pelanggan
            LEFT JOIN pelanggan_umum pu ON plg.id_pelanggan = pu.id_pelanggan";
if (!empty($where)) {
    $sql_plg .= " WHERE " . implode(' AND ', $where);
}
$sql_plg .= " ORDER BY plg.id_pelanggan ASC";

$pelanggan_result = !empty($params)
    ? pg_query_params($conn, $sql_plg, $params)
    : pg_query($conn, $sql_plg);

$member_result = pg_query($conn,
    "SELECT plg.id_pelanggan, plg.nama_pelanggan, plg.no_telepon, plg.alamat,
            m.kode_member, m.tanggal_daftar, m.poin_loyalitas, m.persen_diskon
     FROM member m
     JOIN pelanggan plg ON m.id_pelanggan = plg.id_pelanggan
     ORDER BY m.kode_member ASC"
);

$umum_result = pg_query($conn,
    "SELECT plg.id_pelanggan, plg.nama_pelanggan, plg.no_telepon, plg.alamat,
            pu.sumber_informasi
     FROM pelanggan_umum pu
     JOIN pelanggan plg ON pu.id_pelanggan = plg.id_pelanggan
     ORDER BY plg.id_pelanggan ASC"
);

$edit_member = null;
if (isset($_GET['edit_member'])) {
    $res = pg_query_params($conn,
        "SELECT plg.*, m.kode_member, m.tanggal_daftar, m.poin_loyalitas, m.persen_diskon
         FROM pelanggan plg
         JOIN member m ON plg.id_pelanggan = m.id_pelanggan
         WHERE plg.id_pelanggan = $1",
        array(strtoupper(trim((string)$_GET['edit_member'])))
    );
    $edit_member = $res ? pg_fetch_assoc($res) : null;
}

$edit_umum = null;
if (isset($_GET['edit_umum'])) {
    $res = pg_query_params($conn,
        "SELECT plg.*, pu.sumber_informasi
         FROM pelanggan plg
         JOIN pelanggan_umum pu ON plg.id_pelanggan = pu.id_pelanggan
         WHERE plg.id_pelanggan = $1",
        array(strtoupper(trim((string)$_GET['edit_umum'])))
    );
    $edit_umum = $res ? pg_fetch_assoc($res) : null;
}

$upgrade_target = null;
if (isset($_GET['upgrade_pelanggan'])) {
    $res = pg_query_params($conn,
        "SELECT plg.*, pu.sumber_informasi
         FROM pelanggan plg
         JOIN pelanggan_umum pu ON plg.id_pelanggan = pu.id_pelanggan
         WHERE plg.id_pelanggan = $1",
        array(strtoupper(trim((string)$_GET['upgrade_pelanggan'])))
    );
    $upgrade_target = $res ? pg_fetch_assoc($res) : null;
}

$next_plg_id = generateNextId($conn, 'pelanggan');
$next_mbr_id = generateNextId($conn, 'member');
?>

<datalist id="sumber_umum_list">
    <?php foreach ($saran_sumber_umum as $sumber): ?>
        <option value="<?= htmlspecialchars($sumber) ?>">
    <?php endforeach; ?>
</datalist>

<div class="quick-pills">
    <a class="quick-pill" href="#sec-pelanggan">Semua Pelanggan</a>
    <a class="quick-pill" href="#sec-member">Member Aktif</a>
    <a class="quick-pill" href="#sec-umum">Pelanggan Umum</a>
</div>

<!-- ==================== BAGIAN 1: SEMUA PELANGGAN ==================== -->
<section class="module-card" id="sec-pelanggan">
    <div class="module-header">
        <h2>Daftar Semua Pelanggan</h2>
    </div>

    <div class="panel-note">
        Kelola data pelanggan reguler dan member aktif beserta diskon yang berlaku untuk tiap member.
    </div>

    <form method="GET" action="index.php#sec-pelanggan" class="filter-bar">
        <input type="hidden" name="page" value="pelanggan">
        <input type="text" name="q" value="<?= htmlspecialchars($filter_q) ?>" placeholder="Cari ID, nama, no HP, atau alamat...">
        <select name="status_member">
            <option value="">Semua Status</option>
            <option value="Member" <?= ($filter_status === 'Member') ? 'selected' : '' ?>>Member</option>
            <option value="Non_Member" <?= ($filter_status === 'Non_Member') ? 'selected' : '' ?>>Non Member</option>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        <?php if ($filter_status !== '' || $filter_q !== ''): ?>
            <a href="index.php?page=pelanggan#sec-pelanggan" class="btn-cancel">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Pelanggan</th>
                    <th>Nama Pelanggan</th>
                    <th>No Telepon</th>
                    <th>Alamat</th>
                    <th>Status</th>
                    <th>Info Keanggotaan</th>
                    <th class="num">Pesanan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($pelanggan_result && pg_num_rows($pelanggan_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($pelanggan_result)):
                    $idp       = trim($row['id_pelanggan']);
                    $is_member = ($row['status_member'] === 'Member');
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idp) ?></td>
                    <td><strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong></td>
                    <td><?= htmlspecialchars($row['no_telepon']) ?></td>
                    <td><?= htmlspecialchars($row['alamat']) ?></td>
                    <td><?= badgeStatus($row['status_member']) ?></td>
                    <td>
                        <?php if ($is_member): ?>
                            <span class="mono"><?= htmlspecialchars(trim((string)$row['kode_member'])) ?></span>
                            &bull; <?= number_format((float)$row['persen_diskon'], 2, '.', '') ?>%
                        <?php else: ?>
                            <?= ($row['sumber_informasi'] !== null && $row['sumber_informasi'] !== '') ? htmlspecialchars($row['sumber_informasi']) : '<span class="text-muted">-</span>' ?>
                        <?php endif; ?>
                    </td>
                    <td class="num"><?= (int)$row['jml_pesanan'] ?></td>
                    <td class="action-links">
                        <?php if ($is_member): ?>
                            <a class="btn-link btn-edit" href="index.php?page=pelanggan&edit_member=<?= urlencode($idp) ?>#panel-edit-member">Edit</a>
                            <a class="btn-link btn-warn"
                               href="index.php?page=pelanggan&downgrade_member=<?= urlencode($idp) ?>"
                               onclick="return confirm('Cabut status member <?= htmlspecialchars($idp, ENT_QUOTES) ?> dan pindahkan ke Pelanggan Umum?');">Cabut</a>
                        <?php else: ?>
                            <a class="btn-link btn-warn" href="index.php?page=pelanggan&upgrade_pelanggan=<?= urlencode($idp) ?>#panel-upgrade">Upgrade</a>
                            <a class="btn-link btn-edit" href="index.php?page=pelanggan&edit_umum=<?= urlencode($idp) ?>#panel-edit-umum">Edit</a>
                        <?php endif; ?>
                        <a class="btn-link btn-del"
                           href="index.php?page=pelanggan&delete_pelanggan=<?= urlencode($idp) ?>&from=pelanggan"
                           onclick="return confirm('Hapus pelanggan <?= htmlspecialchars($idp, ENT_QUOTES) ?>?');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="empty-state">Tidak ada data pelanggan yang cocok dengan filter.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- ==================== BAGIAN 2: MEMBER AKTIF ==================== -->
<section class="module-card" id="sec-member">
    <div class="module-header">
        <h2>Data Member Aktif</h2>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Pelanggan</th>
                    <th>Kode Member</th>
                    <th>Nama Pelanggan</th>
                    <th>No Telepon</th>
                    <th>Tgl Daftar</th>
                    <th class="num">Poin</th>
                    <th class="num">Diskon</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($member_result && pg_num_rows($member_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($member_result)):
                    $idp = trim($row['id_pelanggan']);
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idp) ?></td>
                    <td class="mono"><?= htmlspecialchars(trim($row['kode_member'])) ?></td>
                    <td><strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong></td>
                    <td><?= htmlspecialchars($row['no_telepon']) ?></td>
                    <td><?= htmlspecialchars($row['tanggal_daftar']) ?></td>
                    <td class="num"><?= (int)$row['poin_loyalitas'] ?></td>
                    <td class="num"><strong><?= number_format((float)$row['persen_diskon'], 2, '.', '') ?>%</strong></td>
                    <td class="action-links">
                        <a class="btn-link btn-edit" href="index.php?page=pelanggan&edit_member=<?= urlencode($idp) ?>#panel-edit-member">Edit</a>
                        <a class="btn-link btn-warn"
                           href="index.php?page=pelanggan&downgrade_member=<?= urlencode($idp) ?>"
                           onclick="return confirm('Cabut status member <?= htmlspecialchars($idp, ENT_QUOTES) ?> dan pindahkan ke Pelanggan Umum?');">Cabut</a>
                        <a class="btn-link btn-del"
                           href="index.php?page=pelanggan&delete_pelanggan=<?= urlencode($idp) ?>&from=member"
                           onclick="return confirm('Hapus member <?= htmlspecialchars($idp, ENT_QUOTES) ?>?');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="empty-state">Belum ada data member aktif.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <details class="form-accordion">
        <summary class="accordion-trigger">
            <span>+ Tambah Member Baru</span>
            <span class="accordion-hint">Klik untuk isi form</span>
        </summary>
        <div class="accordion-body">
            <form method="POST" action="index.php?page=pelanggan" class="form-grid">
                <div class="field">
                    <label>ID Pelanggan (maks. 6)</label>
                    <input type="text" name="id_pelanggan" value="<?= htmlspecialchars($next_plg_id) ?>" maxlength="6" required>
                </div>
                <div class="field">
                    <label>Nama Pelanggan</label>
                    <input type="text" name="nama_pelanggan" placeholder="Nama lengkap" required>
                </div>
                <div class="field">
                    <label>No Telepon</label>
                    <input type="text" name="no_telepon" inputmode="numeric" pattern="[0-9]+" maxlength="15" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="081234567890" required>
                </div>
                <div class="field">
                    <label>Kode Member (maks. 8)</label>
                    <input type="text" name="kode_member" value="<?= htmlspecialchars($next_mbr_id) ?>" maxlength="8" required>
                </div>
                <div class="field">
                    <label>Tanggal Daftar (maks. hari ini)</label>
                    <input type="date" name="tanggal_daftar" value="<?= $today ?>" max="<?= $today ?>" required>
                </div>
                <div class="field">
                    <label>Poin Loyalitas</label>
                    <input type="number" name="poin_loyalitas" value="0" min="0" required>
                </div>
                <div class="field">
                    <label>Diskon Member (%)</label>
                    <input type="number" name="persen_diskon" value="5.00" min="0" max="100" step="0.01" required>
                </div>
                <div class="field full">
                    <label>Alamat Pengantaran</label>
                    <textarea name="alamat" placeholder="Alamat lengkap pelanggan..." required></textarea>
                </div>
                <div class="form-actions">
                    <button type="submit" name="add_member" class="btn-primary">Simpan Member</button>
                </div>
            </form>
        </div>
    </details>

    <?php if ($edit_member):
        $em_id = trim($edit_member['id_pelanggan']);
    ?>
    <div class="form-panel edit-mode" id="panel-edit-member">
        <h3>Edit Data Member — <?= htmlspecialchars($em_id) ?></h3>
        <form method="POST" action="index.php?page=pelanggan" class="form-grid">
            <input type="hidden" name="id_pelanggan" value="<?= htmlspecialchars($em_id) ?>">
            <div class="field">
                <label>Nama Pelanggan</label>
                <input type="text" name="nama_pelanggan" value="<?= htmlspecialchars($edit_member['nama_pelanggan']) ?>" required>
            </div>
            <div class="field">
                <label>No Telepon</label>
                <input type="text" name="no_telepon" value="<?= htmlspecialchars($edit_member['no_telepon']) ?>" inputmode="numeric" pattern="[0-9]+" maxlength="15" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="081234567890" required>
            </div>
            <div class="field">
                <label>Kode Member (maks. 8)</label>
                <input type="text" name="kode_member" value="<?= htmlspecialchars(trim($edit_member['kode_member'])) ?>" maxlength="8" required>
            </div>
            <div class="field">
                <label>Tanggal Daftar (maks. hari ini)</label>
                <input type="date" name="tanggal_daftar" value="<?= htmlspecialchars($edit_member['tanggal_daftar']) ?>" max="<?= $today ?>" required>
            </div>
            <div class="field">
                <label>Poin Loyalitas</label>
                <input type="number" name="poin_loyalitas" value="<?= (int)$edit_member['poin_loyalitas'] ?>" min="0" required>
            </div>
            <div class="field">
                <label>Diskon Member (%)</label>
                <input type="number" name="persen_diskon" value="<?= number_format((float)$edit_member['persen_diskon'], 2, '.', '') ?>" min="0" max="100" step="0.01" required>
            </div>
            <div class="field full">
                <label>Alamat Pengantaran</label>
                <textarea name="alamat" required><?= htmlspecialchars($edit_member['alamat']) ?></textarea>
            </div>
            <div class="form-actions">
                <button type="submit" name="update_member" class="btn-primary">Update Member</button>
                <a href="index.php?page=pelanggan#sec-member" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</section>

<!-- ==================== BAGIAN 3: PELANGGAN UMUM ==================== -->
<section class="module-card" id="sec-umum">
    <div class="module-header">
        <h2>Data Pelanggan Umum</h2>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Pelanggan</th>
                    <th>Nama Pelanggan</th>
                    <th>No Telepon</th>
                    <th>Alamat</th>
                    <th>Sumber Informasi</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($umum_result && pg_num_rows($umum_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($umum_result)):
                    $idp = trim($row['id_pelanggan']);
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idp) ?></td>
                    <td><strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong></td>
                    <td><?= htmlspecialchars($row['no_telepon']) ?></td>
                    <td><?= htmlspecialchars($row['alamat']) ?></td>
                    <td>
                        <?= ($row['sumber_informasi'] !== null && $row['sumber_informasi'] !== '') ? htmlspecialchars($row['sumber_informasi']) : '<span class="text-muted">-</span>' ?>
                    </td>
                    <td class="action-links">
                        <a class="btn-link btn-warn" href="index.php?page=pelanggan&upgrade_pelanggan=<?= urlencode($idp) ?>#panel-upgrade">Upgrade</a>
                        <a class="btn-link btn-edit" href="index.php?page=pelanggan&edit_umum=<?= urlencode($idp) ?>#panel-edit-umum">Edit</a>
                        <a class="btn-link btn-del"
                           href="index.php?page=pelanggan&delete_pelanggan=<?= urlencode($idp) ?>&from=umum"
                           onclick="return confirm('Hapus pelanggan umum <?= htmlspecialchars($idp, ENT_QUOTES) ?>?');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" class="empty-state">Belum ada data pelanggan umum.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <details class="form-accordion">
        <summary class="accordion-trigger">
            <span>+ Tambah Pelanggan Umum Baru</span>
            <span class="accordion-hint">Klik untuk isi form</span>
        </summary>
        <div class="accordion-body">
            <form method="POST" action="index.php?page=pelanggan" class="form-grid">
                <div class="field">
                    <label>ID Pelanggan (maks. 6)</label>
                    <input type="text" name="id_pelanggan" value="<?= htmlspecialchars($next_plg_id) ?>" maxlength="6" required>
                </div>
                <div class="field">
                    <label>Nama Pelanggan</label>
                    <input type="text" name="nama_pelanggan" placeholder="Nama lengkap" required>
                </div>
                <div class="field">
                    <label>No Telepon</label>
                    <input type="text" name="no_telepon" inputmode="numeric" pattern="[0-9]+" maxlength="15" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="081234567890" required>
                </div>
                <div class="field">
                    <label>Sumber Informasi (Opsional)</label>
                    <input type="text" name="sumber_informasi" list="sumber_umum_list" maxlength="50" placeholder="Mis. Instagram, Google Maps...">
                </div>
                <div class="field full">
                    <label>Alamat Pengantaran</label>
                    <textarea name="alamat" placeholder="Alamat lengkap pelanggan..." required></textarea>
                </div>
                <div class="form-actions">
                    <button type="submit" name="add_umum" class="btn-primary">Simpan Pelanggan Umum</button>
                </div>
            </form>
        </div>
    </details>

    <?php if ($edit_umum):
        $eu_id = trim($edit_umum['id_pelanggan']);
    ?>
    <div class="form-panel edit-mode" id="panel-edit-umum">
        <h3>Edit Data Pelanggan Umum — <?= htmlspecialchars($eu_id) ?></h3>
        <form method="POST" action="index.php?page=pelanggan" class="form-grid">
            <input type="hidden" name="id_pelanggan" value="<?= htmlspecialchars($eu_id) ?>">
            <div class="field">
                <label>Nama Pelanggan</label>
                <input type="text" name="nama_pelanggan" value="<?= htmlspecialchars($edit_umum['nama_pelanggan']) ?>" required>
            </div>
            <div class="field">
                <label>No Telepon</label>
                <input type="text" name="no_telepon" value="<?= htmlspecialchars($edit_umum['no_telepon']) ?>" inputmode="numeric" pattern="[0-9]+" maxlength="15" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="081234567890" required>
            </div>
            <div class="field span-2">
                <label>Sumber Informasi (Opsional)</label>
                <input type="text" name="sumber_informasi" list="sumber_umum_list" value="<?= htmlspecialchars((string)($edit_umum['sumber_informasi'] ?? '')) ?>" maxlength="50" placeholder="Kosongkan jika belum diketahui">
            </div>
            <div class="field full">
                <label>Alamat Pengantaran</label>
                <textarea name="alamat" required><?= htmlspecialchars($edit_umum['alamat']) ?></textarea>
            </div>
            <div class="form-actions">
                <button type="submit" name="update_umum" class="btn-primary">Update Pelanggan</button>
                <a href="index.php?page=pelanggan#sec-umum" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($upgrade_target):
        $up_id = trim($upgrade_target['id_pelanggan']);
    ?>
    <div class="form-panel edit-mode" id="panel-upgrade">
        <h3>Upgrade ke Member — <?= htmlspecialchars($up_id) ?> (<?= htmlspecialchars($upgrade_target['nama_pelanggan']) ?>)</h3>
        <form method="POST" action="index.php?page=pelanggan" class="form-grid">
            <input type="hidden" name="id_pelanggan" value="<?= htmlspecialchars($up_id) ?>">
            <div class="field">
                <label>Kode Member Baru (maks. 8)</label>
                <input type="text" name="kode_member" value="<?= htmlspecialchars($next_mbr_id) ?>" maxlength="8" required>
            </div>
            <div class="field">
                <label>Tanggal Daftar (maks. hari ini)</label>
                <input type="date" name="tanggal_daftar" value="<?= $today ?>" max="<?= $today ?>" required>
            </div>
            <div class="field">
                <label>Poin Awal</label>
                <input type="number" name="poin_loyalitas" value="0" min="0" required>
            </div>
            <div class="field">
                <label>Diskon Member (%)</label>
                <input type="number" name="persen_diskon" value="5.00" min="0" max="100" step="0.01" required>
            </div>
            <div class="form-actions">
                <button type="submit" name="upgrade_member" class="btn-primary">Aktifkan Member</button>
                <a href="index.php?page=pelanggan#sec-umum" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</section>