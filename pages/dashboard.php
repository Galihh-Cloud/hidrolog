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
    <title>Dashboard - HydroLog</title>
</head>
<body>
    <h1>Selamat Datang, <?=  $_SESSION['nama']; ?> (<?=  $_SESSION['role']; ?>)</h1>
    <nav>
        <a href="dashboard.php">Dashboard</a> |
        <a href="tanaman.php">Data Tanaman</a> |
        <a href="instalasi.php">Instalasi</a> |
        <a href="batch.php">Batch Tanam</a> |
        <a href="monitoring.php">Monitoring</a> |
        <a href="../auth/logout.php">Logout</a>
    </nav>
    <hr>
    <p> Silahkan pilih menu di atas untuk mengelola data hidroponik.</p>
</body>
</html>