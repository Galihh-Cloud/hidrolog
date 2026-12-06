<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

$id_user = (int) $_SESSION['id_user'];
$status_labels = [
    'Diproses' => 'is-processing',
    'Dikemas' => 'is-packed',
    'Dikirim' => 'is-shipped',
    'Selesai' => 'is-complete',
    'Dibatalkan' => 'is-cancelled',
];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$profile_statement = mysqli_prepare(
    $conn,
    'SELECT pelanggan.nama_pelanggan, pelanggan.kontak, pelanggan.alamat, pelanggan.jenis, users.username
     FROM pelanggan
     JOIN users ON users.id_user = pelanggan.id_user
     WHERE pelanggan.id_user = ?'
);

if (!$profile_statement) {
    die('Gagal menyiapkan profil pelanggan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}

mysqli_stmt_bind_param($profile_statement, 'i', $id_user);
if (!mysqli_stmt_execute($profile_statement)) {
    die('Gagal memuat profil pelanggan: ' . htmlspecialchars(mysqli_stmt_error($profile_statement), ENT_QUOTES, 'UTF-8'));
}

$profile_result = mysqli_stmt_get_result($profile_statement);
$profile = $profile_result ? mysqli_fetch_assoc($profile_result) : null;
mysqli_stmt_close($profile_statement);

if (!$profile) {
    die('Profil pelanggan untuk akun ini belum terhubung. Hubungi admin kebun.');
}

$profile_name = $profile['nama_pelanggan'];
$profile_contact = $profile['kontak'] ?? '';
$profile_address = $profile['alamat'] ?? '';
$profile_error = '';
$profile_notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $profile_name = isset($_POST['nama_pelanggan']) ? trim((string) $_POST['nama_pelanggan']) : '';
    $profile_contact = isset($_POST['kontak']) ? trim((string) $_POST['kontak']) : '';
    $profile_address = isset($_POST['alamat']) ? trim((string) $_POST['alamat']) : '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $profile_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (preg_match('/^.{1,100}$/u', $profile_name) !== 1) {
        $profile_error = 'Nama wajib diisi dan maksimal 100 karakter.';
    } elseif ($profile_contact !== '' && !preg_match('/^[0-9+().\-\s]{6,20}$/', $profile_contact)) {
        $profile_error = 'Nomor kontak harus berisi 6–20 karakter angka atau tanda telepon yang valid.';
    } elseif (strlen($profile_address) > 4000) {
        $profile_error = 'Alamat terlalu panjang.';
    } else {
        try {
            mysqli_begin_transaction($conn);
            $update_customer = mysqli_prepare(
                $conn,
                "UPDATE pelanggan
                 SET nama_pelanggan = ?, kontak = NULLIF(?, ''), alamat = NULLIF(?, '')
                 WHERE id_user = ?"
            );
            if (!$update_customer) {
                throw new RuntimeException(mysqli_error($conn));
            }

            mysqli_stmt_bind_param($update_customer, 'sssi', $profile_name, $profile_contact, $profile_address, $id_user);
            if (!mysqli_stmt_execute($update_customer)) {
                throw new RuntimeException(mysqli_stmt_error($update_customer));
            }

            $update_user = mysqli_prepare($conn, 'UPDATE users SET nama = ? WHERE id_user = ?');
            if (!$update_user) {
                throw new RuntimeException(mysqli_error($conn));
            }

            mysqli_stmt_bind_param($update_user, 'si', $profile_name, $id_user);
            if (!mysqli_stmt_execute($update_user)) {
                throw new RuntimeException(mysqli_stmt_error($update_user));
            }

            mysqli_commit($conn);
            $_SESSION['nama'] = $profile_name;
            $profile['nama_pelanggan'] = $profile_name;
            $profile['kontak'] = $profile_contact;
            $profile['alamat'] = $profile_address;
            $profile_notice = 'Profil berhasil diperbarui.';
        } catch (mysqli_sql_exception $exception) {
            mysqli_rollback($conn);
            error_log('Gagal memperbarui profil pelanggan: ' . $exception->getMessage());
            $profile_error = 'Profil belum berhasil disimpan. Silakan coba kembali.';
        } catch (RuntimeException $exception) {
            mysqli_rollback($conn);
            error_log('Gagal memperbarui profil pelanggan: ' . $exception->getMessage());
            $profile_error = 'Profil belum berhasil disimpan. Silakan coba kembali.';
        }
    }
}

