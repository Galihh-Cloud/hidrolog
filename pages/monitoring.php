<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

// 1. PROSES TAMBAH DATA (CREATE)
if (isset($_POST['tambah'])) {
    $id_batch  = (int) $_POST['id_batch'];
    $tanggal   = mysqli_real_escape_string($conn, $_POST['tanggal']);
    $ph        = (float) $_POST['ph'];
    $ppm       = (int) $_POST['ppm'];
    $suhu_air  = (float) $_POST['suhu_air'];
    $catatan   = mysqli_real_escape_string($conn, $_POST['catatan']);

    $query_tambah = "INSERT INTO monitoring_nutrisi (tanggal, ph, ppm, suhu_air, catatan, id_batch) 
                     VALUES ('$tanggal', '$ph', '$ppm', '$suhu_air', '$catatan', '$id_batch')";

    if (mysqli_query($conn, $query_tambah)) {
        header("Location: monitoring.php?pesan=berhasil_tambah");
        exit;
    } else {
        $error = "Gagal menyimpan data monitoring: " . mysqli_error($conn);
    }
}

// 2. PROSES HAPUS DATA MONITORING (DELETE)
if (isset($_GET['hapus'])) {
    $id_hapus = (int) $_GET['hapus'];
    try {
        mysqli_query($conn, "DELETE FROM monitoring_nutrisi WHERE id_monitoring = '$id_hapus'");
        header("Location: monitoring.php?pesan=berhasil_hapus");
        exit;
    } catch (mysqli_sql_exception $e) {
        $error = "Data monitoring gagal dihapus: " . $e->getMessage();
    }
}

