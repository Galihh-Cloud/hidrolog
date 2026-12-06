<?php
require_once '../auth/role_guard.php';
require_roles(['petani'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id_user = (int) $_SESSION['id_user'];
$error = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_profil'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $nama = trim((string) ($_POST['nama'] ?? ''));
    $nama_kebun = trim((string) ($_POST['nama_kebun'] ?? ''));
    $kontak = trim((string) ($_POST['kontak'] ?? ''));
    $alamat_kebun = trim((string) ($_POST['alamat_kebun'] ?? ''));
    $ajukan_mitra = isset($_POST['ajukan_mitra']) && $_POST['ajukan_mitra'] === '1';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($nama === '') {
        $error = 'Nama lengkap wajib diisi.';
    } elseif ($ajukan_mitra && ($nama_kebun === '' || $kontak === '' || $alamat_kebun === '')) {
        $error = 'Untuk mengajukan diri sebagai Mitra Penjual, Nama Kebun, Kontak, dan Alamat Kebun wajib diisi lengkap.';
    } else {
        $stmt_cek = mysqli_prepare($conn, 'SELECT status_akun FROM users WHERE id_user = ?');
        mysqli_stmt_bind_param($stmt_cek, 'i', $id_user);
        mysqli_stmt_execute($stmt_cek);
        $res_cek = mysqli_stmt_get_result($stmt_cek);
        $row_cek = mysqli_fetch_assoc($res_cek);
        mysqli_stmt_close($stmt_cek);

        $status_baru = $row_cek['status_akun'] ?? 'pribadi';
        if ($ajukan_mitra && $status_baru === 'pribadi') {
            $status_baru = 'pending_mitra';
        }

        $stmt = mysqli_prepare($conn, 'UPDATE users SET nama = ?, nama_kebun = ?, kontak = ?, alamat_kebun = ?, status_akun = ? WHERE id_user = ?');
        $kebun_db = $nama_kebun === '' ? null : $nama_kebun;
        $kontak_db = $kontak === '' ? null : $kontak;
        $alamat_db = $alamat_kebun === '' ? null : $alamat_kebun;
        mysqli_stmt_bind_param($stmt, 'sssssi', $nama, $kebun_db, $kontak_db, $alamat_db, $status_baru, $id_user);

        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['nama'] = $nama;
            $notice = $ajukan_mitra
                ? 'Profil diperbarui dan pengajuan Mitra Penjual telah dikirim untuk diverifikasi Admin.'
                : 'Profil petani berhasil diperbarui.';
        } else {
            $error = 'Gagal menyimpan perubahan profil.';
        }
        mysqli_stmt_close($stmt);
    }
}

$stmt_user = mysqli_prepare($conn, 'SELECT nama, username, nama_kebun, kontak, alamat_kebun, status_akun FROM users WHERE id_user = ?');
mysqli_stmt_bind_param($stmt_user, 'i', $id_user);
mysqli_stmt_execute($stmt_user);
$profil = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_user));
mysqli_stmt_close($stmt_user);

$label_status = [
    'pribadi' => 'Petani Rumahan / Pribadi (Catatan Budidaya)',
    'pending_mitra' => 'Menunggu Verifikasi Admin (Calon Mitra Penjual)',
    'mitra_aktif' => 'Mitra Penjual Terverifikasi (Aktif di Katalog)',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Petani - Hydrolog</title>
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
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · petani</span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>

    <main class="page-content">
        <section class="dashboard-intro">
            <div>
                <span class="eyebrow">Identitas Pengguna</span>
                <h1>Profil petani &amp; kebun</h1>
                <p>Kelola data kebun Anda atau ajukan verifikasi untuk mulai menjual hasil panen ke katalog pelanggan.</p>
            </div>
        </section>

        <?php if ($error): ?>
            <p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php elseif ($notice): ?>
            <p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <form method="post" class="dashboard-panel customer-profile-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <div style="grid-column: 1 / -1; margin-bottom: 4px;">
                <p>Username: <strong>@<?= htmlspecialchars($profil['username'], ENT_QUOTES, 'UTF-8'); ?></strong> · Status: <strong><?= htmlspecialchars($label_status[$profil['status_akun']] ?? $profil['status_akun'], ENT_QUOTES, 'UTF-8'); ?></strong></p>
            </div>
            <label>Nama Lengkap Petani
                <input type="text" name="nama" maxlength="100" required value="<?= htmlspecialchars($profil['nama'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            </label>
            <label>Nama Kebun (Wajib jika ingin berjualan)
                <input type="text" name="nama_kebun" maxlength="150" placeholder="Contoh: Kebun Hidroponik Bandung Asri" value="<?= htmlspecialchars($profil['nama_kebun'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            </label>
            <label>Nomor Kontak / WhatsApp
                <input type="text" name="kontak" maxlength="50" placeholder="Contoh: 081234567890" value="<?= htmlspecialchars($profil['kontak'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            </label>
            <label class="customer-profile-address">Alamat Lokasi Kebun
                <textarea name="alamat_kebun" rows="3" placeholder="Alamat kebun produksi"><?= htmlspecialchars($profil['alamat_kebun'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
            </label>

            <?php if ($profil['status_akun'] === 'pribadi'): ?>
                <label class="customer-profile-address" style="display:flex; flex-direction:row; align-items:center; gap:10px;">
                    <input type="checkbox" name="ajukan_mitra" value="1" style="width:auto;">
                    <span><strong>Ajukan verifikasi sebagai Mitra Penjual</strong> (agar hasil panen saya dapat dijual di katalog pelanggan)</span>
                </label>
            <?php endif; ?>

            <button class="form-submit" type="submit" name="simpan_profil" value="1">Simpan Profil</button>
        </form>
    </main>
</body>
</html>