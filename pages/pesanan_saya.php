<?php
if (!isset($conn)) {
    header('Location: ../login.php');
    exit;
}
requireCustomer();

$id_pelanggan = trim((string)$_SESSION['id_pelanggan']);

$res_profil = pg_query_params($conn,
    "SELECT plg.id_pelanggan, plg.nama_pelanggan, plg.no_telepon, plg.alamat, plg.status_member,
            m.kode_member, m.persen_diskon
     FROM pelanggan plg
     LEFT JOIN member m ON plg.id_pelanggan = m.id_pelanggan
     WHERE plg.id_pelanggan = $1",
    array($id_pelanggan)
);
$profil = $res_profil ? pg_fetch_assoc($res_profil) : null;

if (!$profil) {
    redirectPage('pesanan_saya', notif('Data pelanggan tidak ditemukan. Silakan masuk ulang.', false));
}

$orders = [];
$res_orders = pg_query_params($conn,
    "SELECT psn.id_pesanan, psn.tanggal_pesan, psn.tanggal_kirim, psn.status_pesanan,
            psn.total_harga, psn.catatan_khusus,
            krm.id_pengiriman, krm.waktu_keberangkatan, krm.status_pengiriman,
            kurir.nama_staff AS nama_kurir,
            pm.status_pelunasan,
            tk.jumlah_nominal AS nominal_bayar, tk.metode_pembayaran, tk.tanggal_transaksi
     FROM pesanan psn
     LEFT JOIN pengiriman krm ON psn.id_pesanan = krm.id_pesanan
     LEFT JOIN staff kurir ON krm.id_staff = kurir.id_staff
     LEFT JOIN pemasukan pm ON psn.id_pesanan = pm.id_pesanan
     LEFT JOIN transaksi_keuangan tk ON pm.id_transaksi = tk.id_transaksi
     WHERE psn.id_pelanggan = $1
     ORDER BY psn.tanggal_pesan DESC, psn.id_pesanan DESC",
    array($id_pelanggan)
);
if ($res_orders) {
    while ($r = pg_fetch_assoc($res_orders)) {
        $orders[] = $r;
    }
}

$items_by_order = [];
$res_items = pg_query_params($conn,
    "SELECT dp.id_pesanan, dp.no_item, dp.jumlah, dp.harga_satuan, dp.subtotal,
            mn.nama_menu, mn.kategori
     FROM detail_pesanan dp
     JOIN pesanan psn ON dp.id_pesanan = psn.id_pesanan
     JOIN menu mn ON dp.id_menu = mn.id_menu
     WHERE psn.id_pelanggan = $1
     ORDER BY dp.id_pesanan ASC, dp.no_item ASC",
    array($id_pelanggan)
);
if ($res_items) {
    while ($r = pg_fetch_assoc($res_items)) {
        $items_by_order[trim($r['id_pesanan'])][] = $r;
    }
}

$total_pesanan = count($orders);
$pesanan_aktif = 0;
foreach ($orders as $o) {
    if (in_array($o['status_pesanan'], ['Pending', 'Diproses', 'Dikirim'], true)) {
        $pesanan_aktif++;
    }
}

$is_member = ($profil['status_member'] === 'Member');
?>

<section class="kpi-grid-3">
    <div class="kpi-card accent-green">
        <div class="kpi-label">Total Pesanan</div>
        <div class="kpi-value"><?= $total_pesanan ?></div>
        <div class="kpi-sub">Seluruh riwayat pesanan Anda</div>
    </div>
    <div class="kpi-card accent-amber">
        <div class="kpi-label">Sedang Berjalan</div>
        <div class="kpi-value"><?= $pesanan_aktif ?></div>
        <div class="kpi-sub">Pending, diproses, atau dikirim</div>
    </div>
    <div class="kpi-card accent-green">
        <div class="kpi-label">Status Pelanggan</div>
        <div class="kpi-value"><?= $is_member ? 'Member' : 'Reguler' ?></div>
        <div class="kpi-sub">
            <?php if ($is_member && $profil['persen_diskon'] !== null): ?>
                Kode <?= htmlspecialchars(trim((string)$profil['kode_member'])) ?> &bull; Diskon <?= number_format((float)$profil['persen_diskon'], 2, '.', '') ?>%
            <?php else: ?>
                ID <?= htmlspecialchars(trim($profil['id_pelanggan'])) ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="module-card">
    <div class="module-header">
        <h2>Profil &amp; Alamat Pengantaran</h2>
    </div>
    <div class="panel-note">
        <strong><?= htmlspecialchars($profil['nama_pelanggan']) ?></strong>
        (<?= htmlspecialchars(trim($profil['id_pelanggan'])) ?>) &bull;
        <?= htmlspecialchars($profil['no_telepon']) ?><br>
        Alamat: <?= htmlspecialchars($profil['alamat']) ?>
    </div>
