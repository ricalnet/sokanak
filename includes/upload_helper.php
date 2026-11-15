<?php
/**
 * includes/upload_helper.php — Sok!Anak
 *
 * Helper validasi & pengelolaan path file upload dengan aman (path-traversal
 * defense). Path di DB (kolom `foto_pengukuran`) diperlakukan sebagai
 * UNTRUSTED INPUT — harus divalidasi sebelum dipakai untuk render <img>,
 * cek file_exists, atau unlink().
 *
 * Ancaman yang dimitigasi:
 *  - Path traversal via `..` atau absolute path (`/etc/passwd`).
 *  - Symlink escape dari direktori uploads.
 *  - Null-byte truncation (PHP stream).
 *  - Windows-style separator & drive letter.
 *  - URL scheme (http:, file:, javascript:, data:).
 *
 * Pola pemakaian:
 *
 *   1. Render gambar:
 *        $src = safe_upload_path($row['foto_pengukuran'] ?? '');
 *        if ($src !== null && safe_upload_exists($src)) {
 *            echo '<img src="' . htmlspecialchars($src) . '" alt="">';
 *        }
 *
 *   2. Cek keberadaan file:
 *        if (safe_upload_exists($row['foto_pengukuran'] ?? '')) { ... }
 *
 *   3. Hapus file (setelah DB commit):
 *        if (!empty($row['foto_pengukuran'])) {
 *            safe_upload_unlink($row['foto_pengukuran']);
 *        }
 *
 * Prinsip file ini:
 *  - Fail-closed: semua fungsi mengembalikan null/false jika ada keraguan.
 *  - Standalone: tidak butuh config/database.php, tidak start session.
 *  - Tidak ada die()/exit() — caller yang menentukan respons.
 */

// ============================================================
// Konstanta (bisa di-override sebelum include)
// ============================================================

/**
 * Base directory project. Path upload di DB relatif terhadap ini.
 * Default: satu level di atas folder `includes/` (root project).
 */
if (!defined('SOK_UPLOAD_BASE')) {
    define('SOK_UPLOAD_BASE', dirname(__DIR__));
}

/**
 * Prefix path yang diizinkan (relatif terhadap SOK_UPLOAD_BASE).
 * Tambah entry di sini jika ada folder upload baru.
 */
if (!defined('SOK_UPLOAD_ALLOWED_PREFIXES')) {
    define('SOK_UPLOAD_ALLOWED_PREFIXES', ['uploads/anak/', 'uploads/pengukuran/']);
}

// ============================================================
// Fungsi
// ============================================================

/**
 * Validasi path upload relatif terhadap DB (string-only, tanpa akses FS).
 *
 * Fail-closed: mengembalikan null jika SALAH SATU aturan gagal.
 *
 * Aturan validasi:
 *  - String non-empty, tidak ada null byte, tidak ada karakter kontrol.
 *  - Tidak ada backslash (`\`) — cegah traversal Windows-style.
 *  - Tidak ada `..` — cegah traversal.
 *  - Tidak ada `//` — cegah protocol-relative URL / anomali path.
 *  - Bukan absolute (`/...`), bukan drive letter (`C:`), bukan URL scheme.
 *  - Harus diawali salah satu SOK_UPLOAD_ALLOWED_PREFIXES.
 *
 * @param mixed $path Nilai mentah dari DB (bisa string, null, array)
 * @return string|null Path asli jika valid, null jika tidak
 *
 * @example
 *   safe_upload_path('uploads/anak/abc.jpg')         → 'uploads/anak/abc.jpg'
 *   safe_upload_path('uploads/pengukuran/xyz.webp')  → 'uploads/pengukuran/xyz.webp'
 *   safe_upload_path('../etc/passwd')                → null (prefix fail)
 *   safe_upload_path('uploads/anak/../../etc/pw')    → null ('..')
 *   safe_upload_path('/etc/passwd')                  → null (absolute)
 *   safe_upload_path('C:\Windows\win.ini')           → null (backslash)
 *   safe_upload_path('http://evil.com/x.jpg')        → null (URL scheme)
 *   safe_upload_path("uploads/anak/\0evil")          → null (null byte)
 *   safe_upload_path('')                             → null (empty)
 *   safe_upload_path(null)                           → null (not string)
 *   safe_upload_path(['x'])                          → null (not string)
 */
