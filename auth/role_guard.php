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
