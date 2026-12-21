<?php
/* =========================================================
   PROSES CRUD PELANGGAN, MEMBER, & PELANGGAN_UMUM
   ========================================================= */

// Helper kecil: hitung ulang total_harga pesanan aktif milik pelanggan
function recalcAktifOrders($conn, $id_pelanggan) {
    $res = pg_query_params($conn,
        "SELECT id_pesanan FROM pesanan
         WHERE id_pelanggan = $1 AND status_pesanan IN ('Pending', 'Diproses')",
        array($id_pelanggan)
    );
    $jml = 0;
    if ($res) {
        while ($ap = pg_fetch_assoc($res)) {
            syncTotalHarga($conn, trim($ap['id_pesanan']));
            $jml++;
        }
    }
    return $jml;
}

// MEMBER: Create
if (isset($_POST['add_member'])) {
    $id_pelanggan   = strtoupper(trim((string)($_POST['id_pelanggan'] ?? '')));
    $nama_pelanggan = trim((string)($_POST['nama_pelanggan'] ?? ''));
    $no_telepon     = trim((string)($_POST['no_telepon'] ?? ''));
    if (!ctype_digit($no_telepon)) {
        redirectPage('pelanggan', notif("Nomor telepon hanya boleh berisi angka.", false));
    }
    $alamat         = trim((string)($_POST['alamat'] ?? ''));
    $kode_member    = strtoupper(trim((string)($_POST['kode_member'] ?? '')));
    $tanggal_daftar = trim((string)($_POST['tanggal_daftar'] ?? date('Y-m-d')));
    $poin_loyalitas = trim((string)($_POST['poin_loyalitas'] ?? '0'));
    $persen_diskon  = trim((string)($_POST['persen_diskon'] ?? '5'));

    if ($id_pelanggan === '' || strlen($id_pelanggan) > 6 || $nama_pelanggan === ''
        || $no_telepon === '' || $alamat === '' || $kode_member === '' || strlen($kode_member) > 8
        || !isValidDate($tanggal_daftar) || $tanggal_daftar > date('Y-m-d')
        || !ctype_digit($poin_loyalitas)
        || !is_numeric($persen_diskon) || $persen_diskon < 0 || $persen_diskon > 100) {
        redirectPage('pelanggan', notif("Data member baru tidak valid. Cek panjang ID, tanggal daftar maksimal hari ini, poin >= 0, dan diskon 0-100%.", false), 'sec-member');
    }

    $cek_umum = pg_query_params($conn, "SELECT 1 FROM pelanggan_umum WHERE id_pelanggan = $1", array($id_pelanggan));
    $cek_plg  = pg_query_params($conn, "SELECT 1 FROM pelanggan WHERE id_pelanggan = $1", array($id_pelanggan));
    $cek_kode = pg_query_params($conn, "SELECT 1 FROM member WHERE kode_member = $1", array($kode_member));
    $cek_hp   = pg_query_params($conn, "SELECT 1 FROM pelanggan WHERE no_telepon = $1", array($no_telepon));

    if ($cek_umum && pg_num_rows($cek_umum) > 0) {
        redirectPage('pelanggan', notif("ID $id_pelanggan sudah terdaftar sebagai Pelanggan Umum. Gunakan tombol Upgrade di tabel Pelanggan Umum.", false), 'sec-umum');
    }
    if ($cek_plg && pg_num_rows($cek_plg) > 0) {
        redirectPage('pelanggan', notif("ID Pelanggan $id_pelanggan sudah terdaftar.", false), 'sec-member');
    }
    if ($cek_kode && pg_num_rows($cek_kode) > 0) {
        redirectPage('pelanggan', notif("Kode Member $kode_member sudah dipakai member lain.", false), 'sec-member');
    }
    if ($cek_hp && pg_num_rows($cek_hp) > 0) {
        redirectPage('pelanggan', notif("No Telepon $no_telepon sudah dipakai pelanggan lain.", false), 'sec-member');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "INSERT INTO pelanggan (id_pelanggan, nama_pelanggan, no_telepon, alamat, status_member)
         VALUES ($1, $2, $3, $4, 'Member')",
        array($id_pelanggan, $nama_pelanggan, $no_telepon, $alamat)
    );
    $r2 = $r1 ? @pg_query_params($conn,
        "INSERT INTO member (id_pelanggan, kode_member, tanggal_daftar, poin_loyalitas, persen_diskon)
         VALUES ($1, $2, $3, $4, $5)",
        array($id_pelanggan, $kode_member, $tanggal_daftar, (int)$poin_loyalitas, $persen_diskon)
    ) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        redirectPage('pelanggan', notif("Member baru $nama_pelanggan ($id_pelanggan / $kode_member) berhasil didaftarkan."), 'sec-member');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pelanggan', notif("Gagal mendaftarkan member: " . formatDbError($err), false), 'sec-member');
}