function safe_upload_path($path): ?string
{
    if (!is_string($path) || $path === '') {
        return null;
    }

    // Null byte — PHP stream truncation attack.
    if (strpos($path, "\0") !== false) {
        return null;
    }

    // Karakter kontrol — tidak valid di filename.
    if (preg_match('/[\x00-\x1F\x7F]/', $path)) {
        return null;
    }

    if (strpos($path, '\\') !== false) {
        return null;
    }

    if (strpos($path, '..') !== false) {
        return null;
    }

    if (strpos($path, '//') !== false) {
        return null;
    }

    if (strpos($path, '/') === 0) {
        return null;
    }

    // Windows drive letter (C:, D:, ...).
    if (preg_match('#^[a-zA-Z]:#', $path)) {
        return null;
    }

    // URL scheme (http:, https:, file:, javascript:, data:, ftp:, ...).
    if (preg_match('#^[a-zA-Z][a-zA-Z0-9+.\-]*:#', $path)) {
        return null;
    }

    $allowed = false;
    foreach (SOK_UPLOAD_ALLOWED_PREFIXES as $prefix) {
        if (strpos($path, $prefix) === 0) {
            $allowed = true;
            break;
        }
    }
    if (!$allowed) {
        return null;
    }

    return $path;
}

/**
 * Konversi path relatif menjadi path absolut di filesystem, hanya jika
 * lolos safe_upload_path() DAN tetap berada di dalam SOK_UPLOAD_BASE.
 *
 * Defense tambahan terhadap symlink escape:
 *  - Jika file sudah ada, verifikasi realpath(file) di dalam base.
 *  - Jika belum ada, verifikasi realpath(parent) di dalam base.
 *  - Jika parent belum dibuat, fallback aman karena string sudah tervalidasi.
 *
 * @param mixed $path
 * @return string|null Absolute path (belum tentu ada) atau null jika tidak valid
 */
function safe_upload_abs_path($path): ?string
{
    $rel = safe_upload_path($path);
    if ($rel === null) {
        return null;
    }

    $base = rtrim(SOK_UPLOAD_BASE, '/');
    $abs  = $base . '/' . $rel;

    // Cek realpath pada file itu sendiri (jika ada) atau parent dir.
    $check_path = is_file($abs) ? $abs : dirname($abs);
    $real       = @realpath($check_path);

    if ($real === false) {
        // Parent dir belum dibuat — aman, string sudah tervalidasi.
        return $abs;
    }

    $base_real = @realpath($base);
    if ($base_real === false) {
        // Base dir tidak ada — fail closed (salah konfigurasi).
        return null;
    }

    // $real harus di dalam (atau sama dengan) $base_real.
    $base_real = rtrim($base_real, '/');
    if ($real !== $base_real && strpos($real, $base_real . '/') !== 0) {
        return null;
    }

    return $abs;
}

/**
 * Cek apakah file upload valid DAN ada di disk.
 *
 * Memakai is_file() (bukan file_exists()) agar direktori tidak lolos.
 * Path tidak valid otomatis return false via safe_upload_abs_path().
 *
 * @param mixed $path
 * @return bool
 */
function safe_upload_exists($path): bool
{
    $abs = safe_upload_abs_path($path);
    if ($abs === null) {
        return false;
    }
    return is_file($abs);
}

/**
 * Hapus file upload dengan aman.
 *
 * Return false (tanpa throw) jika path invalid, file tidak ada, atau unlink
 * gagal. Aman dipanggil dengan input apa pun.
 *
 * @param mixed $path
 * @return bool
 */
function safe_upload_unlink($path): bool
{
    $abs = safe_upload_abs_path($path);
    if ($abs === null) {
        return false;
    }
    if (!is_file($abs)) {
        return false;
    }
    return @unlink($abs);
}

/**
 * Sanitasi nama file yang berasal dari user.
 *
 * Catatan: aplikasi saat ini memakai bin2hex(random_bytes(16)) untuk nama
 * file, sehingga fungsi ini adalah utility (belum dipakai). Disimpan untuk
 * keperluan rename file legacy atau fitur "custom filename" di masa depan.
 *
 * Output: hanya alfanumerik, '-', '_', '.'; tanpa leading dot; max 200 char.
 *
 * @param string $filename
 * @return string
 */
function safe_upload_filename(string $filename): string
{
    $filename = basename($filename);
    $filename = preg_replace('/[^a-zA-Z0-9._\-]/', '_', $filename);
    $filename = ltrim($filename, '.');
    if (strlen($filename) > 200) {
        $filename = substr($filename, 0, 200);
    }
    return $filename === '' ? 'file' : $filename;
}