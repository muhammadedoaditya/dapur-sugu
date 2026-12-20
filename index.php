<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
error_reporting(E_ALL);
ini_set('display_errors', 1);
include 'db.php';

$flash_msg = $_SESSION['flash_msg'] ?? '';
unset($_SESSION['flash_msg']);
$message   = '';

$allowed_kategori     = ['Prasmanan', 'Nasi Box', 'Snack', 'Minuman', 'Dessert'];
$allowed_status       = ['Pending', 'Diproses', 'Dikirim', 'Selesai', 'Batal'];
$allowed_status_kirim = ['Menunggu', 'Dalam Perjalanan', 'Tersampaikan'];

function notif($text, $ok = true) {
    $cls = $ok ? 'alert-success' : 'alert-error';
    return "<div class='alert $cls'>" . htmlspecialchars($text) . "</div>";
}

function badgeStatus($status) {
    $map = [
        'Selesai'          => 'badge-green',
        'Tersampaikan'     => 'badge-green',
        'Dikirim'          => 'badge-amber',
        'Dalam Perjalanan' => 'badge-amber',
        'Diproses'         => 'badge-blue',
        'Pending'          => 'badge-gray',
        'Menunggu'         => 'badge-gray',
        'Batal'            => 'badge-red',
    ];
    $cls = $map[$status] ?? 'badge-gray';
    return "<span class='badge $cls'>" . htmlspecialchars($status) . "</span>";
}

// Generate ID_Pengiriman berikutnya secara otomatis (mis. KRM008)
function generateNextKrmId($conn) {
    $res = pg_query($conn, "SELECT id_pengiriman FROM pengiriman");
    $max = 0;
    if ($res) {
        while ($r = pg_fetch_assoc($res)) {
            $num = (int) preg_replace('/[^0-9]/', '', $r['id_pengiriman']);
            if ($num > $max) {
                $max = $num;
            }
        }
    }
    return 'KRM' . str_pad((string)($max + 1), 3, '0', STR_PAD_LEFT);
}

// Sinkronisasi Total_Harga di PESANAN (otomatis menghitung diskon Member)
function syncTotalHarga($conn, $id_pesanan) {
    $res = pg_query_params($conn,
        "SELECT SUM(dp.subtotal) AS subtotal_kotor,
                m.persen_diskon
         FROM pesanan psn
         LEFT JOIN detail_pesanan dp ON psn.id_pesanan = dp.id_pesanan
         LEFT JOIN member m ON psn.id_pelanggan = m.id_pelanggan
         WHERE psn.id_pesanan = $1
         GROUP BY m.persen_diskon",
        array($id_pesanan)
    );
    $row = pg_fetch_assoc($res);
    if ($row) {
        $kotor  = ($row['subtotal_kotor'] !== null) ? (float) $row['subtotal_kotor'] : 0;
        $diskon = ($row['persen_diskon'] !== null) ? (float) $row['persen_diskon'] : 0;
        $bersih = $kotor - ($kotor * ($diskon / 100));

        return @pg_query_params($conn,
            "UPDATE pesanan SET total_harga = $1 WHERE id_pesanan = $2",
            array($bersih, $id_pesanan)
        );
    }
    return false;
}

// Sinkronisasi otomatis dari Tabel PESANAN ke Tabel PENGIRIMAN
function syncPengirimanDariPesanan($conn, $id_pesanan, $status_pesanan, $id_kurir) {
    $cek = pg_query_params($conn,
        "SELECT id_pengiriman, waktu_keberangkatan FROM pengiriman WHERE id_pesanan = $1",
        array($id_pesanan)
    );
    $existing = pg_fetch_assoc($cek);

    if ($status_pesanan === 'Batal') {
        if ($existing) {
            return @pg_query_params($conn,
                "DELETE FROM pengiriman WHERE id_pengiriman = $1",
                array($existing['id_pengiriman'])
            );
        }
        return true;
    }

    $butuh_waktu = false;
    if ($status_pesanan === 'Dikirim') {
        $target_status_kirim = 'Dalam Perjalanan';
        $butuh_waktu = true;
    } elseif ($status_pesanan === 'Selesai') {
        $target_status_kirim = 'Tersampaikan';
        $butuh_waktu = true;
    } else {
        $target_status_kirim = 'Menunggu';
    }

    $waktu_sekarang = date('Y-m-d H:i:s');

    if ($id_kurir !== '') {
        if ($existing) {
            if ($butuh_waktu && empty($existing['waktu_keberangkatan'])) {
                return @pg_query_params($conn,
                    "UPDATE pengiriman
                     SET id_staff = $1, status_pengiriman = $2, waktu_keberangkatan = $3
                     WHERE id_pengiriman = $4",
                    array($id_kurir, $target_status_kirim, $waktu_sekarang, $existing['id_pengiriman'])
                );
            } else {
                return @pg_query_params($conn,
                    "UPDATE pengiriman
                     SET id_staff = $1, status_pengiriman = $2
                     WHERE id_pengiriman = $3",
                    array($id_kurir, $target_status_kirim, $existing['id_pengiriman'])
                );
            }
        } else {
            $new_krm_id   = generateNextKrmId($conn);
            $waktu_insert = $butuh_waktu ? $waktu_sekarang : null;
            return @pg_query_params($conn,
                "INSERT INTO pengiriman (id_pengiriman, waktu_keberangkatan, status_pengiriman, id_pesanan, id_staff)
                 VALUES ($1, $2, $3, $4, $5)",
                array($new_krm_id, $waktu_insert, $target_status_kirim, $id_pesanan, $id_kurir)
            );
        }
    } else {
        if ($existing && empty($existing['waktu_keberangkatan'])) {
            return @pg_query_params($conn,
                "DELETE FROM pengiriman WHERE id_pengiriman = $1",
                array($existing['id_pengiriman'])
            );
        }
        return true;
    }
}

/* =========================================================
   BAGIAN 1: PROSES CRUD (CREATE, UPDATE, DELETE)
   ========================================================= */

// MEMBER: Create
if (isset($_POST['add_member'])) {
    $id_pelanggan   = strtoupper(trim($_POST['id_pelanggan']));
    $nama_pelanggan = trim($_POST['nama_pelanggan']);
    $no_telepon     = trim($_POST['no_telepon']);
    $alamat         = trim($_POST['alamat']);
    $kode_member    = strtoupper(trim($_POST['kode_member']));
    $persen_diskon  = $_POST['persen_diskon'] ?? 5;

    if ($id_pelanggan !== '' && strlen($id_pelanggan) <= 6 && $nama_pelanggan !== ''
        && $no_telepon !== '' && $alamat !== '' && $kode_member !== '' && strlen($kode_member) <= 8
        && is_numeric($persen_diskon) && $persen_diskon >= 0 && $persen_diskon <= 100) {

        $cek_umum = pg_query_params($conn, "SELECT 1 FROM pelanggan_umum WHERE id_pelanggan = $1", array($id_pelanggan));
        $cek_plg  = pg_query_params($conn, "SELECT 1 FROM pelanggan WHERE id_pelanggan = $1", array($id_pelanggan));
        $cek_kode = pg_query_params($conn, "SELECT 1 FROM member WHERE kode_member = $1", array($kode_member));
        
        if ($cek_umum && pg_num_rows($cek_umum) > 0) {
            $message .= notif("ID $id_pelanggan sudah terdaftar sebagai Pelanggan Umum. Gunakan menu Upgrade Pelanggan Umum ke Member di bawah agar data tidak ganda.", false);
        } elseif ($cek_plg && pg_num_rows($cek_plg) > 0) {
            $message .= notif("ID Pelanggan $id_pelanggan sudah terdaftar. Gunakan ID baru lainnya.", false);
        } elseif ($cek_kode && pg_num_rows($cek_kode) > 0) {
            $message .= notif("Kode Member $kode_member sudah dipakai member lain. Gunakan kode lain.", false);
        } else {
            pg_query($conn, "BEGIN");
            $r1 = @pg_query_params($conn,
                "INSERT INTO pelanggan (id_pelanggan, nama_pelanggan, no_telepon, alamat, status_member)
                 VALUES ($1, $2, $3, $4, 'Member')",
                array($id_pelanggan, $nama_pelanggan, $no_telepon, $alamat)
            );
            $r2 = @pg_query_params($conn,
                "INSERT INTO member (id_pelanggan, kode_member, tanggal_daftar, poin_loyalitas, persen_diskon)
                 VALUES ($1, $2, CURRENT_DATE, 0, $3)",
                array($id_pelanggan, $kode_member, $persen_diskon)
            );

            if ($r1 && $r2) {
                pg_query($conn, "COMMIT");
                $message .= notif("Member baru $nama_pelanggan ($id_pelanggan) berhasil didaftarkan.");
            } else {
                $err = pg_last_error($conn);
                pg_query($conn, "ROLLBACK");
                $message .= notif("Gagal mendaftarkan member: " . $err, false);
            }
        }
    } else {
        $message .= notif("Pastikan seluruh kolom terisi dengan format yang valid.", false);
    }
}