// 3. AMBIL DAFTAR BATCH AKTIF UNTUK DROPDOWN
$result_batch = mysqli_query($conn, "SELECT batch_tanam.id_batch, tanaman.nama_tanaman, instalasi.nama_instalasi,
                                            tanaman.ph_min, tanaman.ph_max, tanaman.ppm_min, tanaman.ppm_max
                                     FROM batch_tanam 
                                     JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman 
                                     JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi 
                                     WHERE batch_tanam.status != 'Selesai'
                                     ORDER BY batch_tanam.id_batch DESC");

// 4. AMBIL DATA MONITORING (JOIN batch_tanam, tanaman, instalasi)
$result_monitoring = mysqli_query($conn, "SELECT m.*, b.id_batch, t.nama_tanaman, t.ph_min, t.ph_max, t.ppm_min, t.ppm_max, 
                                                 i.nama_instalasi
                                          FROM monitoring_nutrisi m
                                          JOIN batch_tanam b ON m.id_batch = b.id_batch
                                          JOIN tanaman t ON b.id_tanaman = t.id_tanaman
                                          JOIN instalasi i ON b.id_instalasi = i.id_instalasi
                                          ORDER BY m.tanggal DESC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring Nutrisi - Hydrolog</title>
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
            <a href="dashboard.php">Ringkasan</a>
            <a href="batch.php">Batch Tanam</a>
            <a href="panen.php">Panen</a>
            <a href="monitoring.php" aria-current="page">Monitoring Nutrisi</a>
            <a href="bahan.php">Inventaris Bahan</a>
            <a href="pemakaian.php">Pemakaian Bahan</a>
            <a href="hama.php">Hama &amp; Penyakit</a>
            <a href="tanaman.php">Data Tanaman</a>
            <a href="sistem.php">Sistem Hidroponik</a>
            <a href="instalasi.php">Instalasi Kebun</a>
            <a href="pelanggan_admin.php">Data Pelanggan</a>
            <a href="pesanan.php">Pesanan</a>
        </nav>
    </header>
    <main class="page-content">
    <h1>Monitoring Nutrisi &amp; Lingkungan Harian</h1>
    <p>Catat kondisi air dan pastikan parameter nutrisi tetap sesuai kebutuhan tanaman.</p>

    <?php if (isset($_GET['pesan'])): ?>
        <p style="color: green;">
            <?php
            if ($_GET['pesan'] == 'berhasil_tambah') echo "Log monitoring nutrisi berhasil disimpan!";
            elseif ($_GET['pesan'] == 'berhasil_hapus') echo "Log monitoring berhasil dihapus!";
            ?>
        </p>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <p style="color: red;"><?= $error; ?></p>
    <?php endif; ?>

    <!-- FORM INPUT MONITORING HARIAN -->
    <h3>Catat Pengecekan Harian</h3>
    <form method="POST" action="monitoring.php">
        <label>Pilih Batch Tanam:</label><br>
        <select name="id_batch" required>
            <option value="">-- Pilih Batch --</option>
            <?php while ($b = mysqli_fetch_assoc($result_batch)): ?>
                <option value="<?= $b['id_batch']; ?>">
                    Batch #<?= $b['id_batch']; ?> - <?= htmlspecialchars($b['nama_tanaman']); ?> (<?= htmlspecialchars($b['nama_instalasi']); ?> | Ideal: pH <?= $b['ph_min']; ?>-<?= $b['ph_max']; ?>, PPM <?= $b['ppm_min']; ?>-<?= $b['ppm_max']; ?>)
                </option>
            <?php endwhile; ?>
        </select><br><br>

        <label>Waktu Pengecekan:</label><br>
        <input type="datetime-local" name="tanggal" required value="<?= date('Y-m-d\TH:i'); ?>"><br><br>

        <label>pH Terukur (contoh: 6.0):</label><br>
        <input type="number" step="0.01" name="ph" required><br><br>

        <label>PPM / TDS Terukur:</label><br>
        <input type="number" name="ppm" required><br><br>

        <label>Suhu Air (°C):</label><br>
        <input type="number" step="0.1" name="suhu_air" required><br><br>

        <label>Catatan Kondisi:</label><br>
        <input type="text" name="catatan" placeholder="Contoh: Air jernih, akar sehat"><br><br>

        <button type="submit" name="tambah">Simpan Log Monitoring</button>
    </form>

    <hr>

    <!-- TABEL RIWAYAT MONITORING -->
    <h3>Riwayat Pengecekan Nutrisi</h3>
    <div class="data-table-wrap">
    <table class="data-table data-table-wide data-table-monitoring">
        <thead>
            <tr>
                <th>Waktu Cek</th>
                <th>Batch & Tanaman</th>
                <th>pH Ukur (Ideal)</th>
                <th>PPM Ukur (Ideal)</th>
                <th>Suhu Air</th>
                <th>Status Nutrisi</th>
                <th>Catatan</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = mysqli_fetch_assoc($result_monitoring)): 
                $ph_ok  = ($row['ph'] >= $row['ph_min'] && $row['ph'] <= $row['ph_max']);
                $ppm_ok = ($row['ppm'] >= $row['ppm_min'] && $row['ppm'] <= $row['ppm_max']);
                $ideal  = ($ph_ok && $ppm_ok);
            ?>
            <tr>
                <td><?= $row['tanggal']; ?></td>
                <td>#<?= $row['id_batch']; ?> - <?= htmlspecialchars($row['nama_tanaman']); ?> (<?= htmlspecialchars($row['nama_instalasi']); ?>)</td>
                <td><?= $row['ph']; ?> <small>(<?= $row['ph_min']; ?>-<?= $row['ph_max']; ?>)</small></td>
                <td><?= $row['ppm']; ?> ppm <small>(<?= $row['ppm_min']; ?>-<?= $row['ppm_max']; ?>)</small></td>
                <td><?= $row['suhu_air']; ?> °C</td>
                <td>
                    <?php if ($ideal): ?>
                        <span class="table-status is-complete">IDEAL</span>
                    <?php else: ?>
                        <span class="table-status is-warning">PERLU PENYESUAIAN</span>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($row['catatan']); ?></td>
                <td>
                    <a href="monitoring.php?hapus=<?= $row['id_monitoring']; ?>" onclick="return confirm('Yakin ingin menghapus log monitoring ini?');">Hapus</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    </div>
    </main>
</body>
</html>