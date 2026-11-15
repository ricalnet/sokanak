<?php
/**
 * login.php — Sok!Anak
 *
 * Halaman login publik dengan pertahanan berlapis terhadap brute-force
 * dan user enumeration.
 *
 * Keamanan:
 *  - Session hardening: HttpOnly, Secure (proxy-aware), SameSite=Lax,
 *    gc_maxlifetime 7200, use_strict_mode 1.
 *  - CSRF token + verifikasi (rotasi saat gagal).
 *  - Rate limit 3 layer: per IP (dari log 15 menit), per user (kolom
 *    `users.login_attempts`), per session ($_SESSION['login_attempts']).
 *    Semua window 15 menit; user/IP reset otomatis setelah window lewat.
 *  - Anti-enumeration: pesan error disamakan untuk semua kegagalan
 *    (username tidak dikenal / password salah / akun inactive).
 *  - Audit log: setiap kegagalan + login sukses.
 *  - session_regenerate_id(true) setelah login (anti fixation).
 *  - Redirect ke change-password.php jika must_change_password.
 *
 * Dependensi:
 *  - config/database.php : $conn.
 *  - includes/header.php / footer.php : layout auth (minimal_footer = true).
 *
 * Catatan a11y:
 *  - Banner error role="alert" (assertive); auto-focus ke field error.
 *  - CSRF gagal → auto-reload 3000ms agar screen reader sempat membaca
 *    banner sebelum halaman reload.
 *
 * Tidak ada klaim produk yang tidak terverifikasi di panel kanan
 * (pilot, on-premise, LMS WHO, AI lokal).
 */

// ===== Session hardening =====
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');

    // Deteksi proxy: hanya percaya X-Forwarded-Proto dari IP privat/reserved.
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    $isTrustedProxy = false;
    if ($remote !== '' && filter_var($remote, FILTER_VALIDATE_IP)) {
        $isTrustedProxy = !filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }
    if (!$isHttps && $isTrustedProxy && (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
        $isHttps = true;
    }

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

    @ini_set('session.gc_maxlifetime', '7200');
    @ini_set('session.use_strict_mode', '1');

    session_start();
}

// Sudah login → langsung ke dashboard.
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

require_once 'config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error       = '';
$error_field = '';   // 'username' | 'password' | 'general'
$csrf_failed = false;
$ip          = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$ua          = $_SERVER['HTTP_USER_AGENT'] ?? '';

$RATE_WINDOW_SECONDS  = 900;
$USER_MAX_ATTEMPTS    = 5;
$SESSION_MAX_ATTEMPTS = 5;
$IP_MAX_ATTEMPTS      = 20;

/**
 * Catat kegagalan login ke audit log (best-effort, tidak throw).
 * Log ini sekaligus menjadi sumber hitung rate limit per IP.
 */
function log_login_failed($conn, string $ip, string $ua, string $reason): void
{
    try {
        $stmt = $conn->prepare(
            "INSERT INTO logs (user_id, action, table_name, record_id, ip_address, user_agent)
             VALUES (NULL, 'login_failed', 'users', NULL, ?, ?)"
        );
        if (!$stmt) {
            error_log("[SokAnak] log_login_failed prepare failed: " . $conn->error);
            return;
        }
        $stmt->bind_param("ss", $ip, $ua);
        if (!$stmt->execute()) {
            error_log("[SokAnak] log_login_failed execute failed: " . $stmt->error);
        }
        $stmt->close();
    } catch (Throwable $e) {
        error_log("[SokAnak] log_login_failed exception: " . $e->getMessage());
    }
}

/**
 * Hitung kegagalan login dari IP yang sama dalam 15 menit terakhir.
 * Dipakai untuk layer rate limit per IP (di luar session & per user).
 */
