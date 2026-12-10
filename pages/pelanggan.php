<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

$id_user = (int) $_SESSION['id_user'];
$biaya_admin_kg = (float) BIAYA_ADMIN_PER_TRANSAKSI;
$persen_komisi = (float) PERSEN_KOMISI_PLATFORM;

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
    'SELECT pelanggan.id_pelanggan, pelanggan.nama_pelanggan, pelanggan.kontak, pelanggan.alamat, pelanggan.jenis, users.username
     FROM pelanggan
     JOIN users ON users.id_user = pelanggan.id_user
     WHERE pelanggan.id_user = ?'
);
mysqli_stmt_bind_param($profile_statement, 'i', $id_user);
mysqli_stmt_execute($profile_statement);
$profile = mysqli_fetch_assoc(mysqli_stmt_get_result($profile_statement));
mysqli_stmt_close($profile_statement);

if (!$profile) {
    die('Profil pelanggan untuk akun ini belum terhubung. Hubungi admin kebun.');
}

$id_pelanggan = (int) $profile['id_pelanggan'];
$profile_name = $profile['nama_pelanggan'];
$profile_contact = $profile['kontak'] ?? '';
$profile_address = $profile['alamat'] ?? '';
$profile_error = '';
$profile_notice = '';

$order_error = '';
$order_notice = '';
if (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_pesan') {
    $order_notice = 'Pesanan Anda berhasil dibuat dan langsung diproses oleh kebun!';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_komplain') {
    $order_notice = 'Komplain pesanan berhasil dikirim ke kebun penjual untuk ditindaklanjuti.';
}

// PROSES AJUKAN KOMPLAIN OLEH PELANGGAN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kirim_komplain'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $id_penjualan_komplain = (int) ($_POST['id_penjualan'] ?? 0);
    $kategori_pilihan = trim((string) ($_POST['kategori'] ?? ''));
    $kategori_custom = trim((string) ($_POST['kategori_custom'] ?? ''));
    $kategori_komplain = $kategori_pilihan === '__custom__' ? $kategori_custom : $kategori_pilihan;
    $deskripsi_komplain = trim((string) ($_POST['deskripsi'] ?? ''));

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $order_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($id_penjualan_komplain < 1 || $kategori_komplain === '' || $deskripsi_komplain === '') {
        $order_error = 'Kategori dan kronologi komplain wajib diisi lengkap.';
    } else {
        $cek_pesanan = mysqli_prepare($conn, 'SELECT id_penjualan FROM penjualan WHERE id_penjualan = ? AND id_pelanggan = ?');
        mysqli_stmt_bind_param($cek_pesanan, 'ii', $id_penjualan_komplain, $id_pelanggan);
        mysqli_stmt_execute($cek_pesanan);
        mysqli_stmt_store_result($cek_pesanan);
        if (mysqli_stmt_num_rows($cek_pesanan) === 1) {
            $ins_komplain = mysqli_prepare($conn, 'INSERT INTO komplain_pesanan (id_penjualan, id_pelanggan, kategori, deskripsi) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($ins_komplain, 'iiss', $id_penjualan_komplain, $id_pelanggan, $kategori_komplain, $deskripsi_komplain);
            mysqli_stmt_execute($ins_komplain);
            mysqli_stmt_close($ins_komplain);
            mysqli_stmt_close($cek_pesanan);
            header('Location: pelanggan.php?pesan=berhasil_komplain#pesanan');
            exit;
        }
        mysqli_stmt_close($cek_pesanan);
        $order_error = 'Pesanan tidak ditemukan.';
    }
}