// MEMBER: Upgrade dari Pelanggan Umum
if (isset($_POST['upgrade_member'])) {
    $id_pelanggan  = strtoupper(trim($_POST['id_pelanggan_upgrade'] ?? ''));
    $kode_member   = strtoupper(trim($_POST['kode_member_upgrade'] ?? ''));
    $persen_diskon = $_POST['persen_diskon_upgrade'] ?? 5;

    if ($id_pelanggan !== '' && $kode_member !== '' && strlen($kode_member) <= 8
        && is_numeric($persen_diskon) && $persen_diskon >= 0 && $persen_diskon <= 100) {

        $cek_umum = pg_query_params($conn, "SELECT 1 FROM pelanggan_umum WHERE id_pelanggan = $1", array($id_pelanggan));
        $cek_kode = pg_query_params($conn, "SELECT 1 FROM member WHERE kode_member = $1", array($kode_member));
        if (!$cek_umum || pg_num_rows($cek_umum) === 0) {
            $message .= notif("Pelanggan $id_pelanggan tidak ditemukan di daftar Pelanggan Umum.", false);
        } elseif ($cek_kode && pg_num_rows($cek_kode) > 0) {
            $message .= notif("Kode Member $kode_member sudah dipakai member lain. Gunakan kode lain.", false);
        } else {
            pg_query($conn, "BEGIN");
            $del_umum = @pg_query_params($conn, "DELETE FROM pelanggan_umum WHERE id_pelanggan = $1", array($id_pelanggan));
            $upd_plg  = @pg_query_params($conn, "UPDATE pelanggan SET status_member = 'Member' WHERE id_pelanggan = $1", array($id_pelanggan));
            $ins_mbr  = @pg_query_params($conn,
                "INSERT INTO member (id_pelanggan, kode_member, tanggal_daftar, poin_loyalitas, persen_diskon)
                 VALUES ($1, $2, CURRENT_DATE, 0, $3)",
                array($id_pelanggan, $kode_member, $persen_diskon)
            );

            if ($del_umum && $upd_plg && $ins_mbr) {
                pg_query($conn, "COMMIT");
                $message .= notif("Pelanggan Umum $id_pelanggan berhasil di-upgrade menjadi Member ($kode_member).");
            } else {
                $err = pg_last_error($conn);
                pg_query($conn, "ROLLBACK");
                $message .= notif("Gagal meng-upgrade pelanggan ke member: " . $err, false);
            }
        }
    } else {
        $message .= notif("Data upgrade member tidak valid.", false);
    }
}

// MEMBER: Downgrade ke Pelanggan Umum (Cabut Status Member)
if (isset($_GET['downgrade_member'])) {
    $id_pelanggan = $_GET['downgrade_member'];
    pg_query($conn, "BEGIN");
    $del_mbr  = @pg_query_params($conn, "DELETE FROM member WHERE id_pelanggan = $1", array($id_pelanggan));
    $upd_plg  = @pg_query_params($conn, "UPDATE pelanggan SET status_member = 'Non_Member' WHERE id_pelanggan = $1", array($id_pelanggan));
    $ins_umum = @pg_query_params($conn, "INSERT INTO pelanggan_umum (id_pelanggan, sumber_informasi) VALUES ($1, 'Eks-Member') ON CONFLICT DO NOTHING", array($id_pelanggan));

    if ($del_mbr && $upd_plg && $ins_umum) {
        pg_query($conn, "COMMIT");
        $message .= notif("Status member $id_pelanggan berhasil dicabut (dialihkan ke Pelanggan Umum).");
    } else {
        $err = pg_last_error($conn);
        pg_query($conn, "ROLLBACK");
        $message .= notif("Gagal mencabut status member: " . $err, false);
    }
}

// MEMBER: Update
if (isset($_POST['update_member'])) {
    $id_pelanggan   = trim($_POST['id_pelanggan']);
    $nama_pelanggan = trim($_POST['nama_pelanggan']);
    $no_telepon     = trim($_POST['no_telepon']);
    $alamat         = trim($_POST['alamat']);
    $poin_loyalitas = $_POST['poin_loyalitas'];
    $persen_diskon  = $_POST['persen_diskon'];

    if ($id_pelanggan !== '' && $nama_pelanggan !== '' && $no_telepon !== '' && $alamat !== ''
        && ctype_digit($poin_loyalitas) && $poin_loyalitas >= 0
        && is_numeric($persen_diskon) && $persen_diskon >= 0 && $persen_diskon <= 100) {

        pg_query($conn, "BEGIN");
        $r1 = @pg_query_params($conn,
            "UPDATE pelanggan SET nama_pelanggan = $1, no_telepon = $2, alamat = $3 WHERE id_pelanggan = $4",
            array($nama_pelanggan, $no_telepon, $alamat, $id_pelanggan)
        );
        $r2 = @pg_query_params($conn,
            "UPDATE member SET poin_loyalitas = $1, persen_diskon = $2 WHERE id_pelanggan = $3",
            array($poin_loyalitas, $persen_diskon, $id_pelanggan)
        );

        if ($r1 && $r2) {
            $aktif_res = pg_query_params($conn,
                "SELECT id_pesanan FROM pesanan
                 WHERE id_pelanggan = $1 AND status_pesanan IN ('Pending', 'Diproses')",
                array($id_pelanggan)
            );
            $jml_recalc = 0;
            if ($aktif_res) {
                while ($ap = pg_fetch_assoc($aktif_res)) {
                    syncTotalHarga($conn, $ap['id_pesanan']);
                    $jml_recalc++;
                }
            }
            pg_query($conn, "COMMIT");
            $info_recalc = ($jml_recalc > 0) ? " ($jml_recalc pesanan aktif otomatis dihitung ulang)" : "";
            $message .= notif("Profil & data keanggotaan $id_pelanggan berhasil diperbarui$info_recalc!");
        } else {
            pg_query($conn, "ROLLBACK");
            $message .= notif("Gagal memperbarui member (pastikan No Telepon tidak duplikat): " . pg_last_error($conn), false);
        }
    } else {
        $message .= notif("Input update member tidak valid (poin >= 0 dan diskon 0-100%).", false);
    }
}

// MEMBER: Delete
if (isset($_GET['delete_pelanggan'])) {
    $id_pelanggan = $_GET['delete_pelanggan'];
    pg_query($conn, "BEGIN");
    $r_member = @pg_query_params($conn, "DELETE FROM member WHERE id_pelanggan = $1", array($id_pelanggan));
    $r_pelanggan = @pg_query_params($conn, "DELETE FROM pelanggan WHERE id_pelanggan = $1", array($id_pelanggan));

    if ($r_member && $r_pelanggan) {
        pg_query($conn, "COMMIT");
        $message .= notif("Data member $id_pelanggan berhasil dihapus.");
    } else {
        $err = pg_last_error($conn);
        pg_query($conn, "ROLLBACK");
        $message .= notif("Gagal menghapus member (sudah memiliki riwayat pesanan): " . $err, false);
    }
}

// MENU: Create
if (isset($_POST['add_menu'])) {
    $id_menu   = strtoupper(trim($_POST['id_menu']));
    $nama_menu = trim($_POST['nama_menu']);
    $kategori  = $_POST['kategori'];
    $harga     = $_POST['harga'];

    if ($id_menu !== '' && strlen($id_menu) <= 5 && $nama_menu !== ''
        && in_array($kategori, $allowed_kategori, true) && is_numeric($harga) && $harga > 0) {
        $r = @pg_query_params($conn,
            "INSERT INTO menu (id_menu, nama_menu, kategori, harga) VALUES ($1, $2, $3, $4)",
            array($id_menu, $nama_menu, $kategori, $harga)
        );
        $message .= $r ? notif("Menu $id_menu ($nama_menu) berhasil ditambahkan!")
                       : notif("Gagal menambahkan menu: " . pg_last_error($conn), false);
    } else {
        $message .= notif("Input menu tidak valid. ID maksimal 5 karakter dan harga harus > 0.", false);
    }
}

// MENU: Update
if (isset($_POST['update_menu'])) {
    $id_menu   = trim($_POST['id_menu']);
    $nama_menu = trim($_POST['nama_menu']);
    $kategori  = $_POST['kategori'];
    $harga     = $_POST['harga'];

    if ($id_menu !== '' && $nama_menu !== ''
        && in_array($kategori, $allowed_kategori, true) && is_numeric($harga) && $harga > 0) {
        $r = @pg_query_params($conn,
            "UPDATE menu SET nama_menu = $1, kategori = $2, harga = $3 WHERE id_menu = $4",
            array($nama_menu, $kategori, $harga, $id_menu)
        );
        $message .= $r ? notif("Data menu $id_menu berhasil diperbarui!")
                       : notif("Gagal memperbarui menu: " . pg_last_error($conn), false);
    } else {
        $message .= notif("Input update menu tidak valid.", false);
    }
}

