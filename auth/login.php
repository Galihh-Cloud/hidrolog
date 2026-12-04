<?php
session_start();
require '../config/koneksi.php';

$error = '';
if (isset($_POST['login'])){
    $username = mysqli_real_escape_string($conn, $_POST['username']);
    $password = mysqli_real_escape_string($conn, $_POST['password']);

    $query = mysqli_query($conn, "SELECT * FROM users WHERE username = '$username' AND password = '$password'");
    if (mysqli_num_rows($query) === 1){
        $users = mysqli_fetch_assoc($query);
        if (in_array($users['role'], ['admin', 'petani', 'pelanggan'], true)) {
            $_SESSION['id_user'] = $users['id_user'];
            $_SESSION['nama'] = $users['nama'];
            $_SESSION['role'] = $users['role'];

            $destination = $users['role'] === 'pelanggan' ? '../pages/pelanggan.php' : '../pages/dashboard.php';
            header("Location: " . $destination);
            exit;
        }

        $error = "Role akun tidak dikenali!";
    } else{
        $error = "Username atau password salah!";
    }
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
        <a class="brand" href="../index.php" aria-label="Hydrolog beranda">
            <span class="brand-mark" aria-hidden="true">♧</span>
            <span class="brand-name">Hydro<span>log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span>
        </a>

        <div class="story-content">
            <span class="eyebrow">Platform terpadu kebun hidroponik</span>
            <h1>Kendali penuh produksi hidroponik dari benih hingga panen.</h1>
            <p>Catat siklus tanam, pantau kestabilan pH dan PPM larutan nutrisi, serta kelola data kebun dalam satu tempat.</p>
            <div class="role-cards">
                <article class="role-card">
                    <strong>Admin Kebun</strong>
                    <p>Kelola instalasi, tanaman, batch, dan data kebun.</p>
                </article>
                <article class="role-card">
                    <strong>Petani Kebun</strong>
                    <p>Catat batch tanam dan pantau nutrisi harian.</p>
                </article>
                <article class="role-card">
                    <strong>Panen Terpantau</strong>
                    <p>Ikuti perkembangan tanaman hingga waktu panen.</p>
                </article>
            </div>
        </div>

        <footer class="login-footer">
            <span>&copy; <?= date('Y'); ?> Hydrolog Indonesia</span>
            <span>Transparansi mutu &amp; efisiensi kebun</span>
        </footer>
    </section>

    <main class="login-area">
        <section class="login-card">
            <a class="brand" href="../index.php" aria-label="Hydrolog">
                <span class="brand-mark" aria-hidden="true">♧</span>
                <span class="brand-name">Hydro<span>log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span>
            </a>
            <h2>Selamat Datang Kembali</h2>
            <p class="login-description">Masuk untuk mengelola kebun Hydrolog Anda.</p>
            <?php if ($error): ?>
                <p class="login-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <form method="POST" action="">
                <label for="username">Username</label>
                <input id="username" type="text" name="username" autocomplete="username" required>
                <label for="password">Kata sandi</label>
                <input id="password" type="password" name="password" autocomplete="current-password" required>
                <button type="submit" name="login">Masuk ke Aplikasi <span aria-hidden="true">→</span></button>
            </form>
            <aside class="login-hint">
                <strong>Akun bawaan sistem</strong>
                Admin: admin / admin123 · Petani: petani / petani123 · Pelanggan: resto_hijau / pelanggan123
            </aside>
        </section>
    </main>
</body>
</html>