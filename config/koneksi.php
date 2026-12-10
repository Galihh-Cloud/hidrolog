<?php
date_default_timezone_set('Asia/Jakarta');

$host = "localhost";
$user = "root";
$pass = "";
$db   = "hydrolog";

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");
mysqli_query($conn, "SET time_zone = '+07:00'");

// Konfigurasi Monetisasi & Paket Freemium HydroLog
define('BIAYA_ADMIN_PER_TRANSAKSI', 2000); // Rp 2.000 biaya layanan/admin platform
define('PERSEN_KOMISI_PLATFORM', 0.05);    // 5% komisi dari omzet petani
define('HARGA_PAKET_PRO_BULANAN', 49000);  // Rp 49.000 / bulan untuk Petani Pro
define('BATAS_INSTALASI_GRATIS', 5);       // Maksimal 5 instalasi untuk Petani Gratis
?>