<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

//proses tambah data (create)
if (isset($_POST['tambah'])) {
    $tgl_semai    = mysqli_real_escape_string($conn, $_POST['tgl_semai']);
    $tgl_tanam    = mysqli_real_escape_string($conn, $_POST['tgl_tanam']);
    $jumlah_bibit = (int) $_POST['jumlah_bibit'];
    $status       = mysqli_real_escape_string($conn, $_POST['status']);
    $id_tanaman   = (int) $_POST['id_tanaman'];
    $id_instalasi = (int) $_POST['id_instalasi'];

    //mengambil umur_panen_hari dari tabel tanaman & kapasitas_lubang dari tabel instalasi
    $q_tanaman   = mysqli_query($conn, "SELECT umur_panen_hari FROM tanaman WHERE id_tanaman = '$id_tanaman'");
    $d_tanaman   = mysqli_fetch_assoc($q_tanaman);

    $q_instalasi = mysqli_query($conn, "SELECT kapasitas_lubang FROM instalasi WHERE id_instalasi = '$id_instalasi'");
    $d_instalasi = mysqli_fetch_assoc($q_instalasi);

    if ($jumlah_bibit > $d_instalasi['kapasitas_lubang']) {
        $error = "Jumlah bibit ($jumlah_bibit) melebihi kapasitas instalasi (" . $d_instalasi['kapasitas_lubang'] . " lubang)!";
    } else {
        //menghitung estimasi panen otomatis: tgl_tanam + umur_panen_hari
        $umur_hari      = (int) $d_tanaman['umur_panen_hari'];
        $estimasi_panen = date('Y-m-d', strtotime($tgl_tanam . " + $umur_hari days"));

        $query_tambah = "INSERT INTO batch_tanam (tgl_tanam, tgl_semai, estimasi_panen, jumlah_bibit, status, id_tanaman, id_instalasi) 
                         VALUES ('$tgl_tanam', '$tgl_semai', '$estimasi_panen', '$jumlah_bibit', '$status', '$id_tanaman', '$id_instalasi')";

        if (mysqli_query($conn, $query_tambah)) {
            header("Location: batch.php?pesan=berhasil_tambah");
            exit;
        } else {
            $error = "Gagal menambah batch tanam: " . mysqli_error($conn);
        }
    }
}

//proses ubah data (update)
if (isset($_POST['update'])) {
    $id_batch     = (int) $_POST['id_batch'];
    $tgl_semai    = mysqli_real_escape_string($conn, $_POST['tgl_semai']);
    $tgl_tanam    = mysqli_real_escape_string($conn, $_POST['tgl_tanam']);
    $jumlah_bibit = (int) $_POST['jumlah_bibit'];
    $status       = mysqli_real_escape_string($conn, $_POST['status']);
    $id_tanaman   = (int) $_POST['id_tanaman'];
    $id_instalasi = (int) $_POST['id_instalasi'];

    $q_tanaman   = mysqli_query($conn, "SELECT umur_panen_hari FROM tanaman WHERE id_tanaman = '$id_tanaman'");
    $d_tanaman   = mysqli_fetch_assoc($q_tanaman);

    $q_instalasi = mysqli_query($conn, "SELECT kapasitas_lubang FROM instalasi WHERE id_instalasi = '$id_instalasi'");
    $d_instalasi = mysqli_fetch_assoc($q_instalasi);

    if ($jumlah_bibit > $d_instalasi['kapasitas_lubang']) {
        $error = "Jumlah bibit ($jumlah_bibit) melebihi kapasitas instalasi (" . $d_instalasi['kapasitas_lubang'] . " lubang)!";
    } else {
        $umur_hari      = (int) $d_tanaman['umur_panen_hari'];
        $estimasi_panen = date('Y-m-d', strtotime($tgl_tanam . " + $umur_hari days"));

        $query_update = "UPDATE batch_tanam SET 
                            tgl_semai = '$tgl_semai',
                            tgl_tanam = '$tgl_tanam',
                            estimasi_panen = '$estimasi_panen',
                            jumlah_bibit = '$jumlah_bibit',
                            status = '$status',
                            id_tanaman = '$id_tanaman',
                            id_instalasi = '$id_instalasi'
                         WHERE id_batch = '$id_batch'";

        if (mysqli_query($conn, $query_update)) {
            header("Location: batch.php?pesan=berhasil_update");
            exit;
        } else {
            $error = "Gagal mengubah batch tanam: " . mysqli_error($conn);
        }
    }
}

//proses hapus data (delete)
if (isset($_GET['hapus'])) {
    $id_hapus = (int) $_GET['hapus'];
    $query_hapus = "DELETE FROM batch_tanam WHERE id_batch = '$id_hapus'";

    try {
        mysqli_query($conn, $query_hapus);
        header("Location: batch.php?pesan=berhasil_hapus");
        exit;
    } catch (mysqli_sql_exception $e) {
        $error = "Batch #$id_hapus tidak bisa dihapus karena sudah memiliki data monitoring nutrisi, pemakaian bahan, atau panen.";
    }
}

//ambil data untuk form edit
$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    $res_edit = mysqli_query($conn, "SELECT * FROM batch_tanam WHERE id_batch = '$id_edit'");
    $data_edit = mysqli_fetch_assoc($res_edit);
}