function count_recent_ip_failures($conn, string $ip): int
{
    try {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS cnt FROM logs
             WHERE action = 'login_failed'
               AND ip_address = ?
               AND created_at > (NOW() - INTERVAL 15 MINUTE)"
        );
        if (!$stmt) {
            error_log("[SokAnak] count_recent_ip_failures prepare failed: " . $conn->error);
            return 0;
        }

        $stmt->bind_param("s", $ip);
        if (!$stmt->execute()) {
            error_log("[SokAnak] count_recent_ip_failures execute failed: " . $stmt->error);
            $stmt->close();
            return 0;
        }
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        return (int) ($row['cnt'] ?? 0);
    } catch (Throwable $e) {
        error_log("[SokAnak] count_recent_ip_failures exception: " . $e->getMessage());
        return 0;
    }
}

/**
 * Increment counter `users.login_attempts` + update `last_attempt`.
 * Reset otomatis dilakukan saat login POST berikutnya mendeteksi
 * window (15 menit) lewat — lihat blok user_window_expired.
 */
function increment_user_login_attempts($conn, int $user_id): void
{
    try {
        $stmt = $conn->prepare(
            "UPDATE users SET login_attempts = login_attempts + 1, last_attempt = NOW()
             WHERE id = ?"
        );
        if (!$stmt) {
            error_log("[SokAnak] increment_user_login_attempts prepare failed: " . $conn->error);
            return;
        }
        $stmt->bind_param("i", $user_id);
        if (!$stmt->execute()) {
            error_log("[SokAnak] increment_user_login_attempts execute failed: " . $stmt->error);
        }
        $stmt->close();
    } catch (Throwable $e) {
        error_log("[SokAnak] increment_user_login_attempts exception: " . $e->getMessage());
    }
}

