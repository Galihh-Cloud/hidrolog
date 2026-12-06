<?php
session_start();
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$name = '';
$username = '';
$tipe_akun = 'pelanggan';
$nama_kebun = '';
$kontak = '';
$alamat_kebun = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $tipe_akun = (string) ($_POST['tipe_akun'] ?? 'pelanggan');
    $name = trim((string) ($_POST['nama'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $password_confirmation = (string) ($_POST['password_confirmation'] ?? '');
    $nama_kebun = trim((string) ($_POST['nama_kebun'] ?? ''));
    $kontak = trim((string) ($_POST['kontak'] ?? ''));
    $alamat_kebun = trim((string) ($_POST['alamat_kebun'] ?? ''));

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (!in_array($tipe_akun, ['pelanggan', 'petani_pribadi', 'petani_mitra'], true)) {
        $error = 'Jenis akun yang dipilih tidak valid.';
    } elseif (preg_match('/^.{1,100}$/u', $name) !== 1) {
        $error = 'Nama wajib diisi dan maksimal 100 karakter.';
    } elseif (preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username) !== 1) {
        $error = 'Nama pengguna harus 3–50 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $error = 'Kata sandi harus terdiri dari 8–72 karakter.';
    } elseif ($password !== $password_confirmation) {
        $error = 'Konfirmasi kata sandi tidak cocok.';
    } elseif ($tipe_akun === 'petani_mitra' && ($nama_kebun === '' || $kontak === '' || $alamat_kebun === '')) {
        $error = 'Untuk mendaftar sebagai Mitra Penjual, Nama Kebun, Kontak, dan Alamat Kebun wajib diisi.';
    } else {
        try {
            mysqli_begin_transaction($conn);

            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            if ($tipe_akun === 'pelanggan') {
                $user_statement = mysqli_prepare(
                    $conn,
                    "INSERT INTO users (nama, username, password, role, status_akun) VALUES (?, ?, ?, 'pelanggan', 'pribadi')"
                );
                if (!$user_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($user_statement, 'sss', $name, $username, $password_hash);
                if (!mysqli_stmt_execute($user_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($user_statement));
                }
                $id_user = mysqli_insert_id($conn);
                mysqli_stmt_close($user_statement);

                $profile_statement = mysqli_prepare(
                    $conn,
                    'INSERT INTO pelanggan (id_user, nama_pelanggan) VALUES (?, ?)'
                );
                if (!$profile_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($profile_statement, 'is', $id_user, $name);
                if (!mysqli_stmt_execute($profile_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($profile_statement));
                }
                mysqli_stmt_close($profile_statement);

                mysqli_commit($conn);
                session_regenerate_id(true);
                $_SESSION['id_user'] = $id_user;
                $_SESSION['nama'] = $name;
                $_SESSION['role'] = 'pelanggan';

                header('Location: ../pages/pelanggan.php');
                exit;
            } else {
                $status_akun = $tipe_akun === 'petani_mitra' ? 'pending_mitra' : 'pribadi';
                $kebun_db = $nama_kebun === '' ? null : $nama_kebun;
                $kontak_db = $kontak === '' ? null : $kontak;
                $alamat_db = $alamat_kebun === '' ? null : $alamat_kebun;

                $user_statement = mysqli_prepare(
                    $conn,
                    "INSERT INTO users (nama, username, password, role, nama_kebun, kontak, alamat_kebun, status_akun) VALUES (?, ?, ?, 'petani', ?, ?, ?, ?)"
                );
                if (!$user_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($user_statement, 'sssssss', $name, $username, $password_hash, $kebun_db, $kontak_db, $alamat_db, $status_akun);
                if (!mysqli_stmt_execute($user_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($user_statement));
                }
                $id_user = mysqli_insert_id($conn);
                mysqli_stmt_close($user_statement);

                mysqli_commit($conn);
                session_regenerate_id(true);
                $_SESSION['id_user'] = $id_user;
                $_SESSION['nama'] = $name;
                $_SESSION['role'] = 'petani';

                header('Location: ../pages/dashboard.php');
                exit;
            }
        } catch (mysqli_sql_exception $exception) {
            mysqli_rollback($conn);
            error_log('Gagal membuat akun: ' . $exception->getMessage());
            $error = (int) $exception->getCode() === 1062
                ? 'Nama pengguna sudah dipakai. Silakan pilih nama pengguna lain.'
                : 'Akun belum berhasil dibuat. Silakan coba kembali.';
        } catch (RuntimeException $exception) {
            mysqli_rollback($conn);
            error_log('Gagal membuat akun: ' . $exception->getMessage());
            $error = 'Akun belum berhasil dibuat. Silakan coba kembali.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Akun - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body class="login-page">
    <section class="login-story">
        <a class="brand login-brand" href="../index.php" aria-label="HydroLog beranda">
            <span class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" focusable="false"><path d="M19.5 4.5c-7 .2-11.8 3.8-11.8 9 0 2.5 1.7 4.3 4.1 4.3 5.1 0 7.5-6.2 7.7-13.3Z"></path><path d="m5 20 9.2-9.2"></path></svg>
            </span>
            <span class="brand-name">Hydro<span>log</span></span>
        </a>
        <div class="story-content">
            <div class="story-copy">
                <h1>Ekosistem hidroponik dari kebun ke meja Anda.</h1>
                <p>Daftar sebagai pelanggan untuk memesan sayur segar, atau bergabung sebagai petani untuk mencatat budidaya dan menjual hasil panen.</p>
            </div>
        </div>
    </section>

    <main class="login-area">
        <section class="login-card register-card">
            <img class="login-mascot" src="../assets/images/hydrolog-mascot.png" alt="" aria-hidden="true">
            <p class="login-eyebrow">PENDAFTARAN AKUN</p>
            <h2>Buat akun baru</h2>
            <p class="login-description">Pilih peran Anda di HydroLog</p>
            <?php if ($error): ?>
                <p class="login-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                
                <label for="tipe_akun">Daftar sebagai</label>
                <select id="tipe_akun" name="tipe_akun" style="width:100%; padding:12px; border-radius:10px; border:1px solid rgba(255,255,255,0.2); background:rgba(13,43,29,0.8); color:#fff; margin-bottom:14px;">
                    <option value="pelanggan" <?= $tipe_akun === 'pelanggan' ? 'selected' : ''; ?>>Pelanggan (Pembeli Hasil Panen)</option>
                    <option value="petani_pribadi" <?= $tipe_akun === 'petani_pribadi' ? 'selected' : ''; ?>>Petani Rumahan / Hobi (Catatan Pribadi)</option>
                    <option value="petani_mitra" <?= $tipe_akun === 'petani_mitra' ? 'selected' : ''; ?>>Mitra Petani Penjual (Budidaya &amp; Jualan)</option>
                </select>

                <label for="nama">Nama lengkap</label>
                <input id="nama" type="text" name="nama" autocomplete="name" maxlength="100" placeholder="Masukkan nama lengkap" value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>" required>
                
                <label for="username">Nama pengguna</label>
                <input id="username" type="text" name="username" autocomplete="username" minlength="3" maxlength="50" placeholder="Buat nama pengguna" value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>" required>

                <div id="kebunFields" style="display: <?= $tipe_akun === 'petani_mitra' ? 'block' : 'none'; ?>;">
                    <label for="nama_kebun">Nama Kebun</label>
                    <input id="nama_kebun" type="text" name="nama_kebun" maxlength="150" placeholder="Contoh: Kebun Hidroponik Segar" value="<?= htmlspecialchars($nama_kebun, ENT_QUOTES, 'UTF-8'); ?>">
                    
                    <label for="kontak">Kontak / WhatsApp</label>
                    <input id="kontak" type="text" name="kontak" maxlength="50" placeholder="Contoh: 081234567890" value="<?= htmlspecialchars($kontak, ENT_QUOTES, 'UTF-8'); ?>">
                    
                    <label for="alamat_kebun">Alamat Kebun</label>
                    <input id="alamat_kebun" type="text" name="alamat_kebun" placeholder="Alamat lokasi kebun produksi" value="<?= htmlspecialchars($alamat_kebun, ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <label for="password">Kata sandi</label>
                <input id="password" type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" placeholder="Minimal 8 karakter" required>
                
                <label for="password_confirmation">Ulangi kata sandi</label>
                <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="72" placeholder="Masukkan ulang kata sandi" required>
                
                <button type="submit" name="register">Buat akun <span aria-hidden="true">→</span></button>
            </form>
            <p class="login-signup">Sudah punya akun? <a href="login.php">Masuk</a></p>
        </section>
    </main>

    <script>
        const tipeSelect = document.getElementById('tipe_akun');
        const kebunFields = document.getElementById('kebunFields');
        tipeSelect.addEventListener('change', function () {
            kebunFields.style.display = this.value === 'petani_mitra' ? 'block' : 'none';
        });
    </script>
</body>
</html>