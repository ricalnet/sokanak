<?php
/**
 * change-password.php — Sok!Anak
 *
 * Ganti password untuk user yang sudah login. Dua mode:
 *  - Forced (force_password_change = true): notice wajib ganti, tidak bisa
 *    di-bypass; logo tidak link ke dashboard; footer "kembali" disembunyikan.
 *  - Voluntary: user biasa bisa ganti password kapan saja.
 *
 * Keamanan:
 *  - Session hardening (HttpOnly, Secure, SameSite=Lax).
 *  - CSRF token per form; dirotasi setelah error & sukses.
 *  - Rate limit: 5 percobaan gagal per 5 menit (berbasis sesi).
 *  - Password baru: min 8 char, wajib huruf + angka, tidak sama dengan lama.
 *  - password_verify() untuk password lama; password_hash(PASSWORD_DEFAULT)
 *    untuk password baru.
 *  - Kolom must_change_password di-set FALSE setelah sukses.
 *  - session_regenerate_id(true) setelah sukses (anti fixation).
 *  - Audit log 'change_password' (best-effort, gagal tidak fatal).
 *
 * Layout: two-column di lg. Kolom kiri form, kanan brand panel.
 */

// ===== Session hardening =====
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');

    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, '/; samesite=Lax', '', $isHttps, true);
    }
    session_start();
}

require_once 'config/database.php';
check_login();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_id     = (int) $_SESSION['user_id'];
$is_forced   = !empty($_SESSION['force_password_change']);
$error       = '';
$success     = '';
$error_field = '';  // 'old' | 'new' | 'confirm'

// ===== Proses POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])) {
        $error = "Sesi tidak valid. Silakan muat ulang halaman.";
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } else {
        // Rate limit — reset window jika > 5 menit.
        if (!isset($_SESSION['cp_attempts'])) {
            $_SESSION['cp_attempts']      = 0;
            $_SESSION['cp_window_start']  = time();
        }
        if (time() - $_SESSION['cp_window_start'] > 300) {
            $_SESSION['cp_attempts']     = 0;
            $_SESSION['cp_window_start'] = time();
        }

        if ($_SESSION['cp_attempts'] >= 5) {
            $error = "Terlalu banyak percobaan. Tunggu 5 menit lagi.";
        } else {
            $old_password = (string) ($_POST['old_password'] ?? '');
            $new_password = (string) ($_POST['new_password'] ?? '');
            $confirm      = (string) ($_POST['confirm_password'] ?? '');

            // Validasi berurutan — urutan penting agar $error_field menunjuk
            // field pertama yang gagal (dipakai untuk auto-focus).
            if ($old_password === '') {
                $error = "Password lama wajib diisi.";
                $error_field = 'old';
            } elseif ($new_password === '') {
                $error = "Password baru wajib diisi.";
                $error_field = 'new';
            } elseif ($confirm === '') {
                $error = "Konfirmasi password wajib diisi.";
                $error_field = 'confirm';
            } elseif (strlen($new_password) < 8) {
                $error = "Password baru minimal 8 karakter.";
                $error_field = 'new';
            } elseif (!preg_match('/[A-Za-z]/', $new_password) || !preg_match('/[0-9]/', $new_password)) {
                $error = "Password baru harus mengandung huruf dan angka.";
                $error_field = 'new';
            } elseif ($new_password !== $confirm) {
                $error = "Konfirmasi password tidak cocok.";
                $error_field = 'confirm';
            } elseif ($new_password === $old_password) {
                $error = "Password baru harus berbeda dari password lama.";
                $error_field = 'new';
            } else {
                // Ambil hash password lama.
                $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? AND status = 'active' LIMIT 1");
                if (!$stmt) {
                    $error = "Layanan sedang tidak tersedia. Coba lagi nanti.";
                } else {
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    $row = $res ? $res->fetch_assoc() : null;
                    $stmt->close();

                    if (!$row) {
                        $error = "Akun tidak ditemukan atau tidak aktif.";
                    } elseif (!password_verify($old_password, $row['password'])) {
                        $_SESSION['cp_attempts']++;
                        $error = "Password lama salah.";
                        $error_field = 'old';
                    } else {
                        // Update password + clear flag must_change_password.
                        $new_hash = password_hash($new_password, PASSWORD_DEFAULT);

                        $stmt = $conn->prepare(
                            "UPDATE users
                             SET password = ?, must_change_password = FALSE, updated_at = NOW()
                             WHERE id = ? AND status = 'active'"
                        );

                        if (!$stmt) {
                            $error = "Layanan sedang tidak tersedia. Coba lagi nanti.";
                        } else {
                            $stmt->bind_param("si", $new_hash, $user_id);
                            $ok = $stmt->execute();
                            $stmt->close();

                            if ($ok) {
                                // Reset rate-limit & flag forced.
                                $_SESSION['cp_attempts'] = 0;
                                unset($_SESSION['force_password_change']);

                                // Anti session-fixation + rotate CSRF.
                                session_regenerate_id(true);
                                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                                // Audit log — best effort, error tidak boleh
                                // menggagalkan proses ganti password.
                                $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
                                $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
                                try {
                                    $log = $conn->prepare(
                                        "INSERT INTO logs (user_id, action, table_name, record_id, ip_address, user_agent)
                                         VALUES (?, 'change_password', 'users', ?, ?, ?)"
                                    );
                                    if ($log) {
                                        $log->bind_param("iiss", $user_id, $user_id, $ip, $ua);
                                        $log->execute();
                                        $log->close();
                                    }
                                } catch (Throwable $e) {
                                    // sengaja diam
                                }

                                $success = "Password berhasil diubah. Silakan gunakan password baru untuk login berikutnya.";
                            } else {
                                $error = "Gagal menyimpan password baru. Coba lagi nanti.";
                            }
                        }
                    }
                }
            }
        }
    }
}

