<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');

require '../config/koneksi.php';

$active_batches = mysqli_query($conn, "SELECT COUNT(*) AS total FROM batch_tanam WHERE status NOT IN ('Panen', 'Selesai')");
$plant_count = mysqli_query($conn, "SELECT COUNT(*) AS total FROM tanaman");
$installation_count = mysqli_query($conn, "SELECT COUNT(*) AS total FROM instalasi");
$monitoring_count = mysqli_query($conn, "SELECT COUNT(*) AS total FROM monitoring_nutrisi");
$recent_batches = mysqli_query(
    $conn,
    "SELECT batch_tanam.id_batch, batch_tanam.estimasi_panen, batch_tanam.status,
            tanaman.nama_tanaman, instalasi.nama_instalasi
     FROM batch_tanam
     JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
     JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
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
     ORDER BY monitoring_nutrisi.tanggal DESC
     LIMIT 4"
);

if (!$active_batches || !$plant_count || !$installation_count || !$monitoring_count || !$recent_batches || !$recent_monitoring) {
    die("Gagal memuat ringkasan dashboard: " . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}

$stats = [
    'active_batches' => mysqli_fetch_assoc($active_batches)['total'],
    'plants' => mysqli_fetch_assoc($plant_count)['total'],
    'installations' => mysqli_fetch_assoc($installation_count)['total'],
    'monitoring' => mysqli_fetch_assoc($monitoring_count)['total'],
];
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
       <nav class="app-nav" aria-label="Navigasi utama">
            <a href="dashboard.php" aria-current="page">Ringkasan</a>
            <a href="batch.php">Batch Tanam</a>
            <a href="monitoring.php">Monitoring Nutrisi</a>
            <a href="bahan.php">Bahan Kebun</a>
            <a href="hama.php">Hama &amp; Penyakit</a>
            <a href="panen.php">Data Panen</a>
            <a href="tanaman.php">Data Tanaman</a>
            <a href="instalasi.php">Instalasi Kebun</a>
            <a href="pesanan.php">Pesanan</a>
        </nav>
    </header>
    <main class="page-content dashboard-content">
        <section class="dashboard-intro">
            <div>
                <span class="eyebrow">Ringkasan Kebun</span>
                <h1>Selamat datang, <?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?></h1>
                <p>Pantau siklus tanam, kondisi nutrisi, dan kapasitas kebun Anda.</p>
            </div>
            <a class="dashboard-primary-action" href="batch.php">＋ Mulai Batch Tanam</a>
        </section>

        <section class="dashboard-stats" aria-label="Statistik kebun">
            <article class="dashboard-stat">
                <span class="dashboard-stat-label">Batch Berjalan</span>
                <strong><?= number_format((int) $stats['active_batches']); ?></strong>
                <span class="dashboard-stat-note">Siklus belum dipanen</span>
            </article>
            <article class="dashboard-stat">
                <span class="dashboard-stat-label">Jenis Tanaman</span>
                <strong><?= number_format((int) $stats['plants']); ?></strong>
                <span class="dashboard-stat-note">Terdaftar di kebun</span>
            </article>
            <article class="dashboard-stat">
                <span class="dashboard-stat-label">Unit Instalasi</span>
                <strong><?= number_format((int) $stats['installations']); ?></strong>
                <span class="dashboard-stat-note">Siap untuk siklus tanam</span>
            </article>
            <article class="dashboard-stat">
                <span class="dashboard-stat-label">Catatan Nutrisi</span>
                <strong><?= number_format((int) $stats['monitoring']); ?></strong>
                <span class="dashboard-stat-note">Total pencatatan monitoring</span>
            </article>
        </section>

        <section class="dashboard-overview" aria-label="Aktivitas kebun terkini">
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
                                    <?php $is_harvested = in_array($batch['status'], ['Panen', 'Selesai'], true); ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($batch['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                            <span>Batch #<?= (int) $batch['id_batch']; ?></span>
                                        </td>
                                        <td><?= htmlspecialchars($batch['nama_instalasi'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?= $batch['estimasi_panen'] ? date('d/m/Y', strtotime($batch['estimasi_panen'])) : '—'; ?></td>
                                        <td><span class="dashboard-status <?= $is_harvested ? 'is-complete' : 'is-active'; ?>"><?= htmlspecialchars($batch['status'] ?: 'Belum diatur', ENT_QUOTES, 'UTF-8'); ?></span></td>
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
        </section>

        <section class="dashboard-modules" aria-label="Akses modul kebun">
            <div class="dashboard-section-heading">
                <div>
                    <h2>Kelola Kebun</h2>
                    <p>Akses cepat ke modul operasional Hydrolog.</p>
                </div>
            </div>
            <div class="dashboard-grid">
                <article class="dashboard-card">
                    <span class="card-icon" aria-hidden="true">▦</span>
                    <h3>Batch Tanam</h3>
                    <p>Buat siklus tanam dan pantau estimasi waktu panen.</p>
                    <a href="batch.php">Kelola batch <span aria-hidden="true">→</span></a>
                </article>
                <article class="dashboard-card">
                    <span class="card-icon" aria-hidden="true">❖</span>
                    <h3>Data Panen</h3>
                    <p>Catat hasil panen batch dan pantau ketersediaan stok.</p>
                    <a href="panen.php">Kelola panen <span aria-hidden="true">→</span></a>
                </article>
                <article class="dashboard-card">
                    <span class="card-icon" aria-hidden="true">⌁</span>
                    <h3>Monitoring Nutrisi</h3>
                    <p>Catat pH, PPM, dan suhu air untuk menjaga tanaman.</p>
                    <a href="monitoring.php">Catat kondisi <span aria-hidden="true">→</span></a>
                </article>
                <article class="dashboard-card">
                    <span class="card-icon" aria-hidden="true">✿</span>
                    <h3>Data Tanaman</h3>
                    <p>Atur jenis tanaman dan standar parameter budidaya.</p>
                    <a href="tanaman.php">Lihat tanaman <span aria-hidden="true">→</span></a>
                </article>
                <article class="dashboard-card">
                    <span class="card-icon" aria-hidden="true">⌂</span>
                    <h3>Instalasi Kebun</h3>
                    <p>Kelola unit instalasi, kapasitas, dan sistem hidroponik.</p>
                    <a href="instalasi.php">Kelola instalasi <span aria-hidden="true">→</span></a>
                </article>
                <article class="dashboard-card">
                    <span class="card-icon" aria-hidden="true">▣</span>
                    <h3>Pesanan</h3>
                    <p>Perbarui status pesanan dan informasi pengiriman pelanggan.</p>
                    <a href="pesanan.php">Kelola pesanan <span aria-hidden="true">→</span></a>
                </article>
            </div>
        </section>
    </main>
</body>
</html>
