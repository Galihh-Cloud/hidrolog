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
        $_SESSION['id_user'] = $users['id_user'];
        $_SESSION['nama'] = $users['nama'];
        $_SESSION['role'] = $users['role'];

        header("Location: ../pages/dashboard.php");
        exit;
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
    <title>Login - HydroLog</title>
</head>
<body>
    <h2>Login HydroLog</h2>
    <?php if ($error): ?>
        <p style="color: red;"><?=  $error; ?></p>
    <?php endif;?>
    <form method="POST" action="">
        <label>Username:</label><br>
        <input type="text" name="username" required><br><br>
        <label>Password:</label><br>
        <input type="password" name="password" required><br><br>
        <button type="submit" name="login">Masuk</button>
    </form>
</body>
</html>