// MENU: Delete
if (isset($_GET['delete_menu'])) {
    $id_menu = $_GET['delete_menu'];
    $r = @pg_query_params($conn, "DELETE FROM menu WHERE id_menu = $1", array($id_menu));
    $message .= $r ? notif("Menu $id_menu berhasil dihapus.")
                   : notif("Gagal menghapus menu (masih dipakai di detail pesanan): " . pg_last_error($conn), false);
}

// PESANAN: Create
if (isset($_POST['add_pesanan'])) {
    $id_pesanan     = strtoupper(trim($_POST['id_pesanan']));
    $id_pelanggan   = $_POST['id_pelanggan'];
    $id_staff       = $_POST['id_staff'];
    $id_kurir       = trim($_POST['id_kurir'] ?? '');
    $tanggal_pesan  = $_POST['tanggal_pesan'];
    $tanggal_kirim  = str_replace('T', ' ', $_POST['tanggal_kirim']);
    $status_pesanan = $_POST['status_pesanan'];
    $catatan        = trim($_POST['catatan_khusus']);
    $catatan_db     = ($catatan === '') ? null : $catatan;
    $id_menu_awal   = $_POST['id_menu_awal'] ?? '';
    $jumlah_awal    = $_POST['jumlah_awal'] ?? '';

    if (in_array($status_pesanan, ['Dikirim', 'Selesai'], true) && $id_kurir === '') {
        $message .= notif("Gagal: Status pesanan '$status_pesanan' wajib memilih Staf Pengantar (Kurir).", false);
    } elseif ($tanggal_pesan !== '' && $tanggal_kirim !== ''
        && strtotime($tanggal_kirim) < strtotime($tanggal_pesan . ' 00:00:00')) {
        $message .= notif("Gagal: Jadwal Kirim tidak boleh lebih awal dari Tanggal Pesan.", false);
    } elseif ($id_pesanan !== '' && strlen($id_pesanan) <= 6 && $id_pelanggan !== '' && $id_staff !== ''
        && $tanggal_pesan !== '' && $tanggal_kirim !== '' && in_array($status_pesanan, $allowed_status, true)
        && $id_menu_awal !== '' && ctype_digit($jumlah_awal) && $jumlah_awal > 0) {

        $res_menu = pg_query_params($conn, "SELECT harga FROM menu WHERE id_menu = $1", array($id_menu_awal));
        $row_menu = pg_fetch_assoc($res_menu);

        if ($row_menu) {
            $harga_satuan = $row_menu['harga'];
            $subtotal     = $jumlah_awal * $harga_satuan;

            pg_query($conn, "BEGIN");
            $r1 = @pg_query_params($conn,
                "INSERT INTO pesanan (id_pesanan, tanggal_pesan, tanggal_kirim, status_pesanan, total_harga, catatan_khusus, id_pelanggan, id_staff)
                 VALUES ($1, $2, $3, $4, 0, $5, $6, $7)",
                array($id_pesanan, $tanggal_pesan, $tanggal_kirim, $status_pesanan, $catatan_db, $id_pelanggan, $id_staff)
            );

            $r2 = false;
            if ($r1) {
                $r2 = @pg_query_params($conn,
                    "INSERT INTO detail_pesanan (id_pesanan, no_item, jumlah, harga_satuan, subtotal, id_menu)
                     VALUES ($1, 1, $2, $3, $4, $5)",
                    array($id_pesanan, $jumlah_awal, $harga_satuan, $subtotal, $id_menu_awal)
                );
            }

            $r3 = ($r1 && $r2) ? syncTotalHarga($conn, $id_pesanan) : false;
            $r4 = ($r1 && $r2 && $r3) ? syncPengirimanDariPesanan($conn, $id_pesanan, $status_pesanan, $id_kurir) : false;

            if ($r1 && $r2 && $r3 && $r4) {
                pg_query($conn, "COMMIT");
                $info_kurir = ($id_kurir !== '') ? " & jadwal pengiriman otomatis dibuat" : "";
                $message .= notif("Pesanan $id_pesanan beserta item menu pertama berhasil ditambahkan$info_kurir!");
            } else {
                pg_query($conn, "ROLLBACK");
                $message .= notif("Gagal menambahkan pesanan: " . pg_last_error($conn), false);
            }
        } else {
            $message .= notif("Menu awal yang dipilih tidak ditemukan.", false);
        }
    } else {
        $message .= notif("Input pesanan tidak valid. Pastikan semua kolom wajib (termasuk menu awal & jumlah porsi > 0) terisi.", false);
    }
}

// PESANAN: Update
if (isset($_POST['update_pesanan'])) {
    $id_pesanan     = trim($_POST['id_pesanan']);
    $id_staff       = $_POST['id_staff'];
    $id_kurir       = trim($_POST['id_kurir'] ?? '');
    $tanggal_kirim  = str_replace('T', ' ', $_POST['tanggal_kirim']);
    $status_pesanan = $_POST['status_pesanan'];
    $catatan        = trim($_POST['catatan_khusus']);
    $catatan_db     = ($catatan === '') ? null : $catatan;

    $cek_tgl = pg_query_params($conn, "SELECT tanggal_pesan FROM pesanan WHERE id_pesanan = $1", array($id_pesanan));
    $row_tgl = pg_fetch_assoc($cek_tgl);

    if (in_array($status_pesanan, ['Dikirim', 'Selesai'], true) && $id_kurir === '') {
        $message .= notif("Gagal update: Status '$status_pesanan' mewajibkan pemilihan Staf Pengantar (Kurir).", false);
    } elseif ($row_tgl && $tanggal_kirim !== ''
        && strtotime($tanggal_kirim) < strtotime($row_tgl['tanggal_pesan'] . ' 00:00:00')) {
        $message .= notif("Gagal update: Jadwal Kirim tidak boleh lebih awal dari Tanggal Pesan (" . $row_tgl['tanggal_pesan'] . ").", false);
    } elseif ($id_pesanan !== '' && $id_staff !== '' && $tanggal_kirim !== '' && in_array($status_pesanan, $allowed_status, true)) {
        pg_query($conn, "BEGIN");
        $r1 = @pg_query_params($conn,
            "UPDATE pesanan
             SET id_staff = $1, tanggal_kirim = $2, status_pesanan = $3, catatan_khusus = $4
             WHERE id_pesanan = $5",
            array($id_staff, $tanggal_kirim, $status_pesanan, $catatan_db, $id_pesanan)
        );

        $r2 = false;
        if ($r1) {
            $r2 = syncPengirimanDariPesanan($conn, $id_pesanan, $status_pesanan, $id_kurir);
        }

        if ($r1 && $r2) {
            pg_query($conn, "COMMIT");
            $message .= notif("Pesanan $id_pesanan & data pengiriman terkait berhasil diperbarui!");
        } else {
            pg_query($conn, "ROLLBACK");
            $message .= notif("Gagal memperbarui pesanan: " . pg_last_error($conn), false);
        }
    } else {
        $message .= notif("Input update pesanan tidak valid.", false);
    }
}

// PESANAN: Delete
if (isset($_GET['delete_pesanan'])) {
    $id_pesanan = $_GET['delete_pesanan'];
    pg_query($conn, "BEGIN");
    $r1 = @pg_query_params($conn, "DELETE FROM pengiriman WHERE id_pesanan = $1", array($id_pesanan));
    $r2 = $r1 ? @pg_query_params($conn, "DELETE FROM pesanan WHERE id_pesanan = $1", array($id_pesanan)) : false;

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        $message .= notif("Pesanan $id_pesanan beserta rincian item dan jadwal pengirimannya berhasil dihapus.");
    } else {
        pg_query($conn, "ROLLBACK");
        $message .= notif("Gagal menghapus pesanan $id_pesanan (pesanan sudah memiliki catatan pembayaran/pemasukan).", false);
    }
}

// DETAIL_PESANAN: Create
if (isset($_POST['add_detail'])) {
    $id_pesanan = $_POST['id_pesanan'];
    $id_menu    = $_POST['id_menu'];
    $jumlah     = $_POST['jumlah'];

    if ($id_pesanan !== '' && $id_menu !== '' && ctype_digit($jumlah) && $jumlah > 0) {
        $res_menu = pg_query_params($conn, "SELECT harga FROM menu WHERE id_menu = $1", array($id_menu));
        $row_menu = pg_fetch_assoc($res_menu);

        if ($row_menu) {
            $res_no = pg_query_params($conn,
                "SELECT COALESCE(MAX(no_item), 0) + 1 AS next_no FROM detail_pesanan WHERE id_pesanan = $1",
                array($id_pesanan)
            );
            $no_item      = pg_fetch_assoc($res_no)['next_no'];
            $harga_satuan = $row_menu['harga'];
            $subtotal     = $jumlah * $harga_satuan;

            $r = @pg_query_params($conn,
                "INSERT INTO detail_pesanan (id_pesanan, no_item, jumlah, harga_satuan, subtotal, id_menu)
                 VALUES ($1, $2, $3, $4, $5, $6)",
                array($id_pesanan, $no_item, $jumlah, $harga_satuan, $subtotal, $id_menu)
            );
            if ($r) {
                syncTotalHarga($conn, $id_pesanan);
                $message .= notif("Item #$no_item pada pesanan $id_pesanan berhasil ditambahkan!");
            } else {
                $message .= notif("Gagal menambahkan item pesanan: " . pg_last_error($conn), false);
            }
        } else {
            $message .= notif("Gagal menambahkan item: Menu yang dipilih tidak ditemukan.", false);
        }
    } else {
        $message .= notif("Input item pesanan tidak valid. Pastikan pesanan, menu, dan jumlah porsi > 0 terisi.", false);
    }
}

