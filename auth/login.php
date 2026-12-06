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
        <div class="story-content">
            <div class="story-copy">
                <span class="eyebrow">Platform hidroponik</span>
                <h1>Kelola hidroponik dalam satu tempat.</h1>
                <p>Pantau nutrisi, kelola produk, dan ikuti pesanan langsung dari dashboard Hidrolog.</p>
            </div>
            <div class="login-illustration" aria-hidden="true">
                <div class="diagram-grid">
                    <span class="diagram-dot diagram-dot-start"></span>
                    <span class="diagram-dot diagram-dot-end"></span>
                    <span class="diagram-connector"></span>
                    <span class="diagram-node diagram-water">
                        <svg viewBox="0 0 24 24" focusable="false"><path d="M12 3.5S5.5 11 5.5 15.5a6.5 6.5 0 0 0 13 0C18.5 11 12 3.5 12 3.5Z"></path></svg>
                    </span>
                    <span class="diagram-node diagram-plant">
                        <svg viewBox="0 0 64 64" focusable="false"><path d="M32 52V30M32 33C18 33 12 25 12 14c12 0 20 6 20 19ZM32 27c0-12 7-19 20-19 0 12-7 19-20 19Z"></path></svg>
                    </span>
                    <span class="diagram-node diagram-health">
                        <svg viewBox="0 0 24 24" focusable="false"><path d="M3 12h5l3-6 4 12 3-6h3"></path></svg>
                    </span>
                </div>
            </div>
        </div>

        <footer class="login-footer">
            <strong>HIDROLOG</strong>
            <span>Ruang kerja hidroponik</span>
        </footer>
    </section>

    <main class="login-area">
        <section class="login-card">
            <a class="brand" href="../index.php" aria-label="Hydrolog">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false"><path d="M19.5 4.5c-7 .2-11.8 3.8-11.8 9 0 2.5 1.7 4.3 4.1 4.3 5.1 0 7.5-6.2 7.7-13.3Z"></path><path d="m5 20 9.2-9.2"></path></svg>
                </span>
                <span class="brand-name">Hidrolog</span>
            </a>
            <h2>Masuk ke Hidrolog</h2>
            <p class="login-description">Gunakan akunmu untuk membuka dashboard.</p>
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
            <details class="login-hint">
                <summary>Akun demo</summary>
                <div>
                    <strong>Akun bawaan sistem</strong>
                    Admin: admin / admin123 · Petani: petani / petani123 · Pelanggan: pelanggan / pelanggan123
                </div>
            </details>
        </section>
    </main>
</body>
</html>