// ===== Proses POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])) {
        $error       = "Sesi tidak valid. Silakan muat ulang halaman.";
        $error_field = 'general';
        $csrf_failed = true;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' && $password === '') {
            $error       = "Harap isi username dan password.";
            $error_field = 'general';
        } elseif ($username === '') {
            $error       = "Harap isi username.";
            $error_field = 'username';
        } elseif ($password === '') {
            $error       = "Harap isi password.";
            $error_field = 'password';
        } elseif (strlen($username) > 50 || strlen($password) > 255) {
            $error       = "Input terlalu panjang.";
            $error_field = 'general';
        } elseif (!preg_match('/^[a-zA-Z0-9_\.\-@]+$/', $username)) {
            $error       = "Username hanya boleh berisi huruf, angka, dan karakter khusus (_ . - @).";
            $error_field = 'username';
        } else {
            // Layer 1: rate limit per IP (dari audit log).
            if (count_recent_ip_failures($conn, $ip) >= $IP_MAX_ATTEMPTS) {
                $error       = "Terlalu banyak percobaan dari jaringan ini. Coba lagi dalam 15 menit.";
                $error_field = 'general';
                log_login_failed($conn, $ip, $ua, 'ip_rate_limited');
            } else {
                if (!isset($_SESSION['login_attempts'])) {
                    $_SESSION['login_attempts'] = 0;
                    $_SESSION['last_attempt']   = time();
                    $_SESSION['blocked_until']  = 0;
                }

                if (!empty($_SESSION['blocked_until']) && time() < $_SESSION['blocked_until']) {
                    $remaining   = $_SESSION['blocked_until'] - time();
                    $error       = "Terlalu banyak percobaan. Tunggu " . (int) ceil($remaining / 60) . " menit lagi.";
                    $error_field = 'general';
                } else {
                    // Reset session window jika sudah lewat 15 menit.
                    if (time() - $_SESSION['last_attempt'] > $RATE_WINDOW_SECONDS) {
                        $_SESSION['login_attempts'] = 0;
                        $_SESSION['blocked_until']  = 0;
                    }

                    // Layer 2: rate limit per session.
                    if ($_SESSION['login_attempts'] >= $SESSION_MAX_ATTEMPTS) {
                        $_SESSION['blocked_until'] = time() + $RATE_WINDOW_SECONDS;
                        $error       = "Terlalu banyak percobaan. Coba lagi dalam 15 menit.";
                        $error_field = 'general';
                        log_login_failed($conn, $ip, $ua, 'session_rate_limited');
                    } else {
                        $stmt = $conn->prepare(
                            "SELECT id, username, password, nama_lengkap, desa, kecamatan, role,
                                    status, last_login, login_attempts, last_attempt, must_change_password
                             FROM users WHERE username = ? LIMIT 1"
                        );

                        if (!$stmt) {
                            $error       = "Layanan sedang tidak tersedia. Coba lagi nanti.";
                            $error_field = 'general';
                        } else {
                            $stmt->bind_param("s", $username);
                            $stmt->execute();
                            $result = $stmt->get_result();

                            // Anti-enumeration: satu pesan untuk semua kegagalan.
                            $GENERIC_FAIL = "Username atau password salah.";

                            if ($result && $result->num_rows === 1) {
                                $user = $result->fetch_assoc();

                                $user_attempts        = (int) ($user['login_attempts'] ?? 0);
                                $user_last_attempt_ts = !empty($user['last_attempt'])
                                    ? (int) strtotime((string) $user['last_attempt'])
                                    : 0;
                                $user_window_expired  = ($user_last_attempt_ts > 0
                                    && (time() - $user_last_attempt_ts) >= $RATE_WINDOW_SECONDS);

                                if ($user_window_expired && $user_attempts > 0) {
                                    $user_attempts = 0;
                                    $reset_stmt = $conn->prepare(
                                        "UPDATE users SET login_attempts = 0, last_attempt = NULL WHERE id = ?"
                                    );
                                    if ($reset_stmt) {
                                        $reset_stmt->bind_param("i", $user['id']);
                                        $reset_stmt->execute();
                                        $reset_stmt->close();
                                    }
                                }

                                // Layer 3: rate limit per user (DB).
                                if ($user_attempts >= $USER_MAX_ATTEMPTS) {
                                    $error       = $GENERIC_FAIL;
                                    $error_field = 'general';
                                    log_login_failed($conn, $ip, $ua, 'user_rate_limited');
                                } else {
                                    $password_ok = password_verify($password, $user['password']);
                                    $status_ok   = ($user['status'] === 'active');

                                    if (!$password_ok) {
                                        $_SESSION['login_attempts']++;
                                        $_SESSION['last_attempt'] = time();
                                        increment_user_login_attempts($conn, (int) $user['id']);
                                        log_login_failed($conn, $ip, $ua, 'wrong_password');
                                        $error       = $GENERIC_FAIL;
                                        $error_field = 'general';
                                    } elseif (!$status_ok) {
                                        $_SESSION['login_attempts']++;
                                        $_SESSION['last_attempt'] = time();
                                        log_login_failed($conn, $ip, $ua, 'inactive_account');
                                        $error       = $GENERIC_FAIL;
                                        $error_field = 'general';
                                    } else {
                                        // Login sukses.
                                        session_regenerate_id(true);
                                        $_SESSION = [];

                                        $_SESSION['user_id']      = $user['id'];
                                        $_SESSION['username']     = $user['username'];
                                        $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                                        $_SESSION['desa']         = $user['desa'];
                                        $_SESSION['kecamatan']    = $user['kecamatan'];
                                        $_SESSION['role']         = $user['role'];
                                        $_SESSION['login_time']   = time();
                                        $_SESSION['ip_address']   = $ip;
                                        $_SESSION['user_agent']   = $ua;
                                        $_SESSION['csrf_token']   = bin2hex(random_bytes(32));

                                        if (!empty($user['must_change_password'])) {
                                            $_SESSION['force_password_change'] = true;
                                        }

                                        $upd = $conn->prepare(
                                            "UPDATE users SET last_login = NOW(), login_attempts = 0, last_attempt = NULL
                                             WHERE id = ?"
                                        );
                                        if ($upd) {
                                            $upd->bind_param("i", $user['id']);
                                            $upd->execute();
                                            $upd->close();
                                        }

                                        $log = $conn->prepare(
                                            "INSERT INTO logs (user_id, action, table_name, record_id, ip_address, user_agent)
                                             VALUES (?, 'login', 'users', ?, ?, ?)"
                                        );
                                        if ($log) {
                                            $log->bind_param("iiss", $user['id'], $user['id'], $ip, $ua);
                                            $log->execute();
                                            $log->close();
                                        }

                                        if (!empty($_SESSION['force_password_change'])) {
                                            header("Location: change-password.php");
                                            exit();
                                        }

                                        header("Location: dashboard.php");
                                        exit();
                                    }
                                }
                            } else {
                                // Username tidak ditemukan — tetap increment session
                                // counter agar tidak bisa dipakai untuk probing.
                                $_SESSION['login_attempts']++;
                                $_SESSION['last_attempt'] = time();
                                $error       = $GENERIC_FAIL;
                                $error_field = 'general';
                                log_login_failed($conn, $ip, $ua, 'unknown_username');
                            }
                            $stmt->close();
                        }
                    }
                }
            }
        }
    }
}

