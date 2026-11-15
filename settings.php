<?php
/**
 * settings.php — Sok!Anak
 *
 * Halaman manajemen kader (admin-only). Menyediakan CRUD akun kader:
 * tambah, edit (nama/desa/kecamatan), reset password, nonaktifkan, dan
 * aktifkan kembali. Semua aksi POST memakai CSRF + audit log.
 *
 * Dependensi:
 *  - config/database.php : $conn, check_login(), is_admin(),
 *                          $kecamatan_list, $desa_list.
 *  - includes/svg_icons.php : sok_icon() (77 ikon terpusat).
 *  - includes/header.php / footer.php : layout app-mode.
 *
 * Alur POST:
 *  1. Verifikasi CSRF; redirect jika gagal.
 *  2. Dispatch berdasarkan action (add_user / edit_user / change_password
 *     / delete_user / reactivate_user).
 *  3. Validasi + query DB; audit log best-effort via safe_execute.
 *  4. Cek affected_rows pada UPDATE untuk mendeteksi race condition
 *     (user dihapus oleh admin lain antara SELECT dan UPDATE).
 *  5. Rotate CSRF setelah sukses; redirect (PRG) dengan flash message.
 *
 * Catatan layout: grid stat cards memakai md:grid-cols-3 (768px = lebar
 * content saat sidebar app-mode di lg). Table overflow-x-auto menangani
 * horizontal scroll jika cell sempit.
 *
 * Catatan CSP (technical debt, di luar scope pass ini):
 *  - Inline `onclick="..."` pada button per-baris, modal, dan header.
 *    Konversi ke addEventListener memerlukan rewrite besar.
 */

require_once 'config/database.php';
require_once __DIR__ . '/includes/svg_icons.php';

check_login();

if (!is_admin()) {
    header("Location: dashboard.php");
    exit();
}

// ===== CSRF token =====
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ===== Flash messages =====
$success_message = $_SESSION['success_message'] ?? '';
$error_message   = $_SESSION['error_message']   ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

// ===== Helpers =====

/**
 * Validasi username: 4–50 karakter, hanya huruf/angka/._-
 * @return string|null Pesan error, atau null jika valid
 */
function validate_username(string $u): ?string {
    if (!preg_match('/^[a-zA-Z0-9_\.\-]{4,50}$/', $u)) {
        return "Username 4–50 karakter, hanya huruf, angka, titik, strip, atau garis bawah.";
    }
    return null;
}

/**
 * Validasi password: min 8 karakter, wajib huruf + angka.
 * @return string|null Pesan error, atau null jika valid
 */
function validate_password(string $p): ?string {
    if (strlen($p) < 8) return "Password minimal 8 karakter.";
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/[0-9]/', $p)) {
        return "Password harus mengandung huruf dan angka.";
    }
    return null;
}

/**
 * Validasi nama lengkap: 3–100 karakter, tanpa karakter HTML berbahaya.
 * @return string|null Pesan error, atau null jika valid
 */
function validate_nama_lengkap(string $n): ?string {
    $len = mb_strlen($n);
    if ($len < 3 || $len > 100) return "Nama lengkap harus 3–100 karakter.";
    if (preg_match('/[<>&"]/', $n)) return "Nama lengkap tidak boleh mengandung karakter < > & \".";
    return null;
}

/**
 * Encode array/objek ke JSON untuk audit log. Fallback '{}' jika gagal.
 */
function safe_json($data): string {
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    return ($json === false) ? '{}' : $json;
}

/**
 * Wrapper execute() untuk menangkap mysqli_sql_exception secara seragam.
 * @return array [bool $ok, int $errno]
 */
function safe_execute(mysqli_stmt $stmt, mysqli $conn): array {
    try {
        $ok = $stmt->execute();
        if (!$ok) return [false, (int) $stmt->errno];
        return [true, 0];
    } catch (mysqli_sql_exception $e) {
        $errno = (int) $e->getCode();
        if ($errno === 0) $errno = (int) $conn->errno;
        return [false, $errno];
    }
}