// DETAIL_PESANAN: Update
if (isset($_POST['update_detail'])) {
    $id_pesanan = $_POST['id_pesanan'];
    $no_item    = $_POST['no_item'];
    $jumlah     = $_POST['jumlah'];

    if ($id_pesanan !== '' && ctype_digit($no_item) && ctype_digit($jumlah) && $jumlah > 0) {
        $res_det = pg_query_params($conn,
            "SELECT harga_satuan FROM detail_pesanan WHERE id_pesanan = $1 AND no_item = $2",
            array($id_pesanan, $no_item)
        );
        $row_det = pg_fetch_assoc($res_det);

        if ($row_det) {
            $subtotal = $jumlah * $row_det['harga_satuan'];
            $r = @pg_query_params($conn,
                "UPDATE detail_pesanan SET jumlah = $1, subtotal = $2 WHERE id_pesanan = $3 AND no_item = $4",
                array($jumlah, $subtotal, $id_pesanan, $no_item)
            );
            if ($r) {
                syncTotalHarga($conn, $id_pesanan);
                $message .= notif("Item #$no_item pada pesanan $id_pesanan berhasil diperbarui!");
            } else {
                $message .= notif("Gagal memperbarui item: " . pg_last_error($conn), false);
            }
        } else {
            $message .= notif("Gagal memperbarui item: Data item tidak ditemukan.", false);
        }
    } else {
        $message .= notif("Jumlah porsi harus lebih dari 0.", false);
    }
}

// DETAIL_PESANAN: Delete
if (isset($_GET['del_det_psn']) && isset($_GET['del_det_item'])) {
    $id_pesanan = $_GET['del_det_psn'];
    $no_item    = $_GET['del_det_item'];

    if (ctype_digit($no_item)) {
        $cek_jml = pg_query_params($conn,
            "SELECT COUNT(*) AS cnt FROM detail_pesanan WHERE id_pesanan = $1",
            array($id_pesanan)
        );
        $row_jml = pg_fetch_assoc($cek_jml);

        if ($row_jml && (int)$row_jml['cnt'] <= 1) {
            $message .= notif("Gagal menghapus item: Setiap pesanan wajib memiliki minimal 1 menu. Hapus pesanan $id_pesanan di tabel Pesanan Katering jika ingin membatalkan pesanan.", false);
        } else {
            $r = @pg_query_params($conn,
                "DELETE FROM detail_pesanan WHERE id_pesanan = $1 AND no_item = $2",
                array($id_pesanan, $no_item)
            );
            if ($r) {
                syncTotalHarga($conn, $id_pesanan);
                $message .= notif("Item #$no_item dari pesanan $id_pesanan berhasil dihapus.");
            } else {
                $message .= notif("Gagal menghapus item: " . pg_last_error($conn), false);
            }
        }
    }
}

// PENGIRIMAN: Create
if (isset($_POST['add_pengiriman'])) {
    $id_pengiriman = strtoupper(trim($_POST['id_pengiriman']));
    $id_pesanan    = $_POST['id_pesanan'];
    $id_staff      = $_POST['id_staff'];
    $waktu_raw     = trim($_POST['waktu_keberangkatan'] ?? '');
    $status_kirim  = $_POST['status_pengiriman'];

    if ($waktu_raw === '' && in_array($status_kirim, ['Dalam Perjalanan', 'Tersampaikan'], true)) {
        $waktu_db = date('Y-m-d H:i:s');
    } else {
        $waktu_db = ($waktu_raw === '') ? null : str_replace('T', ' ', $waktu_raw);
    }

    if ($id_pengiriman !== '' && strlen($id_pengiriman) <= 6 && $id_pesanan !== ''
        && $id_staff !== '' && in_array($status_kirim, $allowed_status_kirim, true)) {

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
            $message .= notif("Jadwal pengiriman $id_pengiriman untuk pesanan $id_pesanan berhasil ditambahkan!");
        } else {
            pg_query($conn, "ROLLBACK");
            $message .= notif("Gagal menambahkan pengiriman: " . pg_last_error($conn), false);
        }
    } else {
        $message .= notif("Input pengiriman tidak valid. ID Pengiriman maksimal 6 karakter.", false);
    }
}

// PENGIRIMAN: Update
if (isset($_POST['update_pengiriman'])) {
    $id_pengiriman = $_POST['id_pengiriman'];
    $id_pesanan    = $_POST['id_pesanan'];
    $id_staff      = $_POST['id_staff'];
    $waktu_raw     = trim($_POST['waktu_keberangkatan'] ?? '');
    $status_kirim  = $_POST['status_pengiriman'];

    if ($waktu_raw === '' && in_array($status_kirim, ['Dalam Perjalanan', 'Tersampaikan'], true)) {
        $waktu_db = date('Y-m-d H:i:s');
    } else {
        $waktu_db = ($waktu_raw === '') ? null : str_replace('T', ' ', $waktu_raw);
    }

    if ($id_pengiriman !== '' && $id_staff !== '' && in_array($status_kirim, $allowed_status_kirim, true)) {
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
                $r2 = @pg_query_params($conn, "UPDATE pesanan SET status_pesanan = 'Diproses' WHERE id_pesanan = $1 AND status_pesanan IN ('Dikirim', 'Selesai')", array($id_pesanan));
            }
        }

        if ($r1 && $r2) {
            pg_query($conn, "COMMIT");
            $message .= notif("Data pengiriman $id_pengiriman & status pesanan terkait berhasil diperbarui!");
        } else {
            pg_query($conn, "ROLLBACK");
            $message .= notif("Gagal memperbarui pengiriman: " . pg_last_error($conn), false);
        }
    } else {
        $message .= notif("Input update pengiriman tidak valid.", false);
    }
}

// PENGIRIMAN: Delete
if (isset($_GET['delete_pengiriman'])) {
    $id_pengiriman = $_GET['delete_pengiriman'];
    pg_query($conn, "BEGIN");
    $cek_psn = pg_query_params($conn, "SELECT id_pesanan FROM pengiriman WHERE id_pengiriman = $1", array($id_pengiriman));
    $row_psn = pg_fetch_assoc($cek_psn);

    $r1 = @pg_query_params($conn, "DELETE FROM pengiriman WHERE id_pengiriman = $1", array($id_pengiriman));
    $r2 = true;
    if ($r1 && $row_psn) {
        $r2 = @pg_query_params($conn,
            "UPDATE pesanan SET status_pesanan = 'Diproses'
             WHERE id_pesanan = $1 AND status_pesanan IN ('Dikirim', 'Selesai')",
            array($row_psn['id_pesanan'])
        );
    }

    if ($r1 && $r2) {
        pg_query($conn, "COMMIT");
        $message .= notif("Data pengiriman $id_pengiriman berhasil dihapus & status pesanan disesuaikan.");
    } else {
        pg_query($conn, "ROLLBACK");
        $message .= notif("Gagal menghapus pengiriman: " . pg_last_error($conn), false);
    }
}

// Pola Post-Redirect-Get (PRG) agar notifikasi tampil & aman saat di-refresh (F5)
if ($message !== '') {
    $_SESSION['flash_msg'] = $message;
    header("Location: index.php");
    exit;
}

/* =========================================================
   BAGIAN 2: AMBIL DATA UNTUK FORM EDIT & DROPDOWN
   ========================================================= */
$edit_member = null;
if (isset($_GET['edit_member'])) {
    $res = pg_query_params($conn,
        "SELECT p.id_pelanggan, p.nama_pelanggan, p.no_telepon, p.alamat,
                m.kode_member, m.poin_loyalitas, m.persen_diskon
         FROM pelanggan p
         JOIN member m ON p.id_pelanggan = m.id_pelanggan
         WHERE p.id_pelanggan = $1",
        array($_GET['edit_member'])
    );
    $edit_member = pg_fetch_assoc($res);
}

$edit_menu = null;
if (isset($_GET['edit_menu'])) {
    $res = pg_query_params($conn, "SELECT * FROM menu WHERE id_menu = $1", array($_GET['edit_menu']));
    $edit_menu = pg_fetch_assoc($res);
}

