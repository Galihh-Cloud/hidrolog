<?php
require_once '../auth/role_guard.php';
require_roles(['admin'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ubah_status'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $id_petani = (int) ($_POST['id_user'] ?? 0);
    $status_baru = (string) ($_POST['status_akun'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid.';
    } elseif ($id_petani < 1 || !in_array($status_baru, ['pribadi', 'pending_mitra', 'mitra_aktif'], true)) {
        $error = 'Data atau status tidak valid.';
    } else {
        $stmt = mysqli_prepare($conn, "UPDATE users SET status_akun = ? WHERE id_user = ? AND role = 'petani'");
        mysqli_stmt_bind_param($stmt, 'si', $status_baru, $id_petani);
        if (mysqli_stmt_execute($stmt)) {
            $notice = 'Status akun petani berhasil diperbarui.';
        } else {
            $error = 'Gagal memperbarui status akun.';
        }
        mysqli_stmt_close($stmt);
    }
}

$petani_list = mysqli_query($conn, "SELECT id_user, nama, username, nama_kebun, kontak, alamat_kebun, status_akun FROM users WHERE role = 'petani' ORDER BY FIELD(status_akun, 'pending_mitra', 'mitra_aktif', 'pribadi'), id_user DESC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data &amp; Mitra Petani - Hydrolog</title>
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
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · admin</span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>

    <main class="page-content">
        <section class="dashboard-intro">
            <div>
                <span class="eyebrow">Manajemen Mitra</span>
                <h1>Data &amp; Verifikasi Petani</h1>
                <p>Kelola akun petani rumahan dan setujui pengajuan Mitra Penjual agar produk mereka tampil di katalog.</p>
            </div>
        </section>

        <?php if ($error): ?>
            <p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php elseif ($notice): ?>
            <p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <article class="dashboard-panel">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Petani</th>
                            <th>Nama Kebun</th>
                            <th>Kontak &amp; Alamat</th>
                            <th>Status</th>
                            <th>Aksi Verifikasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($p = mysqli_fetch_assoc($petani_list)): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($p['nama'], ENT_QUOTES, 'UTF-8'); ?></strong><br><small>@<?= htmlspecialchars($p['username'], ENT_QUOTES, 'UTF-8'); ?></small></td>
                                <td><?= htmlspecialchars($p['nama_kebun'] ?: 'Petani Rumahan', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?= htmlspecialchars($p['kontak'] ?: '-', ENT_QUOTES, 'UTF-8'); ?><br><small><?= htmlspecialchars($p['alamat_kebun'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></small></td>
                                <td><span class="status-badge"><?= htmlspecialchars($p['status_akun'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                <td>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="id_user" value="<?= (int) $p['id_user']; ?>">
                                        <?php if ($p['status_akun'] !== 'mitra_aktif'): ?>
                                            <input type="hidden" name="status_akun" value="mitra_aktif">
                                            <button class="form-submit" type="submit" name="ubah_status" value="1">Aktifkan Mitra Penjual</button>
                                        <?php else: ?>
                                            <input type="hidden" name="status_akun" value="pribadi">
                                            <button class="remove-sale-line" type="submit" name="ubah_status" value="1">Ubah ke Rumahan</button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </main>
</body>
</html>