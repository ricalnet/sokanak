<?php
/**
 * logout.php — Sok!Anak
 *
 * Endpoint logout. Menghancurkan sesi di server dan client, lalu
 * redirect ke landing page.
 *
 * Urutan operasi:
 *  1. Kosongkan $_SESSION (data user & CSRF di memori).
 *  2. Hapus cookie sesi di browser (jika sesi memakai cookie).
 *  3. session_destroy() — hapus sesi di server.
 *  4. Redirect ke index.php.
 *
 * Catatan: tidak ada output sebelum header() redirect; file ini tidak
 * me-render HTML.
 */

session_start();

// 1. Kosongkan seluruh data session di memori.
$_SESSION = array();

// 2. Hapus cookie session di client (jika session.use_cookies aktif).
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 3. Hancurkan session di server.
session_destroy();

// 4. Redirect ke landing page.
header("Location: index.php");
exit();