$edit_pesanan = null;
if (isset($_GET['edit_pesanan'])) {
    $res = pg_query_params($conn,
        "SELECT psn.*, plg.nama_pelanggan, krm.id_staff AS id_kurir
         FROM pesanan psn
         JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
         LEFT JOIN pengiriman krm ON psn.id_pesanan = krm.id_pesanan
         WHERE psn.id_pesanan = $1",
        array($_GET['edit_pesanan'])
    );
    $edit_pesanan = pg_fetch_assoc($res);
}

$edit_detail = null;
if (isset($_GET['edit_det_psn']) && isset($_GET['edit_det_item']) && ctype_digit($_GET['edit_det_item'])) {
    $res = pg_query_params($conn,
        "SELECT dp.*, mn.nama_menu
         FROM detail_pesanan dp
         JOIN menu mn ON dp.id_menu = mn.id_menu
         WHERE dp.id_pesanan = $1 AND dp.no_item = $2",
        array($_GET['edit_det_psn'], $_GET['edit_det_item'])
    );
    $edit_detail = pg_fetch_assoc($res);
}

$edit_pengiriman = null;
if (isset($_GET['edit_pengiriman'])) {
    $res = pg_query_params($conn,
        "SELECT krm.*, plg.nama_pelanggan
         FROM pengiriman krm
         JOIN pesanan psn ON krm.id_pesanan = psn.id_pesanan
         JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
         WHERE krm.id_pengiriman = $1",
        array($_GET['edit_pengiriman'])
    );
    $edit_pengiriman = pg_fetch_assoc($res);
}

// Ringkasan angka operasional untuk kartu atas
$stat_res = pg_query($conn,
    "SELECT
        (SELECT COUNT(*) FROM member) AS jml_member,
        (SELECT COUNT(*) FROM menu) AS jml_menu,
        (SELECT COUNT(*) FROM pesanan WHERE status_pesanan IN ('Pending', 'Diproses', 'Dikirim')) AS psn_aktif,
        (SELECT COUNT(*) FROM pengiriman WHERE status_pengiriman = 'Tersampaikan') AS krm_selesai"
);
$stats = $stat_res ? pg_fetch_assoc($stat_res) : ['jml_member' => 0, 'jml_menu' => 0, 'psn_aktif' => 0, 'krm_selesai' => 0];

$pelanggan_options = [];
$res_plg = pg_query($conn, "SELECT id_pelanggan, nama_pelanggan, status_member FROM pelanggan ORDER BY id_pelanggan ASC");
if ($res_plg) {
    while ($r = pg_fetch_assoc($res_plg)) $pelanggan_options[] = $r;
}

$staff_options = [];
$res_stf = pg_query($conn, "SELECT id_staff, nama_staff, peran FROM staff ORDER BY id_staff ASC");
if ($res_stf) {
    while ($r = pg_fetch_assoc($res_stf)) $staff_options[] = $r;
}

$kurir_options = [];
$res_kurir = pg_query($conn, "SELECT id_staff, nama_staff FROM staff WHERE peran = 'Pegawai' ORDER BY id_staff ASC");
if ($res_kurir) {
    while ($r = pg_fetch_assoc($res_kurir)) $kurir_options[] = $r;
}