// PROSES PESAN MANDIRI OLEH PELANGGAN (Harga Katalog All-In)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buat_pesanan_mandiri'])) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $id_panen = isset($_POST['id_panen']) ? (int) $_POST['id_panen'] : 0;
    $berat_kg = isset($_POST['berat_kg']) ? (float) $_POST['berat_kg'] : 0;

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $order_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($id_panen < 1 || $berat_kg <= 0) {
        $order_error = 'Masukkan jumlah berat pembelian (kg) yang valid.';
    } else {
        try {
            mysqli_begin_transaction($conn);

            $lot_statement = mysqli_prepare(
                $conn,
                'SELECT p.berat_kg, p.harga_per_kg, u.status_akun
                 FROM panen p
                 JOIN batch_tanam bt ON bt.id_batch = p.id_batch
                 JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
                 LEFT JOIN users u ON u.id_user = i.id_user
                 WHERE p.id_panen = ? FOR UPDATE'
            );
            mysqli_stmt_bind_param($lot_statement, 'i', $id_panen);
            mysqli_stmt_execute($lot_statement);
            $lot = mysqli_fetch_assoc(mysqli_stmt_get_result($lot_statement));
            mysqli_stmt_close($lot_statement);

            if (!$lot || (float) $lot['harga_per_kg'] <= 0) {
                throw new DomainException('Produk tidak ditemukan atau harga belum tersedia.');
            }
            if (!empty($lot['status_akun']) && $lot['status_akun'] !== 'mitra_aktif') {
                throw new DomainException('Produk dari kebun ini sedang tidak tersedia untuk dipesan.');
            }

            $sold_statement = mysqli_prepare($conn, 'SELECT COALESCE(SUM(berat_kg), 0) AS terjual FROM detail_penjualan WHERE id_panen = ?');
            mysqli_stmt_bind_param($sold_statement, 'i', $id_panen);
            mysqli_stmt_execute($sold_statement);
            $sold = mysqli_fetch_assoc(mysqli_stmt_get_result($sold_statement)) ?: ['terjual' => 0];
            mysqli_stmt_close($sold_statement);

            $available = (float) $lot['berat_kg'] - (float) $sold['terjual'];
            if ($berat_kg > $available + 0.00001) {
                throw new DomainException('Jumlah pesanan melebihi sisa stok yang tersedia (' . number_format($available, 2, ',', '.') . ' kg).');
            }

            $harga_dasar_petani = (float) $lot['harga_per_kg'];
            $subtotal_petani = $berat_kg * $harga_dasar_petani;
            $biaya_layanan = round($berat_kg * $biaya_admin_kg, 2);
            $komisi_platform = round($subtotal_petani * $persen_komisi, 2);

            $sale_statement = mysqli_prepare($conn, "INSERT INTO penjualan (tanggal, status_pesanan, biaya_layanan, komisi_platform, id_pelanggan, id_user) VALUES (NOW(), 'Diproses', ?, ?, ?, NULL)");
            mysqli_stmt_bind_param($sale_statement, 'ddi', $biaya_layanan, $komisi_platform, $id_pelanggan);
            mysqli_stmt_execute($sale_statement);
            $id_penjualan_baru = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($sale_statement);

            $detail_statement = mysqli_prepare($conn, 'INSERT INTO detail_penjualan (id_penjualan, id_panen, berat_kg, harga_per_kg) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($detail_statement, 'iidd', $id_penjualan_baru, $id_panen, $berat_kg, $harga_dasar_petani);
            mysqli_stmt_execute($detail_statement);
            mysqli_stmt_close($detail_statement);

            mysqli_commit($conn);
            header('Location: pelanggan.php?pesan=berhasil_pesan#pesanan');
            exit;
        } catch (DomainException $exception) {
            mysqli_rollback($conn);
            $order_error = $exception->getMessage();
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            error_log('Gagal membuat pesanan pelanggan: ' . $exception->getMessage());
            $order_error = 'Pesanan belum berhasil diproses. Silakan coba kembali.';
        }
    }
}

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
            mysqli_stmt_bind_param($update_customer, 'sssi', $profile_name, $profile_contact, $profile_address, $id_user);
            mysqli_stmt_execute($update_customer);

            $update_user = mysqli_prepare($conn, 'UPDATE users SET nama = ? WHERE id_user = ?');
            mysqli_stmt_bind_param($update_user, 'si', $profile_name, $id_user);
            mysqli_stmt_execute($update_user);

            mysqli_commit($conn);
            $_SESSION['nama'] = $profile_name;
            $profile['nama_pelanggan'] = $profile_name;
            $profile['kontak'] = $profile_contact;
            $profile['alamat'] = $profile_address;
            $profile_notice = 'Profil berhasil diperbarui.';
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            error_log('Gagal memperbarui profil pelanggan: ' . $exception->getMessage());
            $profile_error = 'Profil belum berhasil disimpan. Silakan coba kembali.';
        }
    }
}

