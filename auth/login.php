<?php
session_start();
require '../config/koneksi.php';

$error = '';
if (isset($_POST['login'])) {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $statement = mysqli_prepare($conn, 'SELECT id_user, nama, password, role FROM users WHERE username = ? LIMIT 1');
    if (!$statement) {
        die('Gagal menyiapkan proses masuk: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
    }

    mysqli_stmt_bind_param($statement, 's', $username);
    if (!mysqli_stmt_execute($statement)) {
        die('Gagal memeriksa akun: ' . htmlspecialchars(mysqli_stmt_error($statement), ENT_QUOTES, 'UTF-8'));
    }
    $result = mysqli_stmt_get_result($statement);
    $user = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($statement);

    $stored_password = $user ? (string) $user['password'] : '';
    $password_info = $user ? password_get_info($stored_password) : ['algo' => null];
    $password_valid = $user && (
        $password_info['algo'] !== null
            ? password_verify($password, $stored_password)
            : hash_equals($stored_password, $password)
    );

    if ($password_valid && in_array($user['role'], ['admin', 'petani', 'pelanggan'], true)) {
        session_regenerate_id(true);
        $_SESSION['id_user'] = $user['id_user'];
        $_SESSION['nama'] = $user['nama'];
        $_SESSION['role'] = $user['role'];

        $destination = $user['role'] === 'pelanggan' ? '../pages/pelanggan.php' : '../pages/dashboard.php';
        header('Location: ' . $destination);
        exit;
    }

    $error = 'Username atau kata sandi salah.';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body class="login-page">
    <section class="login-story">
        <a class="brand login-brand" href="../index.php" aria-label="Hydrolog beranda">
            <span class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" focusable="false"><path d="M19.5 4.5c-7 .2-11.8 3.8-11.8 9 0 2.5 1.7 4.3 4.1 4.3 5.1 0 7.5-6.2 7.7-13.3Z"></path><path d="m5 20 9.2-9.2"></path></svg>
            </span>
            <span class="brand-name">Hydro<span>log</span></span>
        </a>
        <div class="story-content">
            <div class="story-copy">
                <h1>Budidaya Hidroponik,<br>Terpantau Presisi.</h1>
                <p>Kelola batch tanam, pantau pH dan PPM larutan nutrisi, kendalikan stok bahan, hingga lacak pengiriman panen dalam satu portal terpadu.</p>
            </div>
            <div class="login-features">
                <article class="login-feature">
                    <span class="login-feature-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false"><path d="M12 3.5S5.5 11 5.5 15.5a6.5 6.5 0 0 0 13 0C18.5 11 12 3.5 12 3.5Z"></path></svg>
                    </span>
                    <span><strong>Pantau Nutrisi</strong><small>pH, PPM &amp; suhu air</small></span>
                </article>
                <article class="login-feature">
                    <span class="login-feature-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false"><path d="M19.5 4.5c-7 .2-11.8 3.8-11.8 9 0 2.5 1.7 4.3 4.1 4.3 5.1 0 7.5-6.2 7.7-13.3Z"></path><path d="m5 20 9.2-9.2"></path></svg>
                    </span>
                    <span><strong>Traceability Batch</strong><small>Semai hingga panen</small></span>
                </article>
                <article class="login-feature">
                    <span class="login-feature-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false"><path d="M3 6h11v11H3zM14 10h4l3 3v4h-7z"></path><circle cx="7.5" cy="18" r="1.5"></circle><circle cx="17.5" cy="18" r="1.5"></circle></svg>
                    </span>
                    <span><strong>Distribusi Panen</strong><small>Lacak pesanan aktif</small></span>
                </article>
            </div>
        </div>
    </section>

    <main class="login-area">
        <section class="login-card">
            <img class="login-mascot" src="../assets/images/hydrolog-mascot.png" alt="" aria-hidden="true">
            <h2>Selamat datang kembali!</h2>
            <p class="login-description">Masuk ke akun HydroLog Anda</p>
            <?php if ($error): ?>
                <p class="login-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <form method="POST" action="">
                <label for="username">Nama pengguna</label>
                <span class="login-input-wrap">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="8" r="3.5"></circle><path d="M5 20v-1.5a7 7 0 0 1 14 0V20Z"></path></svg>
                    <input id="username" type="text" name="username" autocomplete="username" placeholder="Masukkan nama pengguna" required>
                </span>
                <label for="password">Kata sandi</label>
                <span class="login-input-wrap">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="5" y="10" width="14" height="11" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3"></path></svg>
                    <input id="password" type="password" name="password" autocomplete="current-password" placeholder="Masukkan kata sandi" required>
                </span>
                <button type="submit" name="login">Masuk <span aria-hidden="true">→</span></button>
            </form>
            <p class="login-signup">Belum punya akun? <a href="register.php">Buat akun baru</a></p>
            <aside class="login-hint">
                <strong>Akun demo</strong>
                <span><b>Admin:</b> admin / admin123</span>
                <span><b>Petani:</b> petani / petani123</span>
                <span><b>Pelanggan:</b> pelanggan / pelanggan123</span>
            </aside>
        </section>
    </main>
</body>
</html>