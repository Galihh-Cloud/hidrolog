<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$error = '';
$notice = isset($_GET['pesan']) ? 'Perubahan sistem hidroponik berhasil disimpan.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (isset($_POST['simpan_sistem'])) {
        $id_sistem = isset($_POST['id_sistem']) ? (int) $_POST['id_sistem'] : 0;
        $nama = isset($_POST['nama_sistem']) ? trim((string) $_POST['nama_sistem']) : '';
        $deskripsi = isset($_POST['deskripsi']) ? trim((string) $_POST['deskripsi']) : '';
        if ($nama === '' || strlen($nama) > 100) {
            $error = 'Nama sistem wajib diisi dan maksimal 100 karakter.';
        } else {
            try {
                if ($id_sistem > 0) {
                    $save = mysqli_prepare($conn, 'UPDATE sistem_hidroponik SET nama_sistem = ?, deskripsi = NULLIF(?, \'\') WHERE id_sistem = ?');
                    if (!$save) {
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($save, 'ssi', $nama, $deskripsi, $id_sistem);
                } else {
                    $save = mysqli_prepare($conn, 'INSERT INTO sistem_hidroponik (nama_sistem, deskripsi) VALUES (?, NULLIF(?, \'\'))');
                    if (!$save) {
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($save, 'ss', $nama, $deskripsi);
                }
                if (!mysqli_stmt_execute($save)) {
                    throw new RuntimeException(mysqli_stmt_error($save));
                }
                mysqli_stmt_close($save);
                header('Location: sistem.php?pesan=berhasil');
                exit;
            } catch (Throwable $exception) {
                error_log('Gagal menyimpan sistem hidroponik: ' . $exception->getMessage());
                $error = 'Sistem hidroponik belum berhasil disimpan.';
            }
        }
    } elseif (isset($_POST['hapus_sistem'])) {
        $id_sistem = isset($_POST['id_sistem']) ? (int) $_POST['id_sistem'] : 0;
        try {
            $delete = mysqli_prepare($conn, 'DELETE FROM sistem_hidroponik WHERE id_sistem = ?');
            if (!$delete) {
                throw new RuntimeException(mysqli_error($conn));
            }
            mysqli_stmt_bind_param($delete, 'i', $id_sistem);
            if (!mysqli_stmt_execute($delete)) {
                throw new RuntimeException(mysqli_stmt_error($delete));
            }
            mysqli_stmt_close($delete);
            header('Location: sistem.php?pesan=berhasil');
            exit;
        } catch (Throwable $exception) {
            error_log('Gagal menghapus sistem hidroponik: ' . $exception->getMessage());
            $error = 'Sistem tidak dapat dihapus karena mungkin masih dipakai instalasi.';
        }
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $edit_statement = mysqli_prepare($conn, 'SELECT * FROM sistem_hidroponik WHERE id_sistem = ?');
    if ($edit_statement) {
        $edit_id = (int) $_GET['edit'];
        mysqli_stmt_bind_param($edit_statement, 'i', $edit_id);
        mysqli_stmt_execute($edit_statement);
        $edit_result = mysqli_stmt_get_result($edit_statement);
        $edit = $edit_result ? mysqli_fetch_assoc($edit_result) : null;
        mysqli_stmt_close($edit_statement);
    }
}
$systems = mysqli_query($conn, 'SELECT * FROM sistem_hidroponik ORDER BY nama_sistem');
if (!$systems) {
    die('Gagal memuat sistem hidroponik: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Hidroponik - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header">
        <div class="header-inner"><a class="brand" href="dashboard.php"><span class="brand-mark" aria-hidden="true">♧</span><span class="brand-name">Hydro<span>log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span></a><div class="header-actions"><span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?></span><a class="logout-link" href="../auth/logout.php">Keluar</a></div></div>
        <nav class="app-nav" aria-label="Navigasi utama">
            <a href="dashboard.php">Ringkasan</a><a href="batch.php">Batch Tanam</a><a href="panen.php">Panen</a><a href="monitoring.php">Monitoring Nutrisi</a><a href="bahan.php">Inventaris Bahan</a><a href="pemakaian.php">Pemakaian Bahan</a><a href="hama.php">Hama &amp; Penyakit</a><a href="tanaman.php">Data Tanaman</a><a href="sistem.php" aria-current="page">Sistem Hidroponik</a><a href="instalasi.php">Instalasi Kebun</a><a href="pelanggan_admin.php">Data Pelanggan</a><a href="pesanan.php">Pesanan</a>
        </nav>
    </header>
    <main class="page-content">
        <h1>Sistem hidroponik</h1>
        <p>Kelola jenis sistem yang dapat dipilih saat membuat instalasi kebun.</p>
        <?php if ($error): ?><p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <?php if ($notice): ?><p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <h3><?= $edit ? 'Ubah sistem' : 'Tambah sistem'; ?></h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($edit): ?><input type="hidden" name="id_sistem" value="<?= (int) $edit['id_sistem']; ?>"><?php endif; ?>
            <label>Nama sistem:</label><br><input type="text" name="nama_sistem" maxlength="100" required value="<?= htmlspecialchars($edit['nama_sistem'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><br><br>
            <label>Deskripsi:</label><br><textarea name="deskripsi" rows="3"><?= htmlspecialchars($edit['deskripsi'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea><br><br>
            <button type="submit" name="simpan_sistem" value="1">Simpan sistem</button><?php if ($edit): ?><a href="sistem.php">Batal</a><?php endif; ?>
        </form>
        <h3>Daftar sistem</h3>
        <div class="data-table-wrap"><table class="data-table data-table-compact">
            <thead><tr><th>Nama sistem</th><th>Deskripsi</th><th>Aksi</th></tr></thead>
            <tbody><?php if (mysqli_num_rows($systems) === 0): ?><tr><td colspan="3">Belum ada sistem hidroponik.</td></tr><?php endif; ?>
            <?php while ($system = mysqli_fetch_assoc($systems)): ?><tr><td><?= htmlspecialchars($system['nama_sistem'], ENT_QUOTES, 'UTF-8'); ?></td><td><?= htmlspecialchars($system['deskripsi'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td><td><a href="sistem.php?edit=<?= (int) $system['id_sistem']; ?>">Edit</a><form method="post" class="inline-action-form" onsubmit="return confirm('Hapus sistem ini?');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"><input type="hidden" name="id_sistem" value="<?= (int) $system['id_sistem']; ?>"><button type="submit" name="hapus_sistem" value="1">Hapus</button></form></td></tr><?php endwhile; ?>
            </tbody>
        </table></div>
    </main>
</body>
</html>
