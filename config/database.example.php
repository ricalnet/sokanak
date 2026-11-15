<?php
/**
 * config/database.php — Sok!Anak
 *
 * Bootstrap aplikasi: session guard, koneksi database, timezone, dan
 * konfigurasi wilayah pilot. Juga menyediakan helper autentikasi
 * (check_login, is_kader, is_admin) yang dipakai di hampir semua halaman.
 *
 * Prinsip:
 *  - Session hanya di-start jika belum aktif (caller boleh start duluan,
 *    mis. login/signup/change-password yang butuh session_set_cookie_params
 *    sebelum session_start).
 *  - Kredensial DB dibaca dari environment variable; fallback default
 *    hanya untuk pilot/dev — JANGAN pakai default di production.
 *  - Error koneksi tidak membocorkan info infrastruktur ke user; detail
 *    masuk ke error_log.
 *  - Tidak ada closing `?>` (hindari whitespace yang merusak header()).
 */

// ===== Session — hanya start jika belum aktif =====
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ===== Kredensial DB (override via env untuk production) =====
$host     = getenv('SOKANAK_DB_HOST');
$username = getenv('SOKANAK_DB_USER');
$password = getenv('SOKANAK_DB_PASS');
$database = getenv('SOKANAK_DB_NAME');

// Fallback default — hanya untuk pilot/dev.
if ($host     === false) $host     = 'localhost';
if ($username === false) $username = 'admin';
if ($password === false) $password = 'changeme';
if ($database === false) $database = 'posyandu_db';

// Peringatan (non-blocker): kredensial default masih dipakai.
if ($password === 'changeme') {
    error_log("[SokAnak] WARNING: Default DB password in use. Set SOKANAK_DB_PASS for production.");
}

$conn = @mysqli_connect($host, $username, $password, $database);

if (!$conn) {
    // Detail error masuk ke log server, bukan ke user.
    error_log("[SokAnak] DB connection failed: " . mysqli_connect_error());
    error_log("[SokAnak] HINT: Set SOKANAK_DB_HOST/USER/PASS/NAME environment variables.");
    die("Layanan sedang tidak tersedia. Silakan hubungi administrator.");
}

// Charset eksplisit agar encoding konsisten untuk teks Indonesia.
mysqli_set_charset($conn, 'utf8mb4');

date_default_timezone_set('Asia/Jakarta');

// ===== Konfigurasi wilayah (pilot) =====
// Untuk scale multi-wilayah, pindahkan ke tabel DB atau config terpisah.
$kecamatan_list = ['Pacet', 'Lainnya'];
$desa_list = [
    'Pacet'   => ['Sukarame', 'Cikawao', 'Cikitu'],
    'Lainnya' => ['Lainnya']
];
$rw_list = ['001', '002', '003', '004', '005', '006', '007', '008', '009', '010', 'Lainnya'];

/**
 * Sanitasi input — LEGACY helper. JANGAN dipakai untuk kode baru.
 *
 * Memakai htmlspecialchars SEBELUM disimpan → dapat menyebabkan
 * double-encoding jika output juga memanggil htmlspecialchars.
 *
 * File baru (login, signup, change-password, dashboard, status_gizi,
 * who_lms) TIDAK memakai fungsi ini — semuanya prepared statement.
 *
 * Fungsi ini dipertahankan hanya untuk kompatibilitas file legacy:
 * anak-form.php, anak.php, input-pengukuran.php, edit-pengukuran.php,
 * laporan-bulanan.php, settings.php, delete-pengukuran.php.
 *
 * Untuk kode baru: gunakan prepared statement (mysqli_prepare + bind_param).
 */
function clean_input($data, $conn)
{
    return mysqli_real_escape_string($conn, htmlspecialchars(strip_tags(trim((string) $data))));
}

/**
 * Pastikan user sudah login. Redirect ke login.php jika belum.
 *
 * Jika `force_password_change` = true → hanya boleh akses
 * change-password.php atau logout.php. Halaman lain di-redirect ke
 * change-password.php.
 */
function check_login()
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }

    if (!empty($_SESSION['force_password_change'])) {
        $current_page = basename($_SERVER['PHP_SELF'] ?? '');
        $allowed_pages = ['change-password.php', 'logout.php'];

        if (!in_array($current_page, $allowed_pages, true)) {
            header("Location: change-password.php");
            exit();
        }
    }
}

/** Role check: true jika user login sebagai kader. */
function is_kader()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'kader';
}

/** Role check: true jika user login sebagai admin. */
function is_admin()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}