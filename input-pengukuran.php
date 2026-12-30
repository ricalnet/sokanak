<?php
/**
 * input-pengukuran.php — Sok!Anak
 *
 * Form input pengukuran baru (tanggal, BB, PB, LK, LL, foto, catatan).
 * Mendukung dua sumber foto (upload file / webcam via base64), sinkron
 * dari sensor IoT (AJAX opsional), serta field-level a11y dengan
 * auto-focus setelah redirect.
 *
 * Dependensi:
 *  - config/database.php       : $conn, check_login(), is_kader().
 *  - includes/upload_helper.php: safe_upload_unlink() untuk cleanup.
 *  - includes/svg_icons.php    : sok_icon() (77 ikon terpusat).
 *  - includes/helpers.php      : sok_sync_anak_from_latest_pengukuran()
 *                                untuk refresh cache kolom anak setelah INSERT.
 *  - includes/who_lms.php      : (opsional) formatUsiaDisplay / hitungUsiaBulanWHO.
 *  - includes/header.php / footer.php : layout app-mode.
 *
 * Alur POST (POST → redirect → GET, agar retensi & auto-focus konsisten):
 *  1. CSRF.
 *  2. Validasi required + format tanggal (tidak boleh besok).
 *  3. Scope check anak (kader hanya desa sendiri).
 *  4. Validasi numerik (range di $RANGE; pesan locale ID).
 *  5. Rate limit 30 percobaan / 60 detik.
 *  6. Siapkan folder uploads, verifikasi writable.
 *  7. Foto: webcam base64 (prioritas) atau file upload. MIME dari isi.
 *  8. Pre-check duplikat tanggal (anak_id + tanggal).
 *  9. INSERT; tangani race 1062; sinkronkan cache anak (safe-fail).
 * 10. Gagal: cleanup file, flash error + field + form data ke session,
 *     redirect agar GET dapat auto-focus ke field yang salah.
 *
 * Catatan layout: grid 1 → xl:3 (bukan lg) agar kolom tidak squished
 * saat sidebar app-mode terlihat (content = 768px di lg).
 */

require_once 'config/database.php';
require_once __DIR__ . '/includes/upload_helper.php';
require_once __DIR__ . '/includes/svg_icons.php';
require_once __DIR__ . '/includes/helpers.php';

check_login();

if (file_exists(__DIR__ . '/includes/who_lms.php')) {
    require_once __DIR__ . '/includes/who_lms.php';
}

// ============================================================
// State & konstanta
// ============================================================
$user_id       = (int) $_SESSION['user_id'];
$user_desa     = $_SESSION['desa'] ?? '';
$is_kader_user = is_kader();

$selected_anak_id = isset($_GET['anak_id']) ? (int) $_GET['anak_id'] : 0;

// Flash + form retention dari redirect sebelumnya.
$flash_success = $_SESSION['input_pengukuran_success'] ?? '';
$flash_error   = $_SESSION['input_pengukuran_error']   ?? '';
$error_field   = $_SESSION['input_pengukuran_error_field'] ?? '';
$form_data     = $_SESSION['input_pengukuran_data']    ?? [];
unset(
    $_SESSION['input_pengukuran_success'],
    $_SESSION['input_pengukuran_error'],
    $_SESSION['input_pengukuran_error_field'],
    $_SESSION['input_pengukuran_data']
);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$RANGE = [
    'berat_badan'    => [0.5, 35.0],
    'panjang_badan'  => [30.0, 120.0],
    'lingkar_kepala' => [25.0, 60.0],
    'lingkar_lengan' => [5.0, 30.0],
];

$ALLOWED_MIMES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

$MAX_UPLOAD_BYTES   = 2 * 1024 * 1024;
$MAX_BASE64_STR_LEN = 3 * 1024 * 1024;

$UPLOAD_ERR_MESSAGES = [
    UPLOAD_ERR_INI_SIZE   => 'File terlalu besar untuk server.',
    UPLOAD_ERR_FORM_SIZE  => 'File terlalu besar.',
    UPLOAD_ERR_PARTIAL    => 'Upload tidak selesai. Coba lagi.',
    UPLOAD_ERR_NO_TMP_DIR => 'Server tidak siap. Hubungi administrator.',
    UPLOAD_ERR_CANT_WRITE => 'Server tidak bisa menyimpan file.',
    UPLOAD_ERR_EXTENSION  => 'Upload diblokir oleh server.',
];

