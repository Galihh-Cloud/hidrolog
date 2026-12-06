<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

function upload_gambar_tanaman(array $file, ?string $gambar_lama = null): array
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'filename' => $gambar_lama];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah gambar tanaman.'];
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Ukuran gambar maksimal 2 MB.'];
    }

    $allowed_mimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowed_mimes[$mime])) {
        return ['ok' => false, 'error' => 'Format gambar harus JPG, PNG, atau WEBP.'];
    }

    $folder = __DIR__ . '/../assets/images/tanaman/';
    if (!is_dir($folder)) {
        mkdir($folder, 0755, true);
    }

    $filename = 'tanaman_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed_mimes[$mime];
    if (!move_uploaded_file($file['tmp_name'], $folder . $filename)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file gambar ke server.'];
    }

    if ($gambar_lama && is_file($folder . $gambar_lama)) {
        unlink($folder . $gambar_lama);
    }

    return ['ok' => true, 'filename' => $filename];
}

// Tambah data (CREATE)
if (isset($_POST['tambah'])) {
    $nama_tanaman    = mysqli_real_escape_string($conn, $_POST['nama_tanaman']);
    $umur_panen_hari = (int) $_POST['umur_panen_hari'];
    $ph_min          = (float) $_POST['ph_min'];
    $ph_max          = (float) $_POST['ph_max'];
    $ppm_min         = (int) $_POST['ppm_min'];
    $ppm_max         = (int) $_POST['ppm_max'];

    $upload = upload_gambar_tanaman($_FILES['gambar'] ?? []);
    if (!$upload['ok']) {
        $error = $upload['error'];
    } else {
        $gambar_sql = $upload['filename'] ? "'" . mysqli_real_escape_string($conn, $upload['filename']) . "'" : "NULL";
        $query_tambah = "INSERT INTO tanaman (nama_tanaman, umur_panen_hari, ph_min, ph_max, ppm_min, ppm_max, gambar)
                         VALUES ('$nama_tanaman', '$umur_panen_hari', '$ph_min', '$ph_max', '$ppm_min', '$ppm_max', $gambar_sql)";

        if (mysqli_query($conn, $query_tambah)) {
            header("Location: tanaman.php?pesan=berhasil_tambah");
            exit;
        } else {
            $error = "Gagal menambah data: " . mysqli_error($conn);
        }
    }
}

// Ubah data (UPDATE)
if (isset($_POST['update'])) {
    $id_tanaman      = (int) $_POST['id_tanaman'];
    $nama_tanaman    = mysqli_real_escape_string($conn, $_POST['nama_tanaman']);
    $umur_panen_hari = (int) $_POST['umur_panen_hari'];
    $ph_min          = (float) $_POST['ph_min'];
    $ph_max          = (float) $_POST['ph_max'];
    $ppm_min         = (int) $_POST['ppm_min'];
    $ppm_max         = (int) $_POST['ppm_max'];

    $res_lama = mysqli_query($conn, "SELECT gambar FROM tanaman WHERE id_tanaman = '$id_tanaman'");
    $row_lama = mysqli_fetch_assoc($res_lama);
    $gambar_lama = $row_lama['gambar'] ?? null;

    $upload = upload_gambar_tanaman($_FILES['gambar'] ?? [], $gambar_lama);
    if (!$upload['ok']) {
        $error = $upload['error'];
    } else {
        $gambar_sql = $upload['filename'] ? "'" . mysqli_real_escape_string($conn, $upload['filename']) . "'" : "NULL";
        $query_update = "UPDATE tanaman SET 
                            nama_tanaman = '$nama_tanaman',
                            umur_panen_hari = '$umur_panen_hari',
                            ph_min = '$ph_min',
                            ph_max = '$ph_max',
                            ppm_min = '$ppm_min',
                            ppm_max = '$ppm_max',
                            gambar = $gambar_sql
                         WHERE id_tanaman = '$id_tanaman'";

        if (mysqli_query($conn, $query_update)) {
            header("Location: tanaman.php?pesan=berhasil_update");
            exit;
        } else {
            $error = "Gagal mengubah data: " . mysqli_error($conn);
        }
    }
}

