<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

$id_user_login = (int) $_SESSION['id_user'];
$is_admin = $_SESSION['role'] === 'admin';

// proses tambah data (create)
if (isset($_POST['tambah'])) {
    $nama_instalasi   = mysqli_real_escape_string($conn, $_POST['nama_instalasi']);
    $lokasi           = mysqli_real_escape_string($conn, $_POST['lokasi']);
    $kapasitas_lubang = (int) $_POST['kapasitas_lubang'];
    $id_sistem        = (int) $_POST['id_sistem'];

    $query_tambah = "INSERT INTO instalasi (nama_instalasi, lokasi, kapasitas_lubang, id_sistem, id_user) 
                     VALUES ('$nama_instalasi', '$lokasi', '$kapasitas_lubang', '$id_sistem', '$id_user_login')";

    if (mysqli_query($conn, $query_tambah)) {
        header("Location: instalasi.php?pesan=berhasil_tambah");
        exit;
    } else {
        $error = "Gagal menambah data: " . mysqli_error($conn);
    }
}

// proses ubah data (update)
if (isset($_POST['update'])) {
    $id_instalasi     = (int) $_POST['id_instalasi'];
    $nama_instalasi   = mysqli_real_escape_string($conn, $_POST['nama_instalasi']);
    $lokasi           = mysqli_real_escape_string($conn, $_POST['lokasi']);
    $kapasitas_lubang = (int) $_POST['kapasitas_lubang'];
    $id_sistem        = (int) $_POST['id_sistem'];

    $where_owner = $is_admin ? "" : " AND (id_user = '$id_user_login' OR id_user IS NULL)";
    $query_update = "UPDATE instalasi SET 
                        nama_instalasi = '$nama_instalasi',
                        lokasi = '$lokasi',
                        kapasitas_lubang = '$kapasitas_lubang',
                        id_sistem = '$id_sistem'
                     WHERE id_instalasi = '$id_instalasi' $where_owner";

    if (mysqli_query($conn, $query_update)) {
        header("Location: instalasi.php?pesan=berhasil_update");
        exit;
    } else {
        $error = "Gagal mengubah data: " . mysqli_error($conn);
    }
}

// proses hapus data (delete)
if (isset($_GET['hapus'])) {
    $id_hapus = (int) $_GET['hapus'];
    $where_owner = $is_admin ? "" : " AND (id_user = '$id_user_login' OR id_user IS NULL)";
    $query_hapus = "DELETE FROM instalasi WHERE id_instalasi = '$id_hapus' $where_owner";

    if (mysqli_query($conn, $query_hapus)) {
        header("Location: instalasi.php?pesan=berhasil_hapus");
        exit;
    } else {
        $error = "Gagal menghapus data (kemungkinan instalasi masih dipakai di Batch Tanam): " . mysqli_error($conn);
    }
}

// ambil data untuk di edit
$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    $res_edit = mysqli_query($conn, "SELECT * FROM instalasi WHERE id_instalasi = '$id_edit'");
    $data_edit = mysqli_fetch_assoc($res_edit);
}

