<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

//tambah data (create)
if (isset($_POST['tambah'])){
    $nama_tanaman       = mysqli_real_escape_string($conn, $_POST['nama_tanaman']);
    $umur_panen_hari    = (int) $_POST['umur_panen_hari'];
    $ph_min             = (float) $_POST['ph_min'];
    $ph_max             = (float) $_POST['ph_max'];
    $ppm_min            = (int) $_POST['ppm_min'];
    $ppm_max            = (int) $_POST['ppm_max'];

    if ($ph_min >= $ph_max || $ppm_min >= $ppm_max) {
        $error = "Nilai minimal pH dan PPM harus lebih kecil daripada nilai maksimalnya!";
    } else {
        $query_tambah = "INSERT INTO tanaman (nama_tanaman, umur_panen_hari, ph_min, ph_max, ppm_min, ppm_max)
                          VALUES ('$nama_tanaman', '$umur_panen_hari', '$ph_min', '$ph_max', '$ppm_min', '$ppm_max')";

        if (mysqli_query($conn, $query_tambah)){
            header("Location: tanaman.php?pesan=berhasil_tambah");
            exit;
        } else {
            $error = "Gagal menambah data: " . mysqli_error($conn);
        }
    }
}

//ubah data(update)
if (isset($_POST['update'])) {
    $id_tanaman         = (int) $_POST['id_tanaman'];
    $nama_tanaman       = mysqli_real_escape_string($conn, $_POST['nama_tanaman']);
    $umur_panen_hari    = (int) $_POST['umur_panen_hari'];
    $ph_min             = (float) $_POST['ph_min'];
    $ph_max             = (float) $_POST['ph_max'];
    $ppm_min            = (int) $_POST['ppm_min'];
    $ppm_max            = (int) $_POST['ppm_max'];

    if ($ph_min >= $ph_max || $ppm_min >= $ppm_max) {
        $error = "Nilai minimal pH dan PPM harus lebih kecil daripada nilai maksimalnya!";
    } else {
        $query_update = "UPDATE tanaman SET 
                            nama_tanaman = '$nama_tanaman',
                            umur_panen_hari = '$umur_panen_hari',
                            ph_min = '$ph_min',
                            ph_max = '$ph_max',
                            ppm_min = '$ppm_min',
                            ppm_max = '$ppm_max'
                        WHERE id_tanaman = '$id_tanaman'";

        if (mysqli_query($conn, $query_update)) {
            header("Location: tanaman.php?pesan=berhasil_update");
            exit;
        } else {
            $error = "Gagal mengubah data: " . mysqli_error($conn);
        }
    }
}

//hapus data(delete)
if (isset($_GET['hapus'])) {
    $id_hapus = (int) $_GET['hapus'];
    $query_hapus = "DELETE FROM tanaman WHERE id_tanaman = '$id_hapus'";

    if (mysqli_query($conn, $query_hapus)) {
        header("Location: tanaman.php?pesan=berhasil_hapus");
        exit;
    } else {
        $error = "Gagal menghapus data (kemungkinan tanaman masih dipakai di Batch Tanam): " . mysqli_error($conn);
    }
}

//ambil data untuk form edit(kalau klik edit)
$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    $res_edit = mysqli_query($conn, "SELECT * FROM tanaman WHERE id_tanaman = '$id_edit'");
    $data_edit = mysqli_fetch_assoc($res_edit);
}

