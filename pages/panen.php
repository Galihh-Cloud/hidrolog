<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

// 1. PROSES TAMBAH DATA PANEN (CREATE + OTOMATIS UPDATE STATUS BATCH JADI SELESAI)
if (isset($_POST['tambah'])) {
    $id_batch  = (int) $_POST['id_batch'];
    $tgl_panen = mysqli_real_escape_string($conn, $_POST['tgl_panen']);
    $berat_kg  = (float) $_POST['berat_kg'];
    $grade     = mysqli_real_escape_string($conn, $_POST['grade']);

    mysqli_begin_transaction($conn);
    try {
        $query_tambah = "INSERT INTO panen (tgl_panen, berat_kg, grade, id_batch) 
                         VALUES ('$tgl_panen', '$berat_kg', '$grade', '$id_batch')";
        if (!mysqli_query($conn, $query_tambah)) {
            throw new Exception(mysqli_error($conn));
        }

        $query_status = "UPDATE batch_tanam SET status = 'Selesai' WHERE id_batch = '$id_batch'";
        if (!mysqli_query($conn, $query_status)) {
            throw new Exception(mysqli_error($conn));
        }

        mysqli_commit($conn);
        header("Location: panen.php?pesan=berhasil_tambah");
        exit;
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $error = "Gagal mencatat hasil panen: " . $e->getMessage();
    }
}

// 2. PROSES UBAH DATA PANEN (UPDATE)
if (isset($_POST['update'])) {
    $id_panen  = (int) $_POST['id_panen'];
    $tgl_panen = mysqli_real_escape_string($conn, $_POST['tgl_panen']);
    $berat_kg  = (float) $_POST['berat_kg'];
    $grade     = mysqli_real_escape_string($conn, $_POST['grade']);

    $query_update = "UPDATE panen SET 
                        tgl_panen = '$tgl_panen',
                        berat_kg = '$berat_kg',
                        grade = '$grade'
                     WHERE id_panen = '$id_panen'";

    if (mysqli_query($conn, $query_update)) {
        header("Location: panen.php?pesan=berhasil_update");
        exit;
    } else {
        $error = "Gagal memperbarui data panen: " . mysqli_error($conn);
    }
}

// 3. PROSES HAPUS DATA PANEN (DELETE)
if (isset($_GET['hapus'])) {
    $id_hapus = (int) $_GET['hapus'];
    try {
        mysqli_query($conn, "DELETE FROM panen WHERE id_panen = '$id_hapus'");
        header("Location: panen.php?pesan=berhasil_hapus");
        exit;
    } catch (mysqli_sql_exception $e) {
        $error = "Data panen #$id_hapus tidak bisa dihapus karena sudah tercatat dalam transaksi penjualan pelanggan.";
    }
}

// 4. AMBIL DATA UNTUK FORM EDIT
$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    $res_edit = mysqli_query($conn, "SELECT panen.*, batch_tanam.id_batch, tanaman.nama_tanaman, instalasi.nama_instalasi
                                     FROM panen
                                     JOIN batch_tanam ON panen.id_batch = batch_tanam.id_batch
                                     JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
                                     JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
                                     WHERE panen.id_panen = '$id_edit'");
    $data_edit = mysqli_fetch_assoc($res_edit);
}