// ===== Render =====
$page_title     = "Ganti Password";
$noindex        = true;
$minimal_footer = true;
include 'includes/header.php';

// Helper border per-field untuk state error.
$border_for = function (string $field) use ($error_field): string {
    return $field === $error_field
        ? 'border-red-300 focus:border-red-500 focus:ring-red-500/10'
        : 'border-ink-200 focus:border-brand-500 focus:ring-brand-500/10';
};
?>

<div class="grid min-h-[calc(100vh-4rem)] lg:grid-cols-2">

    <!-- Kolom form -->
    <div class="flex items-center justify-center px-6 py-12 sm:px-10">
        <div class="w-full max-w-sm">

            <a href="<?php echo $is_forced ? '#' : 'dashboard.php'; ?>"
               class="inline-flex items-center gap-2.5 <?php echo $is_forced ? 'pointer-events-none' : ''; ?>"
               aria-label="Sok!Anak">
                <picture>
                    <source srcset="assets/img/logo.webp" type="image/webp">
                    <img src="assets/img/logo.png" alt="" width="32" height="32" class="h-8 w-8 rounded-md object-contain">
                </picture>
                <span class="text-base font-bold tracking-tight text-ink-900">
                    Sok<span class="text-brand-500">!</span>Anak
                </span>
            </a>

            <?php if ($is_forced): ?>
                <div class="mt-6 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                    <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
                    </svg>
                    <span>
                        Anda wajib mengganti password sebelum melanjutkan.
                        Ini langkah keamanan untuk melindungi akun Anda.
                    </span>
                </div>
            <?php endif; ?>

            <h1 class="mt-6 text-2xl font-bold tracking-tight text-ink-900">
                Ganti password
            </h1>
            <p class="mt-2 text-sm text-ink-500">
                Masukkan password lama dan password baru Anda.
            </p>

            <?php if ($error): ?>
                <div id="cp-error" role="alert"
                    class="mt-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
                    </svg>
                    <span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div role="status"
                    class="mt-6 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
                    <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>

                <div class="mt-6">
                    <a href="dashboard.php"
                       class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                        </svg>
                        Ke Dashboard
                    </a>
                </div>

            <?php else: ?>

                <form method="POST" action="" class="mt-6 space-y-5" novalidate id="cpForm" autocomplete="on">
                    <input type="hidden" name="csrf_token"
                           value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                    <!-- Password lama -->
                    <div>
                        <label for="old_password" class="block text-sm font-medium text-ink-700">Password lama</label>
                        <div class="relative mt-1.5">
                            <input type="password" id="old_password" name="old_password"
                                class="block w-full rounded-lg border bg-white px-3.5 py-2.5 pr-11 text-sm text-ink-900 placeholder-ink-400 shadow-soft transition-colors focus:outline-none focus:ring-4 <?php echo $border_for('old'); ?>"
                                placeholder="Masukkan password saat ini"
                                required aria-required="true" autocomplete="current-password"
                                <?php echo (empty($_POST) || $error_field === 'old') ? 'autofocus' : ''; ?>
                                <?php if ($error_field === 'old'): ?>aria-invalid="true" aria-describedby="cp-error"<?php endif; ?>>
                            <button type="button" data-toggle-password="old_password"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-ink-400 hover:text-ink-600 focus:outline-none focus-visible:text-brand-600"
                                aria-label="Tampilkan password lama" aria-controls="old_password">
                                <svg data-eye-show class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                <svg data-eye-hide class="hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L3 3m6.878 6.878L21 21"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Password baru -->
                    <div>
                        <label for="new_password" class="block text-sm font-medium text-ink-700">Password baru</label>
                        <div class="relative mt-1.5">
                            <input type="password" id="new_password" name="new_password"
                                class="block w-full rounded-lg border bg-white px-3.5 py-2.5 pr-11 text-sm text-ink-900 placeholder-ink-400 shadow-soft transition-colors focus:outline-none focus:ring-4 <?php echo $border_for('new'); ?>"
                                placeholder="Min. 8 karakter" required aria-required="true" minlength="8" autocomplete="new-password"
                                aria-describedby="<?php echo $error_field === 'new' ? 'cp-error new-hint' : 'new-hint'; ?>"
                                <?php if ($error_field === 'new'): ?>aria-invalid="true"<?php endif; ?>>
                            <button type="button" data-toggle-password="new_password"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-ink-400 hover:text-ink-600 focus:outline-none focus-visible:text-brand-600"
                                aria-label="Tampilkan password baru" aria-controls="new_password">
                                <svg data-eye-show class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                <svg data-eye-hide class="hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L3 3m6.878 6.878L21 21"/>
                                </svg>
                            </button>
                        </div>
                        <p id="new-hint" class="mt-1.5 text-xs text-ink-500">
                            Minimal 8 karakter, mengandung huruf dan angka. Tidak boleh sama dengan password lama.
                        </p>
                    </div>

                    <!-- Konfirmasi -->
                    <div>
                        <label for="confirm_password" class="block text-sm font-medium text-ink-700">Konfirmasi password baru</label>
                        <div class="relative mt-1.5">
                            <input type="password" id="confirm_password" name="confirm_password"
                                class="block w-full rounded-lg border bg-white px-3.5 py-2.5 pr-11 text-sm text-ink-900 placeholder-ink-400 shadow-soft transition-colors focus:outline-none focus:ring-4 <?php echo $border_for('confirm'); ?>"
                                placeholder="Ulangi password baru"
                                required aria-required="true" autocomplete="new-password"
                                <?php if ($error_field === 'confirm'): ?>aria-invalid="true" aria-describedby="cp-error"<?php endif; ?>>
                            <button type="button" data-toggle-password="confirm_password"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-ink-400 hover:text-ink-600 focus:outline-none focus-visible:text-brand-600"
                                aria-label="Tampilkan konfirmasi password" aria-controls="confirm_password">
                                <svg data-eye-show class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                <svg data-eye-hide class="hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L3 3m6.878 6.878L21 21"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit" id="submitBtn"
                        class="flex w-full items-center justify-center gap-2 rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:cursor-not-allowed disabled:opacity-75">
                        <svg id="submitIcon" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                        </svg>
                        <span id="submitText">Simpan password baru</span>
                    </button>
                </form>

                <?php if (!$is_forced): ?>
                    <div class="mt-6 border-t border-ink-100 pt-6 text-sm text-ink-500">
                        <a href="dashboard.php" class="inline-flex items-center gap-1.5 font-medium text-ink-600 hover:text-ink-900">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                            </svg>
                            Kembali ke dashboard
                        </a>
                    </div>
                <?php endif; ?>

            <?php endif; ?>

            <p class="mt-8 text-xs leading-relaxed text-ink-500">
                Gunakan password yang kuat dan unik. Jangan bagikan password Anda kepada siapa pun.
            </p>

        </div>
    </div>

    <!-- Panel brand (desktop) -->
    <div class="relative hidden overflow-hidden bg-ink-900 lg:block">
        <div class="relative flex h-full flex-col justify-between p-12">

            <p class="text-xs font-semibold uppercase tracking-wider text-white/60">
                Keamanan akun
            </p>

            <div>
                <p class="text-3xl font-bold leading-snug text-white">
                    Password yang kuat,<br>akun yang lebih aman.
                </p>
                <p class="mt-4 max-w-md text-sm leading-relaxed text-white/70">
                    Password yang baik melindungi data kesehatan anak dan riwayat pengukuran
                    yang Anda kelola. Gunakan kombinasi huruf, angka, dan karakter khusus.
                </p>

                <ul class="mt-8 space-y-3 text-sm text-white/80">
                    <li class="flex items-center gap-3">
                        <svg class="h-4 w-4 shrink-0 text-white/60" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                        </svg>
                        Minimal 8 karakter
                    </li>
                    <li class="flex items-center gap-3">
                        <svg class="h-4 w-4 shrink-0 text-white/60" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                        </svg>
                        Mengandung huruf dan angka
                    </li>
                    <li class="flex items-center gap-3">
                        <svg class="h-4 w-4 shrink-0 text-white/60" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                        </svg>
                        Tidak sama dengan password lama
                    </li>
                </ul>
            </div>

            <div>
                <p class="text-xs uppercase tracking-wider text-white/60">Didukung oleh</p>
                <div class="mt-2 flex items-center gap-4">
                    <span class="text-xs font-bold uppercase tracking-wider text-white/70">Innovillage</span>
                    <span class="text-xs font-bold uppercase tracking-wider text-white/70">Telkom University</span>
                </div>
            </div>

        </div>
    </div>

