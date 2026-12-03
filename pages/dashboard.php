<?php
session_start();
if (!isset($_SESSION['id_user'])){
    header("Location: ../auth/login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ringkasan - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css">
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
            <a href="dashboard.php" aria-current="page">Ringkasan</a>
            <a href="batch.php">Batch Tanam</a>
            <a href="monitoring.php">Monitoring Nutrisi</a>
            <a href="tanaman.php">Data Tanaman</a>
            <a href="instalasi.php">Instalasi Kebun</a>
        </nav>
    </header>
    <main class="page-content">
        <div class="dashboard-intro">
            <span class="eyebrow">Ruang kerja kebun</span>
            <h1>Selamat datang, <?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?></h1>
            <p>Kelola produksi hidroponik dan pantau kondisi tanaman dari satu tempat.</p>
        </div>
        <section class="dashboard-grid" aria-label="Modul kebun">
            <article class="dashboard-card">
                <span class="card-icon" aria-hidden="true">▦</span>
                <h2>Batch Tanam</h2>
                <p>Buat siklus tanam baru, tentukan instalasi, dan pantau estimasi panen.</p>
                <a href="batch.php">Kelola batch <span aria-hidden="true">→</span></a>
            </article>
            <article class="dashboard-card">
                <span class="card-icon" aria-hidden="true">⌁</span>
                <h2>Monitoring Nutrisi</h2>
                <p>Catat pH, PPM, dan suhu air untuk menjaga kondisi tanaman tetap ideal.</p>
                <a href="monitoring.php">Catat kondisi <span aria-hidden="true">→</span></a>
            </article>
            <article class="dashboard-card">
                <span class="card-icon" aria-hidden="true">✿</span>
                <h2>Data Tanaman</h2>
                <p>Atur jenis tanaman dan parameter pH, PPM, serta umur panen.</p>
                <a href="tanaman.php">Lihat tanaman <span aria-hidden="true">→</span></a>
            </article>
            <article class="dashboard-card">
                <span class="card-icon" aria-hidden="true">⌂</span>
                <h2>Instalasi Kebun</h2>
                <p>Kelola lokasi, kapasitas lubang, dan sistem hidroponik.</p>
                <a href="instalasi.php">Kelola instalasi <span aria-hidden="true">→</span></a>
            </article>
        </section>
    </main>
</body>
</html>