$query = "SELECT penjualan.id_penjualan, penjualan.tanggal, penjualan.status_pesanan,
                 penjualan.kurir_pengiriman, penjualan.nomor_resi, penjualan.catatan_pengiriman,
                 penjualan.biaya_layanan, penjualan.diperbarui_pada, detail_penjualan.berat_kg, detail_penjualan.harga_per_kg,
                 panen.tgl_panen, panen.grade, batch_tanam.id_batch, tanaman.nama_tanaman,
                 COALESCE(users.nama_kebun, users.nama, 'Kebun') AS nama_kebun
          FROM pelanggan
          JOIN penjualan ON penjualan.id_pelanggan = pelanggan.id_pelanggan
          JOIN detail_penjualan ON detail_penjualan.id_penjualan = penjualan.id_penjualan
          JOIN panen ON panen.id_panen = detail_penjualan.id_panen
          JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
          JOIN tanaman ON tanaman.id_tanaman = batch_tanam.id_tanaman
          JOIN instalasi ON instalasi.id_instalasi = batch_tanam.id_instalasi
          LEFT JOIN users ON users.id_user = instalasi.id_user
          WHERE pelanggan.id_user = ?
          ORDER BY penjualan.tanggal DESC, penjualan.id_penjualan DESC, panen.tgl_panen DESC";
$statement = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($statement, 'i', $id_user);
mysqli_stmt_execute($statement);
$result = mysqli_stmt_get_result($statement);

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
            'biaya_layanan' => (float) $row['biaya_layanan'],
            'diperbarui_pada' => $row['diperbarui_pada'],
            'total' => (float) $row['biaya_layanan'],
            'berat' => 0,
            'kebun_list' => [],
            'items' => [],
        ];
    }

    if (!empty($row['nama_kebun']) && !in_array($row['nama_kebun'], $orders[$id_penjualan]['kebun_list'], true)) {
        $orders[$id_penjualan]['kebun_list'][] = $row['nama_kebun'];
    }

    $subtotal = (float) $row['berat_kg'] * (float) $row['harga_per_kg'];
    $orders[$id_penjualan]['total'] += $subtotal;
    $orders[$id_penjualan]['berat'] += (float) $row['berat_kg'];
    $row['harga_tampil_kg'] = (float) $row['harga_per_kg'] + $biaya_admin_kg;
    $row['subtotal'] = $subtotal;
    $orders[$id_penjualan]['items'][] = $row;
}
mysqli_stmt_close($statement);

// Ambil daftar komplain pelanggan ini
$komplain_by_order = [];
$stmt_komplain = mysqli_prepare($conn, 'SELECT * FROM komplain_pesanan WHERE id_pelanggan = ? ORDER BY dibuat_pada DESC');
mysqli_stmt_bind_param($stmt_komplain, 'i', $id_pelanggan);
mysqli_stmt_execute($stmt_komplain);
$q_komplain = mysqli_stmt_get_result($stmt_komplain);
if ($q_komplain) {
    while ($k = mysqli_fetch_assoc($q_komplain)) {
        $komplain_by_order[(int) $k['id_penjualan']][] = $k;
    }
}
mysqli_stmt_close($stmt_komplain);

$item_count = 0;
foreach ($orders as $order) {
    $item_count += count($order['items']);
}