// 5. AMBIL BATCH YANG BELUM SELESAI UNTUK DROPDOWN PANEN BARU
$result_batch = mysqli_query($conn, "SELECT batch_tanam.id_batch, batch_tanam.jumlah_bibit, batch_tanam.estimasi_panen,
                                            tanaman.nama_tanaman, instalasi.nama_instalasi
                                     FROM batch_tanam
                                     JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
                                     JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
                                     WHERE batch_tanam.status != 'Selesai'
                                     ORDER BY batch_tanam.id_batch DESC");

// 6. AMBIL RIWAYAT PANEN + HITUNG SISA STOK YANG BELUM TERJUAL
$result_panen = mysqli_query($conn, "SELECT p.*, b.id_batch, b.jumlah_bibit, t.nama_tanaman, i.nama_instalasi,
                                            COALESCE(SUM(dp.berat_kg), 0) AS berat_terjual
                                     FROM panen p
                                     JOIN batch_tanam b ON p.id_batch = b.id_batch
                                     JOIN tanaman t ON b.id_tanaman = t.id_tanaman
                                     JOIN instalasi i ON b.id_instalasi = i.id_instalasi
                                     LEFT JOIN detail_penjualan dp ON p.id_panen = dp.id_panen
                                     GROUP BY p.id_panen
                                     ORDER BY p.tgl_panen DESC, p.id_panen DESC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Panen - Hydrolog</title>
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
            <a href="hama.php">Hama &amp; Penyakit</a>
            <a href="panen.php" aria-current="page">Data Panen</a>
            <a href="tanaman.php">Data Tanaman</a>
            <a href="instalasi.php">Instalasi Kebun</a>
            <a href="pesanan.php">Pesanan</a>
        </nav>
    </header>

    <main class="page-content">
        <h1>Pencatatan &amp; Hasil Panen</h1>
        <p>Catat hasil panen dari batch tanam untuk memperbarui status siklus dan ketersediaan stok katalog.</p>

        <?php if (isset($_GET['pesan'])): ?>
            <p style="color: green;">
                <?php
                if ($_GET['pesan'] == 'berhasil_tambah') echo "Hasil panen berhasil dicatat dan status batch otomatis diperbarui menjadi Selesai!";
                elseif ($_GET['pesan'] == 'berhasil_update') echo "Data hasil panen berhasil diperbarui!";
                elseif ($_GET['pesan'] == 'berhasil_hapus') echo "Data hasil panen berhasil dihapus!";
                ?>
            </p>
        <?php endif; ?>

        <?php if (isset($error)): ?>
            <p style="color: red;"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <!-- FORM TAMBAH / EDIT PANEN -->
        <h3><?= $data_edit ? "Edit Data Hasil Panen" : "Catat Hasil Panen Baru"; ?></h3>
        <form method="POST" action="panen.php">
            <?php if ($data_edit): ?>
                <input type="hidden" name="id_panen" value="<?= $data_edit['id_panen']; ?>">
                <label>Batch Tanam:</label><br>
                <input type="text" readonly value="Batch #<?= $data_edit['id_batch']; ?> - <?= htmlspecialchars($data_edit['nama_tanaman']); ?> (<?= htmlspecialchars($data_edit['nama_instalasi']); ?>)"><br><br>
            <?php else: ?>
                <label>Pilih Batch Tanam yang Dipanen:</label><br>
                <select name="id_batch" required>
                    <option value="">-- Pilih Batch Aktif --</option>
                    <?php while ($b = mysqli_fetch_assoc($result_batch)): ?>
                        <option value="<?= $b['id_batch']; ?>">
                            Batch #<?= $b['id_batch']; ?> - <?= htmlspecialchars($b['nama_tanaman']); ?> (<?= htmlspecialchars($b['nama_instalasi']); ?> | <?= $b['jumlah_bibit']; ?> bibit | Est: <?= $b['estimasi_panen']; ?>)
                        </option>
                    <?php endwhile; ?>
                </select><br><br>
            <?php endif; ?>

            <label>Tanggal Panen:</label><br>
            <input type="date" name="tgl_panen" required value="<?= $data_edit ? $data_edit['tgl_panen'] : date('Y-m-d'); ?>"><br><br>

            <label>Berat Bersih Panen (kg):</label><br>
            <input type="number" step="0.01" min="0.01" name="berat_kg" required placeholder="Contoh: 4.50" value="<?= $data_edit ? $data_edit['berat_kg'] : ''; ?>"><br><br>

            <label>Grade / Kualitas Panen:</label><br>
            <select name="grade" required>
                <?php
                $daftar_grade = ['Grade A (Super)', 'Grade B (Standar)', 'Grade C (Sortir)'];
                foreach ($daftar_grade as $gr):
                ?>
                    <option value="<?= $gr; ?>" <?= ($data_edit && $data_edit['grade'] == $gr) ? 'selected' : ''; ?>><?= $gr; ?></option>
                <?php endforeach; ?>
            </select><br><br>

            <?php if ($data_edit): ?>
                <button type="submit" name="update">Simpan Perubahan</button>
                <a href="panen.php">Batal</a>
            <?php else: ?>
                <button type="submit" name="tambah">Simpan Hasil Panen</button>
            <?php endif; ?>
        </form>

        <hr>

        <!-- TABEL RIWAYAT PANEN -->
        <h3>Riwayat &amp; Stok Hasil Panen</h3>
        <div class="data-table-wrap">
            <table class="data-table data-table-wide">
                <thead>
                    <tr>
                        <th>Lot Panen</th>
                        <th>Batch &amp; Tanaman</th>
                        <th>Instalasi</th>
                        <th>Tgl Panen</th>
                        <th>Berat Panen</th>
                        <th>Sisa Stok</th>
                        <th>Grade</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = mysqli_fetch_assoc($result_panen)): 
                        $sisa_stok = max(0, (float) $row['berat_kg'] - (float) $row['berat_terjual']);
                    ?>
                    <tr>
                        <td>#<?= $row['id_panen']; ?></td>
                        <td><strong><?= htmlspecialchars($row['nama_tanaman']); ?></strong> <small>(Batch #<?= $row['id_batch']; ?>)</small></td>
                        <td><?= htmlspecialchars($row['nama_instalasi']); ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tgl_panen'])); ?></td>
                        <td><strong><?= number_format((float) $row['berat_kg'], 2, ',', '.'); ?> kg</strong></td>
                        <td>
                            <span class="table-status <?= $sisa_stok > 0 ? 'is-complete' : 'is-cancelled'; ?>">
                                <?= number_format($sisa_stok, 2, ',', '.'); ?> kg
                            </span>
                        </td>
                        <td><?= htmlspecialchars($row['grade'] ?: '—'); ?></td>
                        <td>
                            <a href="panen.php?edit=<?= $row['id_panen']; ?>">Edit</a>
                            <a href="panen.php?hapus=<?= $row['id_panen']; ?>" onclick="return confirm('Yakin ingin menghapus data panen ini?');">Hapus</a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>