<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$status_options = ['Diproses', 'Dikemas', 'Dikirim', 'Selesai', 'Dibatalkan'];
$error = '';
$notice = '';
if (isset($_GET['pesan'])) {
    if ($_GET['pesan'] === 'berhasil_update') {
        $notice = 'Status pesanan berhasil diperbarui.';
    } elseif ($_GET['pesan'] === 'berhasil_tambah') {
        $notice = 'Pesanan baru berhasil dicatat dan stok panen otomatis diperbarui!';
    }
}

// 1. PROSES TAMBAH PESANAN BARU (INSERT KE penjualan & detail_penjualan)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_pesanan'])) {
    $token        = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $id_pelanggan = isset($_POST['id_pelanggan']) ? (int) $_POST['id_pelanggan'] : 0;
    $id_panen     = isset($_POST['id_panen']) ? (int) $_POST['id_panen'] : 0;
    $berat_kg     = isset($_POST['berat_kg']) ? (float) $_POST['berat_kg'] : 0;
    $harga_per_kg = isset($_POST['harga_per_kg']) ? (float) $_POST['harga_per_kg'] : 0;
    $tanggal      = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : date('Y-m-d H:i:s');
    $id_user      = (int) $_SESSION['id_user'];

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($id_pelanggan < 1 || $id_panen < 1 || $berat_kg <= 0 || $harga_per_kg <= 0) {
        $error = 'Pastikan pelanggan, lot panen, berat (kg), dan harga per kg diisi dengan benar.';
    } else {
        // Cek sisa stok panen yang tersedia
        $q_stok = mysqli_query($conn, "SELECT p.berat_kg, COALESCE(SUM(dp.berat_kg), 0) AS terjual
                                       FROM panen p
                                       LEFT JOIN detail_penjualan dp ON p.id_panen = dp.id_panen
                                       WHERE p.id_panen = '$id_panen'
                                       GROUP BY p.id_panen");
        $d_stok = mysqli_fetch_assoc($q_stok);

        if (!$d_stok) {
            $error = 'Data lot panen tidak ditemukan.';
        } else {
            $sisa_stok = (float) $d_stok['berat_kg'] - (float) $d_stok['terjual'];
            if ($berat_kg > $sisa_stok) {
                $error = "Berat pesanan ($berat_kg kg) melebihi sisa stok panen yang tersedia (" . number_format($sisa_stok, 2, ',', '.') . " kg)!";
            } else {
                $tgl_sql = date('Y-m-d H:i:s', strtotime($tanggal));
                mysqli_begin_transaction($conn);
                try {
                    $q_jual = "INSERT INTO penjualan (tanggal, id_pelanggan, id_user, status_pesanan) 
                               VALUES ('$tgl_sql', '$id_pelanggan', '$id_user', 'Diproses')";
                    if (!mysqli_query($conn, $q_jual)) {
                        throw new Exception(mysqli_error($conn));
                    }
                    $id_penjualan_baru = mysqli_insert_id($conn);

                    $q_detail = "INSERT INTO detail_penjualan (id_penjualan, id_panen, berat_kg, harga_per_kg) 
                                 VALUES ('$id_penjualan_baru', '$id_panen', '$berat_kg', '$harga_per_kg')";
                    if (!mysqli_query($conn, $q_detail)) {
                        throw new Exception(mysqli_error($conn));
                    }

                    mysqli_commit($conn);
                    header('Location: pesanan.php?pesan=berhasil_tambah');
                    exit;
                } catch (Exception $e) {
                    mysqli_rollback($conn);
                    $error = 'Gagal mencatat pesanan baru: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
                }
            }
        }
    }
}