$menu_options = [];
$res_mn_opt = pg_query($conn, "SELECT id_menu, nama_menu, harga FROM menu ORDER BY id_menu ASC");
if ($res_mn_opt) {
    while ($r = pg_fetch_assoc($res_mn_opt)) $menu_options[] = $r;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Manajemen Pemesanan – Dapur Sugu</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="topbar">
    <div class="topbar-inner">
        <div class="brand-center">
            <div class="logo-frame">
                <img src="logo dapur sugu.jpg" alt="Logo Dapur Sugu">
            </div>
            <div class="brand-title">
                <h1>Dashboard Manajemen Pemesanan – Dapur Sugu</h1>
                <p>Paralel 5 - Kelompok 11 &bull; Basis Data KOM2206</p>
            </div>
        </div>
    </div>
</header>

<nav class="subnav">
    <div class="subnav-inner">
        <a href="#sec-member">Keanggotaan Member</a>
        <a href="#sec-menu">Katalog Menu</a>
        <a href="#sec-pesanan">Pesanan Katering</a>
        <a href="#sec-detail">Rincian Item</a>
        <a href="#sec-pengiriman">Pengiriman & Kurir</a>
    </div>
</nav>

<main class="container">

    <?php if (!empty($flash_msg)) echo $flash_msg; ?>

    <!-- Ringkasan Operasional -->
    <section class="kpi-grid">
        <div class="kpi-card accent-green">
            <div class="kpi-label">Member Terdaftar</div>
            <div class="kpi-value"><?= htmlspecialchars($stats['jml_member']) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Varian Menu Katering</div>
            <div class="kpi-value"><?= htmlspecialchars($stats['jml_menu']) ?></div>
        </div>
        <div class="kpi-card accent-red">
            <div class="kpi-label">Pesanan Berjalan</div>
            <div class="kpi-value"><?= htmlspecialchars($stats['psn_aktif']) ?></div>
        </div>
        <div class="kpi-card accent-green">
            <div class="kpi-label">Pengiriman Tersampaikan</div>
            <div class="kpi-value"><?= htmlspecialchars($stats['krm_selesai']) ?></div>
        </div>
    </section>

    <!-- ==================== TABEL MEMBER ==================== -->
    <section class="module-card" id="sec-member">
        <div class="module-header">
            <h2>Data Keanggotaan Member</h2>
        </div>
        <div class="table-wrap">
            <?php
            $member_result = pg_query($conn,
                "SELECT p.id_pelanggan, p.nama_pelanggan, p.no_telepon, p.alamat,
                        m.kode_member, m.tanggal_daftar, m.poin_loyalitas, m.persen_diskon
                 FROM pelanggan p
                 JOIN member m ON p.id_pelanggan = m.id_pelanggan
                 ORDER BY p.id_pelanggan ASC"
            );
            ?>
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
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($member_result): while ($row = pg_fetch_assoc($member_result)):
                    $idpl = htmlspecialchars($row['id_pelanggan']);
                ?>
                    <tr>
                        <td class="mono"><?= $idpl ?></td>
                        <td class="mono"><?= htmlspecialchars($row['kode_member']) ?></td>
                        <td><strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong></td>
                        <td><?= htmlspecialchars($row['no_telepon']) ?></td>
                        <td><?= htmlspecialchars($row['alamat']) ?></td>
                        <td><?= htmlspecialchars($row['tanggal_daftar']) ?></td>
                        <td class="num"><?= htmlspecialchars($row['poin_loyalitas']) ?></td>
                        <td class="num"><span class="badge badge-green"><?= htmlspecialchars($row['persen_diskon']) ?>%</span></td>
                        <td class="action-links">
                            <a class="btn-link btn-edit" href="?edit_member=<?= urlencode($row['id_pelanggan']) ?>#panel-edit">Edit</a>
                            <a href="?downgrade_member=<?= urlencode($row['id_pelanggan']) ?>"
                               onclick="return confirm('Cabut status member <?= htmlspecialchars($row['id_pelanggan']) ?> dan alihkan ke Pelanggan Umum? Riwayat pesanan tetap aman.')"
                               style="padding: 4px 10px; border-radius: 12px; border: 1px solid #d97706; color: #b45309; background: #fffbeb; text-decoration: none; font-size: 0.78rem; font-weight: 600;">
                               Cabut
                            </a>
                            <a class="btn-link btn-del" href="?delete_pelanggan=<?= urlencode($row['id_pelanggan']) ?>" onclick="return confirm('Yakin ingin menghapus member <?= $idpl ?>?');">Hapus</a>
                        </td>
                    </tr>
                <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>

        <details class="form-accordion">
            <summary class="accordion-trigger">
                <span>+ Daftarkan Member Baru</span>
                <span class="accordion-hint">Klik untuk isi form</span>
            </summary>
            <div class="accordion-body">
                <form method="POST" action="" class="form-grid">
                    <div class="field">
                        <label>ID Pelanggan (maks. 6)</label>
                        <input type="text" name="id_pelanggan" placeholder="PLG011" maxlength="6" required>
                    </div>
                    <div class="field">
                        <label>Kode Member (maks. 8)</label>
                        <input type="text" name="kode_member" placeholder="MBR00006" maxlength="8" required>
                    </div>
                    <div class="field">
                        <label>Nama Lengkap</label>
                        <input type="text" name="nama_pelanggan" placeholder="Nama pelanggan" required>
                    </div>
                    <div class="field">
                        <label>No Telepon</label>
                        <input type="text" name="no_telepon" placeholder="0812xxxxxxxx" maxlength="15" required>
                    </div>
                    <div class="field">
                        <label>Alamat Lengkap</label>
                        <input type="text" name="alamat" placeholder="Jl. Raya Dramaga..." required>
                    </div>
                    <div class="field">
                        <label>Diskon (%)</label>
                        <input type="number" name="persen_diskon" min="0" max="100" step="0.5" value="5" required>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="add_member" class="btn-primary">Simpan Member</button>
                    </div>
                </form>
            </div>
        </details>

        <?php
$q_pelanggan_umum = pg_query($conn, "
    SELECT p.id_pelanggan, p.nama_pelanggan, p.no_telepon
    FROM pelanggan p
    INNER JOIN pelanggan_umum pu ON p.id_pelanggan = pu.id_pelanggan
    ORDER BY p.id_pelanggan ASC
");
?>

<details class="form-accordion" style="margin-top: 12px;">
    <summary class="accordion-trigger">
        <span>&#8593; Upgrade Pelanggan Umum ke Member</span>
        <span class="accordion-hint">Klik untuk pilih pelanggan umum</span>
    </summary>
    <div class="accordion-body">
        <?php if ($q_pelanggan_umum && pg_num_rows($q_pelanggan_umum) > 0): ?>
            <form method="POST" action="" class="form-grid">
                <div class="field">
                    <label>Pilih Pelanggan Umum</label>
                    <select name="id_pelanggan_upgrade" required>
                        <option value="">-- Pilih Pelanggan --</option>
                        <?php while ($u = pg_fetch_assoc($q_pelanggan_umum)): ?>
                            <option value="<?= htmlspecialchars($u['id_pelanggan']) ?>">
                                <?= htmlspecialchars($u['id_pelanggan'] . ' - ' . $u['nama_pelanggan'] . ' (' . $u['no_telepon'] . ')') ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Kode Member Baru (maks. 8)</label>
                    <input type="text" name="kode_member_upgrade" placeholder="MBR00006" maxlength="8" required>
                </div>
                <div class="field">
                    <label>Persen Diskon (%)</label>
                    <input type="number" name="persen_diskon_upgrade" value="5" min="0" max="100" step="0.5" required>
                </div>
                <div class="field" style="display: flex; align-items: flex-end;">
                    <button type="submit" name="upgrade_member" class="btn btn-primary">Upgrade ke Member</button>
                </div>
            </form>
        <?php else: ?>
            <p style="margin: 0; color: #555;">Saat ini seluruh data Pelanggan Umum sudah berstatus Member.</p>
        <?php endif; ?>
    </div>
</details>

        <?php if ($edit_member): ?>
        <div class="form-panel edit-mode" id="panel-edit">
            <h3>Edit Profil & Keanggotaan — <?= htmlspecialchars($edit_member['id_pelanggan']) ?> (<?= htmlspecialchars($edit_member['kode_member']) ?>)</h3>
            <form method="POST" action="" class="form-grid">
                <input type="hidden" name="id_pelanggan" value="<?= htmlspecialchars($edit_member['id_pelanggan']) ?>">
                <div class="field">
                    <label>Nama Lengkap</label>
                    <input type="text" name="nama_pelanggan" value="<?= htmlspecialchars($edit_member['nama_pelanggan']) ?>" required>
                </div>
                <div class="field">
                    <label>No Telepon</label>
                    <input type="text" name="no_telepon" value="<?= htmlspecialchars($edit_member['no_telepon']) ?>" maxlength="15" required>
                </div>
                <div class="field">
                    <label>Alamat Lengkap</label>
                    <input type="text" name="alamat" value="<?= htmlspecialchars($edit_member['alamat']) ?>" required>
                </div>
                <div class="field">
                    <label>Poin Loyalitas</label>
                    <input type="number" name="poin_loyalitas" value="<?= htmlspecialchars($edit_member['poin_loyalitas']) ?>" min="0" required>
                </div>
                <div class="field">
                    <label>Persen Diskon (%)</label>
                    <input type="number" name="persen_diskon" value="<?= htmlspecialchars($edit_member['persen_diskon']) ?>" min="0" max="100" step="0.5" required>
                </div>
                <div class="form-actions">
                    <button type="submit" name="update_member" class="btn-primary">Update Member</button>
                    <a href="index.php#sec-member" class="btn-cancel">Batal</a>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </section>


    <!-- ==================== TABEL MENU ==================== -->
    <section class="module-card" id="sec-menu">
        <div class="module-header">
            <h2>Data Katalog Menu</h2>
        </div>
        <div class="table-wrap">
            <?php $menu_result = pg_query($conn, "SELECT * FROM menu ORDER BY id_menu ASC"); ?>
            <table>
                <thead>
                    <tr>
                        <th>ID Menu</th>
                        <th>Nama Menu</th>
                        <th>Kategori</th>
                        <th class="num">Harga Satuan (Rp)</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($menu_result): while ($row = pg_fetch_assoc($menu_result)):
                    $idm = htmlspecialchars($row['id_menu']);
                ?>
                    <tr>
                        <td class="mono"><?= $idm ?></td>
                        <td><strong><?= htmlspecialchars($row['nama_menu']) ?></strong></td>
                        <td><span class="badge badge-gray"><?= htmlspecialchars($row['kategori']) ?></span></td>
                        <td class="num"><?= number_format($row['harga'], 2, ',', '.') ?></td>
                        <td class="action-links">
                            <a class="btn-link btn-edit" href="?edit_menu=<?= urlencode($row['id_menu']) ?>#panel-edit">Edit</a>
                            <a class="btn-link btn-del" href="?delete_menu=<?= urlencode($row['id_menu']) ?>" onclick="return confirm('Yakin ingin menghapus menu <?= $idm ?>?');">Hapus</a>
                        </td>
                    </tr>
                <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>

        <details class="form-accordion">
            <summary class="accordion-trigger">
                <span>+ Tambah Menu Baru</span>
                <span class="accordion-hint">Klik untuk isi form</span>
            </summary>
            <div class="accordion-body">
                <form method="POST" action="" class="form-grid">
                    <div class="field">
                        <label>ID Menu (maks. 5)</label>
                        <input type="text" name="id_menu" placeholder="MN007" maxlength="5" required>
                    </div>
                    <div class="field">
                        <label>Nama Menu</label>
                        <input type="text" name="nama_menu" placeholder="Nasi Box Ayam Geprek" required>
                    </div>
                    <div class="field">
                        <label>Kategori</label>
                        <select name="kategori" required>
                            <?php foreach ($allowed_kategori as $kat): ?>
                                <option value="<?= $kat ?>"><?= $kat ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Harga Satuan (Rp)</label>
                        <input type="number" name="harga" placeholder="25000" min="1" step="100" required>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="add_menu" class="btn-primary">Simpan Menu</button>
                    </div>
                </form>
            </div>
        </details>

        <?php if ($edit_menu): ?>
        <div class="form-panel edit-mode" id="panel-edit">
            <h3>Edit Data Menu — <?= htmlspecialchars($edit_menu['id_menu']) ?></h3>
            <form method="POST" action="" class="form-grid">
                <input type="hidden" name="id_menu" value="<?= htmlspecialchars($edit_menu['id_menu']) ?>">
                <div class="field">
                    <label>Nama Menu</label>
                    <input type="text" name="nama_menu" value="<?= htmlspecialchars($edit_menu['nama_menu']) ?>" required>
                </div>
                <div class="field">
                    <label>Kategori</label>
                    <select name="kategori" required>
                        <?php foreach ($allowed_kategori as $kat): ?>
                            <option value="<?= $kat ?>" <?= ($kat === $edit_menu['kategori']) ? 'selected' : '' ?>><?= $kat ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Harga Satuan (Rp)</label>
                    <input type="number" name="harga" value="<?= htmlspecialchars($edit_menu['harga']) ?>" min="1" step="100" required>
                </div>
                <div class="form-actions">
                    <button type="submit" name="update_menu" class="btn-primary">Update Menu</button>
                    <a href="index.php#sec-menu" class="btn-cancel">Batal</a>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </section>


    <!-- ==================== TABEL PESANAN ==================== -->
    <section class="module-card" id="sec-pesanan">
        <div class="module-header">
            <h2>Data Pesanan Katering</h2>
        </div>
        <div class="table-wrap">
            <?php
            $pesanan_result = pg_query($conn,
                "SELECT psn.*,
                        plg.nama_pelanggan,
                        plg.status_member,
                        m.persen_diskon AS diskon_member_aktif,
                        COALESCE(sub.total_kotor, 0) AS total_kotor,
                        pemroses.nama_staff AS staf_pemroses,
                        kurir.nama_staff AS staf_pengantar,
                        krm.status_pengiriman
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
                 ORDER BY psn.id_pesanan ASC"
            );
            ?>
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
                        <th>Status Pesanan</th>
                        <th>Status Kirim</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($pesanan_result): while ($row = pg_fetch_assoc($pesanan_result)):
                    $idp = htmlspecialchars($row['id_pesanan']);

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
                        <td class="mono"><?= $idp ?></td>
                        <td><strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong><br><small style="color:#525B55;"><?= htmlspecialchars($row['id_pelanggan']) ?></small></td>
                        <td><?= htmlspecialchars($row['staf_pemroses']) ?></td>
                        <td><?= htmlspecialchars($row['staf_pengantar'] ?? 'Belum Ditugaskan') ?></td>
                        <td><?= htmlspecialchars($row['tanggal_pesan']) ?></td>
                        <td><?= htmlspecialchars($row['tanggal_kirim']) ?></td>
                        <td class="num"><strong><?= number_format($row['total_harga'], 2, ',', '.') ?></strong></td>
                        <td class="num"><?= htmlspecialchars($tampil_diskon) ?></td>
                        <td><?= htmlspecialchars($row['catatan_khusus'] ?? '-') ?></td>
                        <td><?= badgeStatus($row['status_pesanan']) ?></td>
                        <td><?= badgeStatus($row['status_pengiriman'] ?? 'Belum Dijadwalkan') ?></td>
                        <td class="action-links">
                            <a class="btn-link btn-edit" href="?edit_pesanan=<?= urlencode($row['id_pesanan']) ?>#panel-edit">Edit</a>
                            <a class="btn-link btn-del" href="?delete_pesanan=<?= urlencode($row['id_pesanan']) ?>" onclick="return confirm('Hapus pesanan <?= $idp ?> beserta seluruh rincian itemnya?');">Hapus</a>
                        </td>
                    </tr>
                <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>

        <details class="form-accordion">
            <summary class="accordion-trigger">
                <span>+ Tambah Pesanan Baru (Wajib Minimal 1 Menu)</span>
                <span class="accordion-hint">Klik untuk isi form</span>
            </summary>
            <div class="accordion-body">
                <form method="POST" action="" class="form-grid">
                    <div class="field">
                        <label>ID Pesanan (maks. 6)</label>
                        <input type="text" name="id_pesanan" placeholder="PSN008" maxlength="6" required>
                    </div>
                    <div class="field">
                        <label>Pelanggan</label>
                        <select name="id_pelanggan" required>
                            <option value="">-- Pilih Pelanggan --</option>
                            <?php foreach ($pelanggan_options as $pl): ?>
                                <option value="<?= htmlspecialchars($pl['id_pelanggan']) ?>">
                                    <?= htmlspecialchars($pl['id_pelanggan']) ?> - <?= htmlspecialchars($pl['nama_pelanggan']) ?> (<?= htmlspecialchars($pl['status_member']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Staf Pemroses</label>
                        <select name="id_staff" required>
                            <option value="">-- Pilih Staf Pemroses --</option>
                            <?php foreach ($staff_options as $sf): ?>
                                <option value="<?= htmlspecialchars($sf['id_staff']) ?>">
                                    <?= htmlspecialchars($sf['id_staff']) ?> - <?= htmlspecialchars($sf['nama_staff']) ?> (<?= htmlspecialchars($sf['peran']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Staf Pengantar (Opsional)</label>
                        <select name="id_kurir">
                            <option value="">-- Belum Ditentukan --</option>
                            <?php foreach ($kurir_options as $kr): ?>
                                <option value="<?= htmlspecialchars($kr['id_staff']) ?>">
                                    <?= htmlspecialchars($kr['id_staff']) ?> - <?= htmlspecialchars($kr['nama_staff']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Tanggal Pesan</label>
                        <input type="date" name="tanggal_pesan" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="field">
                        <label>Jadwal Kirim</label>
                        <input type="datetime-local" name="tanggal_kirim" required>
                    </div>
                    <div class="field">
                        <label>Status Pesanan</label>
                        <select name="status_pesanan" required>
                            <?php foreach ($allowed_status as $st): ?>
                                <option value="<?= $st ?>"><?= $st ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Menu Pertama (Wajib)</label>
                        <select name="id_menu_awal" required>
                            <option value="">-- Pilih Menu --</option>
                            <?php foreach ($menu_options as $m): ?>
                                <option value="<?= htmlspecialchars($m['id_menu']) ?>">
                                    <?= htmlspecialchars($m['id_menu']) ?> - <?= htmlspecialchars($m['nama_menu']) ?> (Rp <?= number_format($m['harga'], 0, ',', '.') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Jumlah Porsi Awal</label>
                        <input type="number" name="jumlah_awal" placeholder="20" min="1" required>
                    </div>
                    <div class="field">
                        <label>Catatan Khusus (Opsional)</label>
                        <input type="text" name="catatan_khusus" placeholder="Sambal dipisah...">
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="add_pesanan" class="btn-primary">Simpan Pesanan</button>
                    </div>
                </form>
            </div>
        </details>

        <?php if ($edit_pesanan):
            $tgl_kirim_val = date('Y-m-d\TH:i', strtotime($edit_pesanan['tanggal_kirim']));
        ?>
        <div class="form-panel edit-mode" id="panel-edit">
            <h3>Edit Pesanan — <?= htmlspecialchars($edit_pesanan['id_pesanan']) ?> (<?= htmlspecialchars($edit_pesanan['nama_pelanggan']) ?>)</h3>
            <form method="POST" action="" class="form-grid">
                <input type="hidden" name="id_pesanan" value="<?= htmlspecialchars($edit_pesanan['id_pesanan']) ?>">
                <div class="field">
                    <label>Staf Pemroses</label>
                    <select name="id_staff" required>
                        <?php foreach ($staff_options as $sf): ?>
                            <option value="<?= htmlspecialchars($sf['id_staff']) ?>" <?= ($sf['id_staff'] === $edit_pesanan['id_staff']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sf['id_staff']) ?> - <?= htmlspecialchars($sf['nama_staff']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Staf Pengantar (Kurir)</label>
                    <select name="id_kurir">
                        <option value="">-- Belum Ditentukan --</option>
                        <?php foreach ($kurir_options as $kr): ?>
                            <option value="<?= htmlspecialchars($kr['id_staff']) ?>" <?= ($kr['id_staff'] === ($edit_pesanan['id_kurir'] ?? '')) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($kr['id_staff']) ?> - <?= htmlspecialchars($kr['nama_staff']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Jadwal Kirim</label>
                    <input type="datetime-local" name="tanggal_kirim" value="<?= $tgl_kirim_val ?>" required>
                </div>
                <div class="field">
                    <label>Status Pesanan</label>
                    <select name="status_pesanan" required>
                        <?php foreach ($allowed_status as $st): ?>
                            <option value="<?= $st ?>" <?= ($st === $edit_pesanan['status_pesanan']) ? 'selected' : '' ?>><?= $st ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Catatan Khusus</label>
                    <input type="text" name="catatan_khusus" value="<?= htmlspecialchars($edit_pesanan['catatan_khusus'] ?? '') ?>" placeholder="Opsional">
                </div>
                <div class="form-actions">
                    <button type="submit" name="update_pesanan" class="btn-primary">Update Pesanan</button>
                    <a href="index.php#sec-pesanan" class="btn-cancel">Batal</a>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </section>


    <!-- ==================== TABEL DETAIL_PESANAN ==================== -->
    <section class="module-card" id="sec-detail">
        <div class="module-header">
            <h2>Data Rincian Item Pesanan</h2>
        </div>
        <div class="table-wrap">
            <?php
            $detail_result = pg_query($conn,
                "SELECT dp.*, mn.nama_menu, plg.nama_pelanggan
                 FROM detail_pesanan dp
                 JOIN menu mn ON dp.id_menu = mn.id_menu
                 JOIN pesanan psn ON dp.id_pesanan = psn.id_pesanan
                 JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
                 ORDER BY dp.id_pesanan ASC, dp.no_item ASC"
            );
            ?>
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
                <?php if ($detail_result): while ($row = pg_fetch_assoc($detail_result)):
                    $idp  = htmlspecialchars($row['id_pesanan']);
                    $item = htmlspecialchars($row['no_item']);
                ?>
                    <tr>
                        <td class="mono"><?= $idp ?></td>
                        <td class="mono">#<?= $item ?></td>
                        <td><?= htmlspecialchars($row['nama_pelanggan']) ?></td>
                        <td><span class="mono"><?= htmlspecialchars($row['id_menu']) ?></span> &mdash; <?= htmlspecialchars($row['nama_menu']) ?></td>
                        <td class="num"><?= htmlspecialchars($row['jumlah']) ?> porsi</td>
                        <td class="num"><?= number_format($row['harga_satuan'], 2, ',', '.') ?></td>
                        <td class="num"><strong><?= number_format($row['subtotal'], 2, ',', '.') ?></strong></td>
                        <td class="action-links">
                            <a class="btn-link btn-edit" href="?edit_det_psn=<?= urlencode($row['id_pesanan']) ?>&edit_det_item=<?= urlencode($row['no_item']) ?>#panel-edit">Edit</a>
                            <a class="btn-link btn-del" href="?del_det_psn=<?= urlencode($row['id_pesanan']) ?>&del_det_item=<?= urlencode($row['no_item']) ?>" onclick="return confirm('Hapus item #<?= $item ?> pada pesanan <?= $idp ?>?');">Hapus</a>
                        </td>
                    </tr>
                <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>

        <?php
        $psn_dropdown = pg_query($conn,
            "SELECT psn.id_pesanan, plg.nama_pelanggan
             FROM pesanan psn
             JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
             ORDER BY psn.id_pesanan ASC"
        );
        ?>
        <details class="form-accordion">
            <summary class="accordion-trigger">
                <span>+ Tambah Item Tambahan ke Pesanan</span>
                <span class="accordion-hint">Klik untuk isi form</span>
            </summary>
            <div class="accordion-body">
                <form method="POST" action="" class="form-grid">
                    <div class="field">
                        <label>ID Pesanan</label>
                        <select name="id_pesanan" required>
                            <option value="">-- Pilih ID Pesanan --</option>
                            <?php while ($p = pg_fetch_assoc($psn_dropdown)): ?>
                                <option value="<?= htmlspecialchars($p['id_pesanan']) ?>">
                                    <?= htmlspecialchars($p['id_pesanan']) ?> - <?= htmlspecialchars($p['nama_pelanggan']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Menu Tambahan</label>
                        <select name="id_menu" required>
                            <option value="">-- Pilih Menu --</option>
                            <?php foreach ($menu_options as $m): ?>
                                <option value="<?= htmlspecialchars($m['id_menu']) ?>">
                                    <?= htmlspecialchars($m['id_menu']) ?> - <?= htmlspecialchars($m['nama_menu']) ?> (Rp <?= number_format($m['harga'], 0, ',', '.') ?>)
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

        <?php if ($edit_detail): ?>
        <div class="form-panel edit-mode" id="panel-edit">
            <h3>Edit Jumlah Item — <?= htmlspecialchars($edit_detail['id_pesanan']) ?> (Item #<?= htmlspecialchars($edit_detail['no_item']) ?>: <?= htmlspecialchars($edit_detail['nama_menu']) ?>)</h3>
            <form method="POST" action="" class="form-grid">
                <input type="hidden" name="id_pesanan" value="<?= htmlspecialchars($edit_detail['id_pesanan']) ?>">
                <input type="hidden" name="no_item" value="<?= htmlspecialchars($edit_detail['no_item']) ?>">
                <div class="field">
                    <label>Jumlah Porsi Baru</label>
                    <input type="number" name="jumlah" value="<?= htmlspecialchars($edit_detail['jumlah']) ?>" min="1" required>
                </div>
                <div class="form-actions">
                    <button type="submit" name="update_detail" class="btn-primary">Update Item</button>
                    <a href="index.php#sec-detail" class="btn-cancel">Batal</a>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </section>


    <!-- ==================== TABEL PENGIRIMAN ==================== -->
    <section class="module-card" id="sec-pengiriman">
        <div class="module-header">
            <h2>Data Pengiriman & Penugasan Kurir</h2>
        </div>
        <div class="table-wrap">
            <?php
            $pengiriman_result = pg_query($conn,
                "SELECT krm.*, psn.tanggal_kirim AS jadwal_tiba, plg.nama_pelanggan, plg.alamat, stf.nama_staff AS nama_kurir
                 FROM pengiriman krm
                 JOIN pesanan psn ON krm.id_pesanan = psn.id_pesanan
                 JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
                 JOIN staff stf ON krm.id_staff = stf.id_staff
                 ORDER BY krm.id_pengiriman ASC"
            );
            ?>
            <table>
                <thead>
                    <tr>
                        <th>ID Kirim</th>
                        <th>ID Pesanan</th>
                        <th>Pelanggan & Alamat Tujuan</th>
                        <th>Kurir Pengantar</th>
                        <th>Waktu Berangkat</th>
                        <th>Jadwal Tiba</th>
                        <th>Status Kirim</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($pengiriman_result): while ($row = pg_fetch_assoc($pengiriman_result)):
                    $idk = htmlspecialchars($row['id_pengiriman']);
                ?>
                    <tr>
                        <td class="mono"><?= $idk ?></td>
                        <td class="mono"><?= htmlspecialchars($row['id_pesanan']) ?></td>
                        <td><strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong><br><small style="color:#525B55;"><?= htmlspecialchars($row['alamat']) ?></small></td>
                        <td><?= htmlspecialchars($row['nama_kurir']) ?> <small style="color:#525B55;">(<?= htmlspecialchars($row['id_staff']) ?>)</small></td>
                        <td><?= htmlspecialchars($row['waktu_keberangkatan'] ?? 'Belum Berangkat') ?></td>
                        <td><?= htmlspecialchars($row['jadwal_tiba']) ?></td>
                        <td><?= badgeStatus($row['status_pengiriman']) ?></td>
                        <td class="action-links">
                            <a class="btn-link btn-edit" href="?edit_pengiriman=<?= urlencode($row['id_pengiriman']) ?>#panel-edit">Edit</a>
                            <a class="btn-link btn-del" href="?delete_pengiriman=<?= urlencode($row['id_pengiriman']) ?>" onclick="return confirm('Hapus jadwal pengiriman <?= $idk ?>?');">Hapus</a>
                        </td>
                    </tr>
                <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>

        <?php
        $psn_belum_kirim = pg_query($conn,
            "SELECT psn.id_pesanan, plg.nama_pelanggan
             FROM pesanan psn
             JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
             WHERE psn.id_pesanan NOT IN (SELECT id_pesanan FROM pengiriman)
             ORDER BY psn.id_pesanan ASC"
        );
        $next_krm_id = generateNextKrmId($conn);
        ?>
        <details class="form-accordion">
            <summary class="accordion-trigger">
                <span>+ Jadwalkan Pengiriman Baru</span>
                <span class="accordion-hint">Klik untuk isi form</span>
            </summary>
            <div class="accordion-body">
                <form method="POST" action="" class="form-grid">
                    <div class="field">
                        <label>ID Pengiriman</label>
                        <input type="text" name="id_pengiriman" value="<?= htmlspecialchars($next_krm_id) ?>" maxlength="6" required>
                    </div>
                    <div class="field">
                        <label>Pesanan Belum Dijadwalkan</label>
                        <select name="id_pesanan" required>
                            <option value="">-- Pilih Pesanan --</option>
                            <?php while ($pb = pg_fetch_assoc($psn_belum_kirim)): ?>
                                <option value="<?= htmlspecialchars($pb['id_pesanan']) ?>">
                                    <?= htmlspecialchars($pb['id_pesanan']) ?> - <?= htmlspecialchars($pb['nama_pelanggan']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Kurir Pengantar</label>
                        <select name="id_staff" required>
                            <option value="">-- Pilih Kurir --</option>
                            <?php foreach ($kurir_options as $kr): ?>
                                <option value="<?= htmlspecialchars($kr['id_staff']) ?>">
                                    <?= htmlspecialchars($kr['id_staff']) ?> - <?= htmlspecialchars($kr['nama_staff']) ?>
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
                                <option value="<?= $sk ?>"><?= $sk ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="add_pengiriman" class="btn-primary">Simpan Jadwal</button>
                    </div>
                </form>
            </div>
        </details>

        <?php if ($edit_pengiriman):
            $waktu_val = '';
            if (!empty($edit_pengiriman['waktu_keberangkatan'])) {
                $waktu_val = date('Y-m-d\TH:i', strtotime($edit_pengiriman['waktu_keberangkatan']));
            }
        ?>
        <div class="form-panel edit-mode" id="panel-edit">
            <h3>Edit Pengiriman — <?= htmlspecialchars($edit_pengiriman['id_pengiriman']) ?> (Pesanan <?= htmlspecialchars($edit_pengiriman['id_pesanan']) ?>: <?= htmlspecialchars($edit_pengiriman['nama_pelanggan']) ?>)</h3>
            <form method="POST" action="" class="form-grid">
                <input type="hidden" name="id_pengiriman" value="<?= htmlspecialchars($edit_pengiriman['id_pengiriman']) ?>">
                <input type="hidden" name="id_pesanan" value="<?= htmlspecialchars($edit_pengiriman['id_pesanan']) ?>">
                <div class="field">
                    <label>Kurir Pengantar</label>
                    <select name="id_staff" required>
                        <?php foreach ($kurir_options as $kr): ?>
                            <option value="<?= htmlspecialchars($kr['id_staff']) ?>" <?= ($kr['id_staff'] === $edit_pengiriman['id_staff']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($kr['id_staff']) ?> - <?= htmlspecialchars($kr['nama_staff']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Waktu Keberangkatan</label>
                    <input type="datetime-local" name="waktu_keberangkatan" value="<?= $waktu_val ?>">
                </div>
                <div class="field">
                    <label>Status Pengiriman</label>
                    <select name="status_pengiriman" required>
                        <?php foreach ($allowed_status_kirim as $sk): ?>
                            <option value="<?= $sk ?>" <?= ($sk === $edit_pengiriman['status_pengiriman']) ? 'selected' : '' ?>><?= $sk ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="submit" name="update_pengiriman" class="btn-primary">Update Pengiriman</button>
                    <a href="index.php#sec-pengiriman" class="btn-cancel">Batal</a>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </section>

</main>

</body>
</html>