//ambil daya dropdown & data tabel batch (join 3 tabel)
$result_tanaman   = mysqli_query($conn, "SELECT * FROM tanaman ORDER BY nama_tanaman ASC");
$result_instalasi = mysqli_query($conn, "SELECT * FROM instalasi ORDER BY nama_instalasi ASC");
$result_batch     = mysqli_query($conn, "SELECT batch_tanam.*, tanaman.nama_tanaman, instalasi.nama_instalasi 
                                         FROM batch_tanam 
                                         JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman 
                                         JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi 
                                         ORDER BY batch_tanam.id_batch DESC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Batch Tanam - Hydrolog</title>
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
            <a href="batch.php" aria-current="page">Batch Tanam</a>
            <a href="panen.php">Panen</a>
            <a href="monitoring.php">Monitoring Nutrisi</a>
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
    <h1>Manajemen Batch Tanam</h1>
    <p>Kelola siklus tanam, kapasitas instalasi, dan estimasi panen kebun.</p>

    <?php if (isset($_GET['pesan'])): ?>
        <p style="color: green;">
            <?php
            if ($_GET['pesan'] == 'berhasil_tambah') echo "Batch tanam baru berhasil ditambahkan (estimasi panen dihitung otomatis)!";
            elseif ($_GET['pesan'] == 'berhasil_update') echo "Data batch tanam berhasil diperbarui!";
            elseif ($_GET['pesan'] == 'berhasil_hapus') echo "Data batch tanam berhasil dihapus!";
            ?>
        </p>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <p style="color: red;"><?= $error; ?></p>
    <?php endif; ?>

    <!-- FORM TAMBAH / EDIT BATCH -->
    <h3><?= $data_edit ? "Edit Batch Tanam" : "Buat Batch Tanam Baru"; ?></h3>
    <form method="POST" action="batch.php">
        <?php if ($data_edit): ?>
            <input type="hidden" name="id_batch" value="<?= $data_edit['id_batch']; ?>">
        <?php endif; ?>

        <label>Pilih Tanaman:</label><br>
        <select name="id_tanaman" required>
            <option value="">-- Pilih Tanaman --</option>
            <?php while ($tan = mysqli_fetch_assoc($result_tanaman)): ?>
                <option value="<?= $tan['id_tanaman']; ?>" <?= ($data_edit && $data_edit['id_tanaman'] == $tan['id_tanaman']) ? 'selected' : ''; ?>>
                    <?= htmlspecialchars($tan['nama_tanaman']); ?> (Panen: <?= $tan['umur_panen_hari']; ?> hari)
                </option>
            <?php endwhile; ?>
        </select><br><br>

        <label>Pilih Instalasi:</label><br>
        <select name="id_instalasi" required>
            <option value="">-- Pilih Instalasi --</option>
            <?php while ($ins = mysqli_fetch_assoc($result_instalasi)): ?>
                <option value="<?= $ins['id_instalasi']; ?>" <?= ($data_edit && $data_edit['id_instalasi'] == $ins['id_instalasi']) ? 'selected' : ''; ?>>
                    <?= htmlspecialchars($ins['nama_instalasi']); ?> (Kapasitas: <?= $ins['kapasitas_lubang']; ?> lubang)
                </option>
            <?php endwhile; ?>
        </select><br><br>

        <label>Tanggal Semai:</label><br>
        <input type="date" name="tgl_semai" required value="<?= $data_edit ? $data_edit['tgl_semai'] : ''; ?>"><br><br>

        <label>Tanggal Pindah Tanam:</label><br>
        <input type="date" name="tgl_tanam" required value="<?= $data_edit ? $data_edit['tgl_tanam'] : ''; ?>"><br><br>

        <label>Jumlah Bibit (Lubang Terpakai):</label><br>
        <input type="number" name="jumlah_bibit" required value="<?= $data_edit ? $data_edit['jumlah_bibit'] : ''; ?>"><br><br>

        <label>Status Batch:</label><br>
        <select name="status" required>
            <?php
            $daftar_status = ['Semai', 'Tumbuh', 'Panen', 'Selesai'];
            foreach ($daftar_status as $st):
            ?>
                <option value="<?= $st; ?>" <?= ($data_edit && $data_edit['status'] == $st) ? 'selected' : ''; ?>><?= $st; ?></option>
            <?php endforeach; ?>
        </select><br><br>

        <?php if ($data_edit): ?>
            <button type="submit" name="update">Simpan Perubahan</button>
            <a href="batch.php">Batal</a>
        <?php else: ?>
            <button type="submit" name="tambah">Simpan Batch Tanam</button>
        <?php endif; ?>
    </form>

    <hr>

    <!-- TABEL DAFTAR BATCH TANAM -->
    <h3>Daftar Batch Tanam</h3>
    <div class="data-table-wrap">
    <table class="data-table data-table-wide data-table-batch">
        <thead>
            <tr>
                <th>ID Batch</th>
                <th>Tanaman</th>
                <th>Instalasi</th>
                <th>Tgl Semai</th>
                <th>Tgl Tanam</th>
                <th>Estimasi Panen</th>
                <th>Jumlah Bibit</th>
                <th>Status</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = mysqli_fetch_assoc($result_batch)): ?>
            <tr>
                <td>#<?= $row['id_batch']; ?></td>
                <td><?= htmlspecialchars($row['nama_tanaman']); ?></td>
                <td><?= htmlspecialchars($row['nama_instalasi']); ?></td>
                <td><?= $row['tgl_semai']; ?></td>
                <td><?= $row['tgl_tanam']; ?></td>
                <td><strong><?= $row['estimasi_panen']; ?></strong></td>
                <td><?= $row['jumlah_bibit']; ?> bibit</td>
                <td><span class="table-status <?= in_array($row['status'], ['Panen', 'Selesai'], true) ? 'is-complete' : ''; ?>"><?= htmlspecialchars($row['status']); ?></span></td>
                <td>
                    <a href="batch.php?edit=<?= $row['id_batch']; ?>">Edit</a>
                    <a href="batch.php?hapus=<?= $row['id_batch']; ?>" onclick="return confirm('Yakin ingin menghapus batch ini?');">Hapus</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    </div>
    </main>
</body>
</html>