$catalog_query = "SELECT panen.id_panen, panen.tgl_panen, panen.grade, panen.berat_kg, panen.harga_per_kg,
                         tanaman.nama_tanaman, tanaman.gambar,
                         users.nama_kebun, users.nama AS nama_petani, users.paket_langganan,
                         COALESCE(sold.berat_terjual, 0) AS berat_terjual,
                         GREATEST(panen.berat_kg - COALESCE(sold.berat_terjual, 0), 0) AS stok_tersedia
                  FROM panen
                  JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
                  JOIN tanaman ON tanaman.id_tanaman = batch_tanam.id_tanaman
                  JOIN instalasi ON instalasi.id_instalasi = batch_tanam.id_instalasi
                  LEFT JOIN users ON users.id_user = instalasi.id_user
                  LEFT JOIN (
                      SELECT id_panen, SUM(berat_kg) AS berat_terjual
                      FROM detail_penjualan
                      GROUP BY id_panen
                  ) AS sold ON sold.id_panen = panen.id_panen
                  WHERE instalasi.id_user IS NULL OR users.status_akun = 'mitra_aktif'
                  ORDER BY (stok_tersedia > 0) DESC, (users.paket_langganan = 'pro') DESC, panen.tgl_panen DESC, panen.id_panen DESC";