</section>

<section class="module-card">
    <div class="module-header">
        <h2>Pesanan Saya</h2>
    </div>

    <?php if (empty($orders)): ?>
        <p class="empty-state">Belum ada pesanan tercatat untuk akun ini.</p>
    <?php else: ?>
        <div class="cust-order-list">
            <?php foreach ($orders as $ord):
                $idp   = trim($ord['id_pesanan']);
                $items = $items_by_order[$idp] ?? [];
                $subtotal_kotor = 0;
                foreach ($items as $it) {
                    $subtotal_kotor += (float)$it['subtotal'];
                }
                $potongan = max(0, $subtotal_kotor - (float)$ord['total_harga']);
            ?>
            <div class="cust-order-card">
                <div class="cust-order-head">
                    <div>
                        <span class="mono"><strong><?= htmlspecialchars($idp) ?></strong></span>
                        <span class="text-muted"> &bull; Dipesan <?= htmlspecialchars($ord['tanggal_pesan']) ?></span>
                    </div>
                    <div class="cust-badges">
                        <?= badgeStatus($ord['status_pesanan']) ?>
                        <?= badgeStatus($ord['status_pengiriman'] ?? 'Menunggu') ?>
                        <?php if (!empty($ord['status_pelunasan'])): ?>
                            <?= badgeStatus($ord['status_pelunasan']) ?>
                        <?php else: ?>
                            <span class="badge badge-gray">Belum Dibayar</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="cust-order-meta">
                    <div>
                        <small class="text-muted">Jadwal Kirim</small><br>
                        <strong><?= htmlspecialchars($ord['tanggal_kirim']) ?></strong>
                    </div>
                    <div>
                        <small class="text-muted">Kurir</small><br>
                        <strong><?= htmlspecialchars($ord['nama_kurir'] ?? 'Belum Ditugaskan') ?></strong>
                    </div>
                    <div>
                        <small class="text-muted">Waktu Berangkat</small><br>
                        <strong><?= !empty($ord['waktu_keberangkatan']) ? htmlspecialchars($ord['waktu_keberangkatan']) : 'Belum Berangkat' ?></strong>
                    </div>
                    <div>
                        <small class="text-muted">Pembayaran</small><br>
                        <?php if (!empty($ord['nominal_bayar'])): ?>
                            <strong><?= rupiah($ord['nominal_bayar']) ?></strong>
                            <small class="text-muted">(<?= htmlspecialchars($ord['metode_pembayaran']) ?>)</small>
                        <?php else: ?>
                            <strong>Menunggu Pembayaran</strong>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($ord['catatan_khusus'])): ?>
                    <div class="panel-note" style="margin: 10px 0;">
                        Catatan: <?= htmlspecialchars($ord['catatan_khusus']) ?>
                    </div>
                <?php endif; ?>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Menu</th>
                                <th>Kategori</th>
                                <th class="num">Jumlah</th>
                                <th class="num">Harga Satuan</th>
                                <th class="num">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $it): ?>
                            <tr>
                                <td><?= htmlspecialchars($it['nama_menu']) ?></td>
                                <td><?= htmlspecialchars($it['kategori']) ?></td>
                                <td class="num"><?= (int)$it['jumlah'] ?> porsi</td>
                                <td class="num"><?= angkaRp($it['harga_satuan']) ?></td>
                                <td class="num"><?= angkaRp($it['subtotal']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cust-order-total">
                    <?php if ($potongan > 0.01): ?>
                        <span class="text-muted">Subtotal: <?= rupiah($subtotal_kotor) ?> &bull; Diskon Member: -<?= rupiah($potongan) ?> &bull; </span>
                    <?php endif; ?>
                    <strong>Total Tagihan: <?= rupiah($ord['total_harga']) ?></strong>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>