<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$status_options = ['Diproses', 'Dikemas', 'Dikirim', 'Selesai', 'Dibatalkan'];
$error = '';
$notice = isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_update'
    ? 'Status pesanan berhasil diperbarui.'
    : '';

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
                <p>Perbarui proses pesanan dan informasi pengiriman agar pelanggan mendapat kabar terbaru.</p>
            </div>
        </section>

        <?php if ($error): ?>
            <p class="form-message is-error" role="alert"><?= $error; ?></p>
        <?php elseif ($notice): ?>
            <p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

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