// ============================================================
// Handler POST
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $post_error  = '';
    $foto_path   = '';
    $post_error_field = '';

    $in_anak_id   = (int) ($_POST['anak_id'] ?? 0);
    $in_tanggal   = trim((string) ($_POST['tanggal_pengukuran'] ?? ''));
    $in_bb        = trim((string) ($_POST['berat_badan'] ?? ''));
    $in_pb        = trim((string) ($_POST['panjang_badan'] ?? ''));
    $in_lk        = trim((string) ($_POST['lingkar_kepala'] ?? ''));
    $in_ll        = trim((string) ($_POST['lingkar_lengan'] ?? ''));
    $in_catatan   = trim((string) ($_POST['catatan'] ?? ''));

    // Simpan input untuk retensi saat redirect error.
    $form_data_keep = [
        'anak_id'            => $in_anak_id,
        'tanggal_pengukuran' => $in_tanggal,
        'berat_badan'        => $in_bb,
        'panjang_badan'      => $in_pb,
        'lingkar_kepala'     => $in_lk,
        'lingkar_lengan'     => $in_ll,
        'catatan'            => $in_catatan,
    ];

    // 1. CSRF.
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])) {
        $post_error = "Sesi tidak valid. Silakan muat ulang halaman.";
    }

    // 2. Required fields.
    if ($post_error === '' && $in_anak_id <= 0) {
        $post_error       = "Pilih anak terlebih dahulu.";
        $post_error_field = 'anak_id';
    }
    if ($post_error === '' && $in_tanggal === '') {
        $post_error       = "Tanggal pengukuran wajib diisi.";
        $post_error_field = 'tanggal_pengukuran';
    }

    // 3. Format tanggal + tidak boleh besok/masa depan.
    if ($post_error === '') {
        $d = DateTime::createFromFormat('Y-m-d', $in_tanggal);
        if (!$d || $d->format('Y-m-d') !== $in_tanggal) {
            $post_error       = "Format tanggal tidak valid.";
            $post_error_field = 'tanggal_pengukuran';
        } else {
            $besok = new DateTime('tomorrow');
            if ($d > $besok) {
                $post_error       = "Tanggal pengukuran tidak boleh di masa depan.";
                $post_error_field = 'tanggal_pengukuran';
            }
        }
    }

    // 4. Scope check anak (kader hanya desa sendiri).
    $anak_row = null;
    if ($post_error === '') {
        if ($is_kader_user) {
            $stmt = $conn->prepare("SELECT id, nama_anak FROM anak WHERE id = ? AND desa = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("is", $in_anak_id, $user_desa);
                $stmt->execute();
                $res = $stmt->get_result();
                $anak_row = $res ? $res->fetch_assoc() : null;
                $stmt->close();
            }
        } else {
            $stmt = $conn->prepare("SELECT id, nama_anak FROM anak WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $in_anak_id);
                $stmt->execute();
                $res = $stmt->get_result();
                $anak_row = $res ? $res->fetch_assoc() : null;
                $stmt->close();
            }
        }
        if (!$anak_row) {
            $post_error       = "Data anak tidak ditemukan atau tidak dapat diakses.";
            $post_error_field = 'anak_id';
        }
    }

    // 5. Validasi numerik. Pesan pakai locale ID (koma desimal).
    $bb = $pb = $lk = $ll = null;
    if ($post_error === '') {
        $validate_num = function ($raw, $label, $unit, $min, $max, $field_name) use (&$post_error, &$post_error_field) {
            if ($raw === '') return null;
            if (!is_numeric($raw)) {
                $post_error       = "{$label} harus berupa angka.";
                $post_error_field = $field_name;
                return null;
            }
            $val = (float) $raw;
            if ($val < $min || $val > $max) {
                $post_error = sprintf(
                    "%s harus antara %s dan %s %s.",
                    $label,
                    rtrim(rtrim(number_format($min, 2, ',', '.'), '0'), ','),
                    rtrim(rtrim(number_format($max, 2, ',', '.'), '0'), ','),
                    $unit
                );
                $post_error_field = $field_name;
                return null;
            }
            return $val;
        };

        $bb = $validate_num($in_bb, 'Berat badan', 'kg', $RANGE['berat_badan'][0], $RANGE['berat_badan'][1], 'berat_badan');
        if ($post_error === '') $pb = $validate_num($in_pb, 'Panjang badan', 'cm', $RANGE['panjang_badan'][0], $RANGE['panjang_badan'][1], 'panjang_badan');
        if ($post_error === '') $lk = $validate_num($in_lk, 'Lingkar kepala', 'cm', $RANGE['lingkar_kepala'][0], $RANGE['lingkar_kepala'][1], 'lingkar_kepala');
        if ($post_error === '') $ll = $validate_num($in_ll, 'Lingkar lengan', 'cm', $RANGE['lingkar_lengan'][0], $RANGE['lingkar_lengan'][1], 'lingkar_lengan');
    }

    // 6. Rate limit 30 percobaan per 60 detik.
    if ($post_error === '') {
        if (!isset($_SESSION['pengukuran_attempts'])) {
            $_SESSION['pengukuran_attempts'] = 0;
            $_SESSION['pengukuran_window']   = time();
        }
        if (time() - $_SESSION['pengukuran_window'] > 60) {
            $_SESSION['pengukuran_attempts'] = 0;
            $_SESSION['pengukuran_window']   = time();
        }
        if ($_SESSION['pengukuran_attempts'] >= 30) {
            $post_error = "Terlalu banyak percobaan input. Tunggu 1 menit lagi.";
        } else {
            $_SESSION['pengukuran_attempts']++;
        }
    }

    // 7. Siapkan folder uploads dan pastikan writable.
    $target_dir = __DIR__ . '/uploads/pengukuran/';
    if ($post_error === '') {
        if (!is_dir($target_dir)) {
            @mkdir($target_dir, 0755, true);
        }
        if (!is_dir($target_dir) || !is_writable($target_dir)) {
            $post_error = "Folder uploads tidak tersedia. Hubungi administrator.";
        }
    }

    // 8. Foto webcam (base64). Prioritas di atas file upload jika keduanya ada.
    if ($post_error === '' && !empty($_POST['webcam_photo'])) {
        $webcam_raw = (string) $_POST['webcam_photo'];

        if (strlen($webcam_raw) > $MAX_BASE64_STR_LEN) {
            $post_error = "Ukuran foto terlalu besar. Maksimal 2 MB.";
        } elseif (!preg_match('#^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=]+)$#', $webcam_raw, $m)) {
            $post_error = "Format foto webcam tidak valid. Gunakan JPEG, PNG, atau WebP.";
        } else {
            $binary = base64_decode($m[2], true);
            if ($binary === false || strlen($binary) > $MAX_UPLOAD_BYTES) {
                $post_error = "Ukuran foto webcam tidak valid (maks. 2 MB).";
            } elseif (strlen($binary) < 100) {
                $post_error = "Foto webcam terlalu kecil atau korup.";
            } else {
                // Verifikasi MIME dari isi file, bukan dari deklarasi data URL.
                $info = @getimagesizefromstring($binary);
                if (!$info || !isset($ALLOWED_MIMES[$info['mime']])) {
                    $post_error = "Isi foto bukan JPEG/PNG/WebP yang valid.";
                } elseif ($m[1] !== $info['mime']) {
                    $post_error = "Deklarasi MIME tidak cocok dengan isi foto.";
                } else {
                    $ext    = $ALLOWED_MIMES[$info['mime']];
                    $fname  = bin2hex(random_bytes(16)) . '.' . $ext;
                    $target = $target_dir . $fname;
                    if (file_put_contents($target, $binary) === false) {
                        $post_error = "Gagal menyimpan foto. Hubungi administrator.";
                    } else {
                        @chmod($target, 0644);
                        $foto_path = 'uploads/pengukuran/' . $fname;
                    }
                }
            }
        }
    }

    // 9. File upload (jika webcam tidak dipakai).
    if ($post_error === '' && $foto_path === '' && isset($_FILES['foto_pengukuran'])
        && is_array($_FILES['foto_pengukuran'])
        && ($_FILES['foto_pengukuran']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {

        $f = $_FILES['foto_pengukuran'];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $post_error = $UPLOAD_ERR_MESSAGES[$f['error']] ?? "Gagal mengunggah file.";
        } elseif (!is_uploaded_file($f['tmp_name'])) {
            $post_error = "File upload tidak valid.";
        } elseif ($f['size'] > $MAX_UPLOAD_BYTES) {
            $post_error = "Ukuran foto terlalu besar. Maksimal 2 MB.";
        } elseif ($f['size'] < 100) {
            $post_error = "File terlalu kecil atau korup.";
        } else {
            $info = @getimagesize($f['tmp_name']);
            if (!$info || !isset($ALLOWED_MIMES[$info['mime']])) {
                $post_error = "Format file tidak didukung. Gunakan JPEG, PNG, atau WebP.";
            } else {
                $ext    = $ALLOWED_MIMES[$info['mime']];
                $fname  = bin2hex(random_bytes(16)) . '.' . $ext;
                $target = $target_dir . $fname;
                if (!move_uploaded_file($f['tmp_name'], $target)) {
                    $post_error = "Gagal menyimpan file. Hubungi administrator.";
                } else {
                    @chmod($target, 0644);
                    $foto_path = 'uploads/pengukuran/' . $fname;
                }
            }
        }
    }

    // 10. Pre-check duplikat tanggal untuk anak yang sama.
    if ($post_error === '') {
        $stmt = $conn->prepare("SELECT id FROM pengukuran WHERE anak_id = ? AND tanggal_pengukuran = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("is", $in_anak_id, $in_tanggal);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $res->num_rows > 0) {
                $post_error       = "Data pengukuran untuk tanggal ini sudah ada.";
                $post_error_field = 'tanggal_pengukuran';
            }
            $stmt->close();
        } else {
            $post_error = "Layanan sedang tidak tersedia.";
        }
    }

    // 11. INSERT + sync cache anak.
    if ($post_error === '') {
        $bb_s      = $bb !== null ? (string) $bb : null;
        $pb_s      = $pb !== null ? (string) $pb : null;
        $lk_s      = $lk !== null ? (string) $lk : null;
        $ll_s      = $ll !== null ? (string) $ll : null;
        $foto_s    = $foto_path !== '' ? $foto_path : null;
        $catatan_s = $in_catatan !== '' ? $in_catatan : null;

        $stmt = $conn->prepare(
            "INSERT INTO pengukuran
                (anak_id, tanggal_pengukuran, berat_badan, panjang_badan,
                 lingkar_kepala, lingkar_lengan, foto_pengukuran, catatan, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        if (!$stmt) {
            error_log("[SokAnak] input-pengukuran: prepare insert gagal: " . $conn->error);
            $post_error = "Layanan sedang tidak tersedia.";
        } else {
            $stmt->bind_param(
                "isssssssi",
                $in_anak_id, $in_tanggal, $bb_s, $pb_s, $lk_s, $ll_s, $foto_s, $catatan_s, $user_id
            );

            $execute_ok = false;
            try {
                $execute_ok = $stmt->execute();
            } catch (mysqli_sql_exception $e) {
                $stmt->close();
                if ($e->getCode() === 1062) {
                    // Race condition: duplikat lolos pre-check tapi ditolak UNIQUE.
                    $post_error       = "Data pengukuran untuk tanggal ini sudah ada.";
                    $post_error_field = 'tanggal_pengukuran';
                } else {
                    error_log("[SokAnak] input-pengukuran: exception: " . $e->getMessage());
                    $post_error = "Gagal menyimpan data. Coba lagi nanti.";
                }
            }

            if ($execute_ok) {
                $stmt->close();

                // Sync cache kolom anak — helper safe-fail, tidak throw.
                sok_sync_anak_from_latest_pengukuran($conn, $in_anak_id);

                $_SESSION['pengukuran_attempts'] = 0;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header("Location: riwayat-pengukuran.php?anak_id=" . $in_anak_id . "&saved=1");
                exit();
            } elseif ($post_error === '') {
                error_log("[SokAnak] input-pengukuran: execute false: " . $stmt->error);
                $stmt->close();
                $post_error = "Gagal menyimpan data. Coba lagi nanti.";
            }
        }
    }

    // 12. Gagal: cleanup file, flash, redirect (agar auto-focus konsisten
    //     saat GET). Form data + field error disimpan ke session.
    if ($post_error !== '') {
        if ($foto_path !== '') {
            safe_upload_unlink($foto_path);
        }
        $_SESSION['input_pengukuran_error']       = $post_error;
        $_SESSION['input_pengukuran_error_field'] = $post_error_field;
        $_SESSION['input_pengukuran_data']        = $form_data_keep;
        $redirect = 'input-pengukuran.php';
        if ($in_anak_id > 0) {
            $redirect .= '?anak_id=' . $in_anak_id;
        }
        header("Location: " . $redirect);
        exit();
    }
}

// ============================================================
// Daftar anak (dropdown)
// ============================================================
$result_anak = null;
if ($is_kader_user) {
    $stmt = $conn->prepare("SELECT id, nama_anak, jenis_kelamin, tgl_lahir FROM anak WHERE desa = ? ORDER BY nama_anak ASC");
    if ($stmt) {
        $stmt->bind_param("s", $user_desa);
        $stmt->execute();
        $result_anak = $stmt->get_result();
    }
} else {
    $result_anak = mysqli_query($conn, "SELECT id, nama_anak, jenis_kelamin, tgl_lahir FROM anak ORDER BY nama_anak ASC");
}
$has_anak = $result_anak && mysqli_num_rows($result_anak) > 0;

$chosen_anak_id = (int) ($form_data['anak_id'] ?? 0);
if ($chosen_anak_id <= 0) {
    $chosen_anak_id = $selected_anak_id;
}

// Helper a11y field-level error.
$border_class = function (string $field) use ($error_field): string {
    return $field === $error_field
        ? 'border-red-300 focus:border-red-500 focus:ring-red-500/10'
        : 'border-ink-200 focus:border-brand-500 focus:ring-brand-500/10';
};
$aria_invalid = function (string $field, string $help_id = '') use ($error_field): string {
    if ($field !== $error_field) {
        return $help_id !== '' ? 'aria-describedby="' . $help_id . '"' : '';
    }
    $desc = $help_id !== '' ? $help_id . ' form-error' : 'form-error';
    return 'aria-invalid="true" aria-describedby="' . $desc . '"';
};

// ============================================================
// Render
// ============================================================
$page_title = "Input Pengukuran Anak";
include 'includes/header.php';
?>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">

    <nav class="mb-4" aria-label="Breadcrumb">
        <ol class="flex flex-wrap items-center gap-1.5 text-sm text-ink-500">
            <li><a href="dashboard.php" class="transition-colors hover:text-brand-600">Dashboard</a></li>
            <li aria-hidden="true" class="text-ink-300">/</li>
            <li><a href="anak.php" class="transition-colors hover:text-brand-600">Data Anak</a></li>
            <li aria-hidden="true" class="text-ink-300">/</li>
            <li><span class="font-medium text-ink-900">Input Pengukuran</span></li>
        </ol>
    </nav>

    <div class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">Input Pengukuran Anak</h1>
        <p class="mt-2 text-sm text-ink-600">Catat hasil pengukuran berat badan, panjang badan, lingkar kepala, dan lingkar lengan.</p>
    </div>

    <?php if ($flash_error !== ''): ?>
        <div id="form-error" role="alert" class="mb-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            <?php echo sok_icon('alert-circle', 'mt-0.5 h-4 w-4 shrink-0'); ?>
            <span><?php echo htmlspecialchars($flash_error, ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    <?php endif; ?>

    <?php if ($flash_success !== ''): ?>
        <div role="status" class="mb-6 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
            <?php echo sok_icon('check-circle', 'mt-0.5 h-4 w-4 shrink-0'); ?>
            <span><?php echo htmlspecialchars($flash_success, ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    <?php endif; ?>

    <?php if (!$has_anak): ?>
        <div class="mb-6 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <?php echo sok_icon('alert-triangle', 'mt-0.5 h-5 w-5 shrink-0 text-amber-600'); ?>
            <div>
                <p class="font-semibold">Belum ada data anak di wilayah Anda.</p>
                <p class="mt-1 text-amber-800">Tambahkan data anak terlebih dahulu sebelum mencatat pengukuran.</p>
                <a href="anak-form.php?action=add" class="mt-2 inline-flex items-center gap-1.5 text-sm font-semibold text-amber-900 underline hover:text-amber-700">
                    <?php echo sok_icon('plus', 'h-3.5 w-3.5'); ?>
                    Tambah data anak
                </a>
            </div>
        </div>
    <?php endif; ?>

    <form id="pengukuranForm" method="POST" action="" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

        <!-- Layout grid 1 → xl:3 (bukan lg) agar tidak squished di bawah sidebar. -->
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">

            <div class="space-y-6 xl:col-span-2">

                <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                    <h2 class="mb-4 text-base font-semibold text-ink-900">Identitas Pengukuran</h2>
                    <div class="space-y-4">

                        <div>
                            <label for="anakSelect" class="block text-sm font-medium text-ink-700">
                                Pilih Anak <span class="text-brand-500">*</span>
                            </label>
                            <select id="anakSelect" name="anak_id" required aria-required="true"
                                <?php if (!$has_anak) echo 'disabled'; ?>
                                <?php echo $aria_invalid('anak_id'); ?>
                                class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('anak_id'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4 disabled:cursor-not-allowed disabled:bg-ink-50">
                                <option value="">— Pilih Anak —</option>
                                <?php if ($has_anak):
                                    while ($row = mysqli_fetch_assoc($result_anak)):
                                        $age_label = '';
                                        if (!empty($row['tgl_lahir'])) {
                                            if (function_exists('formatUsiaDisplay') && function_exists('hitungUsiaBulanWHO')) {
                                                $age_label = formatUsiaDisplay(hitungUsiaBulanWHO($row['tgl_lahir']));
                                            } else {
                                                try {
                                                    $diff = (new DateTime('today'))->diff(new DateTime($row['tgl_lahir']));
                                                    if ($diff->invert) {
                                                        $age_label = '';
                                                    } elseif ($diff->y > 0) {
                                                        $age_label = $diff->y . ' tahun';
                                                    } elseif ($diff->m > 0) {
                                                        $age_label = $diff->m . ' bulan';
                                                    } else {
                                                        $age_label = $diff->d . ' hari';
                                                    }
                                                } catch (Throwable $e) {}
                                            }
                                        }
                                        $jk_label = $row['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan';
                                        $is_selected = ((int) $row['id'] === $chosen_anak_id) ? 'selected' : '';
                                ?>
                                    <option value="<?php echo (int) $row['id']; ?>" <?php echo $is_selected; ?>>
                                        <?php echo htmlspecialchars($row['nama_anak'], ENT_QUOTES, 'UTF-8'); ?>
                                        (<?php echo $jk_label; ?><?php if ($age_label !== ''): ?>, <?php echo htmlspecialchars($age_label, ENT_QUOTES, 'UTF-8'); ?><?php endif; ?>)
                                    </option>
                                <?php endwhile; endif; ?>
                            </select>
                        </div>

                        <div>
                            <label for="tanggalPengukuran" class="block text-sm font-medium text-ink-700">
                                Tanggal Pengukuran <span class="text-brand-500">*</span>
                            </label>
                            <input type="date" id="tanggalPengukuran" name="tanggal_pengukuran" required aria-required="true"
                                value="<?php echo htmlspecialchars($form_data['tanggal_pengukuran'] ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>"
                                max="<?php echo date('Y-m-d', strtotime('+1 day')); ?>"
                                <?php echo $aria_invalid('tanggal_pengukuran'); ?>
                                class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('tanggal_pengukuran'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4">
                        </div>

                    </div>
                </div>

                <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                    <h2 class="mb-4 text-base font-semibold text-ink-900">Hasil Pengukuran</h2>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

                        <div>
                            <label for="beratBadan" class="block text-sm font-medium text-ink-700">Berat Badan</label>
                            <div class="mt-1.5 flex">
                                <div class="relative flex-1">
                                    <input type="number" step="0.01" min="0.5" max="35" id="beratBadan" name="berat_badan"
                                        inputmode="decimal" placeholder="5.20"
                                        value="<?php echo htmlspecialchars($form_data['berat_badan'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                        <?php echo $aria_invalid('berat_badan', 'help-berat-badan'); ?>
                                        class="block w-full rounded-l-lg border <?php echo $border_class('berat_badan'); ?> bg-white px-3.5 py-2.5 pr-10 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4">
                                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3">
                                        <span class="text-xs font-medium text-ink-400">kg</span>
                                    </div>
                                </div>
                                <button type="button" id="syncWeight"
                                    class="inline-flex items-center gap-1.5 rounded-r-lg bg-brand-500 px-3.5 text-xs font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                                    <?php echo sok_icon('sync', 'h-3.5 w-3.5'); ?>
                                    <span>Sinkron</span>
                                </button>
                            </div>
                            <p id="help-berat-badan" class="mt-1.5 text-xs text-ink-500">Rentang 0,5–35 kg.</p>
                            <div id="syncWeightStatus" class="mt-2 hidden text-xs" role="status" aria-live="polite"></div>
                        </div>

                        <div>
                            <label for="panjangBadan" class="block text-sm font-medium text-ink-700">Panjang Badan</label>
                            <div class="mt-1.5 flex">
                                <div class="relative flex-1">
                                    <input type="number" step="0.01" min="30" max="120" id="panjangBadan" name="panjang_badan"
                                        inputmode="decimal" placeholder="60.5"
                                        value="<?php echo htmlspecialchars($form_data['panjang_badan'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                        <?php echo $aria_invalid('panjang_badan', 'help-panjang-badan'); ?>
                                        class="block w-full rounded-l-lg border <?php echo $border_class('panjang_badan'); ?> bg-white px-3.5 py-2.5 pr-10 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4">
                                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3">
                                        <span class="text-xs font-medium text-ink-400">cm</span>
                                    </div>
                                </div>
                                <button type="button" id="syncHeight"
                                    class="inline-flex items-center gap-1.5 rounded-r-lg bg-brand-500 px-3.5 text-xs font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                                    <?php echo sok_icon('sync', 'h-3.5 w-3.5'); ?>
                                    <span>Sinkron</span>
                                </button>
                            </div>
                            <p id="help-panjang-badan" class="mt-1.5 text-xs text-ink-500">Rentang 30–120 cm.</p>
                            <div id="syncHeightStatus" class="mt-2 hidden text-xs" role="status" aria-live="polite"></div>
                        </div>

                        <div>
                            <label for="lingkarKepala" class="block text-sm font-medium text-ink-700">
                                Lingkar Kepala
                            </label>

                            <div class="mt-1.5 flex">
                                <div class="relative flex-1">
                                    <input type="number" step="0.01" min="25" max="60"
                                        id="lingkarKepala" name="lingkar_kepala"
                                        inputmode="decimal" placeholder="40.2"
                                        value="<?php echo htmlspecialchars($form_data['lingkar_kepala'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                        <?php echo $aria_invalid('lingkar_kepala', 'help-lingkar-kepala'); ?>
                                        class="block w-full rounded-l-lg border <?php echo $border_class('lingkar_kepala'); ?> bg-white px-3.5 py-2.5 pr-10 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4">

                                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3">
                                        <span class="text-xs font-medium text-ink-400">cm</span>
                                    </div>
                                </div>

                                <button type="button" id="syncHead"
                                    class="inline-flex items-center gap-1.5 rounded-r-lg bg-brand-500 px-3.5 text-xs font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                                    <?php echo sok_icon('sync', 'h-3.5 w-3.5'); ?>
                                    <span>Sinkron</span>
                                </button>
                            </div>

                            <p id="help-lingkar-kepala" class="mt-1.5 text-xs text-ink-500">
                                Rentang 25–60 cm.
                            </p>

                            <div id="syncHeadStatus" class="mt-2 hidden text-xs"
                                role="status" aria-live="polite"></div>
                        </div>

                        <div>
                            <label for="lingkarLengan" class="block text-sm font-medium text-ink-700">Lingkar Lengan</label>
                            <div class="relative mt-1.5">
                                <input type="number" step="0.01" min="5" max="30" id="lingkarLengan" name="lingkar_lengan"
                                    inputmode="decimal" placeholder="12.5"
                                    value="<?php echo htmlspecialchars($form_data['lingkar_lengan'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                    <?php echo $aria_invalid('lingkar_lengan', 'help-lingkar-lengan'); ?>
                                    class="block w-full rounded-lg border <?php echo $border_class('lingkar_lengan'); ?> bg-white px-3.5 py-2.5 pr-10 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4">
                                <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3">
                                    <span class="text-xs font-medium text-ink-400">cm</span>
                                </div>
                            </div>
                            <p id="help-lingkar-lengan" class="mt-1.5 text-xs text-ink-500">Rentang 5–30 cm.</p>
                        </div>

                    </div>
                </div>

                <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                    <h2 class="mb-4 text-base font-semibold text-ink-900">Foto Pengukuran <span class="text-xs font-normal text-ink-500">(opsional)</span></h2>

                    <!-- Tab source foto: Upload file atau Kamera (webcam). -->
                    <div class="mb-4 flex gap-1 rounded-lg bg-ink-100 p-1" role="tablist" aria-label="Sumber foto">
                        <button type="button" id="tabUploadBtn" role="tab" aria-selected="true"
                            aria-controls="tabUpload" tabindex="0"
                            class="flex-1 inline-flex items-center justify-center gap-2 rounded-md bg-white px-3 py-2 text-sm font-medium text-ink-900 shadow-soft">
                            <?php echo sok_icon('upload', 'h-4 w-4'); ?> Unggah
                        </button>
                        <button type="button" id="tabWebcamBtn" role="tab" aria-selected="false"
                            aria-controls="tabWebcam" tabindex="-1"
                            class="flex-1 inline-flex items-center justify-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-ink-600 transition-colors hover:text-ink-900">
                            <?php echo sok_icon('camera', 'h-4 w-4'); ?> Kamera
                        </button>
                    </div>

                    <div id="tabUpload" role="tabpanel" aria-labelledby="tabUploadBtn" tabindex="0" class="space-y-3">
                        <input type="file" id="fileUpload" name="foto_pengukuran"
                            accept="image/jpeg,image/png,image/webp"
                            class="block w-full text-sm text-ink-700 file:mr-3 file:rounded-md file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                        <p class="text-xs text-ink-500">JPEG, PNG, atau WebP. Maksimal 2 MB.</p>
                    </div>

                    <div id="tabWebcam" role="tabpanel" aria-labelledby="tabWebcamBtn" tabindex="0" class="hidden space-y-3">
                        <div class="overflow-hidden rounded-xl bg-ink-900">
                            <div class="relative">
                                <video id="webcamVideo" autoplay playsinline muted class="h-64 w-full object-cover"></video>
                                <div id="webcamPlaceholder" class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-white/70">
                                    <?php echo sok_icon('camera', 'mb-2 h-10 w-10'); ?>
                                    <p class="text-xs">Kamera belum aktif</p>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2 border-t border-ink-700 bg-ink-900 p-3">
                                <button type="button" id="startWebcamBtn"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-brand-500 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-brand-600">
                                    <?php echo sok_icon('play', 'h-3.5 w-3.5'); ?> Mulai
                                </button>
                                <button type="button" id="stopWebcamBtn"
                                    class="hidden inline-flex items-center gap-1.5 rounded-lg bg-ink-700 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-ink-600">
                                    <?php echo sok_icon('stop', 'h-3.5 w-3.5'); ?> Stop
                                </button>
                                <button type="button" id="takeSnapshotBtn"
                                    class="hidden inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-emerald-700">
                                    <?php echo sok_icon('camera', 'h-3.5 w-3.5'); ?> Ambil Foto
                                </button>
                                <button type="button" id="retakeBtn"
                                    class="hidden inline-flex items-center gap-1.5 rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-amber-600">
                                    <?php echo sok_icon('redo', 'h-3.5 w-3.5'); ?> Ulangi
                                </button>
                            </div>
                        </div>
                        <div id="snapshotPreview" class="hidden">
                            <img id="snapshotImage" src="" alt="Pratinjau foto yang diambil" class="w-full rounded-xl border border-ink-200">
                        </div>
                        <input type="hidden" name="webcam_photo" id="webcamPhotoData" value="">
                    </div>

                    <div class="mt-4 rounded-xl border border-dashed border-ink-200 bg-ink-50 p-4 text-center">
                        <img id="finalPreviewImg" src="" alt="" class="mx-auto hidden max-w-xs rounded-lg">
                        <div id="finalPreviewEmpty" class="text-sm text-ink-500">
                            <?php echo sok_icon('image', 'mx-auto mb-2 h-8 w-8 text-ink-400'); ?>
                            Belum ada foto terpilih
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                    <label for="catatan" class="block text-sm font-medium text-ink-700">Catatan <span class="text-xs font-normal text-ink-500">(opsional)</span></label>
                    <textarea id="catatan" name="catatan" rows="3" placeholder="Tambahkan catatan khusus jika diperlukan..."
                        class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft transition-colors focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10"><?php echo htmlspecialchars($form_data['catatan'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>

            </div>

            <div class="space-y-4">

                <div id="anakInfo" class="hidden rounded-2xl border border-brand-200 bg-brand-50 p-5">
                    <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold text-brand-900">
                        <?php echo sok_icon('child', 'h-4 w-4'); ?>
                        Info Anak
                    </h3>
                    <div id="anakInfoContent" class="space-y-1 text-sm text-brand-800"></div>
                </div>

                <div class="sticky top-20 rounded-2xl border border-ink-200 bg-white p-5 shadow-soft">
                    <button type="submit" id="submitBtn"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-brand-500 px-4 py-3 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-75">
                        <?php echo sok_icon('save', 'h-4 w-4'); ?>
                        <span id="submitText">Simpan Pengukuran</span>
                    </button>
                    <a href="anak.php"
                        class="mt-2 block w-full rounded-lg border border-ink-200 bg-white px-4 py-2.5 text-center text-sm font-medium text-ink-700 transition-colors hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">
                        Batal
                    </a>
                    <p class="mt-3 text-xs leading-relaxed text-ink-500">
                        Data akan tersimpan di server instansi. Pastikan anak dan tanggal sudah benar.
                    </p>
                </div>

            </div>
        </div>
    </form>
</div>

<div id="toastContainer" class="pointer-events-none fixed bottom-4 right-4 z-50 flex flex-col gap-2"></div>

<script>
(function () {
    'use strict';

    // ============================================================
    // Toast & sync-status — render via createElement + textContent
    // untuk menghindari XSS dari pesan dinamis.
    // ============================================================
    function escapeText(s) { return String(s == null ? '' : s); }

    function createSvgIcon(pathD, sizeClass) {
        var svgNS = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(svgNS, 'svg');
        svg.setAttribute('class', sizeClass || 'h-4 w-4');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        var path = document.createElementNS(svgNS, 'path');
        path.setAttribute('stroke-linecap', 'round');
        path.setAttribute('stroke-linejoin', 'round');
        path.setAttribute('d', pathD);
        svg.appendChild(path);
        return svg;
    }

    function showToast(message, type) {
        var container = document.getElementById('toastContainer');
        if (!container) return;

        var palette = {
            success: 'border-emerald-200 bg-emerald-50 text-emerald-800',
            error:   'border-red-200 bg-red-50 text-red-700',
            warning: 'border-amber-200 bg-amber-50 text-amber-800',
            info:    'border-ink-200 bg-white text-ink-800'
        };
        var cls = palette[type] || palette.info;

        var el = document.createElement('div');
        el.className = 'pointer-events-auto flex min-w-[240px] max-w-sm items-start gap-2 rounded-xl border px-4 py-3 text-sm font-medium shadow-lift ' + cls;
        el.setAttribute('role', 'status');

        var span = document.createElement('span');
        span.className = 'flex-1';
        span.textContent = escapeText(message);
        el.appendChild(span);

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'shrink-0 text-current opacity-60 hover:opacity-100 focus:outline-none';
        btn.setAttribute('aria-label', 'Tutup');
        btn.appendChild(createSvgIcon('M6 18L18 6M6 6l12 12'));
        el.appendChild(btn);

        container.appendChild(el);
        var remove = function () { if (el.parentNode) el.remove(); };
        btn.addEventListener('click', remove);
        setTimeout(remove, 5000);
    }
    window.showToast = showToast;

    function setSyncStatus(el, state, message) {
        if (!el) return;
        el.innerHTML = '';
        var iconWrap = document.createElement('span');
        iconWrap.className = 'shrink-0';

        if (state === 'success') {
            iconWrap.appendChild(createSvgIcon('M5 13l4 4L19 7', 'h-3.5 w-3.5 shrink-0'));
            el.className = 'mt-2 flex items-start gap-1.5 text-xs text-emerald-700';
        } else if (state === 'warning') {
            iconWrap.appendChild(createSvgIcon('M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z', 'h-3.5 w-3.5 shrink-0'));
            el.className = 'mt-2 flex items-start gap-1.5 text-xs text-amber-700';
        } else if (state === 'error') {
            iconWrap.appendChild(createSvgIcon('M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z', 'h-3.5 w-3.5 shrink-0'));
            el.className = 'mt-2 flex items-start gap-1.5 text-xs text-red-700';
        } else {
            var svgNS = 'http://www.w3.org/2000/svg';
            var spinSvg = document.createElementNS(svgNS, 'svg');
            spinSvg.setAttribute('class', 'h-3.5 w-3.5 shrink-0 animate-spin motion-reduce:animate-none');
            spinSvg.setAttribute('fill', 'none');
            spinSvg.setAttribute('viewBox', '0 0 24 24');
            spinSvg.setAttribute('aria-hidden', 'true');
            spinSvg.setAttribute('focusable', 'false');
            var circle = document.createElementNS(svgNS, 'circle');
            circle.setAttribute('class', 'opacity-25');
            circle.setAttribute('cx', '12');
            circle.setAttribute('cy', '12');
            circle.setAttribute('r', '10');
            circle.setAttribute('stroke', 'currentColor');
            circle.setAttribute('stroke-width', '4');
            spinSvg.appendChild(circle);
            var pathEl = document.createElementNS(svgNS, 'path');
            pathEl.setAttribute('class', 'opacity-75');
            pathEl.setAttribute('fill', 'currentColor');
            pathEl.setAttribute('d', 'M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z');
            spinSvg.appendChild(pathEl);
            iconWrap.appendChild(spinSvg);
            el.className = 'mt-2 flex items-start gap-1.5 text-xs text-ink-500';
        }
        el.appendChild(iconWrap);
        el.appendChild(document.createTextNode(' ' + escapeText(message)));
        el.classList.remove('hidden');
    }

    // Info anak (panel kanan).
    var anakSelect = document.getElementById('anakSelect');
    var anakInfoDiv = document.getElementById('anakInfo');
    var anakInfoContent = document.getElementById('anakInfoContent');

    function updateAnakInfo() {
        if (!anakSelect || !anakInfoDiv || !anakInfoContent) return;
        if (anakSelect.value) {
            var opt = anakSelect.options[anakSelect.selectedIndex];
            var text = (opt && opt.textContent) ? opt.textContent.trim() : '';
            anakInfoContent.textContent = text;
            anakInfoDiv.classList.remove('hidden');
        } else {
            anakInfoDiv.classList.add('hidden');
        }
    }
    if (anakSelect) {
        anakSelect.addEventListener('change', updateAnakInfo);
        updateAnakInfo();
    }

    // Tab foto: Upload / Kamera.
    var tabUploadBtn = document.getElementById('tabUploadBtn');
    var tabWebcamBtn = document.getElementById('tabWebcamBtn');
    var tabUpload    = document.getElementById('tabUpload');
    var tabWebcam    = document.getElementById('tabWebcam');

    var TAB_CLS_ACTIVE   = 'flex-1 inline-flex items-center justify-center gap-2 rounded-md bg-white px-3 py-2 text-sm font-medium text-ink-900 shadow-soft';
    var TAB_CLS_INACTIVE = 'flex-1 inline-flex items-center justify-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-ink-600 transition-colors hover:text-ink-900';

    function activateTab(tab, focus) {
        if (!tabUploadBtn || !tabWebcamBtn || !tabUpload || !tabWebcam) return;
        if (tab === 'upload') {
            tabUpload.classList.remove('hidden');
            tabWebcam.classList.add('hidden');
            tabUploadBtn.className = TAB_CLS_ACTIVE;
            tabWebcamBtn.className = TAB_CLS_INACTIVE;
            tabUploadBtn.setAttribute('aria-selected', 'true');
            tabWebcamBtn.setAttribute('aria-selected', 'false');
            tabUploadBtn.setAttribute('tabindex', '0');
            tabWebcamBtn.setAttribute('tabindex', '-1');
            if (focus) tabUploadBtn.focus();
            stopWebcam();
        } else {
            tabUpload.classList.add('hidden');
            tabWebcam.classList.remove('hidden');
            tabUploadBtn.className = TAB_CLS_INACTIVE;
            tabWebcamBtn.className = TAB_CLS_ACTIVE;
            tabUploadBtn.setAttribute('aria-selected', 'false');
            tabWebcamBtn.setAttribute('aria-selected', 'true');
            tabUploadBtn.setAttribute('tabindex', '-1');
            tabWebcamBtn.setAttribute('tabindex', '0');
            if (focus) tabWebcamBtn.focus();
        }
    }
    window.switchPhotoTab = function (tab) { activateTab(tab, false); };

    if (tabUploadBtn && tabWebcamBtn) {
        tabUploadBtn.addEventListener('click', function () { activateTab('upload', false); });
        tabWebcamBtn.addEventListener('click', function () { activateTab('webcam', false); });

        // Navigasi tab dengan keyboard (ARIA tabs pattern).
        [tabUploadBtn, tabWebcamBtn].forEach(function (btn) {
            btn.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowLeft' || e.key === 'Home') {
                    e.preventDefault();
                    activateTab('upload', true);
                } else if (e.key === 'ArrowRight' || e.key === 'End') {
                    e.preventDefault();
                    activateTab('webcam', true);
                }
            });
        });
    }

    // Preview foto final (dari upload atau webcam).
    function updateFinalPreview(url) {
        var img = document.getElementById('finalPreviewImg');
        var empty = document.getElementById('finalPreviewEmpty');
        if (!img || !empty) return;
        if (url) {
            img.src = url;
            img.classList.remove('hidden');
            empty.classList.add('hidden');
        } else {
            img.removeAttribute('src');
            img.classList.add('hidden');
            empty.classList.remove('hidden');
        }
    }

    // Webcam: stream lifecycle + snapshot via canvas.
    var webcamStream = null;
    var snapshotDataUrl = null;

    async function startWebcam() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            showToast('Kamera memerlukan HTTPS atau localhost.', 'error');
            return;
        }
        try {
            if (webcamStream) {
                webcamStream.getTracks().forEach(function (t) { t.stop(); });
            }
            webcamStream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } },
                audio: false
            });
            var video = document.getElementById('webcamVideo');
            if (video) video.srcObject = webcamStream;
            var placeholder = document.getElementById('webcamPlaceholder');
            if (placeholder) placeholder.classList.add('hidden');
            document.getElementById('startWebcamBtn').classList.add('hidden');
            document.getElementById('stopWebcamBtn').classList.remove('hidden');
            document.getElementById('takeSnapshotBtn').classList.remove('hidden');
            document.getElementById('retakeBtn').classList.add('hidden');
        } catch (err) {
            console.error('Webcam error:', err);
            var msg = 'Tidak dapat mengakses kamera.';
            if (err.name === 'NotAllowedError') msg = 'Izin kamera ditolak. Harap izinkan akses kamera di browser.';
            else if (err.name === 'NotFoundError') msg = 'Kamera tidak ditemukan di perangkat ini.';
            else if (err.name === 'NotReadableError') msg = 'Kamera sedang digunakan aplikasi lain.';
            showToast(msg, 'error');
        }
    }

    function stopWebcam() {
        if (!webcamStream) return;
        webcamStream.getTracks().forEach(function (t) { t.stop(); });
        webcamStream = null;
        var video = document.getElementById('webcamVideo');
        if (video) {
            video.srcObject = null;
            try { video.load(); } catch (e) {}
        }
        var placeholder = document.getElementById('webcamPlaceholder');
        if (placeholder) placeholder.classList.remove('hidden');
        var start = document.getElementById('startWebcamBtn');
        var stop = document.getElementById('stopWebcamBtn');
        var take = document.getElementById('takeSnapshotBtn');
        if (start) start.classList.remove('hidden');
        if (stop) stop.classList.add('hidden');
        if (take) take.classList.add('hidden');
    }

    function takeSnapshot() {
        if (!webcamStream) return;
        var video = document.getElementById('webcamVideo');
        if (!video || !video.videoWidth) {
            showToast('Kamera belum siap. Coba lagi.', 'warning');
            return;
        }
        var canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        canvas.getContext('2d').drawImage(video, 0, 0);
        snapshotDataUrl = canvas.toDataURL('image/jpeg', 0.85);

        var preview = document.getElementById('snapshotPreview');
        var previewImg = document.getElementById('snapshotImage');
        if (preview && previewImg) {
            previewImg.src = snapshotDataUrl;
            preview.classList.remove('hidden');
        }
        var hidden = document.getElementById('webcamPhotoData');
        if (hidden) hidden.value = snapshotDataUrl;
        var retake = document.getElementById('retakeBtn');
        if (retake) retake.classList.remove('hidden');
        var fileInput = document.getElementById('fileUpload');
        if (fileInput) fileInput.value = '';
        updateFinalPreview(snapshotDataUrl);
    }

    function retakeSnapshot() {
        snapshotDataUrl = null;
        var preview = document.getElementById('snapshotPreview');
        if (preview) preview.classList.add('hidden');
        var hidden = document.getElementById('webcamPhotoData');
        if (hidden) hidden.value = '';
        var retake = document.getElementById('retakeBtn');
        if (retake) retake.classList.add('hidden');
        updateFinalPreview('');
    }

    var startBtn  = document.getElementById('startWebcamBtn');
    var stopBtn   = document.getElementById('stopWebcamBtn');
    var takeBtn   = document.getElementById('takeSnapshotBtn');
    var retakeBtn = document.getElementById('retakeBtn');
    if (startBtn)  startBtn.addEventListener('click', startWebcam);
    if (stopBtn)   stopBtn.addEventListener('click', function () { stopWebcam(); retakeSnapshot(); });
    if (takeBtn)   takeBtn.addEventListener('click', takeSnapshot);
    if (retakeBtn) retakeBtn.addEventListener('click', retakeSnapshot);

    var fileInput = document.getElementById('fileUpload');
    if (fileInput) {
        fileInput.addEventListener('change', function () {
            if (this.files && this.files[0]) {
                var reader = new FileReader();
                reader.onload = function (e) { updateFinalPreview(e.target.result); };
                reader.readAsDataURL(this.files[0]);
                retakeSnapshot();
            } else {
                updateFinalPreview('');
            }
        });
    }

    // Sync dari sensor IoT — endpoint /iot/*.php. Jika 404, tampilkan
    // notifikasi bahwa fitur belum diaktifkan (bukan error).
    async function syncFromSensor(kind) {
        var isHeight = (kind === 'height');
        var btn      = document.getElementById(isHeight ? 'syncHeight' : 'syncWeight');
        var input    = document.getElementById(isHeight ? 'panjangBadan' : 'beratBadan');
        var status   = document.getElementById(isHeight ? 'syncHeightStatus' : 'syncWeightStatus');
        if (!btn || !input || !status) return;

        var endpoint = isHeight ? 'iot/get_latest_height.php' : 'iot/get_latest_weight.php';
        var label    = isHeight ? 'tinggi' : 'berat';
        var unit     = isHeight ? 'cm' : 'kg';
        var originalHTML = btn.innerHTML;

        btn.disabled = true;
        btn.innerHTML = '<svg class="h-3.5 w-3.5 animate-spin motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg><span>Memuat…</span>';
        setSyncStatus(status, 'loading', 'Mengambil data dari sensor…');

        try {
            var res = await fetch(endpoint, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });

            if (!res.ok) {
                if (res.status === 404) {
                    setSyncStatus(status, 'error', 'Fitur sensor IoT belum aktif di server ini.');
                    showToast('Fitur sensor IoT belum aktif.', 'warning');
                } else {
                    setSyncStatus(status, 'error', 'Server merespons dengan status ' + res.status + '.');
                    showToast('Server merespons dengan error.', 'error');
                }
                return;
            }

            var data;
            try {
                data = await res.json();
            } catch (e) {
                setSyncStatus(status, 'error', 'Respons server tidak valid.');
                showToast('Respons server tidak valid.', 'error');
                return;
            }

            if (data.success) {
                var raw = isHeight ? data.height : data.weight;
                var val = parseFloat(raw);
                input.value = raw;

                var min = parseFloat(input.min);
                var max = parseFloat(input.max);
                if (!isFinite(val) || val < min || val > max) {
                    setSyncStatus(status, 'warning',
                        'Sensor mengirim ' + raw + ' ' + unit + ', di luar rentang ' + min + '–' + max + ' ' + unit + '. Periksa sensor atau koreksi manual.');
                    showToast('Nilai sensor di luar rentang. Periksa input.', 'warning');
                } else {
                    setSyncStatus(status, 'success',
                        'Berhasil: ' + val + ' ' + unit + (data.timestamp ? ' (' + data.timestamp + ')' : ''));
                    showToast('Data ' + label + ' disinkronisasi.', 'success');
                }
            } else {
                setSyncStatus(status, 'error', data.message || 'Gagal mengambil data.');
                showToast(data.message || 'Gagal mengambil data sensor.', 'error');
            }
        } catch (err) {
            console.error('Sync error:', err);
            setSyncStatus(status, 'error', 'Gagal menghubungi server.');
            showToast('Gagal menghubungi server.', 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalHTML;
        }
    }

    // Sinkronisasi tambahan untuk LK dan LiLA
    async function syncAdditionalSensor(kind) {

        var config = {
            head: {
                endpoint: 'iot/get_latest_head.php',
                button: 'syncHead',
                input: 'lingkarKepala',
                status: 'syncHeadStatus',
                key: 'head',
                label: 'lingkar kepala',
                unit: 'cm'
            },
            arm: {
                endpoint: 'iot/get_latest_arm.php',
                button: 'syncArm',
                input: 'lingkarLengan',
                status: 'syncArmStatus',
                key: 'arm',
                label: 'LiLA',
                unit: 'cm'
            }
        };

        var sensor = config[kind];

        if (!sensor) return;

        var btn = document.getElementById(sensor.button);
        var input = document.getElementById(sensor.input);
        var status = document.getElementById(sensor.status);

        if (!btn || !input || !status) return;

        var originalHTML = btn.innerHTML;

        btn.disabled = true;
        btn.innerHTML = '<span>Memuat...</span>';

        setSyncStatus(status, 'loading', 'Mengambil data sensor...');

        try {
            var response = await fetch(sensor.endpoint, {
                headers: {
                    'Accept': 'application/json'
                },
                credentials: 'same-origin'
            });

            if (!response.ok) {
                if (response.status === 404) {
                    setSyncStatus(
                        status,
                        'error',
                        'File endpoint belum tersedia.'
                    );
                    showToast('Endpoint sensor belum tersedia.', 'warning');
                } else {
                    setSyncStatus(
                        status,
                        'error',
                        'Server merespons dengan status ' + response.status
                    );
                    showToast('Terjadi kesalahan pada server.', 'error');
                }
                return;
            }

            var data = await response.json();

            if (data.success) {

                var raw = data[sensor.key];
                var val = Number(raw);

                var min = Number(input.min);
                var max = Number(input.max);

                if (
                    raw === null ||
                    raw === undefined ||
                    raw === '' ||
                    !Number.isFinite(val)
                ) {
                    setSyncStatus(status, 'error', 'Data sensor tidak valid.');
                    showToast('Data sensor tidak valid.', 'error');
                    return;
                }

                if (val < min || val > max) {
                    setSyncStatus(
                        status,
                        'warning',
                        'Nilai sensor di luar rentang ' +
                        min + '–' + max + ' ' + sensor.unit
                    );

                    showToast('Nilai sensor di luar rentang.', 'warning');
                    return;
                }

                input.value = val;

                input.dispatchEvent(
                    new Event('input', { bubbles: true })
                );

                input.dispatchEvent(
                    new Event('change', { bubbles: true })
                );

                setSyncStatus(
                    status,
                    'success',
                    'Berhasil: ' + val + ' ' + sensor.unit
                );

                showToast(
                    'Data ' + sensor.label + ' berhasil disinkronisasi.',
                    'success'
                );

            } else {
                setSyncStatus(
                    status,
                    'error',
                    data.message || 'Data sensor belum tersedia.'
                );

                showToast(
                    data.message || 'Gagal mengambil data sensor.',
                    'warning'
                );
            }

        } catch (error) {

            console.error('Sync additional sensor error:', error);

            setSyncStatus(
                status,
                'error',
                'Gagal menghubungi server.'
            );

            showToast('Gagal menghubungi server.', 'error');

        } finally {

            btn.disabled = false;
            btn.innerHTML = originalHTML;

        }
    }

    var shBtn = document.getElementById('syncHeight');
    var swBtn = document.getElementById('syncWeight');
    if (shBtn) shBtn.addEventListener('click', function () { syncFromSensor('height'); });
    if (swBtn) swBtn.addEventListener('click', function () { syncFromSensor('weight'); });

    // Event listener tambahan untuk LK dan LiLA
    var shHead = document.getElementById('syncHead');
    var shArm = document.getElementById('syncArm');

    if (shHead) {
        shHead.addEventListener('click', function () {
            syncAdditionalSensor('head');
        });
    }

    if (shArm) {
        shArm.addEventListener('click', function () {
            syncAdditionalSensor('arm');
        });
    }

    // Submit guard: anak wajib dipilih; konfirmasi jika semua field kosong.
    var form = document.getElementById('pengukuranForm');
    if (form) {
        form.addEventListener('submit', function (e) {
            if (anakSelect && !anakSelect.value) {
                e.preventDefault();
                showToast('Pilih anak terlebih dahulu.', 'warning');
                anakSelect.focus();
                return;
            }

            var bb = document.getElementById('beratBadan').value.trim();
            var pb = document.getElementById('panjangBadan').value.trim();
            var lk = document.getElementById('lingkarKepala').value.trim();
            var ll = document.getElementById('lingkarLengan').value.trim();
            if (!bb && !pb && !lk && !ll) {
                if (!confirm('Anda belum mengisi satupun data pengukuran (Berat, Panjang, LK, LL). Tetap simpan?')) {
                    e.preventDefault();
                    return;
                }
            }

            var submitBtn = document.getElementById('submitBtn');
            var submitText = document.getElementById('submitText');
            if (submitBtn && !submitBtn.disabled) {
                submitBtn.disabled = true;
                if (submitText) submitText.textContent = 'Menyimpan…';
            }
        });
    }

    // Bersihkan stream kamera saat halaman ditinggalkan.
    window.addEventListener('beforeunload', function () {
        try { stopWebcam(); } catch (e) {}
    });

    // Auto-focus field error pertama (a11y). $error_field memakai nama
    // kolom DB; dipetakan ke id DOM sebelum focus.
    <?php if ($error_field !== ''): ?>
    (function () {
        var errField = document.getElementById(<?php echo json_encode($error_field); ?>);
        if (!errField) return;

        if (<?php echo json_encode($error_field); ?> === 'anak_id') {
            errField = document.getElementById('anakSelect');
        }

        if (<?php echo json_encode($error_field); ?> === 'tanggal_pengukuran') {
            errField = document.getElementById('tanggalPengukuran');
        }

        if (<?php echo json_encode($error_field); ?> === 'berat_badan') {
            errField = document.getElementById('beratBadan');
        }
        if (<?php echo json_encode($error_field); ?> === 'panjang_badan') {
            errField = document.getElementById('panjangBadan');
        }
        if (<?php echo json_encode($error_field); ?> === 'lingkar_kepala') {
            errField = document.getElementById('lingkarKepala');
        }
        if (<?php echo json_encode($error_field); ?> === 'lingkar_lengan') {
            errField = document.getElementById('lingkarLengan');
        }

        if (!errField) return;

        var errBox = document.getElementById('form-error');
        if (errBox) {
            errBox.scrollIntoView({
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                block: 'center'
            });
        }

        setTimeout(function () {
            if (typeof errField.focus === 'function' && !errField.disabled) {
                errField.focus({ preventScroll: true });
            }
        }, 150);
    })();
    <?php endif; ?>
})();
</script>

<?php include 'includes/footer.php'; ?>