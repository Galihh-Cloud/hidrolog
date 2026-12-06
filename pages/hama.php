<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

$error = '';

// 1. CATAT KEJADIAN SERANGAN HAMA PER BATCH (INSERT KE serangan_hama)
if (isset($_POST['tambah_serangan'])) {
    $id_batch         = (int) $_POST['id_batch'];
    $id_hama          = (int) $_POST['id_hama'];
    $tanggal          = mysqli_real_escape_string($conn, $_POST['tanggal']);
    $tingkat_serangan = mysqli_real_escape_string($conn, $_POST['tingkat_serangan']);
    $tindakan         = mysqli_real_escape_string($conn, $_POST['tindakan']);

    $q_serangan = "INSERT INTO serangan_hama (id_batch, id_hama, tanggal, tingkat_serangan, tindakan)
                   VALUES ('$id_batch', '$id_hama', '$tanggal', '$tingkat_serangan', '$tindakan')";

    if (mysqli_query($conn, $q_serangan)) {
        header("Location: hama.php?pesan=berhasil_serangan");
        exit;
    } else {
        $error = "Gagal mencatat serangan hama (pastikan kombinasi batch, hama, dan tanggal belum tercatat): " . mysqli_error($conn);
    }
}

// 2. HAPUS LOG SERANGAN HAMA
if (isset($_GET['hapus_serangan'])) {
    $id_batch = (int) $_GET['batch'];
    $id_hama  = (int) $_GET['hama'];
    $tanggal  = mysqli_real_escape_string($conn, $_GET['tgl']);

    if (mysqli_query($conn, "DELETE FROM serangan_hama WHERE id_batch = '$id_batch' AND id_hama = '$id_hama' AND tanggal = '$tanggal'")) {
        header("Location: hama.php?pesan=hapus_serangan");
        exit;
    } else {
        $error = "Gagal menghapus catatan serangan hama: " . mysqli_error($conn);
    }
}

// 3. TAMBAH DATA MASTER HAMA & PENYAKIT (INSERT KE hama_penyakit)
if (isset($_POST['tambah_hama'])) {
    $nama_hama  = mysqli_real_escape_string($conn, $_POST['nama_hama']);
    $jenis      = mysqli_real_escape_string($conn, $_POST['jenis']);
    $gejala     = mysqli_real_escape_string($conn, $_POST['gejala']);
    $penanganan = mysqli_real_escape_string($conn, $_POST['penanganan']);

    $q_hama = "INSERT INTO hama_penyakit (nama_hama, jenis, gejala, penanganan)
               VALUES ('$nama_hama', '$jenis', '$gejala', '$penanganan')";

    if (mysqli_query($conn, $q_hama)) {
        header("Location: hama.php?pesan=berhasil_hama");
        exit;
    } else {
        $error = "Gagal menambah master hama/penyakit: " . mysqli_error($conn);
    }
}

// 4. HAPUS DATA MASTER HAMA & PENYAKIT
if (isset($_GET['hapus_hama'])) {
    $id_hapus = (int) $_GET['hapus_hama'];
    try {
        mysqli_query($conn, "DELETE FROM hama_penyakit WHERE id_hama = '$id_hapus'");
        header("Location: hama.php?pesan=hapus_hama");
        exit;
    } catch (mysqli_sql_exception $e) {
        $error = "Data hama/penyakit tidak bisa dihapus karena masih dipakai pada riwayat serangan batch.";
    }
}