</div>

<script>
    (function () {
        'use strict';

        // Show/hide password untuk semua field — target via data-toggle-password.
        document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var targetId = btn.getAttribute('data-toggle-password');
                var input = document.getElementById(targetId);
                if (!input) return;

                var isHidden = input.type === 'password';
                input.type = isHidden ? 'text' : 'password';

                btn.setAttribute('aria-label', isHidden ? 'Sembunyikan password' : 'Tampilkan password');

                var eyeShow = btn.querySelector('[data-eye-show]');
                var eyeHide = btn.querySelector('[data-eye-hide]');
                if (eyeShow) eyeShow.classList.toggle('hidden', isHidden);
                if (eyeHide) eyeHide.classList.toggle('hidden', !isHidden);
            });
        });

        // Saat submit: disable tombol & tampilkan spinner (delay 300ms
        // agar tidak "flicker" jika submit ternyata instan).
        var form = document.getElementById('cpForm');
        if (form) {
            form.addEventListener('submit', function () {
                var btn  = document.getElementById('submitBtn');
                var text = document.getElementById('submitText');
                if (!btn || btn.disabled) return;

                btn.disabled = true;

                var spinTimer = setTimeout(function () {
                    if (text) text.textContent = 'Menyimpan…';
                    var icon = document.getElementById('submitIcon');
                    if (icon) {
                        icon.outerHTML = '<svg id="submitIcon" class="h-4 w-4 animate-spin motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>';
                    }
                }, 300);

                window.addEventListener('pagehide', function () { clearTimeout(spinTimer); });
            });
        }

        // Auto-focus field error pertama (a11y).
        var errorBox = document.getElementById('cp-error');
        if (errorBox) {
            var fieldMap = {
                'old': 'old_password',
                'new': 'new_password',
                'confirm': 'confirm_password'
            };
            var targetId = fieldMap[<?php echo json_encode($error_field); ?>] || null;
            var target = targetId ? document.getElementById(targetId) : null;

            errorBox.scrollIntoView({
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                block: 'center'
            });
            if (target) target.focus({ preventScroll: true });
        }
    })();
</script>

<?php include 'includes/footer.php'; ?>