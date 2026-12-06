<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$notice = '';
if (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_tambah') {
    $notice = 'Pemakaian bahan berhasil dicatat dan stok diperbarui.';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_hapus') {
    $notice = 'Catatan pemakaian dihapus dan stok dikembalikan.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (isset($_POST['tambah_pemakaian'])) {
        $id_batch = isset($_POST['id_batch']) ? (int) $_POST['id_batch'] : 0;
        $id_bahan = isset($_POST['id_bahan']) ? (int) $_POST['id_bahan'] : 0;
        $jumlah = isset($_POST['jumlah']) ? (float) $_POST['jumlah'] : 0;
        $tanggal = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : '';
        if ($id_batch < 1 || $id_bahan < 1 || $jumlah <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $error = 'Batch, bahan, jumlah, dan tanggal harus diisi dengan benar.';
        } else {
            try {
                mysqli_begin_transaction($conn);
                $stock_statement = mysqli_prepare($conn, 'SELECT stok FROM bahan WHERE id_bahan = ? FOR UPDATE');
                if (!$stock_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($stock_statement, 'i', $id_bahan);
                if (!mysqli_stmt_execute($stock_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($stock_statement));
                }
                $stock_result = mysqli_stmt_get_result($stock_statement);
                $stock_row = $stock_result ? mysqli_fetch_assoc($stock_result) : null;
                mysqli_stmt_close($stock_statement);
                if (!$stock_row || (float) $stock_row['stok'] < $jumlah) {
                    throw new DomainException('Stok bahan tidak ditemukan atau tidak mencukupi.');
                }

                $batch_statement = mysqli_prepare($conn, 'SELECT id_batch FROM batch_tanam WHERE id_batch = ?');
                if (!$batch_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($batch_statement, 'i', $id_batch);
                if (!mysqli_stmt_execute($batch_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($batch_statement));
                }
                mysqli_stmt_store_result($batch_statement);
                if (mysqli_stmt_num_rows($batch_statement) !== 1) {
                    throw new DomainException('Batch tanam tidak ditemukan.');
                }
                mysqli_stmt_close($batch_statement);

                $insert = mysqli_prepare($conn, 'INSERT INTO pemakaian_bahan (id_batch, id_bahan, jumlah, tanggal) VALUES (?, ?, ?, ?)');
                if (!$insert) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($insert, 'iids', $id_batch, $id_bahan, $jumlah, $tanggal);
                if (!mysqli_stmt_execute($insert)) {
                    throw new RuntimeException(mysqli_stmt_error($insert));
                }
                mysqli_stmt_close($insert);

                $deduct = mysqli_prepare($conn, 'UPDATE bahan SET stok = stok - ? WHERE id_bahan = ? AND stok >= ?');
                if (!$deduct) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($deduct, 'did', $jumlah, $id_bahan, $jumlah);
                if (!mysqli_stmt_execute($deduct) || mysqli_stmt_affected_rows($deduct) !== 1) {
                    throw new DomainException('Stok berubah sebelum transaksi selesai. Silakan coba kembali.');
                }
                mysqli_stmt_close($deduct);
                mysqli_commit($conn);
                header('Location: pemakaian.php?pesan=berhasil_hapus');
                exit;
            } catch (DomainException $exception) {
                mysqli_rollback($conn);
                $error = $exception->getMessage();
            } catch (Throwable $exception) {
                mysqli_rollback($conn);
                error_log('Gagal mencatat pemakaian bahan: ' . $exception->getMessage());
                $error = 'Pemakaian belum berhasil disimpan. Periksa stok dan coba kembali.';
            }
        }
    } elseif (isset($_POST['hapus_pemakaian'])) {
        $id_batch = isset($_POST['id_batch']) ? (int) $_POST['id_batch'] : 0;
        $id_bahan = isset($_POST['id_bahan']) ? (int) $_POST['id_bahan'] : 0;
        $tanggal = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : '';
        try {
            mysqli_begin_transaction($conn);
            $find = mysqli_prepare($conn, 'SELECT jumlah FROM pemakaian_bahan WHERE id_batch = ? AND id_bahan = ? AND tanggal = ? FOR UPDATE');
            if (!$find) {
                throw new RuntimeException(mysqli_error($conn));
            }
            mysqli_stmt_bind_param($find, 'iis', $id_batch, $id_bahan, $tanggal);
            if (!mysqli_stmt_execute($find)) {
                throw new RuntimeException(mysqli_stmt_error($find));
            }
            $find_result = mysqli_stmt_get_result($find);
            $usage = $find_result ? mysqli_fetch_assoc($find_result) : null;
            mysqli_stmt_close($find);
            if (!$usage) {
                throw new DomainException('Catatan pemakaian tidak ditemukan.');
            }

            $restore = mysqli_prepare($conn, 'UPDATE bahan SET stok = stok + ? WHERE id_bahan = ?');
            if (!$restore) {
                throw new RuntimeException(mysqli_error($conn));
            }
            $quantity = (float) $usage['jumlah'];
            mysqli_stmt_bind_param($restore, 'di', $quantity, $id_bahan);
            if (!mysqli_stmt_execute($restore)) {
                throw new RuntimeException(mysqli_stmt_error($restore));
            }
            mysqli_stmt_close($restore);

            $delete = mysqli_prepare($conn, 'DELETE FROM pemakaian_bahan WHERE id_batch = ? AND id_bahan = ? AND tanggal = ?');
            if (!$delete) {
                throw new RuntimeException(mysqli_error($conn));
            }
            mysqli_stmt_bind_param($delete, 'iis', $id_batch, $id_bahan, $tanggal);
            if (!mysqli_stmt_execute($delete)) {
                throw new RuntimeException(mysqli_stmt_error($delete));
            }
            mysqli_stmt_close($delete);
            mysqli_commit($conn);
            header('Location: pemakaian.php?pesan=berhasil_tambah');
            exit;
        } catch (DomainException $exception) {
            mysqli_rollback($conn);
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            error_log('Gagal menghapus pemakaian bahan: ' . $exception->getMessage());
            $error = 'Catatan pemakaian belum berhasil dihapus.';
        }
    }
}

$batches = mysqli_query($conn, 'SELECT id_batch FROM batch_tanam ORDER BY id_batch DESC');
$materials = mysqli_query($conn, 'SELECT id_bahan, nama_bahan, satuan, stok FROM bahan ORDER BY nama_bahan');
$usages = mysqli_query(
    $conn,
    'SELECT p.id_batch, p.id_bahan, p.jumlah, p.tanggal, b.nama_bahan, b.satuan
     FROM pemakaian_bahan p
     JOIN bahan b ON b.id_bahan = p.id_bahan
     ORDER BY p.tanggal DESC, p.id_batch DESC'
);
if (!$batches || !$materials || !$usages) {
    die('Gagal memuat pemakaian bahan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pemakaian Bahan - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header">
        <div class="header-inner">
            <a class="brand" href="dashboard.php"><span class="brand-mark" aria-hidden="true">♧</span><span class="brand-name">Hydro<span>log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span></a>
            <div class="header-actions"><span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?></span><a class="logout-link" href="../auth/logout.php">Keluar</a></div>
        </div>
        <nav class="app-nav" aria-label="Navigasi utama">
            <a href="dashboard.php">Ringkasan</a><a href="batch.php">Batch Tanam</a><a href="panen.php">Panen</a><a href="monitoring.php">Monitoring Nutrisi</a><a href="bahan.php">Inventaris Bahan</a><a href="pemakaian.php" aria-current="page">Pemakaian Bahan</a><a href="hama.php">Hama &amp; Penyakit</a><a href="tanaman.php">Data Tanaman</a><a href="sistem.php">Sistem Hidroponik</a><a href="instalasi.php">Instalasi Kebun</a><a href="pelanggan_admin.php">Data Pelanggan</a><a href="pesanan.php">Pesanan</a>
        </nav>
    </header>
    <main class="page-content">
        <h1>Pemakaian bahan</h1>
        <p>Catat bahan yang digunakan per batch; stok inventaris akan berkurang otomatis.</p>
        <?php if ($error): ?><p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <?php if ($notice): ?><p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>

        <h3>Catat pemakaian</h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <label>Batch:</label><br><select name="id_batch" required><option value="">Pilih batch</option><?php while ($batch = mysqli_fetch_assoc($batches)): ?><option value="<?= (int) $batch['id_batch']; ?>">Batch #<?= (int) $batch['id_batch']; ?></option><?php endwhile; ?></select><br><br>
            <label>Bahan:</label><br><select name="id_bahan" required><option value="">Pilih bahan</option><?php while ($material = mysqli_fetch_assoc($materials)): ?><option value="<?= (int) $material['id_bahan']; ?>"><?= htmlspecialchars($material['nama_bahan'], ENT_QUOTES, 'UTF-8'); ?> · Stok <?= number_format((float) $material['stok'], 2, ',', '.'); ?> <?= htmlspecialchars($material['satuan'], ENT_QUOTES, 'UTF-8'); ?></option><?php endwhile; ?></select><br><br>
            <label>Jumlah dipakai:</label><br><input type="number" name="jumlah" min="0.01" step="0.01" required><br><br>
            <label>Tanggal pemakaian:</label><br><input type="date" name="tanggal" value="<?= date('Y-m-d'); ?>" required><br><br>
            <button type="submit" name="tambah_pemakaian" value="1">Simpan pemakaian</button>
        </form>

        <h3>Riwayat pemakaian</h3>
        <div class="data-table-wrap">
            <table class="data-table data-table-compact">
                <thead><tr><th>Tanggal</th><th>Batch</th><th>Bahan</th><th>Jumlah</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php if (mysqli_num_rows($usages) === 0): ?><tr><td colspan="5">Belum ada riwayat pemakaian.</td></tr><?php endif; ?>
                    <?php while ($usage = mysqli_fetch_assoc($usages)): ?>
                        <tr>
                            <td><?= htmlspecialchars($usage['tanggal'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>#<?= (int) $usage['id_batch']; ?></td>
                            <td><?= htmlspecialchars($usage['nama_bahan'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= number_format((float) $usage['jumlah'], 2, ',', '.'); ?> <?= htmlspecialchars($usage['satuan'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>
                                <form method="post" class="inline-action-form" onsubmit="return confirm('Hapus catatan ini dan kembalikan stok bahan?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="id_batch" value="<?= (int) $usage['id_batch']; ?>">
                                    <input type="hidden" name="id_bahan" value="<?= (int) $usage['id_bahan']; ?>">
                                    <input type="hidden" name="tanggal" value="<?= htmlspecialchars($usage['tanggal'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="submit" name="hapus_pemakaian" value="1">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