// 2. PROSES UPDATE STATUS & PENGIRIMAN PESANAN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_pesanan'])) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $id_penjualan = isset($_POST['id_penjualan']) ? (int) $_POST['id_penjualan'] : 0;
    $status = isset($_POST['status_pesanan']) ? trim((string) $_POST['status_pesanan']) : '';
    $kurir = isset($_POST['kurir_pengiriman']) ? trim((string) $_POST['kurir_pengiriman']) : '';
    $resi = isset($_POST['nomor_resi']) ? trim((string) $_POST['nomor_resi']) : '';
    $catatan = isset($_POST['catatan_pengiriman']) ? trim((string) $_POST['catatan_pengiriman']) : '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($id_penjualan < 1 || !in_array($status, $status_options, true)) {
        $error = 'Pesanan atau status yang dipilih tidak valid.';
    } elseif (strlen($kurir) > 100 || strlen($resi) > 100 || strlen($catatan) > 255) {
        $error = 'Data pengiriman melebihi batas panjang yang diizinkan.';
    } else {
        $query_update = 'UPDATE penjualan
                         SET status_pesanan = ?, kurir_pengiriman = ?, nomor_resi = ?, catatan_pengiriman = ?
                         WHERE id_penjualan = ?';
        $statement = mysqli_prepare($conn, $query_update);

        if (!$statement) {
            $error = 'Gagal menyiapkan pembaruan pesanan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8');
        } else {
            $kurir = $kurir === '' ? null : $kurir;
            $resi = $resi === '' ? null : $resi;
            $catatan = $catatan === '' ? null : $catatan;
            mysqli_stmt_bind_param($statement, 'ssssi', $status, $kurir, $resi, $catatan, $id_penjualan);

            if (!mysqli_stmt_execute($statement)) {
                $error = 'Gagal memperbarui pesanan: ' . htmlspecialchars(mysqli_stmt_error($statement), ENT_QUOTES, 'UTF-8');
            } elseif (mysqli_stmt_affected_rows($statement) === 0) {
                $check = mysqli_prepare($conn, 'SELECT id_penjualan FROM penjualan WHERE id_penjualan = ?');
                if (!$check) {
                    $error = 'Gagal memeriksa pesanan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8');
                } else {
                    mysqli_stmt_bind_param($check, 'i', $id_penjualan);
                    if (!mysqli_stmt_execute($check) || !mysqli_stmt_store_result($check)) {
                        $error = 'Gagal memeriksa pesanan: ' . htmlspecialchars(mysqli_stmt_error($check), ENT_QUOTES, 'UTF-8');
                    } elseif (mysqli_stmt_num_rows($check) === 0) {
                        $error = 'Pesanan tidak ditemukan.';
                    } else {
                        header('Location: pesanan.php?pesan=berhasil_update');
                        exit;
                    }
                    mysqli_stmt_close($check);
                }
            } else {
                header('Location: pesanan.php?pesan=berhasil_update');
                exit;
            }

            mysqli_stmt_close($statement);
        }
    }
}

// 3. AMBIL DATA PELANGGAN & LOT PANEN YANG MASIH PUNYA STOK UNTUK DROPDOWN
$result_pelanggan = mysqli_query($conn, "SELECT id_pelanggan, nama_pelanggan, jenis FROM pelanggan ORDER BY nama_pelanggan ASC");