// MEMBER: Update
if (isset($_POST['update_member'])) {
    $id_pelanggan   = strtoupper(trim((string)($_POST['id_pelanggan'] ?? '')));
    $kode_member    = strtoupper(trim((string)($_POST['kode_member'] ?? '')));
    $nama_pelanggan = trim((string)($_POST['nama_pelanggan'] ?? ''));
    $no_telepon     = trim((string)($_POST['no_telepon'] ?? ''));
    if (!ctype_digit($no_telepon)) {
        redirectPage('pelanggan', notif("Nomor telepon hanya boleh berisi angka.", false));
    }
    $alamat         = trim((string)($_POST['alamat'] ?? ''));
    $tanggal_daftar = trim((string)($_POST['tanggal_daftar'] ?? ''));
    $poin_loyalitas = trim((string)($_POST['poin_loyalitas'] ?? ''));
    $persen_diskon  = trim((string)($_POST['persen_diskon'] ?? ''));

    if ($id_pelanggan === '' || $kode_member === '' || strlen($kode_member) > 8
        || $nama_pelanggan === '' || $no_telepon === '' || $alamat === ''
        || !isValidDate($tanggal_daftar) || $tanggal_daftar > date('Y-m-d')
        || !ctype_digit($poin_loyalitas)
        || !is_numeric($persen_diskon) || $persen_diskon < 0 || $persen_diskon > 100) {
        redirectPage('pelanggan', notif("Input update member tidak valid. Pastikan tanggal daftar <= hari ini, poin >= 0, dan diskon 0-100%.", false), 'sec-member');
    }

    $cek_kode = pg_query_params($conn,
        "SELECT 1 FROM member WHERE kode_member = $1 AND id_pelanggan <> $2",
        array($kode_member, $id_pelanggan)
    );
    if ($cek_kode && pg_num_rows($cek_kode) > 0) {
        redirectPage('pelanggan', notif("Kode Member $kode_member sudah dipakai member lain.", false), 'sec-member');
    }

    $cek_hp = pg_query_params($conn,
        "SELECT 1 FROM pelanggan WHERE no_telepon = $1 AND id_pelanggan <> $2",
        array($no_telepon, $id_pelanggan)
    );
    if ($cek_hp && pg_num_rows($cek_hp) > 0) {
        redirectPage('pelanggan', notif("No Telepon $no_telepon sudah dipakai pelanggan lain.", false), 'sec-member');
    }

    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn,
        "UPDATE pelanggan SET nama_pelanggan = $1, no_telepon = $2, alamat = $3 WHERE id_pelanggan = $4",
        array($nama_pelanggan, $no_telepon, $alamat, $id_pelanggan)
    );
    $r2 = $r1 ? @pg_query_params($conn,
        "UPDATE member
         SET kode_member = $1, tanggal_daftar = $2, poin_loyalitas = $3, persen_diskon = $4
         WHERE id_pelanggan = $5",
        array($kode_member, $tanggal_daftar, (int)$poin_loyalitas, $persen_diskon, $id_pelanggan)
    ) : false;

    if ($r1 && $r2) {
        $jml_recalc = recalcAktifOrders($conn, $id_pelanggan);
        pg_query($conn, "COMMIT");
        $info_recalc = ($jml_recalc > 0) ? " ($jml_recalc pesanan aktif otomatis dihitung ulang)" : "";
        redirectPage('pelanggan', notif("Profil & keanggotaan $id_pelanggan berhasil diperbarui$info_recalc."), 'sec-member');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pelanggan', notif("Gagal memperbarui member: " . formatDbError($err), false), 'sec-member');
}

