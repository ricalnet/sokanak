<?php
/**
 * signup.php — Sok!Anak
 *
 * Halaman publik pendaftaran akun kader. Bisa dinonaktifkan sepenuhnya
 * via $signup_disabled (default: true) — akses kader sebaiknya diberikan
 * melalui puskesmas/dinas.
 *
 * Keamanan:
 *  - Session hardening: HttpOnly, Secure, SameSite=Lax.
 *  - CSRF token + verifikasi; rotasi saat gagal & sukses.
 *  - Rate limit 5 percobaan / 5 menit (session-based).
 *  - Validasi server-side: nama (3–100, tanpa karakter HTML), username
 *    (4–50, [a-zA-Z0-9_.-]), password (min 8, wajib huruf + angka),
 *    kecamatan/desa (whitelist + cross-check), consent wajib.
 *  - Duplicate check via SELECT + catch 1062 (race condition).
 *  - password_hash(PASSWORD_DEFAULT).
 *  - Audit log best-effort.
 *
 * Catatan a11y:
 *  - Strength meter hanya cap "Lemah" jika password belum memenuhi
 *    syarat dasar server (huruf + angka), agar feedback visual tidak
 *    menyesatkan user.
 *  - SR announce #strengthAnnounce di-debounce 500ms dan hanya
 *    mengumumkan saat level BERUBAH (menghindari announce berulang
 *    di setiap keystroke).
 *
 * Dependensi:
 *  - config/database.php : $conn, $kecamatan_list, $desa_list.
 *  - includes/header.php / footer.php : layout auth (minimal_footer = true).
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

// Sudah login → langsung ke dashboard.
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

require_once 'config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Toggle pendaftaran — default: ditutup (akses kader via puskesmas/dinas).
$signup_disabled = true;

$error        = '';
$success      = '';
$error_fields = [];

// ===== Proses POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($signup_disabled) {
        $error = "Pendaftaran sedang ditutup. Silakan ajukan akses melalui pusat bantuan.";
    } elseif (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])) {
        $error = "Sesi tidak valid. Silakan muat ulang halaman.";
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } else {
        // Rate limit 5 percobaan / 5 menit.
        if (!isset($_SESSION['signup_attempts'])) {
            $_SESSION['signup_attempts']     = 0;
            $_SESSION['signup_window_start'] = time();
        }
        if (time() - $_SESSION['signup_window_start'] > 300) {
            $_SESSION['signup_attempts']     = 0;
            $_SESSION['signup_window_start'] = time();
        }

        if ($_SESSION['signup_attempts'] >= 5) {
            $error = "Terlalu banyak percobaan pendaftaran. Tunggu beberapa menit lagi.";
        } else {
            $nama_lengkap = trim((string) ($_POST['nama_lengkap'] ?? ''));
            $username     = trim((string) ($_POST['username'] ?? ''));
            $password     = (string) ($_POST['password'] ?? '');
            $confirm      = (string) ($_POST['confirm_password'] ?? '');
            $kecamatan    = trim((string) ($_POST['kecamatan'] ?? ''));
            $desa         = trim((string) ($_POST['desa'] ?? ''));
            $consent      = isset($_POST['consent']) && $_POST['consent'] === '1';

            // Cek field wajib terlebih dahulu, kumpulkan field yang kosong.
            $missing = [];
            if ($nama_lengkap === '') $missing[] = 'nama_lengkap';
            if ($username === '')     $missing[] = 'username';
            if ($password === '')     $missing[] = 'password';
            if ($confirm === '')      $missing[] = 'confirm_password';
            if ($kecamatan === '')    $missing[] = 'kecamatan';
            if ($desa === '')         $missing[] = 'desa';

            if (!empty($missing)) {
                $error = "Harap lengkapi semua field.";
                foreach ($missing as $f) $error_fields[$f] = true;
            } elseif (mb_strlen($nama_lengkap) < 3 || mb_strlen($nama_lengkap) > 100) {
                $error = "Nama lengkap harus 3–100 karakter.";
                $error_fields['nama_lengkap'] = true;
            } elseif (preg_match('/[<>&"]/', $nama_lengkap)) {
                $error = "Nama lengkap tidak boleh mengandung karakter < > & \".";
                $error_fields['nama_lengkap'] = true;
            } elseif (!preg_match('/^[a-zA-Z0-9_\.\-]{4,50}$/', $username)) {
                $error = "Username 4–50 karakter, hanya huruf, angka, titik, strip, atau garis bawah.";
                $error_fields['username'] = true;
            } elseif (strlen($password) < 8) {
                $error = "Password minimal 8 karakter.";
                $error_fields['password'] = true;
            } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
                $error = "Password harus mengandung huruf dan angka.";
                $error_fields['password'] = true;
            } elseif ($password !== $confirm) {
                $error = "Konfirmasi password tidak cocok.";
                $error_fields['confirm_password'] = true;
            } elseif (!in_array($kecamatan, $kecamatan_list, true)) {
                $error = "Kecamatan tidak valid.";
                $error_fields['kecamatan'] = true;
            } elseif (!isset($desa_list[$kecamatan]) || !in_array($desa, $desa_list[$kecamatan], true)) {
                $error = "Desa tidak sesuai dengan kecamatan.";
                $error_fields['desa'] = true;
            } elseif (!$consent) {
                $error = "Anda harus menyetujui Kebijakan Privasi dan Syarat & Ketentuan.";
                $error_fields['consent'] = true;
            } else {
                // Validasi lolos; hitung percobaan.
                $_SESSION['signup_attempts']++;

                // Cek duplikat username (best-effort).
                $check = $conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
                if (!$check) {
                    $error = "Layanan sedang tidak tersedia. Coba lagi nanti.";
                } else {
                    $check->bind_param("s", $username);
                    $check->execute();
                    $check_res = $check->get_result();

                    if (!$check_res) {
                        $error = "Layanan sedang tidak tersedia. Coba lagi nanti.";
                        $check->close();
                    } elseif ($check_res->num_rows > 0) {
                        $error = "Username sudah digunakan. Pilih yang lain.";
                        $error_fields['username'] = true;
                        $check->close();
                    } else {
                        $check->close();

                        // Insert user baru.
                        $hash = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $conn->prepare(
                            "INSERT INTO users (username, password, nama_lengkap, desa, kecamatan, role, status)
                             VALUES (?, ?, ?, ?, ?, 'kader', 'active')"
                        );

                        if (!$stmt) {
                            $error = "Layanan sedang tidak tersedia. Coba lagi nanti.";
                        } else {
                            $stmt->bind_param("sssss", $username, $hash, $nama_lengkap, $desa, $kecamatan);

                            $insert_ok    = false;
                            $insert_errno = 0;

                            try {
                                $insert_ok = $stmt->execute();
                                if (!$insert_ok) {
                                    $insert_errno = (int) $stmt->errno;
                                }
                            } catch (mysqli_sql_exception $e) {
                                $insert_ok    = false;
                                $insert_errno = (int) $e->getCode();
                                if ($insert_errno === 0) {
                                    $insert_errno = (int) $conn->errno;
                                }
                            }

                            if ($insert_ok) {
                                $new_id = (int) $conn->insert_id;
                                $stmt->close();

                                $_SESSION['signup_attempts'] = 0;

                                // Audit log (best-effort).
                                $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
                                $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
                                try {
                                    $log = $conn->prepare(
                                        "INSERT INTO logs (user_id, action, table_name, record_id, ip_address, user_agent)
                                         VALUES (?, 'signup', 'users', ?, ?, ?)"
                                    );
                                    if ($log) {
                                        $log->bind_param("iiss", $new_id, $new_id, $ip, $ua);
                                        $log->execute();
                                        $log->close();
                                    }
                                } catch (Throwable $e) {
                                    error_log("[SokAnak] signup log failed: " . $e->getMessage());
                                }

                                $success = "Pendaftaran berhasil. Silakan masuk dengan akun baru Anda.";
                                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            } else {
                                $stmt->close();

                                if ($insert_errno === 1062) {
                                    // Race condition: duplikat lolos cek SELECT tapi ditolak UNIQUE.
                                    $error = "Username sudah digunakan. Pilih yang lain.";
                                    $error_fields['username'] = true;
                                } else {
                                    error_log("[SokAnak] signup insert failed: errno=$insert_errno");
                                    $error = "Pendaftaran gagal. Coba lagi nanti.";
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

// Helper border & a11y field-level error.
$border_class = function (string $field) use ($error_fields): string {
    return !empty($error_fields[$field])
        ? 'border-red-300 focus:border-red-500 focus:ring-red-500/10'
        : 'border-ink-200 focus:border-brand-500 focus:ring-brand-500/10';
};
$is_invalid = function (string $field) use ($error_fields): bool {
    return !empty($error_fields[$field]);
};

// ===== Render =====
$page_title     = "Daftar";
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
                <?php echo $signup_disabled ? 'Pendaftaran ditutup sementara' : 'Daftar akun kader'; ?>
            </h1>
            <p class="mt-2 text-sm text-ink-500">
                <?php if ($signup_disabled): ?>
                    Akses kader diberikan melalui puskesmas atau dinas setempat.
                <?php else: ?>
                    Isi data di bawah untuk membuat akun kader. Anda dapat langsung masuk setelah mendaftar.
                <?php endif; ?>
            </p>

            <?php if (!$success && !$signup_disabled): ?>
                <p class="mt-2 text-sm text-ink-500">
                    Sudah punya akun?
                    <a href="login.php" class="inline-flex items-center rounded px-1 -mx-1 py-1 -my-1 font-semibold text-brand-600 transition-colors hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1">Masuk</a>
                </p>
            <?php endif; ?>

            <?php if ($error): ?>
                <div id="signup-error" role="alert"
                    class="mt-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
                    </svg>
                    <span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div role="status"
                    class="mt-6 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
                    <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>

                <div class="mt-6">
                    <a href="login.php"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
                        </svg>
                        Masuk sekarang
                    </a>
                </div>

            <?php elseif ($signup_disabled): ?>

                <div class="mt-6 rounded-xl border border-ink-200 bg-ink-50 p-4 text-sm leading-relaxed text-ink-700">
                    <p>
                        Untuk menjaga keamanan data kesehatan anak, pendaftaran akun kader dibuka secara terbatas.
                        Jika Anda kader yang berwenang, ajukan akses melalui pusat bantuan.
                    </p>
                    <p class="mt-3 text-xs text-ink-500">
                        Data anak tetap tersimpan di infrastruktur instansi. Akses diberikan sesuai wilayah kerja.
                    </p>
                </div>

                <div class="mt-6 flex flex-col gap-2 sm:flex-row">
                    <a href="bantuan.php#kontak"
                        class="inline-flex flex-1 items-center justify-center gap-2 rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        Minta akses kader
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true" focusable="false">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>
                    <a href="login.php"
                        class="inline-flex flex-1 items-center justify-center rounded-lg border border-ink-200 bg-white px-4 py-2.5 text-sm font-semibold text-ink-800 transition-colors hover:border-brand-200 hover:text-brand-700">
                        Sudah punya akun
                    </a>
                </div>

            <?php else: ?>

                <form method="POST" action="" class="mt-6 space-y-4" novalidate id="signupForm">

                    <input type="hidden" name="csrf_token"
                        value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                    <div>
                        <label for="nama_lengkap" class="block text-sm font-medium text-ink-700">Nama lengkap</label>
                        <input type="text" id="nama_lengkap" name="nama_lengkap"
                            value="<?php echo htmlspecialchars($_POST['nama_lengkap'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                            class="mt-1.5 block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-ink-900 placeholder-ink-400 shadow-soft transition-colors focus:outline-none focus:ring-4 <?php echo $border_class('nama_lengkap'); ?>"
                            placeholder="Sesuai KTP" required aria-required="true" maxlength="100" autocomplete="name"
                            <?php if ($is_invalid('nama_lengkap')): ?>aria-invalid="true" aria-describedby="signup-error"<?php endif; ?>>
                    </div>

                    <div>
                        <label for="username" class="block text-sm font-medium text-ink-700">Username</label>
                        <input type="text" id="username" name="username"
                            value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                            class="mt-1.5 block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-ink-900 placeholder-ink-400 shadow-soft transition-colors focus:outline-none focus:ring-4 <?php echo $border_class('username'); ?>"
                            placeholder="4–50 karakter, tanpa spasi" required aria-required="true" minlength="4" maxlength="50"
                            pattern="[a-zA-Z0-9_.\-]{4,50}"
                            autocomplete="username" autocapitalize="off" autocorrect="off" spellcheck="false"
                            aria-describedby="<?php echo $is_invalid('username') ? 'signup-error username-hint' : 'username-hint'; ?>"
                            <?php if ($is_invalid('username')): ?>aria-invalid="true"<?php endif; ?>>
                        <p id="username-hint" class="mt-1.5 text-xs text-ink-400">Huruf, angka, titik, strip, atau garis bawah.</p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2 sm:items-start">
                        <div>
                            <label for="password" class="block text-sm font-medium text-ink-700">Password</label>
                            <div class="relative mt-1.5">
                                <input type="password" id="password" name="password"
                                    class="block w-full rounded-lg border bg-white px-3.5 py-2.5 pr-11 text-sm text-ink-900 placeholder-ink-400 shadow-soft transition-colors focus:outline-none focus:ring-4 <?php echo $border_class('password'); ?>"
                                    placeholder="Min. 8 karakter" required aria-required="true" minlength="8" autocomplete="new-password"
                                    aria-describedby="<?php echo $is_invalid('password') ? 'signup-error password-hint' : 'password-hint'; ?>"
                                    <?php if ($is_invalid('password')): ?>aria-invalid="true"<?php endif; ?>>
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

                            <!-- Strength meter: feedback visual + SR announce. -->
                            <div class="mt-2 flex items-center gap-2" aria-hidden="true">
                                <div class="flex flex-1 gap-1">
                                    <span class="strength-seg h-1 flex-1 rounded-full bg-ink-200 transition-colors"></span>
                                    <span class="strength-seg h-1 flex-1 rounded-full bg-ink-200 transition-colors"></span>
                                    <span class="strength-seg h-1 flex-1 rounded-full bg-ink-200 transition-colors"></span>
                                    <span class="strength-seg h-1 flex-1 rounded-full bg-ink-200 transition-colors"></span>
                                </div>
                                <span id="strengthText" class="shrink-0 text-right text-xs font-medium text-ink-400">Kekuatan</span>
                            </div>
                            <span id="strengthAnnounce" class="sr-only" role="status" aria-live="polite"></span>
                            <p id="password-hint" class="mt-1 text-xs text-ink-400">Min 8 karakter, huruf &amp; angka.</p>
                        </div>

                        <div>
                            <label for="confirm_password" class="block text-sm font-medium text-ink-700">Konfirmasi password</label>
                            <div class="relative mt-1.5">
                                <input type="password" id="confirm_password" name="confirm_password"
                                    class="block w-full rounded-lg border bg-white px-3.5 py-2.5 pr-11 text-sm text-ink-900 placeholder-ink-400 shadow-soft transition-colors focus:outline-none focus:ring-4 <?php echo $border_class('confirm_password'); ?>"
                                    placeholder="Ulangi password" required aria-required="true" autocomplete="new-password"
                                    <?php if ($is_invalid('confirm_password')): ?>aria-invalid="true" aria-describedby="signup-error"<?php endif; ?>>
                                <button type="button" id="toggleConfirm"
                                    class="absolute inset-y-0 right-0 flex items-center px-3 text-ink-400 transition-colors hover:text-ink-600 focus:outline-none focus-visible:text-brand-600"
                                    aria-label="Tampilkan konfirmasi password" aria-controls="confirm_password">
                                    <svg id="eyeIcon2" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                    <svg id="eyeOffIcon2" class="hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L3 3m6.878 6.878L21 21"/>
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="kecamatan" class="block text-sm font-medium text-ink-700">Kecamatan</label>
                            <select id="kecamatan" name="kecamatan" required aria-required="true"
                                class="mt-1.5 block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4 <?php echo $border_class('kecamatan'); ?>"
                                <?php if ($is_invalid('kecamatan')): ?>aria-invalid="true" aria-describedby="signup-error"<?php endif; ?>>
                                <option value="">Pilih kecamatan</option>
                                <?php foreach ($kecamatan_list as $kec): ?>
                                    <option value="<?php echo htmlspecialchars($kec, ENT_QUOTES, 'UTF-8'); ?>"
                                        <?php echo (($_POST['kecamatan'] ?? '') === $kec) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($kec, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="desa" class="block text-sm font-medium text-ink-700">Desa</label>
                            <select id="desa" name="desa" required aria-required="true"
                                class="mt-1.5 block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4 disabled:cursor-not-allowed disabled:bg-ink-50 <?php echo $border_class('desa'); ?>"
                                aria-describedby="desa-hint<?php echo $is_invalid('desa') ? ' signup-error' : ''; ?>"
                                <?php if ($is_invalid('desa')): ?>aria-invalid="true"<?php endif; ?>>
                                <option value="">Pilih desa</option>
                            </select>
                            <p id="desa-hint" class="mt-1.5 text-xs text-ink-400">Pilih kecamatan terlebih dahulu.</p>
                        </div>
                    </div>

                    <!-- Consent wajib: privasi + terms. -->
                    <div class="flex items-start gap-2.5">
                        <input type="checkbox" id="consent" name="consent" value="1" required
                            <?php if (!empty($_POST['consent'])): ?>checked<?php endif; ?>
                            <?php if ($is_invalid('consent')): ?>aria-invalid="true" aria-describedby="signup-error"<?php endif; ?>
                            class="mt-0.5 h-5 w-5 shrink-0 rounded <?php echo $is_invalid('consent') ? 'border-red-300 text-brand-500 focus:ring-red-500' : 'border-ink-300 text-brand-500 focus:ring-brand-500'; ?>">
                        <div class="text-xs leading-relaxed <?php echo $is_invalid('consent') ? 'text-red-700' : 'text-ink-600'; ?>">
                            <label for="consent" class="cursor-pointer font-medium">Saya menyetujui</label>
                            <a href="privacy.php" target="_blank" rel="noopener noreferrer" class="font-medium text-brand-600 underline underline-offset-2 hover:text-brand-700">Kebijakan Privasi</a>
                            dan
                            <a href="terms.php" target="_blank" rel="noopener noreferrer" class="font-medium text-brand-600 underline underline-offset-2 hover:text-brand-700">Syarat &amp; Ketentuan</a>
                            <label for="consent" class="cursor-pointer">Sok!Anak.</label>
                        </div>
                    </div>

                    <button type="submit" id="submitBtn"
                        class="flex w-full items-center justify-center gap-2 rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:cursor-not-allowed disabled:opacity-75">
                        <svg id="submitIcon" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                        </svg>
                        <span id="submitText">Daftar</span>
                    </button>

                    <p class="text-xs leading-relaxed text-ink-400">
                        Setelah mendaftar, Anda dapat langsung masuk dengan akun baru.
                    </p>
                </form>

            <?php endif; ?>

            <p class="mt-6 text-xs leading-relaxed text-ink-400">
                Data anak tersimpan di infrastruktur instansi. Akses diberikan sesuai wilayah kerja.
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
                    Akun kader untuk<br>pencatatan yang lebih rapi.
                </h2>
                <p class="mt-4 max-w-md text-sm leading-relaxed text-white/70">
                    Setelah mendaftar, Anda dapat langsung masuk dan mulai mencatat pengukuran,
                    melihat status gizi berbasis LMS WHO, serta menyiapkan laporan bulanan.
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

        // Bind show/hide toggle untuk pasangan input+ikon.
        function bindToggle(btnId, inputId, iconId, offIconId, showLabel, hideLabel) {
            var btn = document.getElementById(btnId);
            var input = document.getElementById(inputId);
            var icon = document.getElementById(iconId);
            var offIcon = document.getElementById(offIconId);
            if (!btn || !input || !icon || !offIcon) return;

            btn.addEventListener('click', function () {
                var isHidden = input.type === 'password';
                input.type = isHidden ? 'text' : 'password';
                btn.setAttribute('aria-label', isHidden ? hideLabel : showLabel);
                icon.classList.toggle('hidden');
                offIcon.classList.toggle('hidden');
            });
        }

        bindToggle('togglePassword', 'password', 'eyeIcon', 'eyeOffIcon',
            'Tampilkan password', 'Sembunyikan password');
        bindToggle('toggleConfirm', 'confirm_password', 'eyeIcon2', 'eyeOffIcon2',
            'Tampilkan konfirmasi password', 'Sembunyikan konfirmasi password');

        // Strength meter: konsisten dengan rule server + SR debounce.
        (function () {
            var pwInput  = document.getElementById('password');
            var segs     = document.querySelectorAll('.strength-seg');
            var textEl   = document.getElementById('strengthText');
            var announce = document.getElementById('strengthAnnounce');
            if (!pwInput || !segs.length || !textEl) return;

            var palette = {
                0: { bar: 'bg-ink-200', text: 'text-ink-400', label: 'Kekuatan', announce: '' },
                1: { bar: 'bg-red-500', text: 'text-red-600', label: 'Lemah',    announce: 'Kekuatan password: Lemah' },
                2: { bar: 'bg-amber-500', text: 'text-amber-600', label: 'Cukup', announce: 'Kekuatan password: Cukup' },
                3: { bar: 'bg-emerald-500', text: 'text-emerald-600', label: 'Kuat', announce: 'Kekuatan password: Kuat' },
                4: { bar: 'bg-emerald-600', text: 'text-emerald-700', label: 'Sangat kuat', announce: 'Kekuatan password: Sangat kuat' }
            };

            /*
             * Konsisten dengan server: jika password belum memenuhi syarat
             * dasar (huruf + angka), cap ke level 1 "Lemah". Tanpa cap ini,
             * user bisa melihat "Cukup" padahal server akan menolak.
             */
            function compute(pw) {
                if (!pw) return 0;

                var hasLetter = /[a-zA-Z]/.test(pw);
                var hasNumber = /[0-9]/.test(pw);

                if (!hasLetter || !hasNumber) {
                    return 1;
                }

                var score = 0;
                if (pw.length >= 8) score++;
                if (pw.length >= 12) score++;
                if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) score++;
                else if (hasLetter && hasNumber) score++;
                if (/[^a-zA-Z0-9]/.test(pw)) score++;

                return Math.min(4, score);
            }

            var lastAnnounced = -1;
            var announceTimer = null;

            function render() {
                var lvl = compute(pwInput.value);
                var cfg = palette[lvl];
                for (var i = 0; i < segs.length; i++) {
                    segs[i].className = 'strength-seg h-1 flex-1 rounded-full transition-colors ' +
                        (i < lvl ? cfg.bar : 'bg-ink-200');
                }
                textEl.textContent = cfg.label;
                textEl.className = 'shrink-0 text-right text-xs font-medium ' + cfg.text;

                // Announce hanya saat level berubah, debounce 500ms agar
                // screen reader tidak announce setiap keystroke.
                if (announce && lvl !== lastAnnounced) {
                    if (announceTimer) clearTimeout(announceTimer);
                    announceTimer = setTimeout(function () {
                        announce.textContent = cfg.announce;
                        lastAnnounced = lvl;
                    }, 500);
                }
            }

            pwInput.addEventListener('input', render);
            render();
        })();

        // Dropdown dinamis kecamatan → desa.
        var kecamatanSelect = document.getElementById('kecamatan');
        var desaSelect = document.getElementById('desa');
        var desaHint = document.getElementById('desa-hint');

        if (kecamatanSelect && desaSelect) {
            var desaByKecamatan = <?php echo json_encode($desa_list, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            var preselectedDesa = <?php echo json_encode($_POST['desa'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

            function updateDesa() {
                var selectedKec = kecamatanSelect.value;
                desaSelect.innerHTML = '<option value="">Pilih desa</option>';

                if (selectedKec && desaByKecamatan[selectedKec]) {
                    desaByKecamatan[selectedKec].forEach(function (desa) {
                        var option = document.createElement('option');
                        option.value = desa;
                        option.textContent = desa;
                        if (desa === preselectedDesa) option.selected = true;
                        desaSelect.appendChild(option);
                    });
                    desaSelect.disabled = false;
                    if (desaHint) desaHint.classList.add('hidden');
                } else {
                    desaSelect.disabled = true;
                    if (desaHint) desaHint.classList.remove('hidden');
                }
            }

            updateDesa();
            kecamatanSelect.addEventListener('change', function () {
                preselectedDesa = '';
                updateDesa();
            });
        }

        // Submit: disable tombol & spinner (delay 300ms agar tidak flicker).
        var form = document.getElementById('signupForm');
        if (form) {
            form.addEventListener('submit', function () {
                var btn = document.getElementById('submitBtn');
                var text = document.getElementById('submitText');
                if (!btn || btn.disabled) return;

                btn.disabled = true;

                var spinTimer = setTimeout(function () {
                    if (text) text.textContent = 'Mendaftarkan…';
                    var icon = document.getElementById('submitIcon');
                    if (icon) {
                        icon.outerHTML = '<svg id="submitIcon" class="h-4 w-4 animate-spin motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>';
                    }
                }, 300);

                window.addEventListener('pagehide', function () { clearTimeout(spinTimer); });
            });
        }

        // Auto-focus field invalid pertama setelah submit gagal.
        var errorBox = document.getElementById('signup-error');
        if (errorBox) {
            errorBox.scrollIntoView({
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                block: 'center'
            });
            var firstInvalid = form ? form.querySelector('[aria-invalid="true"]') : null;
            var firstInput = firstInvalid || (form ? form.querySelector('input:not([type="hidden"]):not([type="checkbox"]), select') : null);
            if (firstInput) firstInput.focus({ preventScroll: true });
        }
    })();
</script>

<?php include 'includes/footer.php'; ?>