// 5. AMBIL DATA UNTUK DROPDOWN & TABEL
$result_batch = mysqli_query($conn, "SELECT batch_tanam.id_batch, tanaman.nama_tanaman, instalasi.nama_instalasi
                                     FROM batch_tanam
                                     JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
                                     JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
                                     WHERE batch_tanam.status != 'Selesai'
                                     ORDER BY batch_tanam.id_batch DESC");

$result_hama_dropdown = mysqli_query($conn, "SELECT id_hama, nama_hama, jenis FROM hama_penyakit ORDER BY nama_hama ASC");
$result_hama          = mysqli_query($conn, "SELECT * FROM hama_penyakit ORDER BY id_hama ASC");

$result_serangan = mysqli_query($conn, "SELECT sh.*, hp.nama_hama, hp.jenis, t.nama_tanaman, i.nama_instalasi
                                        FROM serangan_hama sh
                                        JOIN hama_penyakit hp ON sh.id_hama = hp.id_hama
                                        JOIN batch_tanam bt ON sh.id_batch = bt.id_batch
                                        JOIN tanaman t ON bt.id_tanaman = t.id_tanaman
                                        JOIN instalasi i ON bt.id_instalasi = i.id_instalasi
                                        ORDER BY sh.tanggal DESC, sh.id_batch DESC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hama & Penyakit - Hydrolog</title>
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
            <a href="monitoring.php">Monitoring Nutrisi</a>
            <a href="bahan.php">Bahan Kebun</a>
            <a href="hama.php" aria-current="page">Hama &amp; Penyakit</a>
            <a href="panen.php">Data Panen</a>
            <a href="tanaman.php">Data Tanaman</a>
            <a href="instalasi.php">Instalasi Kebun</a>
            <a href="pesanan.php">Pesanan</a>
        </nav>
    </header>

    <main class="page-content">
        <h1>Pemantauan Hama &amp; Penyakit Tanaman</h1>
        <p>Catat kejadian serangan hama/penyakit pada batch tanam serta kelola panduan penanganannya.</p>

        <?php if (isset($_GET['pesan'])): ?>
            <p style="color: green;">
                <?php
                if ($_GET['pesan'] == 'berhasil_serangan') echo "Catatan serangan hama berhasil disimpan!";
                elseif ($_GET['pesan'] == 'hapus_serangan') echo "Catatan serangan hama berhasil dihapus!";
                elseif ($_GET['pesan'] == 'berhasil_hama') echo "Data master hama/penyakit berhasil ditambahkan!";
                elseif ($_GET['pesan'] == 'hapus_hama') echo "Data master hama/penyakit berhasil dihapus!";
                ?>
            </p>
        <?php endif; ?>

        <?php if ($error): ?>
            <p style="color: red;"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <!-- FORM 1: CATAT SERANGAN HAMA PADA BATCH -->
        <h3>Catat Kejadian Serangan Hama / Penyakit</h3>
        <form method="POST" action="hama.php">
            <label>Pilih Batch Tanam:</label><br>
            <select name="id_batch" required>
                <option value="">-- Pilih Batch Aktif --</option>
                <?php while ($bt = mysqli_fetch_assoc($result_batch)): ?>
                    <option value="<?= $bt['id_batch']; ?>">
                        Batch #<?= $bt['id_batch']; ?> - <?= htmlspecialchars($bt['nama_tanaman']); ?> (<?= htmlspecialchars($bt['nama_instalasi']); ?>)
                    </option>
                <?php endwhile; ?>
            </select><br><br>

            <label>Jenis Hama / Penyakit:</label><br>
            <select name="id_hama" required>
                <option value="">-- Pilih Hama / Penyakit --</option>
                <?php while ($hp = mysqli_fetch_assoc($result_hama_dropdown)): ?>
                    <option value="<?= $hp['id_hama']; ?>">
                        [<?= htmlspecialchars($hp['jenis']); ?>] <?= htmlspecialchars($hp['nama_hama']); ?>
                    </option>
                <?php endwhile; ?>
            </select><br><br>

            <label>Tanggal Ditemukan:</label><br>
            <input type="date" name="tanggal" required value="<?= date('Y-m-d'); ?>"><br><br>

            <label>Tingkat Serangan:</label><br>
            <select name="tingkat_serangan" required>
                <option value="Ringan">Ringan</option>
                <option value="Sedang">Sedang</option>
                <option value="Berat">Berat</option>
            </select><br><br>

            <label>Tindakan Penanganan yang Dilakukan:</label><br>
            <input type="text" name="tindakan" required placeholder="Contoh: Pemangkasan daun terinfeksi & semprot pestisida nabati"><br><br>

            <button type="submit" name="tambah_serangan">Simpan Catatan Serangan</button>
        </form>

        <hr>

        <!-- TABEL RIWAYAT SERANGAN HAMA -->
        <h3>Riwayat Serangan Hama pada Batch</h3>
        <div class="data-table-wrap">
            <table class="data-table data-table-wide">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Batch &amp; Tanaman</th>
                        <th>Hama / Penyakit</th>
                        <th>Tingkat</th>
                        <th>Tindakan Penanganan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($sh = mysqli_fetch_assoc($result_serangan)): 
                        $badge = 'is-processing';
                        if ($sh['tingkat_serangan'] === 'Ringan') $badge = 'is-complete';
                        elseif ($sh['tingkat_serangan'] === 'Berat') $badge = 'is-warning';
                    ?>
                    <tr>
                        <td><?= date('d/m/Y', strtotime($sh['tanggal'])); ?></td>
                        <td>Batch #<?= $sh['id_batch']; ?> - <?= htmlspecialchars($sh['nama_tanaman']); ?> <small>(<?= htmlspecialchars($sh['nama_instalasi']); ?>)</small></td>
                        <td><strong><?= htmlspecialchars($sh['nama_hama']); ?></strong> <small>(<?= htmlspecialchars($sh['jenis']); ?>)</small></td>
                        <td><span class="table-status <?= $badge; ?>"><?= htmlspecialchars($sh['tingkat_serangan']); ?></span></td>
                        <td><?= htmlspecialchars($sh['tindakan']); ?></td>
                        <td>
                            <a href="hama.php?hapus_serangan=1&batch=<?= $sh['id_batch']; ?>&hama=<?= $sh['id_hama']; ?>&tgl=<?= urlencode($sh['tanggal']); ?>" onclick="return confirm('Yakin ingin menghapus catatan serangan ini?');">Hapus</a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

        <hr>

        <!-- FORM 2: TAMBAH DATA MASTER HAMA & PENYAKIT -->
        <h3>Tambah Data Master Hama / Penyakit</h3>
        <form method="POST" action="hama.php">
            <label>Nama Hama / Penyakit:</label><br>
            <input type="text" name="nama_hama" required placeholder="Contoh: Kutu Daun (Aphids) / Busuk Akar"><br><br>

            <label>Kategori:</label><br>
            <select name="jenis" required>
                <option value="Hama">Hama</option>
                <option value="Penyakit">Penyakit</option>
            </select><br><br>

            <label>Gejala Umum:</label><br>
            <textarea name="gejala" rows="2" required placeholder="Contoh: Daun mengeriting, menguning, terdapat koloni serangga kecil di balik daun"></textarea><br><br>

            <label>Standar Penanganan:</label><br>
            <textarea name="penanganan" rows="2" required placeholder="Contoh: Isolasi tanaman, semprot larutan neem oil, bersihkan instalasi"></textarea><br><br>

            <button type="submit" name="tambah_hama">Simpan Master Hama / Penyakit</button>
        </form>

        <hr>

        <!-- TABEL DAFTAR MASTER HAMA & PENYAKIT -->
        <h3>Daftar Master Hama &amp; Penyakit</h3>
        <div class="data-table-wrap">
            <table class="data-table data-table-wide">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nama Hama / Penyakit</th>
                        <th>Kategori</th>
                        <th>Gejala</th>
                        <th>Standar Penanganan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = mysqli_fetch_assoc($result_hama)): ?>
                    <tr>
                        <td>#<?= $row['id_hama']; ?></td>
                        <td><strong><?= htmlspecialchars($row['nama_hama']); ?></strong></td>
                        <td><?= htmlspecialchars($row['jenis']); ?></td>
                        <td><?= htmlspecialchars($row['gejala']); ?></td>
                        <td><?= htmlspecialchars($row['penanganan']); ?></td>
                        <td>
                            <a href="hama.php?hapus_hama=<?= $row['id_hama']; ?>" onclick="return confirm('Yakin ingin menghapus master hama/penyakit ini?');">Hapus</a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>