<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

$error = '';

// 1. TAMBAH DATA BAHAN BARU (+ INSERT KE TABEL ANAK BENIH / NUTRISI / MEDIA_TANAM)
if (isset($_POST['tambah_bahan'])) {
    $nama_bahan   = mysqli_real_escape_string($conn, $_POST['nama_bahan']);
    $kategori     = mysqli_real_escape_string($conn, $_POST['kategori']);
    $satuan       = mysqli_real_escape_string($conn, $_POST['satuan']);
    $stok         = (float) $_POST['stok'];
    $harga_satuan = (float) $_POST['harga_satuan'];

    mysqli_begin_transaction($conn);
    try {
        $q_bahan = "INSERT INTO bahan (nama_bahan, kategori, satuan, stok, harga_satuan)
                    VALUES ('$nama_bahan', '$kategori', '$satuan', '$stok', '$harga_satuan')";
        if (!mysqli_query($conn, $q_bahan)) {
            throw new Exception(mysqli_error($conn));
        }
        $id_bahan_baru = mysqli_insert_id($conn);

        if ($kategori === 'Benih') {
            $varietas       = mysqli_real_escape_string($conn, $_POST['varietas']);
            $daya_kecambah  = (float) $_POST['daya_kecambah'];
            $q_sub = "INSERT INTO benih (id_bahan, varietas, daya_kecambah)
                      VALUES ('$id_bahan_baru', '$varietas', '$daya_kecambah')";
        } elseif ($kategori === 'Nutrisi') {
            $jenis_larutan   = mysqli_real_escape_string($conn, $_POST['jenis_larutan']);
            $konsentrasi_ppm = (int) $_POST['konsentrasi_ppm'];
            $q_sub = "INSERT INTO nutrisi (id_bahan, jenis_larutan, konsentrasi_ppm)
                      VALUES ('$id_bahan_baru', '$jenis_larutan', '$konsentrasi_ppm')";
        } elseif ($kategori === 'Media Tanam') {
            $jenis_media = mysqli_real_escape_string($conn, $_POST['jenis_media']);
            $ukuran      = mysqli_real_escape_string($conn, $_POST['ukuran']);
            $q_sub = "INSERT INTO media_tanam (id_bahan, jenis_media, ukuran)
                      VALUES ('$id_bahan_baru', '$jenis_media', '$ukuran')";
        } else {
            throw new Exception("Kategori bahan tidak valid.");
        }

        if (!mysqli_query($conn, $q_sub)) {
            throw new Exception(mysqli_error($conn));
        }

        mysqli_commit($conn);
        header("Location: bahan.php?pesan=berhasil_bahan");
        exit;
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $error = "Gagal menambah data bahan: " . $e->getMessage();
    }
}

// 2. HAPUS DATA BAHAN
if (isset($_GET['hapus_bahan'])) {
    $id_hapus = (int) $_GET['hapus_bahan'];
    mysqli_begin_transaction($conn);
    try {
        mysqli_query($conn, "DELETE FROM benih WHERE id_bahan = '$id_hapus'");
        mysqli_query($conn, "DELETE FROM nutrisi WHERE id_bahan = '$id_hapus'");
        mysqli_query($conn, "DELETE FROM media_tanam WHERE id_bahan = '$id_hapus'");
        if (!mysqli_query($conn, "DELETE FROM bahan WHERE id_bahan = '$id_hapus'")) {
            throw new Exception(mysqli_error($conn));
        }
        mysqli_commit($conn);
        header("Location: bahan.php?pesan=hapus_bahan");
        exit;
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $error = "Bahan tidak bisa dihapus karena sudah tercatat pada riwayat pemakaian batch.";
    }
}

// 3. CATAT PEMAKAIAN BAHAN PER BATCH (+ OTOMATIS POTONG STOK DI PHP)
if (isset($_POST['pakai_bahan'])) {
    $id_batch = (int) $_POST['id_batch'];
    $id_bahan = (int) $_POST['id_bahan'];
    $jumlah   = (float) $_POST['jumlah'];
    $tanggal  = mysqli_real_escape_string($conn, $_POST['tanggal']);

    $q_cek = mysqli_query($conn, "SELECT nama_bahan, stok, satuan FROM bahan WHERE id_bahan = '$id_bahan'");
    $d_cek = mysqli_fetch_assoc($q_cek);

    if (!$d_cek) {
        $error = "Data bahan tidak ditemukan.";
    } elseif ($jumlah <= 0 || $jumlah > (float) $d_cek['stok']) {
        $error = "Jumlah pemakaian melebihi stok tersedia (" . $d_cek['stok'] . " " . $d_cek['satuan'] . ")!";
    } else {
        mysqli_begin_transaction($conn);
        try {
            $q_pakai = "INSERT INTO pemakaian_bahan (id_batch, id_bahan, jumlah, tanggal)
                        VALUES ('$id_batch', '$id_bahan', '$jumlah', '$tanggal')";
            if (!mysqli_query($conn, $q_pakai)) {
                throw new Exception(mysqli_error($conn));
            }

            $q_kurang = "UPDATE bahan SET stok = stok - $jumlah WHERE id_bahan = '$id_bahan'";
            if (!mysqli_query($conn, $q_kurang)) {
                throw new Exception(mysqli_error($conn));
            }

            mysqli_commit($conn);
            header("Location: bahan.php?pesan=berhasil_pakai");
            exit;
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error = "Gagal mencatat pemakaian bahan: " . $e->getMessage();
        }
    }
}

