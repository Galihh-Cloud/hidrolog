<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

$id_user = (int) $_SESSION['id_user'];
$query = "SELECT penjualan.id_penjualan, penjualan.tanggal, detail_penjualan.berat_kg,
                 detail_penjualan.harga_per_kg, panen.tgl_panen, panen.grade,
                 batch_tanam.id_batch, tanaman.nama_tanaman
          FROM pelanggan
          JOIN penjualan ON penjualan.id_pelanggan = pelanggan.id_pelanggan
          JOIN detail_penjualan ON detail_penjualan.id_penjualan = penjualan.id_penjualan
          JOIN panen ON panen.id_panen = detail_penjualan.id_panen
          JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
          JOIN tanaman ON tanaman.id_tanaman = batch_tanam.id_tanaman
          WHERE pelanggan.id_user = ?
          ORDER BY penjualan.tanggal DESC, penjualan.id_penjualan DESC, panen.tgl_panen DESC";
$statement = mysqli_prepare($conn, $query);

if (!$statement) {
    die("Gagal menyiapkan riwayat pembelian: " . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}

mysqli_stmt_bind_param($statement, 'i', $id_user);
if (!mysqli_stmt_execute($statement)) {
    die("Gagal memuat riwayat pembelian: " . htmlspecialchars(mysqli_stmt_error($statement), ENT_QUOTES, 'UTF-8'));
}

$result = mysqli_stmt_get_result($statement);
if (!$result) {
    die("Gagal membaca riwayat pembelian: " . htmlspecialchars(mysqli_stmt_error($statement), ENT_QUOTES, 'UTF-8'));
}

$orders = [];
while ($row = mysqli_fetch_assoc($result)) {
    $id_penjualan = (int) $row['id_penjualan'];
    if (!isset($orders[$id_penjualan])) {
        $orders[$id_penjualan] = [
            'tanggal' => $row['tanggal'],
            'total' => 0,
            'berat' => 0,
            'items' => [],
        ];
    }

    $subtotal = (float) $row['berat_kg'] * (float) $row['harga_per_kg'];
    $orders[$id_penjualan]['total'] += $subtotal;
    $orders[$id_penjualan]['berat'] += (float) $row['berat_kg'];
    $row['subtotal'] = $subtotal;
    $orders[$id_penjualan]['items'][] = $row;
}

$item_count = 0;
foreach ($orders as $order) {
    $item_count += count($order['items']);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Pelanggan - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header">
        <div class="header-inner">
            <a class="brand" href="pelanggan.php">
                <span class="brand-mark" aria-hidden="true">♧</span>
                <span class="brand-name">Hydro<span>log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span>
            </a>
            <div class="header-actions">
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · Pelanggan</span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <nav class="app-nav" aria-label="Navigasi pelanggan">
            <a href="#ringkasan" aria-current="page">Ringkasan</a>
            <a href="#riwayat">Riwayat Pembelian</a>
        </nav>
    </header>

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro" id="ringkasan">
            <div>
                <span class="eyebrow">Portal Pelanggan</span>
                <h1>Selamat datang, <?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?></h1>
                <p>Lihat riwayat pembelian dan telusuri asal panen produk Anda.</p>
            </div>
            <a class="dashboard-primary-action" href="#riwayat">Lihat Riwayat Pembelian</a>
        </section>

        <section class="dashboard-stats customer-stats" aria-label="Ringkasan pembelian">
            <article class="dashboard-stat">
                <span class="dashboard-stat-label">Total Transaksi</span>
                <strong><?= number_format(count($orders)); ?></strong>
                <span class="dashboard-stat-note">Transaksi yang tercatat untuk akun Anda</span>
            </article>
            <article class="dashboard-stat">
                <span class="dashboard-stat-label">Lot Produk Terlacak</span>
                <strong><?= number_format($item_count); ?></strong>
                <span class="dashboard-stat-note">Detail hasil panen pada transaksi Anda</span>
            </article>
        </section>

        <section class="customer-history" id="riwayat" aria-labelledby="customer-history-title">
            <div class="dashboard-section-heading">
                <h2 id="customer-history-title">Riwayat Pembelian &amp; Traceability</h2>
                <p>Setiap item terhubung ke lot panen dan batch budidayanya.</p>
            </div>

            <?php if (!$orders): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum ada transaksi</h3>
                    <p>Riwayat pembelian dan informasi traceability akan muncul di sini setelah transaksi tercatat.</p>
                </article>
            <?php else: ?>
                <div class="customer-order-list">
                    <?php foreach ($orders as $id_penjualan => $order): ?>
                        <article class="dashboard-panel customer-order">
                            <div class="dashboard-panel-heading customer-order-heading">
                                <div>
                                    <h2>Transaksi #<?= (int) $id_penjualan; ?></h2>
                                    <p><?= date('d/m/Y H:i', strtotime($order['tanggal'])); ?> · <?= number_format($order['berat'], 2, ',', '.'); ?> kg</p>
                                </div>
                                <strong class="customer-order-total">Rp <?= number_format($order['total'], 0, ',', '.'); ?></strong>
                            </div>
                            <div class="dashboard-table-wrap">
                                <table class="dashboard-table customer-table">
                                    <thead>
                                        <tr>
                                            <th>Produk</th>
                                            <th>Batch</th>
                                            <th>Tanggal Panen</th>
                                            <th>Grade</th>
                                            <th>Berat</th>
                                            <th>Harga / kg</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($order['items'] as $item): ?>
                                            <tr>
                                                <td><strong><?= htmlspecialchars($item['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                                <td>#<?= (int) $item['id_batch']; ?></td>
                                                <td><?= date('d/m/Y', strtotime($item['tgl_panen'])); ?></td>
                                                <td><span class="table-status is-complete"><?= htmlspecialchars($item['grade'] ?: 'Belum dinilai', ENT_QUOTES, 'UTF-8'); ?></span></td>
                                                <td><?= number_format((float) $item['berat_kg'], 2, ',', '.'); ?> kg</td>
                                                <td>Rp <?= number_format((float) $item['harga_per_kg'], 0, ',', '.'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