//ambil semua data tanaman (read)
$result_tanaman = mysqli_query($conn, "SELECT * FROM tanaman ORDER BY id_tanaman ASC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Tanaman - Hydrolog</title>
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
            <a href="panen.php">Data Panen</a>
            <a href="tanaman.php" aria-current="page">Data Tanaman</a>
            <a href="instalasi.php">Instalasi Kebun</a>
            <a href="pesanan.php">Pesanan</a>
        </nav>
    </header>
    <main class="page-content">
    <h1>Data Master Tanaman</h1>
    <p>Atur jenis tanaman dan parameter pertumbuhan hidroponik yang ideal.</p>

    <!-- NOTIFIKASI SUKSES / ERROR -->
    <?php if (isset($_GET['pesan'])): ?>
        <p style="color: green;">
            <?php
            if ($_GET['pesan'] == 'berhasil_tambah') echo "Data tanaman berhasil ditambahkan!";
            elseif ($_GET['pesan'] == 'berhasil_update') echo "Data tanaman berhasil diperbarui!";
            elseif ($_GET['pesan'] == 'berhasil_hapus') echo "Data tanaman berhasil dihapus!";
            ?>
        </p>
    <?php endif;?>
    
    <?php if (isset($error)): ?>
        <p style="color: red;"><?= $error; ?></p>
    <?php endif; ?>

    <!--FORM TAMBAH / EDIT TANAMAN -->
    <h3><?= $data_edit ? "Edit Data Tanaman" : "Tambah Tanaman Baru"; ?></h3>
    <form method="POST" action="tanaman.php">
        <?php if ($data_edit): ?>
            <input type="hidden" name="id_tanaman" value="<?= $data_edit['id_tanaman']; ?>">
        <?php endif; ?>
         
        <label>Nama Tanaman:</label><br>
        <input type="text" name="nama_tanaman" required value="<?= $data_edit ? $data_edit['nama_tanaman'] : ''; ?>"><br><br>

        <label>Umur Panen (Hari):</label><br>
        <input type="number" name="umur_panen_hari" required value="<?= $data_edit ? $data_edit['umur_panen_hari'] : ''; ?>"><br><br>

        <label>pH Minimal (contoh: 5.5):</label><br>
        <input type="number" step="0.01" name="ph_min" required value="<?= $data_edit ? $data_edit['ph_min'] : ''; ?>"><br><br>

        <label>pH Maksimal (contoh: 6.5):</label><br>
        <input type="number" step="0.01" name="ph_max" required value="<?= $data_edit ? $data_edit['ph_max'] : ''; ?>"><br><br>

        <label>PPM Minimal:</label><br>
        <input type="number" name="ppm_min" required value="<?= $data_edit ? $data_edit['ppm_min'] : ''; ?>"><br><br>

        <label>PPM Maksimal:</label><br>
        <input type="number" name="ppm_max" required value="<?= $data_edit ? $data_edit['ppm_max'] : ''; ?>"><br><br>

        <?php if ($data_edit): ?>
            <button type="submit" name="update">Simpan Perubahan</button>
            <a href="tanaman.php">Batal</a>
        <?php else: ?>
            <button type="submit" name="tambah">Tambah Tanaman</button>
        <?php endif; ?>
    </form>

    <hr>

    <!--TABEL DAFTAR TANAMAN -->
    <h3>Daftar Tanaman</h3>
    <div class="data-table-wrap">
    <table class="data-table data-table-compact">
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Tanaman</th>
                <th>Umur Panen (Hari)</th>
                <th>Rentang pH Ideal</th>
                <th>Rentang PPM Ideal</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php $no = 1; while ($row = mysqli_fetch_assoc($result_tanaman)): ?>
            <tr>
                <td><?= $no++; ?></td>
                <td><?= htmlspecialchars($row['nama_tanaman']); ?></td>
                <td><?= $row['umur_panen_hari']; ?> hari</td>
                <td><?= $row['ph_min']; ?> - <?= $row['ph_max']; ?></td>
                <td><?= $row['ppm_min']; ?> - <?= $row['ppm_max']; ?> ppm</td>
                <td>
                    <a href="tanaman.php?edit=<?= $row['id_tanaman']; ?>">Edit</a>
                    <a href="tanaman.php?hapus=<?= $row['id_tanaman']; ?>" onclick="return confirm('Yakin ingin menghapus tanaman ini?');">Hapus</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    </div>
    </main>
</body>
</html>