// 4. HAPUS RIWAYAT PEMAKAIAN (+ KEMBALIKAN STOK)
if (isset($_GET['hapus_pakai'])) {
    $id_batch = (int) $_GET['batch'];
    $id_bahan = (int) $_GET['bahan'];
    $tanggal  = mysqli_real_escape_string($conn, $_GET['tgl']);

    $q_detail = mysqli_query($conn, "SELECT jumlah FROM pemakaian_bahan
                                     WHERE id_batch = '$id_batch' AND id_bahan = '$id_bahan' AND tanggal = '$tanggal'");
    $d_detail = mysqli_fetch_assoc($q_detail);

    if ($d_detail) {
        $jumlah_kembali = (float) $d_detail['jumlah'];
        mysqli_begin_transaction($conn);
        try {
            mysqli_query($conn, "DELETE FROM pemakaian_bahan
                                 WHERE id_batch = '$id_batch' AND id_bahan = '$id_bahan' AND tanggal = '$tanggal'");
            mysqli_query($conn, "UPDATE bahan SET stok = stok + $jumlah_kembali WHERE id_bahan = '$id_bahan'");
            mysqli_commit($conn);
            header("Location: bahan.php?pesan=hapus_pakai");
            exit;
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error = "Gagal menghapus riwayat pemakaian: " . $e->getMessage();
        }
    }
}

// 5. AMBIL DATA UNTUK TABEL & DROPDOWN
$result_bahan = mysqli_query($conn, "SELECT b.*,
                                            bn.varietas, bn.daya_kecambah,
                                            n.jenis_larutan, n.konsentrasi_ppm,
                                            m.jenis_media, m.ukuran
                                     FROM bahan b
                                     LEFT JOIN benih bn ON b.id_bahan = bn.id_bahan
                                     LEFT JOIN nutrisi n ON b.id_bahan = n.id_bahan
                                     LEFT JOIN media_tanam m ON b.id_bahan = m.id_bahan
                                     ORDER BY b.id_bahan DESC");

$result_bahan_dropdown = mysqli_query($conn, "SELECT id_bahan, nama_bahan, kategori, stok, satuan FROM bahan WHERE stok > 0 ORDER BY nama_bahan ASC");
$result_batch = mysqli_query($conn, "SELECT batch_tanam.id_batch, tanaman.nama_tanaman, instalasi.nama_instalasi
                                     FROM batch_tanam
                                     JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
                                     JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
                                     WHERE batch_tanam.status != 'Selesai'
                                     ORDER BY batch_tanam.id_batch DESC");

$result_pemakaian = mysqli_query($conn, "SELECT pb.*, b.nama_bahan, b.satuan, b.kategori, t.nama_tanaman
                                         FROM pemakaian_bahan pb
                                         JOIN bahan b ON pb.id_bahan = b.id_bahan
                                         JOIN batch_tanam bt ON pb.id_batch = bt.id_batch
                                         JOIN tanaman t ON bt.id_tanaman = t.id_tanaman
                                         ORDER BY pb.tanggal DESC, pb.id_batch DESC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bahan & Pemakaian - Hydrolog</title>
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
            <a href="bahan.php" aria-current="page">Bahan Kebun</a>
            <a href="hama.php">Hama &amp; Penyakit</a>
            <a href="panen.php">Data Panen</a>
            <a href="tanaman.php">Data Tanaman</a>
            <a href="instalasi.php">Instalasi Kebun</a>
            <a href="pesanan.php">Pesanan</a>
        </nav>
    </header>

    <main class="page-content">
        <h1>Inventaris Bahan &amp; Pemakaian Batch</h1>
        <p>Kelola stok benih, nutrisi, dan media tanam serta catat pemakaiannya pada setiap siklus tanam.</p>

        <?php if (isset($_GET['pesan'])): ?>
            <p style="color: green;">
                <?php
                if ($_GET['pesan'] == 'berhasil_bahan') echo "Data bahan baru beserta detail kategorinya berhasil disimpan!";
                elseif ($_GET['pesan'] == 'hapus_bahan') echo "Data bahan berhasil dihapus!";
                elseif ($_GET['pesan'] == 'berhasil_pakai') echo "Pemakaian bahan tercatat dan stok otomatis berkurang!";
                elseif ($_GET['pesan'] == 'hapus_pakai') echo "Riwayat pemakaian dihapus dan stok bahan dikembalikan!";
                ?>
            </p>
        <?php endif; ?>

        <?php if ($error): ?>
            <p style="color: red;"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <!-- FORM 1: CATAT PEMAKAIAN BAHAN -->
        <h3>Catat Pemakaian Bahan untuk Batch</h3>
        <form method="POST" action="bahan.php">
            <label>Pilih Batch Tanam:</label><br>
            <select name="id_batch" required>
                <option value="">-- Pilih Batch Aktif --</option>
                <?php while ($bt = mysqli_fetch_assoc($result_batch)): ?>
                    <option value="<?= $bt['id_batch']; ?>">
                        Batch #<?= $bt['id_batch']; ?> - <?= htmlspecialchars($bt['nama_tanaman']); ?> (<?= htmlspecialchars($bt['nama_instalasi']); ?>)
                    </option>
                <?php endwhile; ?>
            </select><br><br>

            <label>Pilih Bahan (Stok Tersedia):</label><br>
            <select name="id_bahan" required>
                <option value="">-- Pilih Bahan --</option>
                <?php while ($bh = mysqli_fetch_assoc($result_bahan_dropdown)): ?>
                    <option value="<?= $bh['id_bahan']; ?>">
                        [<?= htmlspecialchars($bh['kategori']); ?>] <?= htmlspecialchars($bh['nama_bahan']); ?> (Sisa: <?= $bh['stok']; ?> <?= htmlspecialchars($bh['satuan']); ?>)
                    </option>
                <?php endwhile; ?>
            </select><br><br>

            <label>Jumlah Pemakaian:</label><br>
            <input type="number" step="0.01" min="0.01" name="jumlah" required placeholder="Contoh: 2.50"><br><br>

            <label>Tanggal Pemakaian:</label><br>
            <input type="date" name="tanggal" required value="<?= date('Y-m-d'); ?>"><br><br>

            <button type="submit" name="pakai_bahan">Simpan Pemakaian Bahan</button>
        </form>

        <hr>

        <!-- TABEL RIWAYAT PEMAKAIAN -->
        <h3>Riwayat Pemakaian Bahan</h3>
        <div class="data-table-wrap">
            <table class="data-table data-table-wide">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Batch &amp; Tanaman</th>
                        <th>Kategori</th>
                        <th>Nama Bahan</th>
                        <th>Jumlah Dipakai</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($pk = mysqli_fetch_assoc($result_pemakaian)): ?>
                    <tr>
                        <td><?= date('d/m/Y', strtotime($pk['tanggal'])); ?></td>
                        <td>Batch #<?= $pk['id_batch']; ?> - <?= htmlspecialchars($pk['nama_tanaman']); ?></td>
                        <td><?= htmlspecialchars($pk['kategori']); ?></td>
                        <td><strong><?= htmlspecialchars($pk['nama_bahan']); ?></strong></td>
                        <td><?= number_format((float) $pk['jumlah'], 2, ',', '.'); ?> <?= htmlspecialchars($pk['satuan']); ?></td>
                        <td>
                            <a href="bahan.php?hapus_pakai=1&batch=<?= $pk['id_batch']; ?>&bahan=<?= $pk['id_bahan']; ?>&tgl=<?= urlencode($pk['tanggal']); ?>" onclick="return confirm('Hapus catatan ini dan kembalikan stok bahan?');">Hapus</a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

        <hr>

        <!-- FORM 2: TAMBAH STOK BAHAN BARU -->
        <h3>Tambah Stok Bahan Baru</h3>
        <form method="POST" action="bahan.php">
            <label>Nama Bahan:</label><br>
            <input type="text" name="nama_bahan" required placeholder="Contoh: AB Mix Sayur Daun / Rockwool Cultilene"><br><br>

            <label>Kategori Bahan:</label><br>
            <select name="kategori" id="kategori_bahan" required onchange="tampilkanDetailKategori()">
                <option value="Benih">Benih</option>
                <option value="Nutrisi">Nutrisi</option>
                <option value="Media Tanam">Media Tanam</option>
            </select><br><br>

            <label>Satuan (contoh: gram, ml, liter, slab, pack):</label><br>
            <input type="text" name="satuan" required placeholder="Contoh: liter"><br><br>

            <label>Stok Awal:</label><br>
            <input type="number" step="0.01" min="0" name="stok" required placeholder="Contoh: 10"><br><br>

            <label>Harga Satuan (Rp):</label><br>
            <input type="number" step="100" min="0" name="harga_satuan" required placeholder="Contoh: 35000"><br><br>

            <!-- DETAIL KHUSUS BENIH -->
            <div id="detail_benih">
                <label>Varietas Benih:</label><br>
                <input type="text" name="varietas" placeholder="Contoh: Nauli F1"><br><br>
                <label>Daya Kecambah (%):</label><br>
                <input type="number" step="0.01" min="0" max="100" name="daya_kecambah" placeholder="Contoh: 92.5"><br><br>
            </div>

            <!-- DETAIL KHUSUS NUTRISI -->
            <div id="detail_nutrisi" style="display: none;">
                <label>Jenis Larutan:</label><br>
                <input type="text" name="jenis_larutan" placeholder="Contoh: Pekatan A & B Sayur Daun"><br><br>
                <label>Konsentrasi Standar (PPM):</label><br>
                <input type="number" min="0" name="konsentrasi_ppm" placeholder="Contoh: 1000"><br><br>
            </div>

            <!-- DETAIL KHUSUS MEDIA TANAM -->
            <div id="detail_media" style="display: none;">
                <label>Jenis Media:</label><br>
                <input type="text" name="jenis_media" placeholder="Contoh: Rockwool"><br><br>
                <label>Ukuran:</label><br>
                <input type="text" name="ukuran" placeholder="Contoh: 2.5 x 2.5 cm"><br><br>
            </div>

            <button type="submit" name="tambah_bahan">Simpan Bahan Baru</button>
        </form>

        <hr>

        <!-- TABEL DAFTAR STOK BAHAN -->
        <h3>Daftar Stok Bahan Kebun</h3>
        <div class="data-table-wrap">
            <table class="data-table data-table-wide">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nama Bahan</th>
                        <th>Kategori</th>
                        <th>Spesifikasi Detail</th>
                        <th>Stok Tersedia</th>
                        <th>Harga Satuan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = mysqli_fetch_assoc($result_bahan)): 
                        $detail = '—';
                        if ($row['kategori'] === 'Benih') {
                            $detail = "Varietas: " . htmlspecialchars($row['varietas'] ?? '-') . " (Kecambah: " . ($row['daya_kecambah'] ?? 0) . "%)";
                        } elseif ($row['kategori'] === 'Nutrisi') {
                            $detail = "Larutan: " . htmlspecialchars($row['jenis_larutan'] ?? '-') . " (" . ($row['konsentrasi_ppm'] ?? 0) . " ppm)";
                        } elseif ($row['kategori'] === 'Media Tanam') {
                            $detail = "Media: " . htmlspecialchars($row['jenis_media'] ?? '-') . " (" . htmlspecialchars($row['ukuran'] ?? '-') . ")";
                        }
                    ?>
                    <tr>
                        <td>#<?= $row['id_bahan']; ?></td>
                        <td><strong><?= htmlspecialchars($row['nama_bahan']); ?></strong></td>
                        <td><?= htmlspecialchars($row['kategori']); ?></td>
                        <td><small><?= $detail; ?></small></td>
                        <td>
                            <span class="table-status <?= (float) $row['stok'] > 0 ? 'is-complete' : 'is-cancelled'; ?>">
                                <?= number_format((float) $row['stok'], 2, ',', '.'); ?> <?= htmlspecialchars($row['satuan']); ?>
                            </span>
                        </td>
                        <td>Rp <?= number_format((float) $row['harga_satuan'], 0, ',', '.'); ?></td>
                        <td>
                            <a href="bahan.php?hapus_bahan=<?= $row['id_bahan']; ?>" onclick="return confirm('Yakin ingin menghapus bahan ini?');">Hapus</a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>

    <script>
        function tampilkanDetailKategori() {
            var kat = document.getElementById('kategori_bahan').value;
            document.getElementById('detail_benih').style.display   = (kat === 'Benih') ? 'block' : 'none';
            document.getElementById('detail_nutrisi').style.display = (kat === 'Nutrisi') ? 'block' : 'none';
            document.getElementById('detail_media').style.display   = (kat === 'Media Tanam') ? 'block' : 'none';
        }
    </script>
</body>
</html>