<?php
// Konstanta domain sesuai CHECK constraint pada skema PostgreSQL Dapur Sugu
$allowed_kategori        = ['Prasmanan', 'Nasi Box', 'Snack', 'Minuman', 'Dessert'];
$allowed_status          = ['Pending', 'Diproses', 'Dikirim', 'Selesai', 'Batal'];
$allowed_status_kirim    = ['Menunggu', 'Dalam Perjalanan', 'Tersampaikan'];
$allowed_peran           = ['Pengelola', 'Pegawai'];
$allowed_metode_bayar    = ['Transfer Bank', 'E-Wallet', 'Tunai', 'QRIS'];
$allowed_status_lunas    = ['DP', 'Lunas'];
$allowed_kategori_keluar = ['Bahan Baku', 'Kemasan', 'Transportasi', 'Utilitas', 'Lainnya'];
$saran_sumber_umum       = ['Google Maps', 'Brosur Acara', 'WhatsApp Broadcast', 'Rekomendasi Teman', 'Eks-Member', 'Instagram'];

function notif($text, $ok = true) {
    $cls = $ok ? 'alert-success' : 'alert-error';
    return "<div class='alert $cls'>" . htmlspecialchars($text) . "</div>";
}

function redirectPage($page, $message = '', $anchor = '') {
    if ($message !== '') {
        $_SESSION['flash_msg'] = $message;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $url = 'index.php?page=' . urlencode($page);
    if ($anchor !== '') {
        $url .= '#' . $anchor;
    }
    header("Location: $url");
    exit;
}

function rupiah($nominal) {
    return 'Rp ' . number_format((float)$nominal, 2, ',', '.');
}

function angkaRp($nominal) {
    return number_format((float)$nominal, 2, ',', '.');
}

function formatDbError($err) {
    if (stripos($err, 'unique constraint') !== false || stripos($err, 'duplicate key') !== false) {
        return "Terdeteksi data duplikat (melanggar aturan UNIQUE/PRIMARY KEY). Detail: " . $err;
    }
    if (stripos($err, 'foreign key constraint') !== false) {
        return "Data masih dipakai oleh tabel lain atau referensi tidak valid (aturan FOREIGN KEY). Detail: " . $err;
    }
    if (stripos($err, 'check constraint') !== false) {
        return "Nilai tidak memenuhi aturan validasi database (aturan CHECK). Detail: " . $err;
    }
    return $err;
}

function badgeStatus($status) {
    $map = [
        'Selesai'          => 'badge-green',
        'Tersampaikan'     => 'badge-green',
        'Lunas'            => 'badge-green',
        'Member'           => 'badge-green',
        'Pemasukan'        => 'badge-green',
        'Pengelola'        => 'badge-dark',
        'Dikirim'          => 'badge-amber',
        'Dalam Perjalanan' => 'badge-amber',
        'DP'               => 'badge-amber',
        'Diproses'         => 'badge-blue',
        'Pegawai'          => 'badge-blue',
        'Transfer Bank'    => 'badge-blue',
        'QRIS'             => 'badge-blue',
        'E-Wallet'         => 'badge-blue',
        'Pending'          => 'badge-gray',
        'Menunggu'         => 'badge-gray',
        'Non_Member'       => 'badge-gray',
        'Tunai'            => 'badge-gray',
        'Batal'            => 'badge-red',
        'Pengeluaran'      => 'badge-red',
    ];
    $cls = $map[$status] ?? 'badge-gray';
    return "<span class='badge $cls'>" . htmlspecialchars($status) . "</span>";
}

function isValidDate($dateStr) {
    $d = DateTime::createFromFormat('Y-m-d', $dateStr);
    return $d && $d->format('Y-m-d') === $dateStr;
}

function normalizeDateTimeLocal($raw) {
    $clean = trim((string)$raw);
    if ($clean === '') {
        return null;
    }
    $clean = str_replace('T', ' ', $clean);
    $ts = strtotime($clean);
    if ($ts === false) {
        return false;
    }
    return date('Y-m-d H:i:s', $ts);
}

// Generator ID otomatis dengan whitelist tabel & kolom
function generateNextId($conn, $entity) {
    $map = [
        'pelanggan'  => ['table' => 'pelanggan',          'col' => 'id_pelanggan',  'prefix' => 'PLG', 'pad' => 3],
        'member'     => ['table' => 'member',             'col' => 'kode_member',   'prefix' => 'MBR', 'pad' => 5],
        'staff'      => ['table' => 'staff',              'col' => 'id_staff',      'prefix' => 'STF', 'pad' => 2],
        'menu'       => ['table' => 'menu',               'col' => 'id_menu',       'prefix' => 'MN',  'pad' => 3],
        'pesanan'    => ['table' => 'pesanan',            'col' => 'id_pesanan',    'prefix' => 'PSN', 'pad' => 3],
        'pengiriman' => ['table' => 'pengiriman',         'col' => 'id_pengiriman', 'prefix' => 'KRM', 'pad' => 3],
        'transaksi'  => ['table' => 'transaksi_keuangan', 'col' => 'id_transaksi',  'prefix' => 'TRX', 'pad' => 3],
    ];
    if (!isset($map[$entity])) {
        return '';
    }
    $cfg = $map[$entity];
    $res = pg_query($conn, "SELECT {$cfg['col']} FROM {$cfg['table']}");
    $max = 0;
    if ($res) {
        while ($r = pg_fetch_assoc($res)) {
            $num = (int)preg_replace('/[^0-9]/', '', (string)$r[$cfg['col']]);
            if ($num > $max) {
                $max = $num;
            }
        }
    }
    return $cfg['prefix'] . str_pad((string)($max + 1), $cfg['pad'], '0', STR_PAD_LEFT);
}

// Sinkronisasi Total_Harga di PESANAN (otomatis menghitung diskon Member)
function syncTotalHarga($conn, $id_pesanan) {
    $id_pesanan = trim($id_pesanan);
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
    $row = $res ? pg_fetch_assoc($res) : null;
    if ($row) {
        $kotor  = ($row['subtotal_kotor'] !== null) ? (float)$row['subtotal_kotor'] : 0;
        $diskon = ($row['persen_diskon'] !== null) ? (float)$row['persen_diskon'] : 0;
        $bersih = max(0, $kotor - ($kotor * ($diskon / 100)));

        return @pg_query_params($conn,
            "UPDATE pesanan SET total_harga = $1 WHERE id_pesanan = $2",
            array(round($bersih, 2), $id_pesanan)
        );
    }
    return false;
}

// Sinkronisasi otomatis dari Tabel PESANAN ke Tabel PENGIRIMAN
function syncPengirimanDariPesanan($conn, $id_pesanan, $status_pesanan, $id_kurir) {
    $id_pesanan = trim($id_pesanan);
    $id_kurir   = trim((string)$id_kurir);

    $cek = pg_query_params($conn,
        "SELECT id_pengiriman, waktu_keberangkatan FROM pengiriman WHERE id_pesanan = $1",
        array($id_pesanan)
    );
    $existing = $cek ? pg_fetch_assoc($cek) : null;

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
            }
            return @pg_query_params($conn,
                "UPDATE pengiriman
                 SET id_staff = $1, status_pengiriman = $2
                 WHERE id_pengiriman = $3",
                array($id_kurir, $target_status_kirim, $existing['id_pengiriman'])
            );
        }

        $new_krm_id   = generateNextId($conn, 'pengiriman');
        $waktu_insert = $butuh_waktu ? $waktu_sekarang : null;
        return @pg_query_params($conn,
            "INSERT INTO pengiriman (id_pengiriman, waktu_keberangkatan, status_pengiriman, id_pesanan, id_staff)
             VALUES ($1, $2, $3, $4, $5)",
            array($new_krm_id, $waktu_insert, $target_status_kirim, $id_pesanan, $id_kurir)
        );
    }

    if ($existing && empty($existing['waktu_keberangkatan'])) {
        return @pg_query_params($conn,
            "DELETE FROM pengiriman WHERE id_pengiriman = $1",
            array($existing['id_pengiriman'])
        );
    }
    return true;
}

/* =========================================================
   AUTENTIKASI & HAK AKSES (TANPA TABEL TAMBAHAN)
   ========================================================= */
function getEnvVar($key) {
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return trim((string)$val);
    }
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return trim((string)$_ENV[$key]);
    }
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return trim((string)$_SERVER[$key]);
    }
    return '';
}

function normalizePhone($phone) {
    return preg_replace('/[^0-9]/', '', (string)$phone);
}

function isLoggedIn() {
    return isset($_SESSION['role']) && in_array($_SESSION['role'], ['admin', 'customer'], true);
}

function isAdmin() {
    return isLoggedIn() && $_SESSION['role'] === 'admin';
}

function isCustomer() {
    return isLoggedIn() && $_SESSION['role'] === 'customer' && !empty($_SESSION['id_pelanggan']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Location: login.php');
        exit;
    }
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        redirectPage('pesanan_saya', notif('Halaman tersebut hanya dapat diakses oleh admin.', false));
    }
}

function requireCustomer() {
    requireLogin();
    if (!isCustomer()) {
        redirectPage('dashboard', notif('Halaman tersebut khusus untuk akun pelanggan.', false));
    }
}