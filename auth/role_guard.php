<?php
function require_roles(array $allowed_roles, string $login_url, string $fallback_url): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!isset($_SESSION['id_user'], $_SESSION['role'])) {
        header("Location: " . $login_url);
        exit;
    }

    if (!in_array($_SESSION['role'], $allowed_roles, true)) {
        header("Location: " . $fallback_url);
        exit;
    }
}

function render_app_navigation(string $current_page): void
{
    $navigation_by_role = [
        'admin' => [
            'dashboard.php' => 'Ringkasan',
            'pelanggan_admin.php' => 'Data Pelanggan',
            'petani_admin.php' => 'Data Petani',
            'pesanan.php' => 'Pesanan & Komplain',
            'tanaman.php' => 'Data Tanaman',
            'sistem.php' => 'Sistem Hidroponik',
            'bahan.php' => 'Inventaris Bahan',
            'pemakaian.php' => 'Pemakaian Bahan',
        ],
        'petani' => [
            'dashboard.php' => 'Ringkasan',
            'profil_petani.php' => 'Profil Petani',
            'batch.php' => 'Batch Tanam',
            'panen.php' => 'Panen',
            'pesanan.php' => 'Pesanan & Komplain',
            'monitoring.php' => 'Monitoring Nutrisi',
            'bahan.php' => 'Inventaris Bahan',
            'pemakaian.php' => 'Pemakaian Bahan',
            'hama.php' => 'Hama & Penyakit',
            'tanaman.php' => 'Data Tanaman',
            'sistem.php' => 'Sistem Hidroponik',
            'instalasi.php' => 'Instalasi Kebun',
        ],
    ];
    $role = $_SESSION['role'] ?? '';
    if (!isset($navigation_by_role[$role])) {
        throw new LogicException('Role tidak memiliki menu navigasi.');
    }

    echo '<nav class="app-nav" aria-label="Navigasi utama" data-role="'
        . htmlspecialchars($role, ENT_QUOTES, 'UTF-8')
        . '">';
    foreach ($navigation_by_role[$role] as $page => $label) {
        $current = $page === $current_page ? ' aria-current="page"' : '';
        echo '<a href="' . htmlspecialchars($page, ENT_QUOTES, 'UTF-8') . '"' . $current . '>'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
            . '</a>';
    }
    echo '</nav>';
}