// Hapus data (DELETE)
if (isset($_GET['hapus'])) {
    $id_hapus = (int) $_GET['hapus'];
    $res_hapus = mysqli_query($conn, "SELECT gambar FROM tanaman WHERE id_tanaman = '$id_hapus'");
    $row_hapus = mysqli_fetch_assoc($res_hapus);

    $query_hapus = "DELETE FROM tanaman WHERE id_tanaman = '$id_hapus'";
    if (mysqli_query($conn, $query_hapus)) {
        if (!empty($row_hapus['gambar'])) {
            $path = __DIR__ . '/../assets/images/tanaman/' . $row_hapus['gambar'];
            if (is_file($path)) {
                unlink($path);
            }
        }
        header("Location: tanaman.php?pesan=berhasil_hapus");
        exit;
    } else {
        $error = "Gagal menghapus data (kemungkinan tanaman masih dipakai di Batch Tanam): " . mysqli_error($conn);
    }
}

// Ambil data untuk form edit
$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    $res_edit = mysqli_query($conn, "SELECT * FROM tanaman WHERE id_tanaman = '$id_edit'");
    $data_edit = mysqli_fetch_assoc($res_edit);
}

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
            <a href="panen.php">Panen</a>
            <a href="monitoring.php">Monitoring Nutrisi</a>
            <a href="bahan.php">Inventaris Bahan</a>
            <a href="pemakaian.php">Pemakaian Bahan</a>
            <a href="hama.php">Hama &amp; Penyakit</a>
            <a href="tanaman.php" aria-current="page">Data Tanaman</a>
            <a href="sistem.php">Sistem Hidroponik</a>
            <a href="instalasi.php">Instalasi Kebun</a>
            <a href="pelanggan_admin.php">Data Pelanggan</a>
            <a href="pesanan.php">Pesanan</a>
        </nav>
    </header>
    <main class="page-content">
    <h1>Data Master Tanaman</h1>
    <p>Atur jenis tanaman, foto katalog, dan parameter pertumbuhan hidroponik yang ideal.</p>

    <?php if (isset($_GET['pesan'])): ?>
        <p style="color: green;">
            <?php
            if ($_GET['pesan'] == 'berhasil_tambah') echo "Data tanaman berhasil ditambahkan!";
            elseif ($_GET['pesan'] == 'berhasil_update') echo "Data tanaman berhasil diperbarui!";
            elseif ($_GET['pesan'] == 'berhasil_hapus') echo "Data tanaman berhasil dihapus!";
            ?>
        </p>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <p style="color: red;"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <h3><?= $data_edit ? "Edit Data Tanaman" : "Tambah Tanaman Baru"; ?></h3>
    <form method="POST" action="tanaman.php" enctype="multipart/form-data">
        <?php if ($data_edit): ?>
            <input type="hidden" name="id_tanaman" value="<?= $data_edit['id_tanaman']; ?>">
        <?php endif; ?>

        <label>Nama Tanaman:</label><br>
        <input type="text" name="nama_tanaman" required value="<?= $data_edit ? htmlspecialchars($data_edit['nama_tanaman'], ENT_QUOTES, 'UTF-8') : ''; ?>"><br><br>

        <label>Foto Tanaman (untuk Katalog Panen, JPG/PNG/WEBP maks 2MB):</label><br>
        <input type="file" name="gambar" accept="image/jpeg,image/png,image/webp"><br>
        <?php if (!empty($data_edit['gambar'])): ?>
            <small>Foto saat ini: <?= htmlspecialchars($data_edit['gambar'], ENT_QUOTES, 'UTF-8'); ?></small><br><br>
        <?php endif; ?>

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

    <h3>Daftar Tanaman</h3>
    <div class="data-table-wrap">
    <table class="data-table data-table-compact">
        <thead>
            <tr>
                <th>No</th>
                <th>Foto</th>
                <th>Nama Tanaman</th>
                <th>Umur Panen</th>
                <th>Rentang pH Ideal</th>
                <th>Rentang PPM Ideal</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php $no = 1; while ($row = mysqli_fetch_assoc($result_tanaman)): ?>
            <tr>
                <td><?= $no++; ?></td>
                <td>
                    <?php if (!empty($row['gambar'])): ?>
                        <img class="plant-thumb" src="../assets/images/tanaman/<?= htmlspecialchars($row['gambar'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($row['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?>">
                    <?php else: ?>
                        <span>—</span>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($row['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></td>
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