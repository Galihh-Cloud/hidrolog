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
if (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_update') {
    $notice = 'Status pesanan berhasil diperbarui.';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_tambah') {
    $notice = 'Penjualan baru berhasil dicatat.';
}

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
                         SET status_pesanan = ?, kurir_pengiriman = ?, nomor_resi = ?, catatan_pengiriman = ?,
                             id_user = COALESCE(id_user, ?)
                         WHERE id_penjualan = ?';
        $statement = mysqli_prepare($conn, $query_update);

        if (!$statement) {
            $error = 'Gagal menyiapkan pembaruan pesanan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8');
        } else {
            $kurir = $kurir === '' ? null : $kurir;
            $resi = $resi === '' ? null : $resi;
            $catatan = $catatan === '' ? null : $catatan;
            $id_user_handler = (int) $_SESSION['id_user'];
            mysqli_stmt_bind_param($statement, 'ssssii', $status, $kurir, $resi, $catatan, $id_user_handler, $id_penjualan);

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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buat_penjualan'])) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $id_pelanggan = isset($_POST['id_pelanggan']) ? (int) $_POST['id_pelanggan'] : 0;
    $lot_ids = isset($_POST['id_panen']) && is_array($_POST['id_panen']) ? $_POST['id_panen'] : [];
    $weights = isset($_POST['berat_kg']) && is_array($_POST['berat_kg']) ? $_POST['berat_kg'] : [];
    $prices = isset($_POST['harga_per_kg']) && is_array($_POST['harga_per_kg']) ? $_POST['harga_per_kg'] : [];
    $lines = [];

    foreach ($lot_ids as $index => $lot_value) {
        $lot_id = (int) $lot_value;
        $weight_value = isset($weights[$index]) ? trim((string) $weights[$index]) : '';
        $price_value = isset($prices[$index]) ? trim((string) $prices[$index]) : '';
        if ($lot_id < 1 || !is_numeric($weight_value) || !is_numeric($price_value)) {
            $error = 'Setiap item penjualan harus memilih lot, berat, dan harga yang valid.';
            break;
        }
        $lines[] = [
            'id_panen' => $lot_id,
            'berat_kg' => (float) $weight_value,
            'harga_per_kg' => (float) $price_value,
        ];
    }

    if (!$error && !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (!$error && ($id_pelanggan < 1 || count($lines) === 0)) {
        $error = 'Pilih pelanggan dan tambahkan minimal satu lot panen.';
    } elseif (!$error) {
        $seen_lots = [];
        foreach ($lines as $line) {
            if ($line['berat_kg'] <= 0 || $line['harga_per_kg'] <= 0 || in_array($line['id_panen'], $seen_lots, true)) {
                $error = 'Berat dan harga harus lebih dari nol, serta lot tidak boleh dipilih lebih dari sekali.';
                break;
            }
            $seen_lots[] = $line['id_panen'];
        }
    }

    if (!$error) {
        try {
            mysqli_begin_transaction($conn);
            $customer_statement = mysqli_prepare($conn, 'SELECT id_pelanggan FROM pelanggan WHERE id_pelanggan = ? FOR UPDATE');
            if (!$customer_statement) {
                throw new RuntimeException(mysqli_error($conn));
            }
            mysqli_stmt_bind_param($customer_statement, 'i', $id_pelanggan);
            if (!mysqli_stmt_execute($customer_statement)) {
                throw new RuntimeException(mysqli_stmt_error($customer_statement));
            }
            mysqli_stmt_store_result($customer_statement);
            if (mysqli_stmt_num_rows($customer_statement) !== 1) {
                throw new DomainException('Pelanggan tidak ditemukan.');
            }
            mysqli_stmt_close($customer_statement);

            usort($lines, function ($left, $right) {
                return $left['id_panen'] <=> $right['id_panen'];
            });
            foreach ($lines as $line) {
                $lot_statement = mysqli_prepare($conn, 'SELECT berat_kg FROM panen WHERE id_panen = ? FOR UPDATE');
                if (!$lot_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($lot_statement, 'i', $line['id_panen']);
                if (!mysqli_stmt_execute($lot_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($lot_statement));
                }
                $lot_result = mysqli_stmt_get_result($lot_statement);
                $lot = $lot_result ? mysqli_fetch_assoc($lot_result) : null;
                mysqli_stmt_close($lot_statement);
                if (!$lot) {
                    throw new DomainException('Lot panen tidak ditemukan.');
                }

                $sold_statement = mysqli_prepare($conn, 'SELECT COALESCE(SUM(berat_kg), 0) AS terjual FROM detail_penjualan WHERE id_panen = ?');
                if (!$sold_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($sold_statement, 'i', $line['id_panen']);
                if (!mysqli_stmt_execute($sold_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($sold_statement));
                }
                $sold_result = mysqli_stmt_get_result($sold_statement);
                $sold = $sold_result ? mysqli_fetch_assoc($sold_result) : ['terjual' => 0];
                mysqli_stmt_close($sold_statement);
                $available = (float) $lot['berat_kg'] - (float) $sold['terjual'];
                if ($line['berat_kg'] > $available + 0.00001) {
                    throw new DomainException('Berat yang diminta melebihi sisa stok salah satu lot panen.');
                }
            }

            $sale_statement = mysqli_prepare($conn, 'INSERT INTO penjualan (tanggal, id_pelanggan, id_user) VALUES (NOW(), ?, ?)');
            if (!$sale_statement) {
                throw new RuntimeException(mysqli_error($conn));
            }
            $id_user = (int) $_SESSION['id_user'];
            mysqli_stmt_bind_param($sale_statement, 'ii', $id_pelanggan, $id_user);
            if (!mysqli_stmt_execute($sale_statement)) {
                throw new RuntimeException(mysqli_stmt_error($sale_statement));
            }
            $id_penjualan_baru = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($sale_statement);

            foreach ($lines as $line) {
                $detail_statement = mysqli_prepare($conn, 'INSERT INTO detail_penjualan (id_penjualan, id_panen, berat_kg, harga_per_kg) VALUES (?, ?, ?, ?)');
                if (!$detail_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($detail_statement, 'iidd', $id_penjualan_baru, $line['id_panen'], $line['berat_kg'], $line['harga_per_kg']);
                if (!mysqli_stmt_execute($detail_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($detail_statement));
                }
                mysqli_stmt_close($detail_statement);
            }

            mysqli_commit($conn);
            header('Location: pesanan.php?pesan=berhasil_tambah');
            exit;
        } catch (DomainException $exception) {
            mysqli_rollback($conn);
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            error_log('Gagal membuat penjualan: ' . $exception->getMessage());
            $error = 'Penjualan belum berhasil disimpan. Periksa kembali data dan coba lagi.';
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
$customers = mysqli_query($conn, 'SELECT id_pelanggan, nama_pelanggan FROM pelanggan ORDER BY nama_pelanggan');
$available_lots_result = mysqli_query(
    $conn,
    'SELECT p.id_panen, p.tgl_panen, p.berat_kg, p.harga_per_kg, t.nama_tanaman,
            p.berat_kg - COALESCE(SUM(d.berat_kg), 0) AS sisa_kg
     FROM panen p
     JOIN batch_tanam b ON b.id_batch = p.id_batch
     JOIN tanaman t ON t.id_tanaman = b.id_tanaman
     LEFT JOIN detail_penjualan d ON d.id_panen = p.id_panen
     GROUP BY p.id_panen, p.tgl_panen, p.berat_kg, p.harga_per_kg, t.nama_tanaman
     HAVING sisa_kg > 0
     ORDER BY p.tgl_panen, p.id_panen'
);
if (!$customers || !$available_lots_result) {
    die('Gagal memuat pelanggan atau lot panen: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
$available_lots = [];
while ($available_lot = mysqli_fetch_assoc($available_lots_result)) {
    $available_lots[] = $available_lot;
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
            <a href="panen.php">Panen</a>
            <a href="monitoring.php">Monitoring Nutrisi</a>
            <a href="bahan.php">Inventaris Bahan</a>
            <a href="pemakaian.php">Pemakaian Bahan</a>
            <a href="hama.php">Hama &amp; Penyakit</a>
            <a href="tanaman.php">Data Tanaman</a>
            <a href="sistem.php">Sistem Hidroponik</a>
            <a href="instalasi.php">Instalasi Kebun</a>
            <a href="pelanggan_admin.php">Data Pelanggan</a>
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

        <h3>Buat pesanan baru</h3>
        <?php if (count($available_lots) === 0): ?>
            <p class="customer-note">Belum ada stok panen yang dapat dijual. Catat panen terlebih dahulu.</p>
        <?php endif; ?>
        <form method="post" class="sale-create-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <label>Pelanggan:</label><br>
            <select name="id_pelanggan" required>
                <option value="">Pilih pelanggan</option>
                <?php while ($customer = mysqli_fetch_assoc($customers)): ?>
                    <option value="<?= (int) $customer['id_pelanggan']; ?>"><?= htmlspecialchars($customer['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></option>
                <?php endwhile; ?>
            </select><br><br>
            <div class="sale-lines" id="sale-lines">
                <div class="sale-line">
                    <label>Lot panen<br>
                        <select name="id_panen[]" required>
                            <option value="">Pilih lot</option>
                            <?php foreach ($available_lots as $lot): ?>
                                <option value="<?= (int) $lot['id_panen']; ?>"
                                        data-remaining="<?= htmlspecialchars((string) $lot['sisa_kg'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-price="<?= htmlspecialchars((string) $lot['harga_per_kg'], ENT_QUOTES, 'UTF-8'); ?>">
                                    #<?= (int) $lot['id_panen']; ?> · <?= htmlspecialchars($lot['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?> · sisa <?= number_format((float) $lot['sisa_kg'], 2, ',', '.'); ?> kg<?= (float) $lot['harga_per_kg'] > 0 ? ' · Rp ' . number_format((float) $lot['harga_per_kg'], 0, ',', '.') . '/kg' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Berat (kg)<br><input type="number" name="berat_kg[]" min="0.01" step="0.01" required></label>
                    <label>Harga/kg (Rp)<br><input type="number" name="harga_per_kg[]" min="0.01" step="0.01" required></label>
                    <button class="remove-sale-line" type="button" aria-label="Hapus item">Hapus item</button>
                </div>
            </div>
            <button type="button" class="add-sale-line" id="add-sale-line">Tambah lot</button>
            <button class="form-submit" type="submit" name="buat_penjualan" value="1">Simpan penjualan</button>
        </form>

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
    <script>
        const saleLines = document.getElementById('sale-lines');
        const addSaleLine = document.getElementById('add-sale-line');

        function prepareSaleLine(line) {
            const lotSelect = line.querySelector('select[name="id_panen[]"]');
            const weightInput = line.querySelector('input[name="berat_kg[]"]');
            const priceInput = line.querySelector('input[name="harga_per_kg[]"]');
            lotSelect.addEventListener('change', function () {
                const option = lotSelect.options[lotSelect.selectedIndex];
                weightInput.max = option.dataset.remaining || '';
                const defaultPrice = parseFloat(option.dataset.price || '0');
                if (defaultPrice > 0) {
                    priceInput.value = defaultPrice;
                }
            });
            line.querySelector('.remove-sale-line').addEventListener('click', function () {
                if (saleLines.children.length > 1) {
                    line.remove();
                }
            });
        }

        prepareSaleLine(saleLines.querySelector('.sale-line'));
        addSaleLine.addEventListener('click', function () {
            const line = saleLines.querySelector('.sale-line').cloneNode(true);
            line.querySelectorAll('select').forEach(function (select) {
                select.selectedIndex = 0;
            });
            line.querySelectorAll('input').forEach(function (input) {
                input.value = '';
                input.removeAttribute('max');
            });
            saleLines.appendChild(line);
            prepareSaleLine(line);
        });
    </script>
</body>
</html>