<?php
// Ringkasan angka operasional dari seluruh tabel inti
$stat_ops_res = pg_query($conn,
    "SELECT
        (SELECT COUNT(*) FROM pelanggan) AS jml_pelanggan,
        (SELECT COUNT(*) FROM member) AS jml_member,
        (SELECT COUNT(*) FROM pelanggan_umum) AS jml_umum,
        (SELECT COUNT(*) FROM staff) AS jml_staff,
        (SELECT COUNT(*) FROM menu) AS jml_menu,
        (SELECT COUNT(*) FROM pesanan) AS psn_total,
        (SELECT COUNT(*) FROM pesanan WHERE status_pesanan IN ('Pending', 'Diproses', 'Dikirim')) AS psn_aktif,
        (SELECT COUNT(*) FROM pesanan WHERE status_pesanan = 'Selesai') AS psn_selesai,
        (SELECT COUNT(*) FROM detail_pesanan) AS jml_detail,
        (SELECT COUNT(*) FROM pengiriman WHERE status_pengiriman = 'Tersampaikan') AS krm_selesai,
        (SELECT COUNT(*) FROM pengiriman WHERE status_pengiriman = 'Dalam Perjalanan') AS krm_jalan,
        (SELECT COUNT(*) FROM pengiriman WHERE status_pengiriman = 'Menunggu') AS krm_tunggu"
);
$ops = $stat_ops_res ? pg_fetch_assoc($stat_ops_res) : [
    'jml_pelanggan' => 0, 'jml_member' => 0, 'jml_umum' => 0,
    'jml_staff' => 0, 'jml_menu' => 0,
    'psn_total' => 0, 'psn_aktif' => 0, 'psn_selesai' => 0,
    'jml_detail' => 0,
    'krm_selesai' => 0, 'krm_jalan' => 0, 'krm_tunggu' => 0
];

// Ringkasan arus kas dari TRANSAKSI_KEUANGAN, PEMASUKAN, dan PENGELUARAN
$stat_keu_res = pg_query($conn,
    "SELECT
        COALESCE((SELECT SUM(tk.jumlah_nominal)
                  FROM transaksi_keuangan tk
                  JOIN pemasukan pm ON tk.id_transaksi = pm.id_transaksi), 0) AS total_masuk,
        (SELECT COUNT(*) FROM pemasukan) AS cnt_masuk,
        (SELECT COUNT(*) FROM pemasukan WHERE status_pelunasan = 'DP') AS cnt_dp,
        COALESCE((SELECT SUM(tk.jumlah_nominal)
                  FROM transaksi_keuangan tk
                  JOIN pengeluaran pg ON tk.id_transaksi = pg.id_transaksi), 0) AS total_keluar,
        (SELECT COUNT(*) FROM pengeluaran) AS cnt_keluar"
);
$keu = $stat_keu_res ? pg_fetch_assoc($stat_keu_res) : [
    'total_masuk' => 0, 'cnt_masuk' => 0, 'cnt_dp' => 0,
    'total_keluar' => 0, 'cnt_keluar' => 0
];

$total_masuk  = (float)$keu['total_masuk'];$total_keluar = (float)$keu['total_keluar'];$saldo_bersih = $total_masuk -$total_keluar;

// Daftar pesanan yang masih berjalan
$aktif_res = pg_query($conn,
    "SELECT psn.id_pesanan, psn.tanggal_pesan, psn.tanggal_kirim, psn.total_harga, psn.status_pesanan,
            plg.id_pelanggan, plg.nama_pelanggan,
            krm.status_pengiriman,
            pm.status_pelunasan
     FROM pesanan psn
     JOIN pelanggan plg ON psn.id_pelanggan = plg.id_pelanggan
     LEFT JOIN pengiriman krm ON psn.id_pesanan = krm.id_pesanan
     LEFT JOIN pemasukan pm ON psn.id_pesanan = pm.id_pesanan
     WHERE psn.status_pesanan IN ('Pending', 'Diproses', 'Dikirim')
     ORDER BY psn.tanggal_kirim ASC, psn.id_pesanan ASC"
);
?>

<!-- 4 Kartu KPI Operasional -->
<section class="kpi-grid">
    <div class="kpi-card accent-green">
        <div class="kpi-label">Pelanggan &amp; Member</div>
        <div class="kpi-value"><?= (int)$ops['jml_member'] ?> Member</div>
        <div class="kpi-sub"><?= (int)$ops['jml_umum'] ?> Pelanggan Umum &bull; <?= (int)$ops['jml_pelanggan'] ?> total</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Menu &amp; Staff</div>
        <div class="kpi-value"><?= (int)$ops['jml_menu'] ?> Menu</div>
        <div class="kpi-sub"><?= (int)$ops['jml_staff'] ?> Staff aktif</div>
    </div>
    <div class="kpi-card accent-red">
        <div class="kpi-label">Pesanan Berjalan</div>
        <div class="kpi-value"><?= (int)$ops['psn_aktif'] ?></div>
        <div class="kpi-sub"><?= (int)$ops['psn_selesai'] ?> selesai &bull; <?= (int)$ops['psn_total'] ?> total pesanan</div>
    </div>
    <div class="kpi-card accent-amber">
        <div class="kpi-label">Pengiriman Tersampaikan</div>
        <div class="kpi-value"><?= (int)$ops['krm_selesai'] ?></div>
        <div class="kpi-sub"><?= (int)$ops['krm_jalan'] ?> di jalan &bull; <?= (int)$ops['krm_tunggu'] ?> menunggu</div>
    </div>
</section>