// PELANGGAN_UMUM: Create
if (isset($_POST['add_umum'])) {
    $id_pelanggan   = strtoupper(trim((string)($_POST['id_pelanggan'] ?? '')));
    $nama_pelanggan = trim((string)($_POST['nama_pelanggan'] ?? ''));
    $no_telepon     = trim((string)($_POST['no_telepon'] ?? ''));
    if (!ctype_digit($no_telepon)) {
        redirectPage('pelanggan', notif("Nomor telepon hanya boleh berisi angka.", false));
    }
    $alamat         = trim((string)($_POST['alamat'] ?? ''));
    $sumber_raw     = trim((string)($_POST['sumber_informasi'] ?? ''));
    $sumber_db      = ($sumber_raw === '') ? null : $sumber_raw;

    if ($id_pelanggan === '' || strlen($id_pelanggan) > 6 || $nama_pelanggan === ''
        || $no_telepon === '' || $alamat === '') {
        redirectPage('pelanggan', notif("Data pelanggan umum belum lengkap. ID maksimal 6 karakter.", false), 'sec-umum');
    }

    $cek_plg = pg_query_params($conn, "SELECT 1 FROM pelanggan WHERE id_pelanggan = $1", array($id_pelanggan));
    if ($cek_plg && pg_num_rows($cek_plg) > 0) {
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
    redirectPage('pelanggan', notif("Gagal menambahkan pelanggan umum: " . formatDbError($err), false), 'sec-umum');
}

// PELANGGAN_UMUM: Update
if (isset($_POST['update_umum'])) {
    $id_pelanggan   = strtoupper(trim((string)($_POST['id_pelanggan'] ?? '')));
    $nama_pelanggan = trim((string)($_POST['nama_pelanggan'] ?? ''));
    $no_telepon     = trim((string)($_POST['no_telepon'] ?? ''));
    if (!ctype_digit($no_telepon)) {
        redirectPage('pelanggan', notif("Nomor telepon hanya boleh berisi angka.", false));
    }
    $alamat         = trim((string)($_POST['alamat'] ?? ''));
    $sumber_raw     = trim((string)($_POST['sumber_informasi'] ?? ''));
    $sumber_db      = ($sumber_raw === '') ? null : $sumber_raw;

    if ($id_pelanggan === '' || $nama_pelanggan === '' || $no_telepon === '' || $alamat === '') {
        redirectPage('pelanggan', notif("Input update pelanggan umum tidak valid.", false), 'sec-umum');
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
        redirectPage('pelanggan', notif("Data pelanggan umum $id_pelanggan berhasil diperbarui."), 'sec-umum');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pelanggan', notif("Gagal memperbarui pelanggan umum: " . formatDbError($err), false), 'sec-umum');
}

// UPGRADE: Pelanggan Umum -> Member (menjaga aturan disjoint superclass-subclass)
if (isset($_POST['upgrade_member'])) {
    $id_pelanggan   = strtoupper(trim((string)($_POST['id_pelanggan_upgrade'] ?? '')));
    $kode_member    = strtoupper(trim((string)($_POST['kode_member_upgrade'] ?? '')));
    $tanggal_daftar = trim((string)($_POST['tanggal_daftar_upgrade'] ?? date('Y-m-d')));
    $poin_loyalitas = trim((string)($_POST['poin_loyalitas_upgrade'] ?? '0'));
    $persen_diskon  = trim((string)($_POST['persen_diskon_upgrade'] ?? '5'));

    if ($id_pelanggan === '' || $kode_member === '' || strlen($kode_member) > 8
        || !isValidDate($tanggal_daftar) || $tanggal_daftar > date('Y-m-d')
        || !ctype_digit($poin_loyalitas)
        || !is_numeric($persen_diskon) || $persen_diskon < 0 || $persen_diskon > 100) {
        redirectPage('pelanggan', notif("Data upgrade member tidak valid.", false), 'sec-umum');
    }

    $cek_umum = pg_query_params($conn, "SELECT 1 FROM pelanggan_umum WHERE id_pelanggan = $1", array($id_pelanggan));
    $cek_kode = pg_query_params($conn, "SELECT 1 FROM member WHERE kode_member = $1", array($kode_member));

    if (!$cek_umum || pg_num_rows($cek_umum) === 0) {
        redirectPage('pelanggan', notif("Pelanggan $id_pelanggan tidak ditemukan di daftar Pelanggan Umum.", false), 'sec-umum');
    }
    if ($cek_kode && pg_num_rows($cek_kode) > 0) {
        redirectPage('pelanggan', notif("Kode Member $kode_member sudah dipakai member lain.", false), 'sec-umum');
    }

    pg_query($conn, "BEGIN");
    $del_umum = @pg_query_params($conn, "DELETE FROM pelanggan_umum WHERE id_pelanggan = $1", array($id_pelanggan));
    $upd_plg  = $del_umum ? @pg_query_params($conn, "UPDATE pelanggan SET status_member = 'Member' WHERE id_pelanggan = $1", array($id_pelanggan)) : false;
    $ins_mbr  = $upd_plg ? @pg_query_params($conn,
        "INSERT INTO member (id_pelanggan, kode_member, tanggal_daftar, poin_loyalitas, persen_diskon)
         VALUES ($1, $2, $3, $4, $5)",
        array($id_pelanggan, $kode_member, $tanggal_daftar, (int)$poin_loyalitas, $persen_diskon)
    ) : false;

    if ($del_umum && $upd_plg && $ins_mbr) {
        $jml_recalc = recalcAktifOrders($conn, $id_pelanggan);
        pg_query($conn, "COMMIT");
        $info_recalc = ($jml_recalc > 0) ? " ($jml_recalc pesanan aktif langsung dihitung ulang dengan diskon)" : "";
        redirectPage('pelanggan', notif("Pelanggan Umum $id_pelanggan berhasil di-upgrade menjadi Member ($kode_member)$info_recalc."), 'sec-member');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pelanggan', notif("Gagal meng-upgrade pelanggan ke member: " . formatDbError($err), false), 'sec-umum');
}

// DOWNGRADE: Cabut Status Member -> Pelanggan Umum (aman walau sudah punya pesanan)
if (isset($_GET['downgrade_member'])) {
    $id_pelanggan = strtoupper(trim((string)$_GET['downgrade_member']));

    $cek_mbr = pg_query_params($conn, "SELECT 1 FROM member WHERE id_pelanggan = $1", array($id_pelanggan));
    if (!$cek_mbr || pg_num_rows($cek_mbr) === 0) {
        redirectPage('pelanggan', notif("Data member $id_pelanggan tidak ditemukan.", false), 'sec-member');
    }

    pg_query($conn, "BEGIN");
    $del_mbr  = @pg_query_params($conn, "DELETE FROM member WHERE id_pelanggan = $1", array($id_pelanggan));
    $upd_plg  = $del_mbr ? @pg_query_params($conn, "UPDATE pelanggan SET status_member = 'Non_Member' WHERE id_pelanggan = $1", array($id_pelanggan)) : false;
    $ins_umum = $upd_plg ? @pg_query_params($conn,
        "INSERT INTO pelanggan_umum (id_pelanggan, sumber_informasi)
         VALUES ($1, 'Eks-Member')
         ON CONFLICT (id_pelanggan) DO NOTHING",
        array($id_pelanggan)
    ) : false;

    if ($del_mbr && $upd_plg && $ins_umum) {
        $jml_recalc = recalcAktifOrders($conn, $id_pelanggan);
        pg_query($conn, "COMMIT");
        $info_recalc = ($jml_recalc > 0) ? " ($jml_recalc pesanan aktif dihitung ulang tanpa diskon member)" : "";
        redirectPage('pelanggan', notif("Status member $id_pelanggan dicabut dan dialihkan ke Pelanggan Umum$info_recalc. Riwayat pesanan tetap aman."), 'sec-umum');
    }
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    redirectPage('pelanggan', notif("Gagal mencabut status member: " . formatDbError($err), false), 'sec-member');
}

// DELETE PERMANEN PELANGGAN (ON DELETE CASCADE ke subclass, ON DELETE RESTRICT bila punya pesanan)
if (isset($_GET['delete_pelanggan'])) {
    $id_pelanggan = strtoupper(trim((string)$_GET['delete_pelanggan']));
    $from         = trim((string)($_GET['from'] ?? 'member'));
    $anchor       = ($from === 'umum') ? 'sec-umum' : (($from === 'semua') ? 'sec-semua' : 'sec-member');

    $r = @pg_query_params($conn, "DELETE FROM pelanggan WHERE id_pelanggan = $1", array($id_pelanggan));
    if ($r) {
        redirectPage('pelanggan', notif("Data pelanggan $id_pelanggan beserta data turunannya berhasil dihapus permanen."), $anchor);
    }
    redirectPage('pelanggan', notif("Gagal menghapus pelanggan $id_pelanggan (sudah memiliki riwayat pesanan). " . formatDbError(pg_last_error($conn)), false), $anchor);
}

/* =========================================================
   DATA UNTUK TAMPILAN & FORM EDIT
   ========================================================= */
$today = date('Y-m-d');
$next_plg_id  = generateNextId($conn, 'pelanggan');
$next_mbr_kod = generateNextId($conn, 'member');

$member_result = pg_query($conn,
    "SELECT p.id_pelanggan, p.nama_pelanggan, p.no_telepon, p.alamat,
            m.kode_member, m.tanggal_daftar, m.poin_loyalitas, m.persen_diskon,
            (SELECT COUNT(*) FROM pesanan psn WHERE psn.id_pelanggan = p.id_pelanggan) AS jml_pesanan
     FROM pelanggan p
     JOIN member m ON p.id_pelanggan = m.id_pelanggan
     ORDER BY p.id_pelanggan ASC"
);

$umum_result = pg_query($conn,
    "SELECT p.id_pelanggan, p.nama_pelanggan, p.no_telepon, p.alamat,
            pu.sumber_informasi,
            (SELECT COUNT(*) FROM pesanan psn WHERE psn.id_pelanggan = p.id_pelanggan) AS jml_pesanan
     FROM pelanggan p
     JOIN pelanggan_umum pu ON p.id_pelanggan = pu.id_pelanggan
     ORDER BY p.id_pelanggan ASC"
);

$filter_status = trim((string)($_GET['status_member'] ?? ''));
$filter_q      = trim((string)($_GET['q'] ?? ''));

$where_all  = [];
$params_all = [];
$idx        = 1;

if ($filter_status !== '' && in_array($filter_status, ['Member', 'Non_Member'], true)) {
    $where_all[]  = "p.status_member = $" . $idx++;
    $params_all[] = $filter_status;
}
if ($filter_q !== '') {
    $where_all[]  = "(p.id_pelanggan ILIKE $" . $idx . " OR p.nama_pelanggan ILIKE $" . $idx . " OR p.no_telepon ILIKE $" . $idx . ")";
    $params_all[] = '%' . $filter_q . '%';
    $idx++;
}

$sql_all = "SELECT p.id_pelanggan, p.nama_pelanggan, p.no_telepon, p.alamat, p.status_member,
                   m.kode_member,
                   pu.sumber_informasi,
                   (SELECT COUNT(*) FROM pesanan psn WHERE psn.id_pelanggan = p.id_pelanggan) AS jml_pesanan
            FROM pelanggan p
            LEFT JOIN member m ON p.id_pelanggan = m.id_pelanggan
            LEFT JOIN pelanggan_umum pu ON p.id_pelanggan = pu.id_pelanggan";
if (!empty($where_all)) {
    $sql_all .= " WHERE " . implode(' AND ', $where_all);
}
$sql_all .= " ORDER BY p.id_pelanggan ASC";

$semua_result = !empty($params_all)
    ? pg_query_params($conn, $sql_all, $params_all)
    : pg_query($conn, $sql_all);

$edit_member = null;
if (isset($_GET['edit_member'])) {
    $res = pg_query_params($conn,
        "SELECT p.id_pelanggan, p.nama_pelanggan, p.no_telepon, p.alamat,
                m.kode_member, m.tanggal_daftar, m.poin_loyalitas, m.persen_diskon
         FROM pelanggan p
         JOIN member m ON p.id_pelanggan = m.id_pelanggan
         WHERE p.id_pelanggan = $1",
        array(trim((string)$_GET['edit_member']))
    );
    $edit_member = $res ? pg_fetch_assoc($res) : null;
}

$edit_umum = null;
if (isset($_GET['edit_umum'])) {
    $res = pg_query_params($conn,
        "SELECT p.id_pelanggan, p.nama_pelanggan, p.no_telepon, p.alamat, pu.sumber_informasi
         FROM pelanggan p
         JOIN pelanggan_umum pu ON p.id_pelanggan = pu.id_pelanggan
         WHERE p.id_pelanggan = $1",
        array(trim((string)$_GET['edit_umum']))
    );
    $edit_umum = $res ? pg_fetch_assoc($res) : null;
}

$upgrade_target = null;
if (isset($_GET['upgrade_umum'])) {
    $res = pg_query_params($conn,
        "SELECT p.id_pelanggan, p.nama_pelanggan, p.no_telepon
         FROM pelanggan p
         JOIN pelanggan_umum pu ON p.id_pelanggan = pu.id_pelanggan
         WHERE p.id_pelanggan = $1",
        array(trim((string)$_GET['upgrade_umum']))
    );
    $upgrade_target = $res ? pg_fetch_assoc($res) : null;
}

$umum_dropdown = pg_query($conn,
    "SELECT p.id_pelanggan, p.nama_pelanggan, p.no_telepon
     FROM pelanggan p
     JOIN pelanggan_umum pu ON p.id_pelanggan = pu.id_pelanggan
     ORDER BY p.id_pelanggan ASC"
);
?>

<datalist id="list-sumber-umum">
    <?php foreach ($saran_sumber_umum as $sr): ?>
        <option value="<?= htmlspecialchars($sr) ?>">
    <?php endforeach; ?>
</datalist>

<div class="quick-pills">
    <a class="quick-pill" href="#sec-member">Keanggotaan Member</a>
    <a class="quick-pill" href="#sec-umum">Pelanggan Umum</a>
    <a class="quick-pill" href="#sec-semua">Rekap Induk Pelanggan</a>
</div>

<!-- ==================== BAGIAN 1: MEMBER ==================== -->
<section class="module-card" id="sec-member">
    <div class="module-header">
        <h2>Data Keanggotaan Member</h2>
        <span class="table-tag">PELANGGAN &rarr; MEMBER</span>
    </div>

    <div class="panel-note">
        Kelola data pelanggan reguler dan member aktif beserta diskon yang berlaku untuk tiap member.
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Pelanggan</th>
                    <th>Kode Member</th>
                    <th>Nama Member</th>
                    <th>No Telepon</th>
                    <th>Alamat</th>
                    <th>Tgl Daftar</th>
                    <th class="num">Poin</th>
                    <th class="num">Diskon</th>
                    <th class="num">Pesanan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($member_result && pg_num_rows($member_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($member_result)):
                    $idpl = trim($row['id_pelanggan']);
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idpl) ?></td>
                    <td class="mono"><?= htmlspecialchars(trim($row['kode_member'])) ?></td>
                    <td><strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong></td>
                    <td><?= htmlspecialchars($row['no_telepon']) ?></td>
                    <td><?= htmlspecialchars($row['alamat']) ?></td>
                    <td><?= htmlspecialchars($row['tanggal_daftar']) ?></td>
                    <td class="num"><?= (int)$row['poin_loyalitas'] ?></td>
                    <td class="num"><span class="badge badge-green"><?= htmlspecialchars($row['persen_diskon']) ?>%</span></td>
                    <td class="num"><?= (int)$row['jml_pesanan'] ?></td>
                    <td class="action-links">
                        <a class="btn-link btn-edit" href="index.php?page=pelanggan&edit_member=<?= urlencode($idpl) ?>#panel-edit-member">Edit</a>
                        <a class="btn-link btn-warn"
                           href="index.php?page=pelanggan&downgrade_member=<?= urlencode($idpl) ?>"
                           onclick="return confirm('Cabut status member <?= htmlspecialchars($idpl) ?> dan alihkan ke Pelanggan Umum? Riwayat pesanan tetap aman.');">Cabut</a>
                        <a class="btn-link btn-del"
                           href="index.php?page=pelanggan&delete_pelanggan=<?= urlencode($idpl) ?>&from=member"
                           onclick="return confirm('Yakin ingin menghapus permanen pelanggan <?= htmlspecialchars($idpl) ?>?');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="10" class="empty-state">Belum ada data member terdaftar.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <details class="form-accordion">
        <summary class="accordion-trigger">
            <span>+ Daftarkan Member Baru</span>
            <span class="accordion-hint">Klik untuk isi form</span>
        </summary>
        <div class="accordion-body">
            <form method="POST" action="index.php?page=pelanggan" class="form-grid">
                <div class="field">
                    <label>ID Pelanggan (maks. 6)</label>
                    <input type="text" name="id_pelanggan" value="<?= htmlspecialchars($next_plg_id) ?>" maxlength="6" required>
                </div>
                <div class="field">
                    <label>Kode Member (maks. 8)</label>
                    <input type="text" name="kode_member" value="<?= htmlspecialchars($next_mbr_kod) ?>" maxlength="8" required>
                </div>
                <div class="field">
                    <label>Nama Lengkap</label>
                    <input type="text" name="nama_pelanggan" placeholder="Nama lengkap member" required>
                </div>
                <div class="field">
                    <label>No Telepon</label>
                    <input type="tel" name="no_telepon" inputmode="numeric" pattern="[0-9]+" maxlength="15" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="081234567890" required>
                </div>
                <div class="field">
                    <label>Tanggal Daftar</label>
                    <input type="date" name="tanggal_daftar" value="<?= $today ?>" max="<?= $today ?>" required>
                </div>
                <div class="field">
                    <label>Poin Loyalitas Awal</label>
                    <input type="number" name="poin_loyalitas" value="0" min="0" required>
                </div>
                <div class="field">
                    <label>Diskon (%)</label>
                    <input type="number" name="persen_diskon" min="0" max="100" step="0.01" value="5" required>
                </div>
                <div class="field span-2">
                    <label>Alamat Lengkap</label>
                    <input type="text" name="alamat" placeholder="Jl. Raya Dramaga..." required>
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
        <h3>Edit Profil &amp; Keanggotaan — <?= htmlspecialchars($em_id) ?></h3>
        <form method="POST" action="index.php?page=pelanggan" class="form-grid">
            <input type="hidden" name="id_pelanggan" value="<?= htmlspecialchars($em_id) ?>">
            <div class="field">
                <label>Kode Member (maks. 8)</label>
                <input type="text" name="kode_member" value="<?= htmlspecialchars(trim($edit_member['kode_member'])) ?>" maxlength="8" required>
            </div>
            <div class="field">
                <label>Nama Lengkap</label>
                <input type="text" name="nama_pelanggan" value="<?= htmlspecialchars($edit_member['nama_pelanggan']) ?>" required>
            </div>
            <div class="field">
                <label>No Telepon</label>
                <input type="tel" name="no_telepon" value="<?= htmlspecialchars($edit_member['no_telepon']) ?>" inputmode="numeric" pattern="[0-9]+" maxlength="15" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="081234567890" required>
            </div>
            <div class="field">
                <label>Tanggal Daftar</label>
                <input type="date" name="tanggal_daftar" value="<?= htmlspecialchars($edit_member['tanggal_daftar']) ?>" max="<?= $today ?>" required>
            </div>
            <div class="field">
                <label>Poin Loyalitas</label>
                <input type="number" name="poin_loyalitas" value="<?= (int)$edit_member['poin_loyalitas'] ?>" min="0" required>
            </div>
            <div class="field">
                <label>Persen Diskon (%)</label>
                <input type="number" name="persen_diskon" value="<?= htmlspecialchars($edit_member['persen_diskon']) ?>" min="0" max="100" step="0.01" required>
            </div>
            <div class="field span-2">
                <label>Alamat Lengkap</label>
                <input type="text" name="alamat" value="<?= htmlspecialchars($edit_member['alamat']) ?>" required>
            </div>
            <div class="form-actions">
                <button type="submit" name="update_member" class="btn-primary">Update Member</button>
                <a href="index.php?page=pelanggan#sec-member" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</section>

<!-- ==================== BAGIAN 2: PELANGGAN UMUM ==================== -->
<section class="module-card" id="sec-umum">
    <div class="module-header">
        <h2>Data Pelanggan Umum (Non-Member)</h2>
        <span class="table-tag">PELANGGAN &rarr; PELANGGAN_UMUM</span>
    </div>

    <div class="panel-note">
        Kelola data pelanggan reguler dan member aktif beserta diskon yang berlaku untuk tiap member.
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
                    <th class="num">Pesanan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($umum_result && pg_num_rows($umum_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($umum_result)):
                    $idpu = trim($row['id_pelanggan']);
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idpu) ?></td>
                    <td><strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong></td>
                    <td><?= htmlspecialchars($row['no_telepon']) ?></td>
                    <td><?= htmlspecialchars($row['alamat']) ?></td>
                    <td>
                        <?php if ($row['sumber_informasi'] !== null && $row['sumber_informasi'] !== ''): ?>
                            <span class="badge badge-blue"><?= htmlspecialchars($row['sumber_informasi']) ?></span>
                        <?php else: ?>
                            <span class="badge badge-gray">NULL (Kosong)</span>
                        <?php endif; ?>
                    </td>
                    <td class="num"><?= (int)$row['jml_pesanan'] ?></td>
                    <td class="action-links">
                        <a class="btn-link btn-edit" href="index.php?page=pelanggan&edit_umum=<?= urlencode($idpu) ?>#panel-edit-umum">Edit</a>
                        <a class="btn-link btn-warn" href="index.php?page=pelanggan&upgrade_umum=<?= urlencode($idpu) ?>#panel-upgrade">Upgrade</a>
                        <a class="btn-link btn-del"
                           href="index.php?page=pelanggan&delete_pelanggan=<?= urlencode($idpu) ?>&from=umum"
                           onclick="return confirm('Yakin ingin menghapus permanen pelanggan <?= htmlspecialchars($idpu) ?>?');">Hapus</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" class="empty-state">Belum ada pelanggan umum. Seluruh pelanggan saat ini berstatus Member.</td>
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
                    <label>Nama Lengkap</label>
                    <input type="text" name="nama_pelanggan" placeholder="Nama pelanggan umum" required>
                </div>
                <div class="field">
                    <label>No Telepon</label>
                    <input type="tel" name="no_telepon" inputmode="numeric" pattern="[0-9]+" maxlength="15" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="081234567890" required>
                </div>
                <div class="field">
                    <label>Sumber Informasi (Opsional)</label>
                    <input type="text" name="sumber_informasi" list="list-sumber-umum" placeholder="Mis. Google Maps, Instagram...">
                </div>
                <div class="field span-2">
                    <label>Alamat Lengkap</label>
                    <input type="text" name="alamat" placeholder="Jl. Padjajaran..." required>
                </div>
                <div class="form-actions">
                    <button type="submit" name="add_umum" class="btn-primary">Simpan Pelanggan Umum</button>
                </div>
            </form>
        </div>
    </details>

    <details class="form-accordion">
        <summary class="accordion-trigger">
            <span>&#8593; Upgrade Pelanggan Umum ke Member</span>
            <span class="accordion-hint">Pilih dari dropdown</span>
        </summary>
        <div class="accordion-body">
            <?php if ($umum_dropdown && pg_num_rows($umum_dropdown) > 0): ?>
                <form method="POST" action="index.php?page=pelanggan" class="form-grid">
                    <div class="field span-2">
                        <label>Pilih Pelanggan Umum</label>
                        <select name="id_pelanggan_upgrade" required>
                            <option value="">-- Pilih Pelanggan --</option>
                            <?php while ($u = pg_fetch_assoc($umum_dropdown)): ?>
                                <option value="<?= htmlspecialchars(trim($u['id_pelanggan'])) ?>">
                                    <?= htmlspecialchars(trim($u['id_pelanggan']) . ' - ' . $u['nama_pelanggan'] . ' (' . $u['no_telepon'] . ')') ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Kode Member Baru (maks. 8)</label>
                        <input type="text" name="kode_member_upgrade" value="<?= htmlspecialchars($next_mbr_kod) ?>" maxlength="8" required>
                    </div>
                    <div class="field">
                        <label>Tanggal Daftar</label>
                        <input type="date" name="tanggal_daftar_upgrade" value="<?= $today ?>" max="<?= $today ?>" required>
                    </div>
                    <div class="field">
                        <label>Poin Awal</label>
                        <input type="number" name="poin_loyalitas_upgrade" value="0" min="0" required>
                    </div>
                    <div class="field">
                        <label>Persen Diskon (%)</label>
                        <input type="number" name="persen_diskon_upgrade" value="5" min="0" max="100" step="0.01" required>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="upgrade_member" class="btn-primary">Upgrade ke Member</button>
                    </div>
                </form>
            <?php else: ?>
                <p class="text-muted" style="margin:0;">Saat ini belum ada Pelanggan Umum yang bisa di-upgrade.</p>
            <?php endif; ?>
        </div>
    </details>

    <?php if ($edit_umum):
        $eu_id = trim($edit_umum['id_pelanggan']);
    ?>
    <div class="form-panel edit-mode" id="panel-edit-umum">
        <h3>Edit Pelanggan Umum — <?= htmlspecialchars($eu_id) ?></h3>
        <form method="POST" action="index.php?page=pelanggan" class="form-grid">
            <input type="hidden" name="id_pelanggan" value="<?= htmlspecialchars($eu_id) ?>">
            <div class="field">
                <label>Nama Lengkap</label>
                <input type="text" name="nama_pelanggan" value="<?= htmlspecialchars($edit_umum['nama_pelanggan']) ?>" required>
            </div>
            <div class="field">
                <label>No Telepon</label>
                <input type="tel" name="no_telepon" value="<?= htmlspecialchars($edit_umum['no_telepon']) ?>" inputmode="numeric" pattern="[0-9]+" maxlength="15" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="081234567890" required>
            </div>
            <div class="field">
                <label>Sumber Informasi (Opsional)</label>
                <input type="text" name="sumber_informasi" list="list-sumber-umum" value="<?= htmlspecialchars((string)($edit_umum['sumber_informasi'] ?? '')) ?>" placeholder="Kosongkan bila NULL">
            </div>
            <div class="field span-2">
                <label>Alamat Lengkap</label>
                <input type="text" name="alamat" value="<?= htmlspecialchars($edit_umum['alamat']) ?>" required>
            </div>
            <div class="form-actions">
                <button type="submit" name="update_umum" class="btn-primary">Update Pelanggan Umum</button>
                <a href="index.php?page=pelanggan#sec-umum" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($upgrade_target):
        $ut_id = trim($upgrade_target['id_pelanggan']);
    ?>
    <div class="form-panel edit-mode" id="panel-upgrade">
        <h3>Upgrade ke Member — <?= htmlspecialchars($ut_id) ?> (<?= htmlspecialchars($upgrade_target['nama_pelanggan']) ?>)</h3>
        <form method="POST" action="index.php?page=pelanggan" class="form-grid">
            <input type="hidden" name="id_pelanggan_upgrade" value="<?= htmlspecialchars($ut_id) ?>">
            <div class="field">
                <label>Kode Member Baru (maks. 8)</label>
                <input type="text" name="kode_member_upgrade" value="<?= htmlspecialchars($next_mbr_kod) ?>" maxlength="8" required>
            </div>
            <div class="field">
                <label>Tanggal Daftar</label>
                <input type="date" name="tanggal_daftar_upgrade" value="<?= $today ?>" max="<?= $today ?>" required>
            </div>
            <div class="field">
                <label>Poin Loyalitas Awal</label>
                <input type="number" name="poin_loyalitas_upgrade" value="0" min="0" required>
            </div>
            <div class="field">
                <label>Persen Diskon (%)</label>
                <input type="number" name="persen_diskon_upgrade" value="5" min="0" max="100" step="0.01" required>
            </div>
            <div class="form-actions">
                <button type="submit" name="upgrade_member" class="btn-primary">Proses Upgrade</button>
                <a href="index.php?page=pelanggan#sec-umum" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</section>

<!-- ==================== BAGIAN 3: REKAP INDUK PELANGGAN ==================== -->
<section class="module-card" id="sec-semua">
    <div class="module-header">
        <h2>Rekap Tabel Induk Pelanggan</h2>
        <span class="table-tag">PELANGGAN (SUPERCLASS)</span>
    </div>

    <form method="GET" action="index.php#sec-semua" class="filter-bar">
        <input type="hidden" name="page" value="pelanggan">
        <input type="text" name="q" value="<?= htmlspecialchars($filter_q) ?>" placeholder="Cari ID, nama, atau no HP...">
        <select name="status_member">
            <option value="">Semua Status</option>
            <option value="Member" <?= ($filter_status === 'Member') ? 'selected' : '' ?>>Member</option>
            <option value="Non_Member" <?= ($filter_status === 'Non_Member') ? 'selected' : '' ?>>Non_Member</option>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        <?php if ($filter_status !== '' || $filter_q !== ''): ?>
            <a href="index.php?page=pelanggan#sec-semua" class="btn-cancel">Reset</a>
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
                    <th>Status Member</th>
                    <th>Sub-Tabel Aktif</th>
                    <th class="num">Total Pesanan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($semua_result && pg_num_rows($semua_result) > 0): ?>
                <?php while ($row = pg_fetch_assoc($semua_result)):
                    $idpa   = trim($row['id_pelanggan']);
                    $is_mbr = ($row['kode_member'] !== null);
                    $is_um  = ($row['sumber_informasi'] !== null || $row['status_member'] === 'Non_Member');
                ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars($idpa) ?></td>
                    <td><strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong></td>
                    <td><?= htmlspecialchars($row['no_telepon']) ?></td>
                    <td><?= htmlspecialchars($row['alamat']) ?></td>
                    <td><?= badgeStatus($row['status_member']) ?></td>
                    <td>
                        <?php if ($is_mbr): ?>
                            <small class="mono"><?= htmlspecialchars(trim($row['kode_member'])) ?></small>
                        <?php elseif ($is_um): ?>
                            <small class="text-muted">Umum (<?= htmlspecialchars((string)($row['sumber_informasi'] ?? 'NULL')) ?>)</small>
                        <?php else: ?>
                            <span class="badge badge-red">Perlu Cek</span>
                        <?php endif; ?>
                    </td>
                    <td class="num"><?= (int)$row['jml_pesanan'] ?></td>
                    <td class="action-links">
                        <?php if ($row['status_member'] === 'Member'): ?>
                            <a class="btn-link btn-edit" href="index.php?page=pelanggan&edit_member=<?= urlencode($idpa) ?>#panel-edit-member">Kelola</a>
                        <?php else: ?>
                            <a class="btn-link btn-edit" href="index.php?page=pelanggan&edit_umum=<?= urlencode($idpa) ?>#panel-edit-umum">Kelola</a>
                        <?php endif; ?>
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