// ambil data dropdown sistem hidroponik & tabel instalasi (join)
$result_sistem = mysqli_query($conn, "SELECT * FROM sistem_hidroponik ORDER BY nama_sistem ASC");
$filter_instalasi = $is_admin ? "" : "WHERE instalasi.id_user = '$id_user_login' OR instalasi.id_user IS NULL";
$result_instalasi = mysqli_query($conn, "SELECT instalasi.*, sistem_hidroponik.nama_sistem, users.nama AS nama_pemilik, users.nama_kebun 
                                         FROM instalasi 
                                         JOIN sistem_hidroponik ON instalasi.id_sistem = sistem_hidroponik.id_sistem 
                                         LEFT JOIN users ON instalasi.id_user = users.id_user
                                         $filter_instalasi
                                         ORDER BY instalasi.id_instalasi ASC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Instalasi - Hydrolog</title>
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
    <main class="page-content">
    <h1>Data Master Instalasi Hidroponik</h1>
    <p>Kelola lokasi, kapasitas tanam, dan sistem hidroponik yang digunakan.</p>

    <?php if (isset($_GET['pesan'])): ?>
        <p style="color: green;">
            <?php
            if ($_GET['pesan'] == 'berhasil_tambah') echo "Data instalasi berhasil ditambahkan!";
            elseif ($_GET['pesan'] == 'berhasil_update') echo "Data instalasi berhasil diperbarui!";
            elseif ($_GET['pesan'] == 'berhasil_hapus') echo "Data instalasi berhasil dihapus!";
            ?>
        </p>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <p style="color: red;"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <!-- FORM TAMBAH / EDIT INSTALASI -->
    <h3><?= $data_edit ? "Edit Data Instalasi" : "Tambah Instalasi Baru"; ?></h3>
    <form method="POST" action="instalasi.php">
        <?php if ($data_edit): ?>
            <input type="hidden" name="id_instalasi" value="<?= $data_edit['id_instalasi']; ?>">
        <?php endif; ?>

        <label>Nama Instalasi (contoh: GH-A Rak 2):</label><br>
        <input type="text" name="nama_instalasi" required value="<?= $data_edit ? htmlspecialchars($data_edit['nama_instalasi'], ENT_QUOTES, 'UTF-8') : ''; ?>"><br><br>

        <label>Lokasi:</label><br>
        <input type="text" name="lokasi" required value="<?= $data_edit ? htmlspecialchars($data_edit['lokasi'], ENT_QUOTES, 'UTF-8') : ''; ?>"><br><br>

        <label>Kapasitas Lubang Tanam:</label><br>
        <input type="number" name="kapasitas_lubang" required value="<?= $data_edit ? (int) $data_edit['kapasitas_lubang'] : ''; ?>"><br><br>

        <label>Sistem Hidroponik:</label><br>
        <select name="id_sistem" required>
            <option value="">-- Pilih Sistem --</option>
            <?php while ($sis = mysqli_fetch_assoc($result_sistem)): ?>
                <option value="<?= $sis['id_sistem']; ?>" <?= ($data_edit && $data_edit['id_sistem'] == $sis['id_sistem']) ? 'selected' : ''; ?>>
                    <?= htmlspecialchars($sis['nama_sistem']); ?>
                </option>
            <?php endwhile; ?>
        </select><br><br>

        <?php if ($data_edit): ?>
            <button type="submit" name="update">Simpan Perubahan</button>
            <a href="instalasi.php">Batal</a>
        <?php else: ?>
            <button type="submit" name="tambah">Tambah Instalasi</button>
        <?php endif; ?>
    </form>

    <hr>

    <!-- TABEL DAFTAR INSTALASI -->
    <h3>Daftar Instalasi</h3>
    <div class="data-table-wrap">
    <table class="data-table data-table-compact">
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Instalasi</th>
                <th>Kebun / Pemilik</th>
                <th>Lokasi</th>
                <th>Kapasitas Lubang</th>
                <th>Sistem Hidroponik</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php $no = 1; while ($row = mysqli_fetch_assoc($result_instalasi)): ?>
            <tr>
                <td><?= $no++; ?></td>
                <td><?= htmlspecialchars($row['nama_instalasi']); ?></td>
                <td><?= htmlspecialchars($row['nama_kebun'] ?: ($row['nama_pemilik'] ?: 'Kebun Utama')); ?></td>
                <td><?= htmlspecialchars($row['lokasi']); ?></td>
                <td><?= (int) $row['kapasitas_lubang']; ?> lubang</td>
                <td><?= htmlspecialchars($row['nama_sistem']); ?></td>
                <td>
                    <a href="instalasi.php?edit=<?= $row['id_instalasi']; ?>">Edit</a>
                    <a href="instalasi.php?hapus=<?= $row['id_instalasi']; ?>" onclick="return confirm('Yakin ingin menghapus instalasi ini?');">Hapus</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    </div>
    </main>
</body>
</html>