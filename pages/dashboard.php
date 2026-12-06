<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');

require '../config/koneksi.php';

$is_admin = $_SESSION['role'] === 'admin';
$id_user_login = (int) $_SESSION['id_user'];

if ($is_admin) {
    $active_batches = mysqli_query($conn, "SELECT COUNT(*) AS total FROM batch_tanam WHERE status IN ('Semai', 'Tumbuh')");
} else {
    $active_batches = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS total FROM batch_tanam
         JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
         WHERE batch_tanam.status IN ('Semai', 'Tumbuh') AND instalasi.id_user = $id_user_login"
    );
}
if (!$active_batches) {
    die("Gagal memuat ringkasan dashboard: " . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}

$stats = ['active_batches' => mysqli_fetch_assoc($active_batches)['total']];

if ($is_admin) {
    $customer_count = mysqli_query($conn, 'SELECT COUNT(*) AS total FROM pelanggan');
    $active_order_count = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS total FROM penjualan
         WHERE status_pesanan IN ('Diproses', 'Dikemas', 'Dikirim')"
    );
    $inventory_count = mysqli_query($conn, 'SELECT COUNT(*) AS total FROM bahan');
    $recent_orders = mysqli_query(
        $conn,
        "SELECT penjualan.id_penjualan, penjualan.tanggal, penjualan.status_pesanan,
                pelanggan.nama_pelanggan
         FROM penjualan
         JOIN pelanggan ON pelanggan.id_pelanggan = penjualan.id_pelanggan
         ORDER BY penjualan.tanggal DESC, penjualan.id_penjualan DESC
         LIMIT 5"
    );
    $inventory_items = mysqli_query(
        $conn,
        'SELECT nama_bahan, stok, satuan FROM bahan ORDER BY nama_bahan LIMIT 5'
    );

    if (!$customer_count || !$active_order_count || !$inventory_count || !$recent_orders || !$inventory_items) {
        die('Gagal memuat ringkasan admin: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
    }

    $stats['customers'] = mysqli_fetch_assoc($customer_count)['total'];
    $stats['active_orders'] = mysqli_fetch_assoc($active_order_count)['total'];
    $stats['inventory_items'] = mysqli_fetch_assoc($inventory_count)['total'];
} else {
    $plant_count = mysqli_query($conn, 'SELECT COUNT(*) AS total FROM tanaman');
    $installation_count = mysqli_query($conn, "SELECT COUNT(*) AS total FROM instalasi WHERE id_user = $id_user_login");
    $harvest_weight = mysqli_query(
        $conn,
        "SELECT COALESCE(SUM(panen.berat_kg), 0) AS total
         FROM panen
         JOIN batch_tanam ON panen.id_batch = batch_tanam.id_batch
         JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
         WHERE instalasi.id_user = $id_user_login"
    );
    $recent_batches = mysqli_query(
        $conn,
        "SELECT batch_tanam.id_batch, batch_tanam.estimasi_panen, batch_tanam.status,
                tanaman.nama_tanaman, instalasi.nama_instalasi
         FROM batch_tanam
         JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
         JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
         WHERE instalasi.id_user = $id_user_login
         ORDER BY batch_tanam.id_batch DESC
         LIMIT 5"
    );
    $recent_monitoring = mysqli_query(
        $conn,
        "SELECT monitoring_nutrisi.tanggal, monitoring_nutrisi.ph, monitoring_nutrisi.ppm,
                tanaman.nama_tanaman, batch_tanam.id_batch
         FROM monitoring_nutrisi
         JOIN batch_tanam ON monitoring_nutrisi.id_batch = batch_tanam.id_batch
         JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
         JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
         WHERE instalasi.id_user = $id_user_login
         ORDER BY monitoring_nutrisi.tanggal DESC
         LIMIT 4"
    );
    $recent_harvests = mysqli_query(
        $conn,
        "SELECT panen.id_panen, panen.tgl_panen, panen.berat_kg, panen.grade,
                batch_tanam.id_batch, tanaman.nama_tanaman
         FROM panen
         JOIN batch_tanam ON panen.id_batch = batch_tanam.id_batch
         JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
         JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
         WHERE instalasi.id_user = $id_user_login
         ORDER BY panen.tgl_panen DESC, panen.id_panen DESC
         LIMIT 5"
    );

    if (!$plant_count || !$installation_count || !$harvest_weight || !$recent_batches || !$recent_monitoring || !$recent_harvests) {
        die('Gagal memuat ringkasan petani: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
    }

    $stats['plants'] = mysqli_fetch_assoc($plant_count)['total'];
    $stats['installations'] = mysqli_fetch_assoc($installation_count)['total'];
    $stats['harvest_weight'] = mysqli_fetch_assoc($harvest_weight)['total'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ringkasan Kebun - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header">
        <div class="header-inner">
            <a class="brand" href="dashboard.php">
                <span class="brand-mark" aria-hidden="true">♧</span>
                <span class="brand-name">Hydro<span>log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span>
            </a>
            <div class="header-actions">
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?></span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>
    <main class="page-content dashboard-content">
        <section class="dashboard-intro">
            <div>
                <span class="eyebrow"><?= $is_admin ? 'Ringkasan Pengelolaan' : 'Ringkasan Kebun'; ?></span>
                <h1>Selamat datang, <?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?></h1>
                <p><?= $is_admin
                    ? 'Pantau pelanggan, pesanan, stok inventaris, dan aktivitas kebun.'
                    : 'Pantau siklus tanam, kondisi nutrisi, dan kapasitas kebun Anda.'; ?></p>
            </div>
            <img class="dashboard-intro-mascot" src="../assets/images/hydrolog-mascot.png" alt="" aria-hidden="true">
            <a class="dashboard-primary-action" href="<?= $is_admin ? 'pesanan.php' : 'batch.php'; ?>">
                <?= $is_admin ? 'Kelola Pesanan' : '＋ Mulai Batch Tanam'; ?>
            </a>
        </section>

        <section class="dashboard-stats" aria-label="<?= $is_admin ? 'Statistik pengelolaan' : 'Statistik kebun'; ?>">
            <?php if ($is_admin): ?>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Pelanggan</span>
                    <strong><?= number_format((int) $stats['customers']); ?></strong>
                    <span class="dashboard-stat-note">Terdaftar di sistem</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Pesanan Aktif</span>
                    <strong><?= number_format((int) $stats['active_orders']); ?></strong>
                    <span class="dashboard-stat-note">Perlu dipantau</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Item Bahan</span>
                    <strong><?= number_format((int) $stats['inventory_items']); ?></strong>
                    <span class="dashboard-stat-note">Jenis bahan inventaris</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Batch Berjalan</span>
                    <strong><?= number_format((int) $stats['active_batches']); ?></strong>
                    <span class="dashboard-stat-note">Siklus belum dipanen</span>
                </article>
            <?php else: ?>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Batch Berjalan</span>
                    <strong><?= number_format((int) $stats['active_batches']); ?></strong>
                    <span class="dashboard-stat-note">Siklus belum dipanen</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Jenis Tanaman</span>
                    <strong><?= number_format((int) $stats['plants']); ?></strong>
                    <span class="dashboard-stat-note">Terdaftar di katalog master</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Unit Instalasi</span>
                    <strong><?= number_format((int) $stats['installations']); ?></strong>
                    <span class="dashboard-stat-note">Milik kebun Anda</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Total Hasil Panen</span>
                    <strong><?= number_format((float) $stats['harvest_weight'], 2, ',', '.'); ?></strong>
                    <span class="dashboard-stat-note">kg tercatat dari batch Anda</span>
                </article>
            <?php endif; ?>
        </section>

        <section class="dashboard-overview<?= $is_admin ? '' : ' dashboard-overview-farmer'; ?>" aria-label="<?= $is_admin ? 'Ringkasan operasional' : 'Aktivitas kebun terkini'; ?>">
            <?php if ($is_admin): ?>
                <article class="dashboard-panel">
                    <div class="dashboard-panel-heading">
                        <div>
                            <h2>Pesanan Terbaru</h2>
                            <p>Pantau transaksi dan status pengiriman.</p>
                        </div>
                        <a href="pesanan.php">Semua pesanan <span aria-hidden="true">→</span></a>
                    </div>
                    <div class="dashboard-table-wrap">
                        <table class="dashboard-table">
                            <thead>
                                <tr>
                                    <th>Pelanggan</th>
                                    <th>Tanggal</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (mysqli_num_rows($recent_orders) === 0): ?>
                                    <tr><td class="dashboard-empty" colspan="3">Belum ada pesanan.</td></tr>
                                <?php else: ?>
                                    <?php while ($order = mysqli_fetch_assoc($recent_orders)): ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($order['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <span>Pesanan #<?= (int) $order['id_penjualan']; ?></span>
                                            </td>
                                            <td><?= date('d/m/Y', strtotime($order['tanggal'])); ?></td>
                                            <td><span class="dashboard-status <?= $order['status_pesanan'] === 'Selesai' ? 'is-complete' : 'is-active'; ?>"><?= htmlspecialchars($order['status_pesanan'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="dashboard-panel">
                    <div class="dashboard-panel-heading">
                        <div>
                            <h2>Inventaris Bahan</h2>
                            <p>Ringkasan stok bahan kebun.</p>
                        </div>
                        <a href="bahan.php">Kelola bahan <span aria-hidden="true">→</span></a>
                    </div>
                    <div class="dashboard-table-wrap">
                        <table class="dashboard-table">
                            <thead>
                                <tr>
                                    <th>Nama Bahan</th>
                                    <th>Stok</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (mysqli_num_rows($inventory_items) === 0): ?>
                                    <tr><td class="dashboard-empty" colspan="2">Belum ada bahan inventaris.</td></tr>
                                <?php else: ?>
                                    <?php while ($item = mysqli_fetch_assoc($inventory_items)): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($item['nama_bahan'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                            <td><?= number_format((float) $item['stok'], 2, ',', '.'); ?> <?= htmlspecialchars($item['satuan'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </article>
            <?php else: ?>
            <article class="dashboard-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>Batch Tanam Terbaru</h2>
                        <p>Lihat perkembangan siklus dan estimasi panen.</p>
                    </div>
                    <a href="batch.php">Semua batch <span aria-hidden="true">→</span></a>
                </div>
                <div class="dashboard-table-wrap">
                    <table class="dashboard-table">
                        <thead>
                            <tr>
                                <th>Tanaman</th>
                                <th>Instalasi</th>
                                <th>Estimasi Panen</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($recent_batches) === 0): ?>
                                <tr><td class="dashboard-empty" colspan="4">Belum ada batch tanam. Mulai siklus pertama Anda.</td></tr>
                            <?php else: ?>
                                <?php while ($batch = mysqli_fetch_assoc($recent_batches)): ?>
                                    <?php $is_complete = in_array($batch['status'], ['Panen', 'Selesai'], true); ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($batch['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                            <span>Batch #<?= (int) $batch['id_batch']; ?></span>
                                        </td>
                                        <td><?= htmlspecialchars($batch['nama_instalasi'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?= $batch['estimasi_panen'] ? date('d/m/Y', strtotime($batch['estimasi_panen'])) : '—'; ?></td>
                                        <td><span class="dashboard-status <?= $is_complete ? 'is-complete' : 'is-active'; ?>"><?= htmlspecialchars($batch['status'] ?: 'Belum diatur', ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>

            <article class="dashboard-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>Monitoring Nutrisi</h2>
                        <p>Pencatatan kondisi terbaru.</p>
                    </div>
                    <a href="monitoring.php">Buka monitoring <span aria-hidden="true">→</span></a>
                </div>
                <div class="dashboard-monitoring-list">
                    <?php if (mysqli_num_rows($recent_monitoring) === 0): ?>
                        <p class="dashboard-empty">Belum ada catatan nutrisi.</p>
                    <?php else: ?>
                        <?php while ($entry = mysqli_fetch_assoc($recent_monitoring)): ?>
                            <article class="dashboard-monitoring-item">
                                <div>
                                    <strong><?= htmlspecialchars($entry['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <span>Batch #<?= (int) $entry['id_batch']; ?> · <?= date('d/m/Y H:i', strtotime($entry['tanggal'])); ?></span>
                                </div>
                                <div class="dashboard-nutrient-values">
                                    <span>pH <strong><?= $entry['ph'] !== null ? htmlspecialchars($entry['ph'], ENT_QUOTES, 'UTF-8') : '—'; ?></strong></span>
                                    <span>PPM <strong><?= $entry['ppm'] !== null ? number_format((int) $entry['ppm']) : '—'; ?></strong></span>
                                </div>
                            </article>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </div>
            </article>

            <article class="dashboard-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>Panen Terbaru</h2>
                        <p>Hasil panen aktual yang tercatat per lot.</p>
                    </div>
                    <a href="panen.php">Semua panen <span aria-hidden="true">→</span></a>
                </div>
                <div class="dashboard-table-wrap">
                    <table class="dashboard-table">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Tanaman</th>
                                <th>Berat</th>
                                <th>Grade</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($recent_harvests) === 0): ?>
                                <tr><td class="dashboard-empty" colspan="4">Belum ada hasil panen yang tercatat.</td></tr>
                            <?php else: ?>
                                <?php while ($harvest = mysqli_fetch_assoc($recent_harvests)): ?>
                                    <tr>
                                        <td><?= date('d/m/Y', strtotime($harvest['tgl_panen'])); ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($harvest['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                            <span>Batch #<?= (int) $harvest['id_batch']; ?> · Lot #<?= (int) $harvest['id_panen']; ?></span>
                                        </td>
                                        <td><?= number_format((float) $harvest['berat_kg'], 2, ',', '.'); ?> kg</td>
                                        <td><?= htmlspecialchars($harvest['grade'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>
            <?php endif; ?>
        </section>

    </main>
</body>
</html>