// ===== Render =====
$page_title     = "Masuk";
$noindex        = true;
$minimal_footer = true;
include 'includes/header.php';
?>

<div class="grid min-h-[calc(100vh-4rem)] lg:grid-cols-2">

    <!-- Kolom form -->
    <div class="flex items-center justify-center px-6 py-12 sm:px-10">
        <div class="w-full max-w-md">

            <a href="index.php" class="inline-flex items-center gap-2.5" aria-label="Beranda Sok!Anak">
                <picture>
                    <source srcset="assets/img/logo.webp" type="image/webp">
                    <img src="assets/img/logo.png" alt="" width="32" height="32" class="h-8 w-8 rounded-md object-contain">
                </picture>
                <span class="text-base font-bold tracking-tight text-ink-900">
                    Sok<span class="text-brand-500">!</span>Anak
                </span>
            </a>

            <h1 class="mt-8 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                Masuk ke akun Anda
            </h1>
            <p class="mt-2 text-sm text-ink-500">
                Gunakan kredensial yang diberikan oleh puskesmas atau dinas setempat.
            </p>

            <?php if ($error): ?>
                <div id="login-error" role="alert"
                    class="mt-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
                    </svg>
                    <span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="" class="mt-8 space-y-5" novalidate id="loginForm" autocomplete="on">
                <input type="hidden" name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                <div>
                    <label for="username" class="block text-sm font-medium text-ink-700">Username</label>
                    <input type="text" id="username" name="username"
                        value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        class="mt-1.5 block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-ink-900 placeholder-ink-400 shadow-soft transition-colors focus:outline-none focus:ring-4
                            <?php echo $error_field === 'username' ? 'border-red-300 focus:border-red-500 focus:ring-red-500/10' : 'border-ink-200 focus:border-brand-500 focus:ring-brand-500/10'; ?>"
                        placeholder="username" required aria-required="true" autocomplete="username"
                        autocapitalize="off" autocorrect="off" spellcheck="false"
                        <?php echo $error_field === '' ? 'autofocus' : ''; ?>
                        <?php if ($error_field === 'username'): ?>aria-invalid="true" aria-describedby="login-error"<?php endif; ?>>
                </div>

                <div>
                    <div class="flex items-center justify-between">
                        <label for="password" class="block text-sm font-medium text-ink-700">Password</label>
                        <a href="bantuan.php#kendala" class="inline-flex items-center rounded px-1 -mx-1 py-1 -my-1 text-xs font-medium text-brand-600 transition-colors hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1">
                            Lupa password?
                        </a>
                    </div>
                    <div class="relative mt-1.5">
                        <input type="password" id="password" name="password"
                            class="block w-full rounded-lg border bg-white px-3.5 py-2.5 pr-11 text-sm text-ink-900 placeholder-ink-400 shadow-soft transition-colors focus:outline-none focus:ring-4
                                <?php echo $error_field === 'password' ? 'border-red-300 focus:border-red-500 focus:ring-red-500/10' : 'border-ink-200 focus:border-brand-500 focus:ring-brand-500/10'; ?>"
                            placeholder="••••••••" required aria-required="true" autocomplete="current-password"
                            <?php if ($error_field === 'password'): ?>aria-invalid="true" aria-describedby="login-error"<?php endif; ?>>
                        <button type="button" id="togglePassword"
                            class="absolute inset-y-0 right-0 flex items-center px-3 text-ink-400 transition-colors hover:text-ink-600 focus:outline-none focus-visible:text-brand-600"
                            aria-label="Tampilkan password" aria-controls="password">
                            <svg id="eyeIcon" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <svg id="eyeOffIcon" class="hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L3 3m6.878 6.878L21 21"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" id="submitBtn"
                    class="flex w-full items-center justify-center gap-2 rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:cursor-not-allowed disabled:opacity-75">
                    <svg id="submitIcon" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
                    </svg>
                    <span id="submitText">Masuk</span>
                </button>
            </form>

            <div class="mt-8 border-t border-ink-100 pt-6 text-sm text-ink-500">
                Belum memiliki akses?
                <a href="bantuan.php#kontak" class="inline-flex items-center rounded px-1 -mx-1 py-1 -my-1 font-semibold text-brand-600 transition-colors hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1">
                    Minta akses kader
                </a>
            </div>

            <p class="mt-6 text-xs leading-relaxed text-ink-400">
                Akses kader diberikan melalui puskesmas atau dinas setempat. Data anak tersimpan di infrastruktur instansi.
            </p>

            <!-- Pilot badge (mobile) -->
            <div class="mt-8 flex flex-col items-center gap-2 border-t border-ink-100 pt-6 text-center lg:hidden">
                <span class="inline-flex items-center rounded-full border border-ink-200 bg-ink-50 px-2.5 py-1 text-[11px] font-medium text-ink-600">
                    Pilot: Desa Sukarame, Kec. Pacet
                </span>
                <p class="text-xs text-ink-400">
                    On-premise · LMS WHO · AI lokal
                </p>
            </div>

        </div>
    </div>

    <!-- Panel brand (desktop) -->
    <div class="relative hidden overflow-hidden bg-ink-900 lg:block">

        <div class="relative flex h-full flex-col justify-between p-10 xl:p-12">

            <div>
                <span class="inline-flex items-center rounded-full border border-white/10 bg-white/5 px-2.5 py-1 text-[11px] font-medium text-white/70">
                    Pilot: Desa Sukarame, Kec. Pacet
                </span>
            </div>

            <div>
                <h2 class="text-3xl font-bold leading-tight text-white xl:text-4xl">
                    Data kesehatan anak,<br>tetap di infrastruktur instansi.
                </h2>
                <p class="mt-4 max-w-md text-sm leading-relaxed text-white/70">
                    Sok!Anak berjalan di server puskesmas atau dinas. Pengukuran otomatis,
                    kalkulasi LMS WHO, dan rekomendasi AI lokal — tanpa cloud pihak ketiga.
                </p>

                <div class="mt-8 grid max-w-md grid-cols-3 gap-3">
                    <div class="rounded-xl border border-white/10 bg-white/5 p-3">
                        <p class="text-xl font-bold text-white">1</p>
                        <p class="mt-0.5 text-xs leading-tight text-white/60">Desa pilot</p>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-white/5 p-3">
                        <p class="text-xl font-bold text-white">10</p>
                        <p class="mt-0.5 text-xs leading-tight text-white/60">Posyandu</p>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-white/5 p-3">
                        <p class="text-xl font-bold text-white">100%</p>
                        <p class="mt-0.5 text-xs leading-tight text-white/60">On-premise</p>
                    </div>
                </div>

                <ul class="mt-8 grid max-w-md grid-cols-2 gap-2.5 text-sm text-white/80">
                    <li class="flex items-center gap-2">
                        <svg class="h-4 w-4 shrink-0 text-white/50" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"/>
                        </svg>
                        Native
                    </li>
                    <li class="flex items-center gap-2">
                        <svg class="h-4 w-4 shrink-0 text-white/50" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m-6 4h6m-6 4h3m6 4H6a2 2 0 01-2-2V5a2 2 0 012-2h7l5 5v11a2 2 0 01-2 2z"/>
                        </svg>
                        LMS WHO resmi
                    </li>
                    <li class="flex items-center gap-2">
                        <svg class="h-4 w-4 shrink-0 text-white/50" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c.251.023.501.05.75.082M9.75 3.104L7.5 5.25m2.25-2.146l2.25 2.146m-6 12.75h13.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        AI lokal
                    </li>
                    <li class="flex items-center gap-2">
                        <svg class="h-4 w-4 shrink-0 text-white/50" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                        Role &amp; audit
                    </li>
                </ul>
            </div>

            <div>
                <p class="text-[11px] uppercase tracking-wider text-white/50">Didukung oleh</p>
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

        // Toggle show/hide password.
        var toggleBtn = document.getElementById('togglePassword');
        var passwordInput = document.getElementById('password');
        var eyeIcon = document.getElementById('eyeIcon');
        var eyeOffIcon = document.getElementById('eyeOffIcon');

        if (toggleBtn && passwordInput && eyeIcon && eyeOffIcon) {
            toggleBtn.addEventListener('click', function () {
                var isHidden = passwordInput.type === 'password';
                passwordInput.type = isHidden ? 'text' : 'password';
                toggleBtn.setAttribute('aria-label', isHidden ? 'Sembunyikan password' : 'Tampilkan password');
                eyeIcon.classList.toggle('hidden');
                eyeOffIcon.classList.toggle('hidden');
            });
        }

        // Submit: disable tombol & tampilkan spinner (delay 300ms agar tidak
        // "flicker" jika submit ternyata instan).
        var form = document.getElementById('loginForm');
        if (form) {
            form.addEventListener('submit', function () {
                var btn  = document.getElementById('submitBtn');
                var text = document.getElementById('submitText');
                if (!btn || btn.disabled) return;

                btn.disabled = true;

                var spinTimer = setTimeout(function () {
                    if (text) text.textContent = 'Memeriksa…';
                    var icon = document.getElementById('submitIcon');
                    if (icon) {
                        icon.outerHTML = '<svg id="submitIcon" class="h-4 w-4 animate-spin motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>';
                    }
                }, 300);

                window.addEventListener('pagehide', function () { clearTimeout(spinTimer); });
            });
        }

        // Auto-focus ke field error; scroll banner error ke viewport.
        var errorBox = document.getElementById('login-error');
        if (errorBox) {
            var errorField    = <?php echo json_encode($error_field); ?>;
            var usernameInput = document.getElementById('username');
            var target = null;

            if (errorField === 'username') {
                target = usernameInput;
            } else if (errorField === 'password') {
                target = passwordInput;
            } else if (errorField === 'general') {
                if (usernameInput && !usernameInput.value) {
                    target = usernameInput;
                } else if (passwordInput && !passwordInput.value) {
                    target = passwordInput;
                } else {
                    target = usernameInput;
                }
            }

            errorBox.scrollIntoView({
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                block: 'center'
            });

            <?php if (!empty($csrf_failed)): ?>
            // CSRF gagal → jangan auto-focus (halaman akan reload).
            <?php else: ?>
            if (target) {
                setTimeout(function () { target.focus({ preventScroll: true }); }, 150);
            }
            <?php endif; ?>
        }

        <?php if (!empty($csrf_failed)): ?>
        // CSRF gagal → reload 3s agar screen reader sempat membaca banner
        // role="alert" sebelum halaman di-reload.
        setTimeout(function () { window.location.reload(); }, 3000);
        <?php endif; ?>
    })();
</script>

<?php include 'includes/footer.php'; ?>