$query = "SELECT penjualan.id_penjualan, penjualan.tanggal, penjualan.status_pesanan,
                 penjualan.kurir_pengiriman, penjualan.nomor_resi, penjualan.catatan_pengiriman,
                 penjualan.diperbarui_pada, detail_penjualan.berat_kg, detail_penjualan.harga_per_kg,
                 panen.tgl_panen, panen.grade, batch_tanam.id_batch, tanaman.nama_tanaman
          FROM pelanggan
          JOIN penjualan ON penjualan.id_pelanggan = pelanggan.id_pelanggan
          JOIN detail_penjualan ON detail_penjualan.id_penjualan = penjualan.id_penjualan
          JOIN panen ON panen.id_panen = detail_penjualan.id_panen
          JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
          JOIN tanaman ON tanaman.id_tanaman = batch_tanam.id_tanaman
          WHERE pelanggan.id_user = ?
          ORDER BY penjualan.tanggal DESC, penjualan.id_penjualan DESC, panen.tgl_panen DESC";
$statement = mysqli_prepare($conn, $query);

if (!$statement) {
    die('Gagal menyiapkan riwayat pembelian: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}

mysqli_stmt_bind_param($statement, 'i', $id_user);
if (!mysqli_stmt_execute($statement)) {
    die('Gagal memuat riwayat pembelian: ' . htmlspecialchars(mysqli_stmt_error($statement), ENT_QUOTES, 'UTF-8'));
}

$result = mysqli_stmt_get_result($statement);
if (!$result) {
    die('Gagal membaca riwayat pembelian: ' . htmlspecialchars(mysqli_stmt_error($statement), ENT_QUOTES, 'UTF-8'));
}

$orders = [];
while ($row = mysqli_fetch_assoc($result)) {
    $id_penjualan = (int) $row['id_penjualan'];
    if (!isset($orders[$id_penjualan])) {
        $orders[$id_penjualan] = [
            'tanggal' => $row['tanggal'],
            'status' => $row['status_pesanan'],
            'kurir' => $row['kurir_pengiriman'],
            'resi' => $row['nomor_resi'],
            'catatan' => $row['catatan_pengiriman'],
            'diperbarui_pada' => $row['diperbarui_pada'],
            'total' => 0,
            'berat' => 0,
            'items' => [],
        ];
    }

    $subtotal = (float) $row['berat_kg'] * (float) $row['harga_per_kg'];
    $orders[$id_penjualan]['total'] += $subtotal;
    $orders[$id_penjualan]['berat'] += (float) $row['berat_kg'];
    $row['subtotal'] = $subtotal;
    $orders[$id_penjualan]['items'][] = $row;
}
mysqli_stmt_close($statement);

$item_count = 0;
foreach ($orders as $order) {
    $item_count += count($order['items']);
}

$catalog_query = "SELECT panen.id_panen, panen.tgl_panen, panen.grade, panen.berat_kg,
                         tanaman.nama_tanaman, COALESCE(sold.berat_terjual, 0) AS berat_terjual,
                         GREATEST(panen.berat_kg - COALESCE(sold.berat_terjual, 0), 0) AS stok_tersedia,
                         sold.harga_min, sold.harga_max
                  FROM panen
                  JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
                  JOIN tanaman ON tanaman.id_tanaman = batch_tanam.id_tanaman
                  LEFT JOIN (
                      SELECT id_panen, SUM(berat_kg) AS berat_terjual,
                             MIN(harga_per_kg) AS harga_min, MAX(harga_per_kg) AS harga_max
                      FROM detail_penjualan
                      GROUP BY id_panen
                  ) AS sold ON sold.id_panen = panen.id_panen
                  ORDER BY stok_tersedia DESC, panen.tgl_panen DESC, panen.id_panen DESC";
$catalog = mysqli_query($conn, $catalog_query);

if (!$catalog) {
    die('Gagal memuat katalog produk: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}

$notifications = $orders;
uasort($notifications, function ($first, $second) {
    return strcmp($second['diperbarui_pada'], $first['diperbarui_pada']);
});
$notifications = array_slice($notifications, 0, 3, true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Pelanggan - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header">
        <div class="header-inner">
            <a class="brand" href="pelanggan.php">
                <span class="brand-mark" aria-hidden="true">♧</span>
                <span class="brand-name">Hydro<span>log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span>
            </a>
            <div class="header-actions">
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · Pelanggan</span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <nav class="app-nav customer-nav" aria-label="Navigasi pelanggan">
            <a href="#ringkasan" aria-current="page">Ringkasan</a>
            <a href="#katalog">Katalog</a>
            <a href="#pesanan">Pesanan</a>
            <a href="#riwayat">Traceability</a>
            <a href="#notifikasi">Notifikasi</a>
            <a href="#profil">Profil</a>
            <a href="#bantuan">Bantuan</a>
        </nav>
    </header>

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro" id="ringkasan">
            <div>
                <span class="eyebrow">Portal Pelanggan</span>
                <h1>Selamat datang, <?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?></h1>
                <p>Pantau pesanan, lihat hasil panen, dan kelola informasi akun Anda.</p>
            </div>
            <img class="dashboard-intro-mascot" src="../assets/images/hydrolog-mascot.png" alt="" aria-hidden="true">
            <a class="dashboard-primary-action" href="#pesanan">Lihat Status Pesanan</a>
        </section>

        <section class="dashboard-stats customer-stats" aria-label="Ringkasan pembelian">
            <article class="dashboard-stat">
                <span class="dashboard-stat-label">Total Transaksi</span>
                <strong><?= number_format(count($orders)); ?></strong>
                <span class="dashboard-stat-note">Transaksi yang tercatat untuk akun Anda</span>
            </article>
            <article class="dashboard-stat">
                <span class="dashboard-stat-label">Lot Produk Terlacak</span>
                <strong><?= number_format($item_count); ?></strong>
                <span class="dashboard-stat-note">Detail hasil panen pada transaksi Anda</span>
            </article>
        </section>

        <section class="customer-section" id="katalog" aria-labelledby="catalog-title">
            <div class="dashboard-section-heading">
                <h2 id="catalog-title">Katalog Hasil Panen</h2>
                <p>Stok dihitung dari hasil panen dikurangi jumlah yang sudah tercatat terjual.</p>
            </div>
            <?php if (mysqli_num_rows($catalog) === 0): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum ada produk panen</h3>
                    <p>Produk akan muncul di katalog setelah hasil panen dicatat.</p>
                </article>
            <?php else: ?>
                <div class="customer-product-grid">
                    <?php while ($product = mysqli_fetch_assoc($catalog)): ?>
                        <?php $available = (float) $product['stok_tersedia']; ?>
                        <article class="dashboard-panel customer-product">
                            <div class="customer-product-topline">
                                <span class="table-status <?= $available > 0 ? 'is-complete' : 'is-unavailable'; ?>">
                                    <?= $available > 0 ? 'Tersedia' : 'Stok habis'; ?>
                                </span>
                                <span class="customer-product-lot">Lot #<?= (int) $product['id_panen']; ?></span>
                            </div>
                            <h3><?= htmlspecialchars($product['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></h3>
                            <p><?= htmlspecialchars($product['grade'] ?: 'Grade belum ditentukan', ENT_QUOTES, 'UTF-8'); ?> · Panen <?= date('d/m/Y', strtotime($product['tgl_panen'])); ?></p>
                            <dl class="customer-product-details">
                                <div><dt>Stok tersedia</dt><dd><?= number_format($available, 2, ',', '.'); ?> kg</dd></div>
                                <div>
                                    <dt>Harga tercatat</dt>
                                    <dd>
                                        <?php if ($product['harga_min'] !== null): ?>
                                            Rp <?= number_format((float) $product['harga_min'], 0, ',', '.'); ?>–<?= number_format((float) $product['harga_max'], 0, ',', '.'); ?>/kg
                                        <?php else: ?>
                                            Belum tersedia
                                        <?php endif; ?>
                                    </dd>
                                </div>
                            </dl>
                            <a class="customer-text-link" href="#bantuan">Cara memesan <span aria-hidden="true">→</span></a>
                        </article>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>
            <p class="customer-note">Katalog ini untuk melihat ketersediaan. Pesanan baru tetap dicatat oleh admin kebun.</p>
        </section>

        <section class="customer-section" id="pesanan" aria-labelledby="orders-title">
            <div class="dashboard-section-heading">
                <h2 id="orders-title">Status Pesanan &amp; Pengiriman</h2>
                <p>Informasi diperbarui oleh admin kebun setelah transaksi Anda dicatat.</p>
            </div>
            <?php if (!$orders): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum ada pesanan</h3>
                    <p>Status pesanan dan informasi pengiriman akan muncul di sini setelah transaksi tercatat.</p>
                </article>
            <?php else: ?>
                <div class="customer-order-list">
                    <?php foreach ($orders as $id_penjualan => $order): ?>
                        <?php $status_class = $status_labels[$order['status']] ?? 'is-processing'; ?>
                        <article class="dashboard-panel customer-order">
                            <div class="dashboard-panel-heading customer-order-heading">
                                <div>
                                    <h3>Pesanan #<?= (int) $id_penjualan; ?></h3>
                                    <p><?= date('d/m/Y H:i', strtotime($order['tanggal'])); ?> · <?= number_format($order['berat'], 2, ',', '.'); ?> kg</p>
                                </div>
                                <strong class="customer-order-total">Rp <?= number_format($order['total'], 0, ',', '.'); ?></strong>
                            </div>
                            <div class="customer-shipping-details">
                                <span class="table-status <?= $status_class; ?>"><?= htmlspecialchars($order['status'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <p><strong>Kurir:</strong> <?= htmlspecialchars($order['kurir'] ?: 'Belum ditentukan', ENT_QUOTES, 'UTF-8'); ?></p>
                                <p><strong>Nomor resi:</strong> <?= htmlspecialchars($order['resi'] ?: 'Belum tersedia', ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php if ($order['catatan']): ?>
                                    <p><strong>Catatan:</strong> <?= htmlspecialchars($order['catatan'], ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php endif; ?>
                                <small>Pembaruan terakhir <?= date('d/m/Y H:i', strtotime($order['diperbarui_pada'])); ?></small>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="customer-section" id="riwayat" aria-labelledby="customer-history-title">
            <div class="dashboard-section-heading">
                <h2 id="customer-history-title">Riwayat Pembelian &amp; Traceability</h2>
                <p>Setiap item terhubung ke lot panen dan batch budidayanya.</p>
            </div>
            <?php if (!$orders): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum ada transaksi</h3>
                    <p>Riwayat pembelian dan informasi traceability akan muncul di sini setelah transaksi tercatat.</p>
                </article>
            <?php else: ?>
                <div class="customer-order-list">
                    <?php foreach ($orders as $id_penjualan => $order): ?>
                        <article class="dashboard-panel customer-order">
                            <div class="dashboard-panel-heading customer-order-heading">
                                <div>
                                    <h3>Transaksi #<?= (int) $id_penjualan; ?></h3>
                                    <p><?= date('d/m/Y H:i', strtotime($order['tanggal'])); ?> · <?= number_format($order['berat'], 2, ',', '.'); ?> kg</p>
                                </div>
                                <span class="table-status <?= $status_labels[$order['status']] ?? 'is-processing'; ?>">
                                    <?= htmlspecialchars($order['status'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                            <div class="dashboard-table-wrap">
                                <table class="dashboard-table customer-table">
                                    <thead>
                                        <tr>
                                            <th>Produk</th>
                                            <th>Batch</th>
                                            <th>Tanggal Panen</th>
                                            <th>Grade</th>
                                            <th>Berat</th>
                                            <th>Harga / kg</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($order['items'] as $item): ?>
                                            <tr>
                                                <td><strong><?= htmlspecialchars($item['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                                <td>#<?= (int) $item['id_batch']; ?></td>
                                                <td><?= date('d/m/Y', strtotime($item['tgl_panen'])); ?></td>
                                                <td><span class="table-status is-complete"><?= htmlspecialchars($item['grade'] ?: 'Belum dinilai', ENT_QUOTES, 'UTF-8'); ?></span></td>
                                                <td><?= number_format((float) $item['berat_kg'], 2, ',', '.'); ?> kg</td>
                                                <td>Rp <?= number_format((float) $item['harga_per_kg'], 0, ',', '.'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="customer-section" id="notifikasi" aria-labelledby="notifications-title">
            <div class="dashboard-section-heading">
                <h2 id="notifications-title">Notifikasi Terbaru</h2>
                <p>Pembaruan status pesanan yang terakhir dicatat admin.</p>
            </div>
            <?php if (!$notifications): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum ada notifikasi</h3>
                    <p>Informasi status pesanan akan tampil di sini setelah transaksi tercatat.</p>
                </article>
            <?php else: ?>
                <div class="customer-notification-list">
                    <?php foreach ($notifications as $id_penjualan => $notification): ?>
                        <article class="dashboard-panel customer-notification">
                            <span class="customer-notification-mark" aria-hidden="true">✓</span>
                            <div>
                                <strong>Pesanan #<?= (int) $id_penjualan; ?>: <?= htmlspecialchars($notification['status'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <p><?= $notification['resi'] ? 'Resi ' . htmlspecialchars($notification['resi'], ENT_QUOTES, 'UTF-8') . ' · ' : ''; ?>Diperbarui <?= date('d/m/Y H:i', strtotime($notification['diperbarui_pada'])); ?></p>
                            </div>
                            <a href="#pesanan">Lihat pesanan</a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="customer-section" id="profil" aria-labelledby="profile-title">
            <div class="dashboard-section-heading">
                <h2 id="profile-title">Profil Pelanggan</h2>
                <p>Perbarui nama, kontak, dan alamat untuk catatan transaksi berikutnya.</p>
            </div>
            <?php if ($profile_error): ?>
                <p class="form-message is-error" role="alert"><?= htmlspecialchars($profile_error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php elseif ($profile_notice): ?>
                <p class="form-message is-success" role="status"><?= htmlspecialchars($profile_notice, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <form method="post" class="dashboard-panel customer-profile-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <label>Nama pelanggan
                    <input type="text" name="nama_pelanggan" maxlength="100" required value="<?= htmlspecialchars($profile_name, ENT_QUOTES, 'UTF-8'); ?>">
                </label>
                <label>Username
                    <input type="text" value="<?= htmlspecialchars($profile['username'], ENT_QUOTES, 'UTF-8'); ?>" readonly>
                </label>
                <label>Nomor kontak
                    <input type="tel" name="kontak" maxlength="20" value="<?= htmlspecialchars($profile_contact, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Contoh: 081234567890">
                </label>
                <label class="customer-profile-address">Alamat
                    <textarea name="alamat" rows="3" maxlength="4000" placeholder="Alamat pengiriman"><?= htmlspecialchars($profile_address, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </label>
                <button class="form-submit" type="submit" name="update_profile" value="1">Simpan Profil</button>
            </form>
        </section>

        <section class="customer-section" id="bantuan" aria-labelledby="help-title">
            <div class="dashboard-section-heading">
                <h2 id="help-title">Bantuan</h2>
                <p>Panduan singkat penggunaan portal pelanggan.</p>
            </div>
            <div class="customer-help-grid">
                <article class="dashboard-panel customer-help-card">
                    <h3>Bagaimana cara melihat pengiriman?</h3>
                    <p>Buka bagian Status Pesanan. Kurir dan nomor resi akan muncul setelah admin memperbarui informasi pengiriman.</p>
                </article>
                <article class="dashboard-panel customer-help-card">
                    <h3>Bagaimana cara memesan?</h3>
                    <p>Katalog menunjukkan stok yang tercatat. Pesanan baru saat ini dicatat oleh admin kebun, bukan melalui checkout mandiri.</p>
                </article>
                <article class="dashboard-panel customer-help-card">
                    <h3>Perlu mengubah detail pesanan?</h3>
                    <p>Hubungi admin kebun melalui saluran komunikasi yang biasa Anda gunakan. Informasi kontak akun dapat diperbarui di bagian Profil.</p>
                </article>
            </div>
        </section>
    </main>
</body>
</html>
