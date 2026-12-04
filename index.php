<?php
session_start();

if (isset($_SESSION['id_user'], $_SESSION['role'])) {
    if ($_SESSION['role'] === 'pelanggan') {
        header("Location: pages/pelanggan.php");
        exit;
    }

    if (in_array($_SESSION['role'], ['admin', 'petani'], true)) {
        header("Location: pages/dashboard.php");
        exit;
    }
}

header("Location: auth/login.php");
exit;
?>