<!-- 3 Kartu KPI Keuangan -->
<section class="kpi-grid-3">
    <div class="kpi-card accent-green">
        <div class="kpi-label">Total Pemasukan</div>
        <div class="kpi-value money text-green"><?= rupiah($total_masuk) ?></div>
        <div class="kpi-sub"><?= (int)$keu['cnt_masuk'] ?> transaksi &bull; <?= (int)$keu['cnt_dp'] ?> masih DP</div>
    </div>
    <div class="kpi-card accent-red">
        <div class="kpi-label">Total Pengeluaran</div>
        <div class="kpi-value money text-red"><?= rupiah($total_keluar) ?></div>
        <div class="kpi-sub"><?= (int)$keu['cnt_keluar'] ?> transaksi operasional</div>
    </div>
    <div class="kpi-card <?= ($saldo_bersih >= 0) ? 'accent-green' : 'accent-red' ?>">
        <div class="kpi-label">Saldo Bersih</div>
        <div class="kpi-value money <?= ($saldo_bersih >= 0) ? 'text-green' : 'text-red' ?>"><?= rupiah($saldo_bersih) ?></div>
        <div class="kpi-sub">Total pemasukan dikurangi pengeluaran</div>
    </div>
</section>

<!-- Ringkasan Pesanan Aktif -->
<section class="module-card">
    <div class="module-header">
        <h2>Ringkasan Pesanan Berjalan</h2>
        <span class="table-tag">PESANAN &bull; PENGIRIMAN &bull; PEMASUKAN</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID Pesanan</th>
                    <th>Pelanggan</th>
                    <th>Tgl Pesan</th>
                    <th>Jadwal Kirim</th>
                    <th class="num">Total Harga</th>
                    <th>Status Pesanan</th>
                    <th>Status Kirim</th>
                    <th>Pembayaran</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($aktif_res && pg_num_rows($aktif_res) > 0): ?>
                <?php while ($row = pg_fetch_assoc($aktif_res)): ?>
                <tr>
                    <td class="mono"><?= htmlspecialchars(trim($row['id_pesanan'])) ?></td>
                    <td>
                        <strong><?= htmlspecialchars($row['nama_pelanggan']) ?></strong><br>
                        <small class="text-muted"><?= htmlspecialchars(trim($row['id_pelanggan'])) ?></small>
                    </td>
                    <td><?= htmlspecialchars($row['tanggal_pesan']) ?></td>
                    <td><?= htmlspecialchars($row['tanggal_kirim']) ?></td>
                    <td class="num"><strong><?= rupiah($row['total_harga']) ?></strong></td>
                    <td><?= badgeStatus($row['status_pesanan']) ?></td>
                    <td><?= badgeStatus($row['status_pengiriman'] ?? 'Belum Dijadwalkan') ?></td>
                    <td>
                        <?php if (!empty($row['status_pelunasan'])): ?>
                            <?= badgeStatus($row['status_pelunasan']) ?>
                        <?php else: ?>
                            <span class="badge badge-gray">Belum Dibayar</span>
                        <?php endif; ?>
                    </td>
                    <td class="action-links">
                        <a class="btn-link btn-edit" href="index.php?page=pesanan&edit_pesanan=<?= urlencode(trim($row['id_pesanan'])) ?>#panel-edit">Kelola</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="9" class="empty-state">Belum ada pesanan yang berjalan saat ini.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Pintasan Cepat ke Seluruh 11 Tabel -->
<section class="module-card">
    <div class="module-header">
        <h2>Akses Cepat Modul Basis Data</h2>
        <span class="table-tag">11 TABEL AKTIF</span>
    </div>
    <div class="dash-grid">
        <a class="quick-card" href="index.php?page=staff">
            <strong>Data Staff (<?= (int)$ops['jml_staff'] ?>)</strong>
            <span>Kelola pengelola, pegawai, dan relasi supervisi rekursif.</span>
        </a>
        <a class="quick-card" href="index.php?page=menu">
            <strong>Katalog Menu (<?= (int)$ops['jml_menu'] ?>)</strong>
            <span>Daftar paket katering, kategori, dan harga satuan terbaru.</span>
        </a>
        <a class="quick-card" href="index.php?page=pelanggan">
            <strong>Pelanggan &amp; Member (<?= (int)$ops['jml_pelanggan'] ?>)</strong>
            <span>Kelola <?= (int)$ops['jml_member'] ?> member, <?= (int)$ops['jml_umum'] ?> umum, upgrade, dan cabut status.</span>
        </a>
        <a class="quick-card" href="index.php?page=pesanan">
            <strong>Pesanan Katering (<?= (int)$ops['psn_total'] ?>)</strong>
            <span>Pencatatan order, jadwal kirim, catatan khusus, dan status.</span>
        </a>
        <a class="quick-card" href="index.php?page=detail_pesanan">
            <strong>Rincian Item (<?= (int)$ops['jml_detail'] ?>)</strong>
            <span>Detail porsi per pesanan dengan harga historis otomatis.</span>
        </a>
        <a class="quick-card" href="index.php?page=pengiriman">
            <strong>Pengiriman &amp; Kurir</strong>
            <span>Jadwal keberangkatan dan penugasan pegawai pengantar.</span>
        </a>
        <a class="quick-card" href="index.php?page=keuangan">
            <strong>Keuangan &amp; Arus Kas</strong>
            <span>Catat <?= (int)$keu['cnt_masuk'] ?> pemasukan pesanan dan <?= (int)$keu['cnt_keluar'] ?> pengeluaran dapur.</span>
        </a>
    </div>
</section>