// ===== Proses POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    // Verifikasi CSRF; redirect jika gagal.
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])) {
        $_SESSION['error_message'] = "Sesi tidak valid. Silakan muat ulang halaman.";
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        header("Location: settings.php");
        exit();
    }

    $action      = (string) $_POST['action'];
    $current_uid = (int) $_SESSION['user_id'];
    $ip          = $_SERVER['REMOTE_ADDR']    ?? '0.0.0.0';
    $ua          = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $action_ok   = false;

    switch ($action) {
        case 'add_user':
            $username          = trim((string) ($_POST['username'] ?? ''));
            $nama_lengkap      = trim((string) ($_POST['nama_lengkap'] ?? ''));
            $desa              = trim((string) ($_POST['desa'] ?? ''));
            $kecamatan         = trim((string) ($_POST['kecamatan'] ?? ''));
            $password          = (string) ($_POST['password'] ?? '');
            $confirm_password  = (string) ($_POST['confirm_password'] ?? '');

            $err = validate_username($username)
                ?? validate_nama_lengkap($nama_lengkap)
                ?? validate_password($password);

            if ($err) {
                $_SESSION['error_message'] = $err;
                break;
            }
            if (!in_array($kecamatan, $kecamatan_list, true)) {
                $_SESSION['error_message'] = "Kecamatan tidak valid.";
                break;
            }
            if (!isset($desa_list[$kecamatan]) || !in_array($desa, $desa_list[$kecamatan], true)) {
                $_SESSION['error_message'] = "Desa tidak sesuai dengan kecamatan.";
                break;
            }
            if ($password !== $confirm_password) {
                $_SESSION['error_message'] = "Password dan konfirmasi tidak cocok.";
                break;
            }

            // Cek duplikat username.
            $check = $conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
            if (!$check) {
                error_log("[SokAnak] settings add_user prepare failed: " . $conn->error);
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $check->bind_param("s", $username);
            [$check_ok, $check_errno] = safe_execute($check, $conn);
            if (!$check_ok) {
                error_log("[SokAnak] settings add_user check failed: errno=$check_errno");
                $check->close();
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $check_res = $check->get_result();
            $dup       = $check_res && $check_res->num_rows > 0;
            $check->close();

            if ($dup) {
                $_SESSION['error_message'] = "Username sudah digunakan. Pilih yang lain.";
                break;
            }

            // Insert kader baru. must_change_password = TRUE agar kader
            // dipaksa ganti password saat login pertama.
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare(
                "INSERT INTO users (username, password, nama_lengkap, desa, kecamatan, role, status, must_change_password)
                 VALUES (?, ?, ?, ?, ?, 'kader', 'active', TRUE)"
            );
            if (!$stmt) {
                error_log("[SokAnak] settings add_user insert prepare failed: " . $conn->error);
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $stmt->bind_param("sssss", $username, $hash, $nama_lengkap, $desa, $kecamatan);

            [$ok, $errno] = safe_execute($stmt, $conn);

            if ($ok) {
                $new_id = (int) $conn->insert_id;
                $stmt->close();

                // Audit log (best-effort).
                $new_data = safe_json([
                    'username'     => $username,
                    'nama_lengkap' => $nama_lengkap,
                    'desa'         => $desa,
                    'kecamatan'    => $kecamatan,
                ]);
                $log = $conn->prepare(
                    "INSERT INTO logs (user_id, action, table_name, record_id, new_data, ip_address, user_agent)
                     VALUES (?, 'CREATE', 'users', ?, ?, ?, ?)"
                );
                if ($log) {
                    $log->bind_param("iisss", $current_uid, $new_id, $new_data, $ip, $ua);
                    safe_execute($log, $conn);
                    $log->close();
                }

                $_SESSION['success_message'] = "Kader \"$nama_lengkap\" berhasil ditambahkan. Kader akan diminta ganti password saat login pertama.";
                $action_ok = true;
            } else {
                $stmt->close();
                if ($errno === 1062) {
                    // Race condition: duplikat lolos cek SELECT tapi ditolak UNIQUE.
                    $_SESSION['error_message'] = "Username sudah digunakan. Pilih yang lain.";
                } else {
                    error_log("[SokAnak] settings add_user failed: errno=$errno");
                    $_SESSION['error_message'] = "Gagal menambahkan kader. Coba lagi nanti.";
                }
            }
            break;

        case 'edit_user':
            $user_id      = (int) ($_POST['user_id'] ?? 0);
            $nama_lengkap = trim((string) ($_POST['edit_nama_lengkap'] ?? ''));
            $desa         = trim((string) ($_POST['edit_desa'] ?? ''));
            $kecamatan    = trim((string) ($_POST['edit_kecamatan'] ?? ''));

            if ($user_id <= 0) {
                $_SESSION['error_message'] = "Data kader tidak valid.";
                break;
            }
            $err = validate_nama_lengkap($nama_lengkap);
            if ($err) {
                $_SESSION['error_message'] = $err;
                break;
            }
            if (!in_array($kecamatan, $kecamatan_list, true)) {
                $_SESSION['error_message'] = "Kecamatan tidak valid.";
                break;
            }
            if (!isset($desa_list[$kecamatan]) || !in_array($desa, $desa_list[$kecamatan], true)) {
                $_SESSION['error_message'] = "Desa tidak sesuai dengan kecamatan.";
                break;
            }

            // Ambil data lama untuk audit log.
            $old_stmt = $conn->prepare("SELECT nama_lengkap, desa, kecamatan FROM users WHERE id = ? AND role = 'kader' LIMIT 1");
            if (!$old_stmt) {
                error_log("[SokAnak] settings edit_user select prepare failed: " . $conn->error);
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $old_stmt->bind_param("i", $user_id);
            [$old_ok, $old_errno] = safe_execute($old_stmt, $conn);
            if (!$old_ok) {
                error_log("[SokAnak] settings edit_user select failed: errno=$old_errno");
                $old_stmt->close();
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $old_res = $old_stmt->get_result();
            $old     = $old_res ? $old_res->fetch_assoc() : null;
            $old_stmt->close();

            if (!$old) {
                $_SESSION['error_message'] = "Kader tidak ditemukan.";
                break;
            }

            $upd = $conn->prepare(
                "UPDATE users SET nama_lengkap = ?, desa = ?, kecamatan = ?, updated_at = NOW()
                 WHERE id = ? AND role = 'kader'"
            );
            if (!$upd) {
                error_log("[SokAnak] settings edit_user update prepare failed: " . $conn->error);
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $upd->bind_param("sssi", $nama_lengkap, $desa, $kecamatan, $user_id);
            [$upd_ok, $upd_errno] = safe_execute($upd, $conn);

            // affected_rows harus dibaca SEBELUM close() untuk cek race condition.
            $upd_affected = $upd_ok ? (int) $upd->affected_rows : 0;
            $upd->close();

            if ($upd_ok && $upd_affected > 0) {
                $old_data = safe_json($old);
                $new_data = safe_json(['nama_lengkap' => $nama_lengkap, 'desa' => $desa, 'kecamatan' => $kecamatan]);
                $log = $conn->prepare(
                    "INSERT INTO logs (user_id, action, table_name, record_id, old_data, new_data, ip_address, user_agent)
                     VALUES (?, 'UPDATE', 'users', ?, ?, ?, ?, ?)"
                );
                if ($log) {
                    $log->bind_param("iissss", $current_uid, $user_id, $old_data, $new_data, $ip, $ua);
                    safe_execute($log, $conn);
                    $log->close();
                }
                $_SESSION['success_message'] = "Data kader berhasil diperbarui.";
                $action_ok = true;
            } elseif ($upd_ok && $upd_affected === 0) {
                // User dihapus oleh admin lain, atau data tidak berubah.
                $_SESSION['error_message'] = "Data kader tidak ditemukan (mungkin sudah dihapus oleh admin lain).";
            } else {
                error_log("[SokAnak] settings edit_user update failed: errno=$upd_errno");
                $_SESSION['error_message'] = "Gagal memperbarui data. Coba lagi nanti.";
            }
            break;

        case 'change_password':
            $user_id          = (int) ($_POST['user_id'] ?? 0);
            $new_password     = (string) ($_POST['new_password'] ?? '');
            $confirm_password = (string) ($_POST['confirm_new_password'] ?? '');

            if ($user_id <= 0) {
                $_SESSION['error_message'] = "Data kader tidak valid.";
                break;
            }
            $err = validate_password($new_password);
            if ($err) {
                $_SESSION['error_message'] = $err;
                break;
            }
            if ($new_password !== $confirm_password) {
                $_SESSION['error_message'] = "Password baru dan konfirmasi tidak cocok.";
                break;
            }

            // Pastikan user ada & role kader.
            $check = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'kader' LIMIT 1");
            if (!$check) {
                error_log("[SokAnak] settings change_password check prepare failed: " . $conn->error);
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $check->bind_param("i", $user_id);
            [$check_ok, $check_errno] = safe_execute($check, $conn);
            if (!$check_ok) {
                error_log("[SokAnak] settings change_password check failed: errno=$check_errno");
                $check->close();
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $check_res = $check->get_result();
            $exists    = $check_res && $check_res->num_rows > 0;
            $check->close();

            if (!$exists) {
                $_SESSION['error_message'] = "Kader tidak ditemukan.";
                break;
            }

            $hash = password_hash($new_password, PASSWORD_DEFAULT);

            // Reset login_attempts & last_attempt supaya kader tidak
            // terkunci karena rate-limit sebelumnya.
            $upd = $conn->prepare(
                "UPDATE users SET password = ?, must_change_password = TRUE,
                 login_attempts = 0, last_attempt = NULL, updated_at = NOW()
                 WHERE id = ? AND role = 'kader'"
            );
            if (!$upd) {
                error_log("[SokAnak] settings change_password update prepare failed: " . $conn->error);
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $upd->bind_param("si", $hash, $user_id);
            [$upd_ok, $upd_errno] = safe_execute($upd, $conn);

            $upd_affected = $upd_ok ? (int) $upd->affected_rows : 0;
            $upd->close();

            if ($upd_ok && $upd_affected > 0) {
                // Audit log: bedakan reset_password dari UPDATE biasa.
                $new_data = safe_json([
                    'action'               => 'reset_password',
                    'must_change_password' => true,
                    'login_attempts'       => 0,
                    'last_attempt'         => null,
                ]);
                $log = $conn->prepare(
                    "INSERT INTO logs (user_id, action, table_name, record_id, new_data, ip_address, user_agent)
                     VALUES (?, 'UPDATE', 'users', ?, ?, ?, ?)"
                );
                if ($log) {
                    $log->bind_param("iisss", $current_uid, $user_id, $new_data, $ip, $ua);
                    safe_execute($log, $conn);
                    $log->close();
                }
                $_SESSION['success_message'] = "Password kader berhasil diubah. Kader akan diminta ganti password saat login berikutnya. Rate limit login kader juga telah di-reset.";
                $action_ok = true;
            } elseif ($upd_ok && $upd_affected === 0) {
                $_SESSION['error_message'] = "Kader tidak ditemukan (mungkin sudah dihapus oleh admin lain).";
            } else {
                error_log("[SokAnak] settings change_password update failed: errno=$upd_errno");
                $_SESSION['error_message'] = "Gagal mengubah password. Coba lagi nanti.";
            }
            break;

        case 'delete_user':
            $user_id = (int) ($_POST['user_id'] ?? 0);

            if ($user_id <= 0) {
                $_SESSION['error_message'] = "Data kader tidak valid.";
                break;
            }
            if ($user_id === $current_uid) {
                $_SESSION['error_message'] = "Anda tidak dapat menonaktifkan akun Anda sendiri.";
                break;
            }

            // Ambil info untuk audit log.
            $info_stmt = $conn->prepare("SELECT username, nama_lengkap, desa, kecamatan, status FROM users WHERE id = ? AND role = 'kader' LIMIT 1");
            if (!$info_stmt) {
                error_log("[SokAnak] settings delete_user select prepare failed: " . $conn->error);
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $info_stmt->bind_param("i", $user_id);
            [$info_ok, $info_errno] = safe_execute($info_stmt, $conn);
            if (!$info_ok) {
                error_log("[SokAnak] settings delete_user select failed: errno=$info_errno");
                $info_stmt->close();
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $info_res = $info_stmt->get_result();
            $info     = $info_res ? $info_res->fetch_assoc() : null;
            $info_stmt->close();

            if (!$info) {
                $_SESSION['error_message'] = "Kader tidak ditemukan.";
                break;
            }

            // AND status = 'active' mencegah double-deactivate pada race condition.
            $upd = $conn->prepare("UPDATE users SET status = 'inactive', updated_at = NOW() WHERE id = ? AND role = 'kader' AND status = 'active'");
            if (!$upd) {
                error_log("[SokAnak] settings delete_user update prepare failed: " . $conn->error);
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $upd->bind_param("i", $user_id);
            [$upd_ok, $upd_errno] = safe_execute($upd, $conn);
            $affected = $upd->affected_rows;
            $upd->close();

            if ($upd_ok && $affected > 0) {
                $old_data = safe_json($info);
                $log = $conn->prepare(
                    "INSERT INTO logs (user_id, action, table_name, record_id, old_data, ip_address, user_agent)
                     VALUES (?, 'DEACTIVATE', 'users', ?, ?, ?, ?)"
                );
                if ($log) {
                    $log->bind_param("iisss", $current_uid, $user_id, $old_data, $ip, $ua);
                    safe_execute($log, $conn);
                    $log->close();
                }
                $_SESSION['success_message'] = "User kader berhasil dinonaktifkan.";
                $action_ok = true;
            } elseif ($upd_ok && $affected === 0) {
                $_SESSION['error_message'] = "Kader tidak ditemukan atau sudah nonaktif.";
            } else {
                error_log("[SokAnak] settings delete_user update failed: errno=$upd_errno");
                $_SESSION['error_message'] = "Gagal menonaktifkan kader. Coba lagi nanti.";
            }
            break;

        case 'reactivate_user':
            $user_id = (int) ($_POST['user_id'] ?? 0);

            if ($user_id <= 0) {
                $_SESSION['error_message'] = "Data kader tidak valid.";
                break;
            }

            // Ambil info untuk audit log.
            $info_stmt = $conn->prepare("SELECT username, nama_lengkap, desa, kecamatan, status FROM users WHERE id = ? AND role = 'kader' LIMIT 1");
            if (!$info_stmt) {
                error_log("[SokAnak] settings reactivate_user select prepare failed: " . $conn->error);
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $info_stmt->bind_param("i", $user_id);
            [$info_ok, $info_errno] = safe_execute($info_stmt, $conn);
            if (!$info_ok) {
                error_log("[SokAnak] settings reactivate_user select failed: errno=$info_errno");
                $info_stmt->close();
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $info_res = $info_stmt->get_result();
            $info     = $info_res ? $info_res->fetch_assoc() : null;
            $info_stmt->close();

            if (!$info) {
                $_SESSION['error_message'] = "Kader tidak ditemukan.";
                break;
            }

            // Reset rate-limit login (konsisten dengan change_password).
            $upd = $conn->prepare(
                "UPDATE users SET status = 'active',
                 login_attempts = 0, last_attempt = NULL, updated_at = NOW()
                 WHERE id = ? AND role = 'kader' AND status = 'inactive'"
            );
            if (!$upd) {
                error_log("[SokAnak] settings reactivate_user prepare failed: " . $conn->error);
                $_SESSION['error_message'] = "Layanan sedang tidak tersedia.";
                break;
            }
            $upd->bind_param("i", $user_id);
            [$upd_ok, $upd_errno] = safe_execute($upd, $conn);
            $affected = $upd->affected_rows;
            $upd->close();

            if ($upd_ok && $affected > 0) {
                // Audit log: marker status change + rate limit reset.
                $old_data = safe_json($info);
                $new_data = safe_json([
                    'action'         => 'reactivate_user',
                    'status'         => 'active',
                    'login_attempts' => 0,
                    'last_attempt'   => null,
                ]);
                $log = $conn->prepare(
                    "INSERT INTO logs (user_id, action, table_name, record_id, old_data, new_data, ip_address, user_agent)
                     VALUES (?, 'REACTIVATE', 'users', ?, ?, ?, ?, ?)"
                );
                if ($log) {
                    $log->bind_param("iissss", $current_uid, $user_id, $old_data, $new_data, $ip, $ua);
                    safe_execute($log, $conn);
                    $log->close();
                }
                $_SESSION['success_message'] = "User kader berhasil diaktifkan kembali. Rate limit login kader telah di-reset.";
                $action_ok = true;
            } elseif ($upd_ok && $affected === 0) {
                $_SESSION['error_message'] = "Kader tidak ditemukan atau sudah aktif.";
            } else {
                error_log("[SokAnak] settings reactivate_user failed: errno=$upd_errno");
                $_SESSION['error_message'] = "Gagal mengaktifkan kader. Coba lagi nanti.";
            }
            break;
    }

    // Rotate CSRF setelah aksi sukses.
    if ($action_ok) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    header("Location: settings.php");
    exit();
}

// ===== Query data =====
$query = "SELECT id, username, nama_lengkap, desa, kecamatan, status, last_login, must_change_password, created_at
          FROM users WHERE role = 'kader' ORDER BY created_at DESC";
$result = mysqli_query($conn, $query);

$total_kader    = 0;
$active_kader   = 0;
$inactive_kader = 0;
$users          = [];

if ($result) {
    while ($u = mysqli_fetch_assoc($result)) {
        $users[] = $u;
        $total_kader++;
        if ($u['status'] === 'active') $active_kader++;
        else                           $inactive_kader++;
    }
}

$page_title = "Manajemen Kader";
include 'includes/header.php';
?>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">

    <!-- Header -->
    <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">Manajemen Kader</h1>
            <p class="mt-2 text-sm text-ink-600">Kelola akun kader posyandu dan akses wilayah.</p>
        </div>
        <button type="button" onclick="openAddUserModal()"
            class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            <?php echo sok_icon('plus', 'h-4 w-4'); ?>
            Tambah Kader
        </button>
    </div>

    <!-- Flash -->
    <?php if ($success_message): ?>
        <div role="status" class="mb-6 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
            <?php echo sok_icon('check-circle', 'mt-0.5 h-4 w-4 shrink-0'); ?>
            <span><?php echo htmlspecialchars($success_message, ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div role="alert" class="mb-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            <?php echo sok_icon('alert', 'mt-0.5 h-4 w-4 shrink-0'); ?>
            <span><?php echo htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    <?php endif; ?>

    <!-- Stat cards — breakpoint md sudah cukup karena md (768px) = lebar
         content saat sidebar app-mode di lg. -->
    <div class="mb-6 grid grid-cols-1 gap-4 md:grid-cols-3">
        <div class="rounded-2xl border border-ink-200 bg-white p-5 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                    <?php echo sok_icon('users', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Total Kader</p>
                    <p class="mt-0.5 text-2xl font-bold text-ink-900"><?php echo number_format($total_kader, 0, ',', '.'); ?></p>
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-ink-200 bg-white p-5 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                    <?php echo sok_icon('check-circle', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Kader Aktif</p>
                    <p class="mt-0.5 text-2xl font-bold text-ink-900"><?php echo number_format($active_kader, 0, ',', '.'); ?></p>
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-ink-200 bg-white p-5 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-ink-100 text-ink-600">
                    <?php echo sok_icon('x-circle', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Kader Nonaktif</p>
                    <p class="mt-0.5 text-2xl font-bold text-ink-900"><?php echo number_format($inactive_kader, 0, ',', '.'); ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Table -->
    <div class="overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-soft">
        <div class="border-b border-ink-100 px-6 py-4">
            <h2 class="text-base font-semibold text-ink-900">Daftar Kader Posyandu</h2>
            <p class="mt-0.5 text-xs text-ink-500"><?php echo number_format($total_kader, 0, ',', '.'); ?> kader terdaftar</p>
        </div>

        <?php if (empty($users)): ?>
            <div class="p-12 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-ink-50 text-ink-400">
                    <?php echo sok_icon('users', 'h-6 w-6'); ?>
                </div>
                <p class="mt-3 text-sm font-medium text-ink-700">Belum ada kader terdaftar</p>
                <p class="mt-1 text-xs text-ink-500">Klik "Tambah Kader" untuk mulai.</p>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-ink-100">
                    <thead class="bg-ink-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-ink-500">Kader</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-ink-500">Wilayah</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-ink-500">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-ink-500">Login Terakhir</th>
                            <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-ink-500">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100 bg-white">
                        <?php foreach ($users as $user):
                            $is_active = ($user['status'] === 'active');
                            $initials  = strtoupper(mb_substr($user['nama_lengkap'] ?? 'U', 0, 1));
                        ?>
                            <tr class="hover:bg-ink-50/50">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-500 text-sm font-semibold text-white">
                                            <?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-semibold text-ink-900"><?php echo htmlspecialchars($user['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?></p>
                                            <p class="truncate text-xs text-ink-500">@<?php echo htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8'); ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <p class="text-sm text-ink-900"><?php echo htmlspecialchars($user['desa'], ENT_QUOTES, 'UTF-8'); ?></p>
                                    <p class="text-xs text-ink-500"><?php echo htmlspecialchars($user['kecamatan'], ENT_QUOTES, 'UTF-8'); ?></p>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if ($is_active): ?>
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-200">
                                            <span class="inline-flex h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                            Aktif
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-ink-100 px-2.5 py-0.5 text-xs font-medium text-ink-600 ring-1 ring-ink-200">
                                            <span class="inline-flex h-1.5 w-1.5 rounded-full bg-ink-400"></span>
                                            Nonaktif
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($user['must_change_password'])): ?>
                                        <span class="mt-1.5 block text-xs font-medium text-amber-700">Wajib ganti password</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-ink-600">
                                    <?php echo $user['last_login'] ? htmlspecialchars(date('d M Y, H:i', strtotime($user['last_login'])), ENT_QUOTES, 'UTF-8') : 'Belum login'; ?>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <div class="inline-flex items-center gap-1">
                                        <button type="button"
                                            onclick="openEditUserModal(<?php echo (int) $user['id']; ?>, <?php echo htmlspecialchars(json_encode($user['nama_lengkap'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode($user['username'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode($user['desa'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode($user['kecamatan'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); ?>)"
                                            class="rounded-lg p-2 text-ink-500 transition-colors hover:bg-ink-100 hover:text-ink-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                            title="Edit data" aria-label="Edit <?php echo htmlspecialchars($user['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo sok_icon('edit', 'h-4 w-4'); ?>
                                        </button>
                                        <button type="button"
                                            onclick="openChangePasswordModal(<?php echo (int) $user['id']; ?>, <?php echo htmlspecialchars(json_encode($user['username'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode($user['nama_lengkap'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); ?>)"
                                            class="rounded-lg p-2 text-amber-600 transition-colors hover:bg-amber-50 hover:text-amber-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600"
                                            title="Ubah password" aria-label="Ubah password <?php echo htmlspecialchars($user['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo sok_icon('key', 'h-4 w-4'); ?>
                                        </button>
                                        <?php if ($is_active): ?>
                                            <button type="button"
                                                onclick="confirmUserAction('delete_user', <?php echo (int) $user['id']; ?>, <?php echo htmlspecialchars(json_encode($user['nama_lengkap'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); ?>)"
                                                class="rounded-lg p-2 text-red-600 transition-colors hover:bg-red-50 hover:text-red-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600"
                                                title="Nonaktifkan" aria-label="Nonaktifkan <?php echo htmlspecialchars($user['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo sok_icon('trash', 'h-4 w-4'); ?>
                                            </button>
                                        <?php else: ?>
                                            <button type="button"
                                                onclick="confirmUserAction('reactivate_user', <?php echo (int) $user['id']; ?>, <?php echo htmlspecialchars(json_encode($user['nama_lengkap'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); ?>)"
                                                class="rounded-lg p-2 text-emerald-600 transition-colors hover:bg-emerald-50 hover:text-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                                                title="Aktifkan kembali" aria-label="Aktifkan kembali <?php echo htmlspecialchars($user['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo sok_icon('user-check', 'h-4 w-4'); ?>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal: tambah kader -->
<div id="addUserModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/70 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="addUserTitle">
    <div class="relative mx-auto my-4 w-full max-w-md">
        <div class="flex max-h-[90vh] flex-col overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-4 border-b border-ink-200 bg-ink-50 px-6 py-4">
                <div>
                    <h3 id="addUserTitle" class="text-lg font-bold text-ink-900">Tambah Kader Baru</h3>
                    <p class="mt-0.5 text-xs text-ink-500">Kader akan diminta ganti password saat login pertama.</p>
                </div>
                <button type="button" onclick="closeModal('addUserModal')" class="shrink-0 rounded-lg p-2 text-ink-500 transition-colors hover:bg-ink-100 hover:text-ink-700" aria-label="Tutup">
                    <?php echo sok_icon('x', 'h-5 w-5'); ?>
                </button>
            </div>

            <form method="POST" action="settings.php" class="flex-1 overflow-y-auto">
                <div class="space-y-4 p-6">
                    <input type="hidden" name="action" value="add_user">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                    <div>
                        <label for="add_username" class="block text-sm font-medium text-ink-700">Username</label>
                        <input type="text" id="add_username" name="username" required minlength="4" maxlength="50"
                            pattern="[a-zA-Z0-9_\.\-]{4,50}"
                            class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 text-sm text-ink-900 placeholder-ink-400 shadow-soft focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10"
                            placeholder="4–50 karakter, tanpa spasi"
                            autocapitalize="off" autocorrect="off" spellcheck="false" autocomplete="off">
                        <p class="mt-1.5 text-xs text-ink-500">Huruf, angka, titik, strip, atau garis bawah.</p>
                    </div>

                    <div>
                        <label for="add_nama" class="block text-sm font-medium text-ink-700">Nama lengkap</label>
                        <input type="text" id="add_nama" name="nama_lengkap" required maxlength="100"
                            class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 text-sm text-ink-900 placeholder-ink-400 shadow-soft focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10"
                            placeholder="Sesuai KTP" autocomplete="off">
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="add_kecamatan" class="block text-sm font-medium text-ink-700">Kecamatan</label>
                            <select id="add_kecamatan" name="kecamatan" required
                                class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                                <option value="">Pilih kecamatan</option>
                                <?php foreach ($kecamatan_list as $kec): ?>
                                    <option value="<?php echo htmlspecialchars($kec, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($kec, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="add_desa" class="block text-sm font-medium text-ink-700">Desa</label>
                            <select id="add_desa" name="desa" required
                                class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10 disabled:cursor-not-allowed disabled:bg-ink-50">
                                <option value="">Pilih desa</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="add_password" class="block text-sm font-medium text-ink-700">Password</label>
                        <div class="relative mt-1.5">
                            <input type="password" id="add_password" name="password" required minlength="8"
                                class="block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 pr-11 text-sm text-ink-900 placeholder-ink-400 shadow-soft focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10"
                                placeholder="Min. 8 karakter, huruf + angka" autocomplete="new-password">
                            <button type="button" data-toggle-password="add_password"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-ink-400 hover:text-ink-600 focus:outline-none focus-visible:text-brand-600" aria-label="Tampilkan password">
                                <span data-eye-show><?php echo sok_icon('eye', 'h-4 w-4'); ?></span>
                                <span data-eye-hide class="hidden"><?php echo sok_icon('eye-off', 'h-4 w-4'); ?></span>
                            </button>
                        </div>
                        <p class="mt-1.5 text-xs text-ink-500">Minimal 8 karakter, mengandung huruf dan angka.</p>
                    </div>

                    <div>
                        <label for="add_confirm" class="block text-sm font-medium text-ink-700">Konfirmasi password</label>
                        <div class="relative mt-1.5">
                            <input type="password" id="add_confirm" name="confirm_password" required minlength="8"
                                class="block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 pr-11 text-sm text-ink-900 placeholder-ink-400 shadow-soft focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10"
                                placeholder="Ulangi password" autocomplete="new-password">
                            <button type="button" data-toggle-password="add_confirm"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-ink-400 hover:text-ink-600 focus:outline-none focus-visible:text-brand-600" aria-label="Tampilkan konfirmasi password">
                                <span data-eye-show><?php echo sok_icon('eye', 'h-4 w-4'); ?></span>
                                <span data-eye-hide class="hidden"><?php echo sok_icon('eye-off', 'h-4 w-4'); ?></span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-ink-200 bg-ink-50 px-6 py-4">
                    <button type="button" onclick="closeModal('addUserModal')" class="rounded-lg border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">Batal</button>
                    <button type="submit" class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-semibold text-white shadow-soft hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">Tambah Kader</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: edit kader -->
<div id="editUserModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/70 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="editUserTitle">
    <div class="relative mx-auto my-4 w-full max-w-md">
        <div class="flex max-h-[90vh] flex-col overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-4 border-b border-ink-200 bg-ink-50 px-6 py-4">
                <h3 id="editUserTitle" class="text-lg font-bold text-ink-900">Edit Data Kader</h3>
                <button type="button" onclick="closeModal('editUserModal')" class="shrink-0 rounded-lg p-2 text-ink-500 hover:bg-ink-100 hover:text-ink-700" aria-label="Tutup">
                    <?php echo sok_icon('x', 'h-5 w-5'); ?>
                </button>
            </div>

            <form method="POST" action="settings.php" class="flex-1 overflow-y-auto">
                <div class="space-y-4 p-6">
                    <input type="hidden" name="action" value="edit_user">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="user_id" id="edit_user_id">

                    <div>
                        <label class="block text-sm font-medium text-ink-700">Username</label>
                        <input type="text" id="edit_username" disabled
                            class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-ink-50 px-3.5 py-2.5 text-sm text-ink-600">
                    </div>

                    <div>
                        <label for="edit_nama_lengkap" class="block text-sm font-medium text-ink-700">Nama lengkap</label>
                        <input type="text" id="edit_nama_lengkap" name="edit_nama_lengkap" required maxlength="100"
                            class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="edit_kecamatan" class="block text-sm font-medium text-ink-700">Kecamatan</label>
                            <select id="edit_kecamatan" name="edit_kecamatan" required
                                class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                                <option value="">Pilih kecamatan</option>
                                <?php foreach ($kecamatan_list as $kec): ?>
                                    <option value="<?php echo htmlspecialchars($kec, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($kec, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="edit_desa" class="block text-sm font-medium text-ink-700">Desa</label>
                            <select id="edit_desa" name="edit_desa" required
                                class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10 disabled:cursor-not-allowed disabled:bg-ink-50">
                                <option value="">Pilih desa</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-ink-200 bg-ink-50 px-6 py-4">
                    <button type="button" onclick="closeModal('editUserModal')" class="rounded-lg border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">Batal</button>
                    <button type="submit" class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-semibold text-white shadow-soft hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: reset password kader -->
<div id="changePasswordModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/70 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="changePasswordTitle">
    <div class="relative mx-auto my-4 w-full max-w-md">
        <div class="flex max-h-[90vh] flex-col overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-4 border-b border-ink-200 bg-ink-50 px-6 py-4">
                <div>
                    <h3 id="changePasswordTitle" class="text-lg font-bold text-ink-900">Reset Password Kader</h3>
                    <p class="mt-0.5 text-xs text-ink-500">Kader akan diminta ganti password saat login berikutnya.</p>
                </div>
                <button type="button" onclick="closeModal('changePasswordModal')" class="shrink-0 rounded-lg p-2 text-ink-500 hover:bg-ink-100 hover:text-ink-700" aria-label="Tutup">
                    <?php echo sok_icon('x', 'h-5 w-5'); ?>
                </button>
            </div>

            <form method="POST" action="settings.php" class="flex-1 overflow-y-auto">
                <div class="space-y-4 p-6">
                    <input type="hidden" name="action" value="change_password">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="user_id" id="change_user_id">

                    <div>
                        <label class="block text-sm font-medium text-ink-700">Kader</label>
                        <input type="text" id="change_target_name" disabled
                            class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-ink-50 px-3.5 py-2.5 text-sm text-ink-600">
                    </div>

                    <div>
                        <label for="change_password" class="block text-sm font-medium text-ink-700">Password baru</label>
                        <div class="relative mt-1.5">
                            <input type="password" id="change_password" name="new_password" required minlength="8"
                                class="block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 pr-11 text-sm text-ink-900 placeholder-ink-400 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10"
                                placeholder="Min. 8 karakter, huruf + angka" autocomplete="new-password">
                            <button type="button" data-toggle-password="change_password"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-ink-400 hover:text-ink-600 focus:outline-none focus-visible:text-brand-600" aria-label="Tampilkan password">
                                <span data-eye-show><?php echo sok_icon('eye', 'h-4 w-4'); ?></span>
                                <span data-eye-hide class="hidden"><?php echo sok_icon('eye-off', 'h-4 w-4'); ?></span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="change_confirm" class="block text-sm font-medium text-ink-700">Konfirmasi password</label>
                        <div class="relative mt-1.5">
                            <input type="password" id="change_confirm" name="confirm_new_password" required minlength="8"
                                class="block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 pr-11 text-sm text-ink-900 placeholder-ink-400 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10"
                                placeholder="Ulangi password" autocomplete="new-password">
                            <button type="button" data-toggle-password="change_confirm"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-ink-400 hover:text-ink-600 focus:outline-none focus-visible:text-brand-600" aria-label="Tampilkan konfirmasi password">
                                <span data-eye-show><?php echo sok_icon('eye', 'h-4 w-4'); ?></span>
                                <span data-eye-hide class="hidden"><?php echo sok_icon('eye-off', 'h-4 w-4'); ?></span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-ink-200 bg-ink-50 px-6 py-4">
                    <button type="button" onclick="closeModal('changePasswordModal')" class="rounded-lg border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">Batal</button>
                    <button type="submit" class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-semibold text-white shadow-soft hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">Reset Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: konfirmasi aksi (nonaktifkan / aktifkan) -->
<div id="confirmModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/70 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
    <div class="relative mx-auto my-4 w-full max-w-sm">
        <div class="rounded-2xl border border-ink-200 bg-white p-6 text-center shadow-2xl">
            <div id="confirmIcon" class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-amber-50 text-amber-600 ring-1 ring-amber-200">
                <?php echo sok_icon('alert', 'h-6 w-6'); ?>
            </div>
            <h3 id="confirmTitle" class="mt-3 text-base font-semibold text-ink-900">Konfirmasi</h3>
            <p id="confirmMessage" class="mt-2 text-sm text-ink-600">Apakah Anda yakin?</p>

            <form method="POST" action="settings.php" id="confirmForm" class="mt-6 flex justify-center gap-2">
                <input type="hidden" name="action" id="confirm_action">
                <input type="hidden" name="user_id" id="confirm_user_id">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <button type="button" onclick="closeModal('confirmModal')" class="rounded-lg border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 hover:bg-ink-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink-600">Batal</button>
                <button type="submit" id="confirmBtn" class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-semibold text-white shadow-soft hover:bg-brand-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">Ya, Lanjutkan</button>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    // ===== Modal management dengan focus trap =====
    var DESA_BY_KEC = <?php echo json_encode($desa_list, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var activeModal = null;
    var lastFocused = null;

    function focusables(el) {
        return el.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
    }

    function openModal(id) {
        var m = document.getElementById(id);
        if (!m) return;
        lastFocused = document.activeElement;
        m.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        activeModal = m;
        document.addEventListener('keydown', onKeydown);
        var f = focusables(m);
        if (f.length) setTimeout(function () { f[0].focus(); }, 50);
    }

    function closeModal(id) {
        var m = document.getElementById(id);
        if (!m) return;
        m.classList.add('hidden');
        document.body.style.overflow = '';
        if (activeModal === m) {
            activeModal = null;
            document.removeEventListener('keydown', onKeydown);
        }
        if (lastFocused && typeof lastFocused.focus === 'function') {
            lastFocused.focus();
        }
    }

    function onKeydown(e) {
        if (!activeModal) return;
        if (e.key === 'Escape') {
            closeModal(activeModal.id);
            return;
        }
        if (e.key !== 'Tab') return;

        var f = focusables(activeModal);
        if (!f.length) return;
        var first = f[0];
        var last  = f[f.length - 1];

        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault(); last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault(); first.focus();
        }
    }

    // Klik backdrop → tutup modal.
    ['addUserModal', 'editUserModal', 'changePasswordModal', 'confirmModal'].forEach(function (id) {
        var m = document.getElementById(id);
        if (!m) return;
        m.addEventListener('click', function (e) {
            if (e.target === m) closeModal(id);
        });
    });

    // ===== Password toggle (generic) =====
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var targetId = btn.getAttribute('data-toggle-password');
            var input = document.getElementById(targetId);
            if (!input) return;
            var isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            var showIcon = btn.querySelector('[data-eye-show]');
            var hideIcon = btn.querySelector('[data-eye-hide]');
            if (showIcon) showIcon.classList.toggle('hidden', isHidden);
            if (hideIcon) hideIcon.classList.toggle('hidden', !isHidden);
            btn.setAttribute('aria-label', isHidden ? 'Sembunyikan password' : 'Tampilkan password');
        });
    });

    // ===== Dropdown desa dinamis (kecamatan → desa) =====
    function updateDesa(kecSelect, desaSelect, selectedDesa) {
        desaSelect.innerHTML = '<option value="">Pilih desa</option>';
        var kec = kecSelect.value;
        if (kec && DESA_BY_KEC[kec]) {
            DESA_BY_KEC[kec].forEach(function (d) {
                var opt = document.createElement('option');
                opt.value = d;
                opt.textContent = d;
                if (selectedDesa && d === selectedDesa) opt.selected = true;
                desaSelect.appendChild(opt);
            });
            desaSelect.disabled = false;
        } else {
            desaSelect.disabled = true;
        }
    }

    var addKec  = document.getElementById('add_kecamatan');
    var addDesa = document.getElementById('add_desa');
    if (addKec && addDesa) {
        addKec.addEventListener('change', function () { updateDesa(addKec, addDesa, null); });
    }

    var editKec  = document.getElementById('edit_kecamatan');
    var editDesa = document.getElementById('edit_desa');
    if (editKec && editDesa) {
        editKec.addEventListener('change', function () { updateDesa(editKec, editDesa, null); });
    }

    // ===== Public actions =====
    window.openAddUserModal = function () {
        var f = document.querySelector('#addUserModal form');
        if (f) f.reset();
        if (addKec && addDesa) {
            addKec.value = '';
            addDesa.innerHTML = '<option value="">Pilih desa</option>';
            addDesa.disabled = true;
        }
        openModal('addUserModal');
    };

    window.openEditUserModal = function (userId, nama, username, desa, kecamatan) {
        document.getElementById('edit_user_id').value       = userId;
        document.getElementById('edit_nama_lengkap').value = nama;
        document.getElementById('edit_username').value       = username;

        if (editKec && editDesa) {
            editKec.value = kecamatan;
            updateDesa(editKec, editDesa, desa);
        }

        openModal('editUserModal');
    };

    window.openChangePasswordModal = function (userId, username, nama) {
        document.getElementById('change_user_id').value     = userId;
        document.getElementById('change_target_name').value = nama + ' (@' + username + ')';
        var f = document.querySelector('#changePasswordModal form');
        if (f) {
            f.querySelectorAll('input:not([type=hidden])').forEach(function (i) { i.value = ''; });
        }
        openModal('changePasswordModal');
    };

    // Konfirmasi aksi (nonaktifkan/aktifkan) — warna & label menyesuaikan.
    window.confirmUserAction = function (action, userId, nama) {
        var isDeactivate = (action === 'delete_user');
        document.getElementById('confirm_action').value  = action;
        document.getElementById('confirm_user_id').value = userId;
        document.getElementById('confirmTitle').textContent = isDeactivate ? 'Nonaktifkan Kader' : 'Aktifkan Kembali Kader';
        document.getElementById('confirmMessage').textContent = isDeactivate
            ? 'Nonaktifkan "' + nama + '"? Kader tidak akan bisa login sampai diaktifkan kembali.'
            : 'Aktifkan kembali "' + nama + '"?';

        var iconWrapper = document.getElementById('confirmIcon');
        var btn = document.getElementById('confirmBtn');

        if (isDeactivate) {
            iconWrapper.className = 'mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-red-50 text-red-600 ring-1 ring-red-200';
            btn.textContent = 'Nonaktifkan';
            btn.className = 'rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow-soft hover:bg-red-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600';
        } else {
            iconWrapper.className = 'mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 ring-1 ring-emerald-200';
            btn.textContent = 'Aktifkan';
            btn.className = 'rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-soft hover:bg-emerald-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600';
        }

        openModal('confirmModal');
    };

    // Expose closeModal untuk tombol inline onclick di markup.
    window.closeModal = closeModal;
})();
</script>

<?php include 'includes/footer.php'; ?>