$catalog = mysqli_query($conn, $catalog_query);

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
            <a href="#pesanan">Pesanan &amp; Komplain</a>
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
                <p>Pesan hasil panen segar langsung dari kebun mitra, lacak pengiriman, dan pantau asal batch produk Anda.</p>
            </div>
            <a class="dashboard-primary-action" href="#katalog">Pesan Hasil Panen</a>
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
                <div>
                    <span class="section-kicker">Belanja Segar</span>
                    <h2 id="catalog-title">Katalog Hasil Panen</h2>
                    <p>Pilih produk panen yang tersedia dan masukkan berat (kg) untuk langsung membuat pesanan (harga sudah termasuk biaya layanan platform).</p>
                </div>
                <div class="catalog-toolbar" role="search">
                    <label class="catalog-search">
                        <span aria-hidden="true">⌕</span>
                        <input type="search" id="catalog-search-input" placeholder="Cari tanaman..." autocomplete="off">
                    </label>
                    <label class="catalog-sort">
                        <span class="sr-only">Urutkan katalog</span>
                        <select id="catalog-sort-select" aria-label="Urutkan katalog">
                            <option value="default">Urutkan</option>
                            <option value="name">Nama A–Z</option>
                            <option value="price-low">Harga Terendah</option>
                        </select>
                    </label>
                </div>
            </div>
            <?php if ($order_error): ?>
                <p class="form-message is-error" role="alert"><?= htmlspecialchars($order_error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php elseif ($order_notice): ?>
                <p class="form-message is-success" role="status"><?= htmlspecialchars($order_notice, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <?php if (mysqli_num_rows($catalog) === 0): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum ada produk panen</h3>
                    <p>Produk akan muncul di katalog setelah hasil panen dicatat oleh mitra kebun aktif.</p>
                </article>
            <?php else: ?>
                <div class="customer-product-grid">
                    <?php while ($product = mysqli_fetch_assoc($catalog)): ?>
                        <?php
                        $available = (float) $product['stok_tersedia'];
                        $base_price = (float) $product['harga_per_kg'];
                        $display_price = $base_price > 0 ? ($base_price + $biaya_admin_kg) : 0;
                        $can_order = ($available > 0 && $display_price > 0);
                        $is_pro_seller = ($product['paket_langganan'] ?? 'gratis') === 'pro';
                        ?>
                        <article class="dashboard-panel customer-product" data-name="<?= htmlspecialchars(strtolower($product['nama_tanaman']), ENT_QUOTES, 'UTF-8'); ?>" data-price="<?= $display_price > 0 ? (int) $display_price : 0; ?>">
                            <div class="customer-product-media">
                                <?php if (!empty($product['gambar'])): ?>
                                    <img src="../assets/images/tanaman/<?= htmlspecialchars($product['gambar'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($product['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                    <span class="customer-product-placeholder" aria-hidden="true">♧</span>
                                <?php endif; ?>
                            </div>
                            <div class="customer-product-topline">
                                <span class="table-status <?= $available > 0 ? 'is-complete' : 'is-unavailable'; ?>">
                                    <?= $available > 0 ? 'Tersedia' : 'Stok habis'; ?>
                                </span>
                                <span class="customer-product-lot">Lot #<?= (int) $product['id_panen']; ?></span>
                            </div>
                            <h3><?= htmlspecialchars($product['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></h3>
                            <p class="customer-seller">
                                <span aria-hidden="true">♧</span>
                                <?= htmlspecialchars($product['nama_kebun'] ?: ($product['nama_petani'] ?: 'Kebun Utama HydroLog'), ENT_QUOTES, 'UTF-8'); ?>
                                <?php if ($is_pro_seller): ?>
                                    <span class="customer-pro-badge">★ Mitra Unggul</span>
                                <?php endif; ?>
                            </p>
                            <p><?= htmlspecialchars($product['grade'] ?: 'Grade standar', ENT_QUOTES, 'UTF-8'); ?> · Panen <?= date('d/m/Y', strtotime($product['tgl_panen'])); ?></p>
                            <dl class="customer-product-details">
                                <div><dt>Stok tersedia</dt><dd><?= number_format($available, 2, ',', '.'); ?> kg</dd></div>
                                <div>
                                    <dt>Harga</dt>
                                    <dd>
                                        <?php if ($display_price > 0): ?>
                                            Rp <?= number_format($display_price, 0, ',', '.'); ?> / kg
                                        <?php else: ?>
                                            Belum ditentukan
                                        <?php endif; ?>
                                    </dd>
                                </div>
                            </dl>

                            <?php if ($can_order): ?>
                                <form method="post" class="customer-order-form" data-price="<?= htmlspecialchars((string) $display_price, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="id_panen" value="<?= (int) $product['id_panen']; ?>">
                                    <div class="customer-order-row">
                                        <label>Jumlah (kg)
                                            <input type="number" name="berat_kg" min="0.1" max="<?= htmlspecialchars((string) $available, ENT_QUOTES, 'UTF-8'); ?>" step="0.1" value="1" required>
                                        </label>
                                        <div class="customer-order-subtotal">
                                            <span>Total Pembayaran</span>
                                            <strong>Rp <?= number_format($display_price, 0, ',', '.'); ?></strong>
                                        </div>
                                    </div>
                                    <button type="submit" name="buat_pesanan_mandiri" value="1" class="form-submit customer-order-btn">Pesan Sekarang</button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="customer-section" id="pesanan" aria-labelledby="orders-title">
            <div class="dashboard-section-heading">
                <h2 id="orders-title">Status Pesanan &amp; Pusat Komplain</h2>
                <p>Pantau proses pengiriman atau ajukan komplain langsung ke kebun penjual jika kualitas hasil panen tidak sesuai.</p>
            </div>
            <?php if (!$orders): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum ada pesanan</h3>
                    <p>Status pesanan dan informasi pengiriman akan muncul di sini setelah Anda membuat pesanan.</p>
                </article>
            <?php else: ?>
                <div class="customer-order-list">
                    <?php foreach ($orders as $id_penjualan => $order): ?>
                        <?php
                        $status_class = $status_labels[$order['status']] ?? 'is-processing';
                        $label_kebun = !empty($order['kebun_list']) ? implode(', ', $order['kebun_list']) : 'Kebun';
                        ?>
                        <article class="dashboard-panel customer-order">
                            <div class="dashboard-panel-heading customer-order-heading">
                                <div>
                                    <h3>Pesanan #<?= (int) $id_penjualan; ?> · <?= htmlspecialchars($label_kebun, ENT_QUOTES, 'UTF-8'); ?></h3>
                                    <p><?= date('d/m/Y H:i', strtotime($order['tanggal'])); ?> · <?= number_format($order['berat'], 2, ',', '.'); ?> kg</p>
                                </div>
                                <strong class="customer-order-total">Rp <?= number_format($order['total'], 0, ',', '.'); ?></strong>
                            </div>
                            <div class="customer-shipping-details">
                                <span class="table-status <?= $status_class; ?>"><?= htmlspecialchars($order['status'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <p><strong>Kurir:</strong> <?= htmlspecialchars($order['kurir'] ?: 'Menunggu penugasan kurir', ENT_QUOTES, 'UTF-8'); ?></p>
                                <p><strong>Nomor resi:</strong> <?= htmlspecialchars($order['resi'] ?: 'Belum tersedia', ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php if ($order['catatan']): ?>
                                    <p><strong>Catatan:</strong> <?= htmlspecialchars($order['catatan'], ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php endif; ?>
                                <small>Pembaruan terakhir <?= date('d/m/Y H:i', strtotime($order['diperbarui_pada'])); ?></small>
                            </div>

                            <?php if (!empty($komplain_by_order[$id_penjualan])): ?>
                                <div class="customer-complaint-history">
                                    <strong>Riwayat Komplain Pesanan Ini</strong>
                                    <?php foreach ($komplain_by_order[$id_penjualan] as $kp): ?>
                                        <div class="customer-complaint-card <?= $kp['status_komplain'] === 'Selesai' ? 'is-resolved' : 'is-open'; ?>">
                                            <div class="customer-complaint-heading">
                                                <strong><?= htmlspecialchars($kp['kategori'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <span class="status-badge"><?= htmlspecialchars($kp['status_komplain'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            </div>
                                            <p class="customer-complaint-description"><?= htmlspecialchars($kp['deskripsi'], ENT_QUOTES, 'UTF-8'); ?></p>
                                            <div class="customer-complaint-response">
                                                <span>Tanggapan Kebun (<?= htmlspecialchars($label_kebun, ENT_QUOTES, 'UTF-8'); ?>)</span>
                                                <?php if (!empty($kp['tanggapan_penjual'])): ?>
                                                    <p><?= htmlspecialchars($kp['tanggapan_penjual'], ENT_QUOTES, 'UTF-8'); ?></p>
                                                <?php else: ?>
                                                    <p>Menunggu tanggapan dari pihak kebun.</p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (in_array($order['status'], ['Dikirim', 'Selesai'], true)): ?>
                                <details class="customer-complaint-details">
                                    <summary>Ajukan Komplain Pesanan #<?= (int) $id_penjualan; ?></summary>
                                    <form method="post" class="customer-complaint-form">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="id_penjualan" value="<?= (int) $id_penjualan; ?>">
                                        <label>Kategori Masalah
                                            <select name="kategori" class="customer-complaint-category" required>
                                                <option value="Sayur layu / rusak saat diterima">Sayur layu / rusak saat diterima</option>
                                                <option value="Berat kurang / tidak sesuai pesanan">Berat kurang / tidak sesuai pesanan</option>
                                                <option value="Salah jenis sayuran / grade">Salah jenis sayuran / grade</option>
                                                <option value="Kendala pengiriman kurir">Kendala pengiriman kurir</option>
                                                <option value="__custom__">Lainnya — tulis kategori sendiri</option>
                                            </select>
                                        </label>
                                        <label class="customer-custom-category" hidden>Kategori Custom
                                            <input type="text" name="kategori_custom" maxlength="100" placeholder="Contoh: Kemasan bocor">
                                        </label>
                                        <label>Deskripsi Keluhan
                                            <textarea name="deskripsi" rows="3" required placeholder="Jelaskan kondisi produk yang diterima..."></textarea>
                                        </label>
                                        <button type="submit" name="kirim_komplain" value="1" class="form-submit customer-complaint-submit">Kirim Komplain ke Kebun</button>
                                    </form>
                                </details>
                            <?php endif; ?>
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
                                                <td><span class="table-status is-complete"><?= htmlspecialchars($item['grade'] ?: 'Standar', ENT_QUOTES, 'UTF-8'); ?></span></td>
                                                <td><?= number_format((float) $item['berat_kg'], 2, ',', '.'); ?> kg</td>
                                                <td>Rp <?= number_format((float) $item['harga_tampil_kg'], 0, ',', '.'); ?></td>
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
                <p>Pembaruan status pesanan terakhir Anda.</p>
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
                <p>Perbarui nama, kontak, dan alamat pengiriman Anda.</p>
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
                    <h3>Bagaimana cara memesan?</h3>
                    <p>Pilih produk yang bertanda Tersedia pada Katalog Hasil Panen, masukkan jumlah berat (kg), lalu klik Pesan Sekarang.</p>
                </article>
                <article class="dashboard-panel customer-help-card">
                    <h3>Bagaimana jika produk bermasalah?</h3>
                    <p>Pada pesanan berstatus Dikirim atau Selesai, klik Ajukan Komplain agar kebun penjual segera menindaklanjuti.</p>
                </article>
                <article class="dashboard-panel customer-help-card">
                    <h3>Perlu memperbarui alamat?</h3>
                    <p>Pastikan nomor kontak dan alamat pengiriman pada bagian Profil selalu terisi dengan benar sebelum memesan.</p>
                </article>
            </div>
        </section>
    </main>

    <script>
        document.querySelectorAll('.customer-order-form').forEach(function (form) {
            const price = parseFloat(form.dataset.price || '0');
            const input = form.querySelector('input[name="berat_kg"]');
            const totalEl = form.querySelector('.customer-order-subtotal strong');
            if (input && totalEl) {
                input.addEventListener('input', function () {
                    const qty = parseFloat(input.value || '0');
                    const total = qty > 0 ? Math.round(qty * price) : 0;
                    totalEl.textContent = 'Rp ' + total.toLocaleString('id-ID');
                });
            }
        });

        // Catalog search and sort
        document.addEventListener('DOMContentLoaded', function () {
            const catalogGrid = document.querySelector('.customer-product-grid');
            const catalogSearch = document.getElementById('catalog-search-input');
            const catalogSort = document.getElementById('catalog-sort-select');

            if (catalogGrid && catalogSearch) {
                const filterCatalog = function () {
                    const query = catalogSearch.value.trim().toLowerCase();
                    let visibleCount = 0;

                    catalogGrid.querySelectorAll('.customer-product').forEach(function (card) {
                        const matches = !query || (card.dataset.name || '').includes(query);
                        card.hidden = !matches;
                        if (matches) visibleCount += 1;
                    });

                    let emptyState = catalogGrid.querySelector('.catalog-no-results');
                    if (visibleCount === 0) {
                        if (!emptyState) {
                            emptyState = document.createElement('div');
                            emptyState.className = 'catalog-no-results';
                            emptyState.innerHTML = '<strong>Produk tidak ditemukan</strong><span>Coba kata kunci tanaman yang berbeda.</span>';
                            catalogGrid.appendChild(emptyState);
                        }
                        emptyState.hidden = false;
                    } else if (emptyState) {
                        emptyState.hidden = true;
                    }
                };

                catalogSearch.addEventListener('input', filterCatalog);

                if (catalogSort) {
                    catalogSort.addEventListener('change', function () {
                        const cards = Array.from(catalogGrid.querySelectorAll('.customer-product'));
                        if (catalogSort.value === 'name') {
                            cards.sort(function (a, b) { return (a.dataset.name || '').localeCompare(b.dataset.name || ''); });
                        } else if (catalogSort.value === 'price-low') {
                            cards.sort(function (a, b) { return (parseInt(a.dataset.price || '0', 10) - parseInt(b.dataset.price || '0', 10)); });
                        } else {
                            cards.sort(function (a, b) { return 0; });
                        }

                        cards.forEach(function (card) { catalogGrid.appendChild(card); });
                    });
                }
            }
        });

        // Toggle custom complaint category input
        document.querySelectorAll('select[name="kategori"]').forEach(function (select) {
            select.addEventListener('change', function () {
                const customCategory = this.closest('form').querySelector('.customer-custom-category');
                const customInput = customCategory ? customCategory.querySelector('input[name="kategori_custom"]') : null;
                if (this.value === '__custom__') {
                    if (customCategory) customCategory.hidden = false;
                    if (customInput) customInput.required = true;
                } else {
                    if (customCategory) customCategory.hidden = true;
                    if (customInput) {
                        customInput.required = false;
                        customInput.value = '';
                    }
                }
            });
        });
    </script>
</body>
</html>