$result_panen_tersedia = mysqli_query($conn, "SELECT p.id_panen, p.tgl_panen, p.grade, p.berat_kg, t.nama_tanaman,
                                                     (p.berat_kg - COALESCE(SUM(dp.berat_kg), 0)) AS sisa_stok
                                              FROM panen p
                                              JOIN batch_tanam b ON p.id_batch = b.id_batch
                                              JOIN tanaman t ON b.id_tanaman = t.id_tanaman
                                              LEFT JOIN detail_penjualan dp ON p.id_panen = dp.id_panen
                                              GROUP BY p.id_panen
                                              HAVING sisa_stok > 0
                                              ORDER BY p.tgl_panen DESC, p.id_panen DESC");

// 4. AMBIL DAFTAR SEMUA PESANAN
$query_orders = "SELECT penjualan.id_penjualan, penjualan.tanggal, penjualan.status_pesanan,
                        penjualan.kurir_pengiriman, penjualan.nomor_resi, penjualan.catatan_pengiriman,
                        penjualan.diperbarui_pada, pelanggan.nama_pelanggan,
                        COALESCE(order_summary.total_berat, 0) AS total_berat,
                        COALESCE(order_summary.total_harga, 0) AS total_harga,
                        COALESCE(order_summary.produk, 'Belum ada detail produk') AS produk
                 FROM penjualan
                 JOIN pelanggan ON pelanggan.id_pelanggan = penjualan.id_pelanggan
                 LEFT JOIN (
                     SELECT detail_penjualan.id_penjualan,
                            SUM(detail_penjualan.berat_kg) AS total_berat,
                            SUM(detail_penjualan.berat_kg * detail_penjualan.harga_per_kg) AS total_harga,
                            GROUP_CONCAT(DISTINCT tanaman.nama_tanaman ORDER BY tanaman.nama_tanaman SEPARATOR ', ') AS produk
                     FROM detail_penjualan
                     JOIN panen ON panen.id_panen = detail_penjualan.id_panen
                     JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
                     JOIN tanaman ON tanaman.id_tanaman = batch_tanam.id_tanaman
                     GROUP BY detail_penjualan.id_penjualan
                 ) AS order_summary ON order_summary.id_penjualan = penjualan.id_penjualan
                 ORDER BY penjualan.tanggal DESC, penjualan.id_penjualan DESC";
$orders = mysqli_query($conn, $query_orders);

if (!$orders) {
    die('Gagal memuat pesanan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan - Hydrolog</title>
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
            <a href="tanaman.php">Data Tanaman</a>
            <a href="instalasi.php">Instalasi Kebun</a>
            <a href="pesanan.php" aria-current="page">Pesanan</a>
        </nav>
    </header>

    <main class="page-content">
        <section class="dashboard-intro">
            <div>
                <span class="eyebrow">Kelola Transaksi</span>
                <h1>Pesanan pelanggan</h1>
                <p>Catat transaksi penjualan baru dari stok panen dan perbarui informasi pengiriman pelanggan.</p>
            </div>
        </section>

        <?php if ($error): ?>
            <p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php elseif ($notice): ?>
            <p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <!-- FORM CATAT PESANAN BARU -->
        <article class="dashboard-panel" style="margin-bottom: 24px;">
            <div class="dashboard-panel-heading">
                <div>
                    <h2>Catat Pesanan Baru</h2>
                    <p>Pilih pelanggan dan lot panen yang tersedia untuk membuat transaksi penjualan.</p>
                </div>
            </div>
            <div class="admin-order-body">
                <form method="post" class="order-update-form" style="border-top: 0; padding-top: 0;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="order-form-grid">
                        <label>Pelanggan
                            <select name="id_pelanggan" required>
                                <option value="">-- Pilih Pelanggan --</option>
                                <?php while ($pel = mysqli_fetch_assoc($result_pelanggan)): ?>
                                    <option value="<?= (int) $pel['id_pelanggan']; ?>">
                                        <?= htmlspecialchars($pel['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?> (<?= htmlspecialchars($pel['jenis'], ENT_QUOTES, 'UTF-8'); ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </label>
                        <label>Lot Hasil Panen (Stok Tersedia)
                            <select name="id_panen" required>
                                <option value="">-- Pilih Lot Panen --</option>
                                <?php while ($pan = mysqli_fetch_assoc($result_panen_tersedia)): ?>
                                    <option value="<?= (int) $pan['id_panen']; ?>">
                                        Lot #<?= (int) $pan['id_panen']; ?> - <?= htmlspecialchars($pan['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?> (<?= htmlspecialchars($pan['grade'] ?: 'Standar', ENT_QUOTES, 'UTF-8'); ?> | Sisa: <?= number_format((float) $pan['sisa_stok'], 2, ',', '.'); ?> kg)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </label>
                        <label>Berat Pembelian (kg)
                            <input type="number" step="0.01" min="0.01" name="berat_kg" required placeholder="Contoh: 2.50">
                        </label>
                        <label>Harga per kg (Rp)
                            <input type="number" step="100" min="100" name="harga_per_kg" required placeholder="Contoh: 25000">
                        </label>
                        <label>Waktu Transaksi
                            <input type="datetime-local" name="tanggal" required value="<?= date('Y-m-d\TH:i'); ?>">
                        </label>
                    </div>
                    <button class="form-submit" type="submit" name="tambah_pesanan" value="1">Simpan Pesanan Baru</button>
                </form>
            </div>
        </article>

        <!-- DAFTAR PESANAN YANG SUDAH ADA -->
        <?php if (mysqli_num_rows($orders) === 0): ?>
            <article class="dashboard-panel customer-empty">
                <h2>Belum ada pesanan</h2>
                <p>Transaksi yang dicatat akan muncul di halaman ini.</p>
            </article>
        <?php else: ?>
            <section class="admin-order-list" aria-label="Daftar pesanan">
                <?php while ($order = mysqli_fetch_assoc($orders)): ?>
                    <article class="dashboard-panel admin-order-card">
                        <div class="dashboard-panel-heading customer-order-heading">
                            <div>
                                <h2>Pesanan #<?= (int) $order['id_penjualan']; ?> · <?= htmlspecialchars($order['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></h2>
                                <p><?= date('d/m/Y H:i', strtotime($order['tanggal'])); ?> · <?= number_format((float) $order['total_berat'], 2, ',', '.'); ?> kg</p>
                            </div>
                            <strong class="customer-order-total">Rp <?= number_format((float) $order['total_harga'], 0, ',', '.'); ?></strong>
                        </div>
                        <div class="admin-order-body">
                            <p><strong>Produk:</strong> <?= htmlspecialchars($order['produk'], ENT_QUOTES, 'UTF-8'); ?></p>
                            <p class="admin-order-updated">Terakhir diperbarui <?= date('d/m/Y H:i', strtotime($order['diperbarui_pada'])); ?></p>
                            <form method="post" class="order-update-form">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="id_penjualan" value="<?= (int) $order['id_penjualan']; ?>">
                                <div class="order-form-grid">
                                    <label>Status pesanan
                                        <select name="status_pesanan" required>
                                            <?php foreach ($status_options as $status_option): ?>
                                                <option value="<?= htmlspecialchars($status_option, ENT_QUOTES, 'UTF-8'); ?>" <?= $order['status_pesanan'] === $status_option ? 'selected' : ''; ?>>
                                                    <?= htmlspecialchars($status_option, ENT_QUOTES, 'UTF-8'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label>Kurir
                                        <input type="text" name="kurir_pengiriman" maxlength="100" value="<?= htmlspecialchars($order['kurir_pengiriman'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Contoh: Kurir internal">
                                    </label>
                                    <label>Nomor resi
                                        <input type="text" name="nomor_resi" maxlength="100" value="<?= htmlspecialchars($order['nomor_resi'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Masukkan nomor resi">
                                    </label>
                                    <label>Catatan pengiriman
                                        <input type="text" name="catatan_pengiriman" maxlength="255" value="<?= htmlspecialchars($order['catatan_pengiriman'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Opsional">
                                    </label>
                                </div>
                                <button class="form-submit" type="submit" name="update_pesanan" value="1">Simpan pembaruan</button>
                            </form>
                        </div>
                    </article>
                <?php endwhile; ?>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>