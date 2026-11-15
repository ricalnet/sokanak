<?php
/**
 * edit-pengukuran.php — Sok!Anak
 *
 * Form edit data pengukuran (tanggal, BB, PB, LK, LL, foto, catatan)
 * dengan deferred deletion foto, path-traversal defense, dan field-level
 * a11y (auto-focus + aria-invalid + aria-describedby).
 *
 * Dependensi:
 *  - config/database.php       : $conn, check_login(), is_kader().
 *  - includes/upload_helper.php: safe_upload_path(), safe_upload_exists(),
 *                                safe_upload_unlink().
 *  - includes/svg_icons.php    : sok_icon() (77 ikon terpusat).
 *  - includes/helpers.php      : sok_sync_anak_from_latest_pengukuran()
 *                                untuk refresh cache kolom anak setelah UPDATE.
 *  - includes/header.php / footer.php : layout app-mode.
 *
 * Alur POST:
 *  1. Verifikasi CSRF.
 *  2. Validasi tanggal (format + tidak boleh besok/masa depan).
 *  3. Validasi numerik dengan range; pesan pakai locale ID (comma).
 *  4. Cek duplikat tanggal untuk anak yang sama.
 *  5. Upload foto (opsional) dengan deferred deletion.
 *  6. UPDATE; foto lama dihapus SETELAH commit, foto baru di-cleanup
 *     jika UPDATE gagal.
 *  7. Sync cache anak via helper safe-fail (tidak throw), lalu redirect.
 *
 * Catatan a11y: $error_field menunjuk field pertama yang gagal; dipakai
 * untuk aria-invalid, aria-describedby (ke #form-error), border merah,
 * dan auto-focus di JS.
 *
 * Layout: max-w-3xl, grid sm:grid-cols-2 — pas dengan sidebar app-mode
 * di lg (1024px) dengan lebar konten 768px.
 */

require_once 'config/database.php';
require_once __DIR__ . '/includes/upload_helper.php';
require_once __DIR__ . '/includes/svg_icons.php';
require_once __DIR__ . '/includes/helpers.php';

check_login();

$user_id       = (int) $_SESSION['user_id'];
$user_desa     = $_SESSION['desa'] ?? '';
$is_kader_user = is_kader();

$measurement_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($measurement_id <= 0) {
    header("Location: anak.php");
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flash_error = '';
$error_field = '';

// ============================================================
// Fetch data awal
// ============================================================
$sql = "SELECT p.*, a.nama_anak, a.desa, a.id as anak_id
        FROM pengukuran p
        JOIN anak a ON p.anak_id = a.id
        WHERE p.id = ?";
if ($is_kader_user) {
    $sql .= " AND a.desa = ?";
}

$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log("[SokAnak] edit-pengukuran: prepare fetch gagal: " . $conn->error);
    header("Location: anak.php");
    exit();
}
if ($is_kader_user) {
    $stmt->bind_param("is", $measurement_id, $user_desa);
} else {
    $stmt->bind_param("i", $measurement_id);
}
$stmt->execute();
$measurement = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$measurement) {
    header("Location: anak.php");
    exit();
}

$anak_id = (int) $measurement['anak_id'];

// Sanitasi path foto — defense-in-depth sebelum render <img>.
$measurement_foto_safe = safe_upload_path($measurement['foto_pengukuran'] ?? '');
$measurement_has_foto  = ($measurement_foto_safe !== null && safe_upload_exists($measurement_foto_safe));

// Form values: default dari DB; di-override oleh input POST jika error
// agar retensi form bekerja.
$form_values = $measurement;

// Range validasi numerik (min, max) — dipakai di PHP & HTML min/max.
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
$MAX_UPLOAD_BYTES = 2 * 1024 * 1024;

// ============================================================
// Proses POST
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $flash_error = "Sesi tidak valid. Silakan muat ulang halaman.";
    } else {
        $tanggal_pengukuran = trim((string) ($_POST['tanggal_pengukuran'] ?? ''));
        $in_bb = trim((string) ($_POST['berat_badan'] ?? ''));
        $in_pb = trim((string) ($_POST['panjang_badan'] ?? ''));
        $in_lk = trim((string) ($_POST['lingkar_kepala'] ?? ''));
        $in_ll = trim((string) ($_POST['lingkar_lengan'] ?? ''));
        $catatan = trim((string) ($_POST['catatan'] ?? ''));
        $hapus_foto = isset($_POST['hapus_foto']) && $_POST['hapus_foto'] === '1';

        // Merge POST ke form_values untuk retensi saat error.
        $form_values['tanggal_pengukuran'] = $tanggal_pengukuran;
        $form_values['berat_badan']        = $in_bb;
        $form_values['panjang_badan']      = $in_pb;
        $form_values['lingkar_kepala']     = $in_lk;
        $form_values['lingkar_lengan']     = $in_ll;
        $form_values['catatan']            = $catatan;

        // 1. Validasi tanggal (format + tidak boleh besok/masa depan).
        $d = DateTime::createFromFormat('Y-m-d', $tanggal_pengukuran);
        if (!$d || $d->format('Y-m-d') !== $tanggal_pengukuran) {
            $flash_error = "Format tanggal tidak valid.";
            $error_field = 'tanggal_pengukuran';
        } else {
            $besok = new DateTime('tomorrow');
            if ($d > $besok) {
                $flash_error = "Tanggal pengukuran tidak boleh di masa depan.";
                $error_field = 'tanggal_pengukuran';
            }
        }

        // 2. Validasi numerik. Pesan range pakai locale ID (koma desimal)
        // agar konsisten dengan input-pengukuran.php.
        $bb = $pb = $lk = $ll = null;
        if ($flash_error === '') {
            $validate_num = function ($raw, $label, $unit, $min, $max, $field_name) use (&$flash_error, &$error_field) {
                if ($raw === '') return null;
                if (!is_numeric($raw)) {
                    $flash_error = "{$label} harus berupa angka.";
                    $error_field = $field_name;
                    return null;
                }
                $val = (float) $raw;
                if ($val < $min || $val > $max) {
                    $flash_error = sprintf(
                        "%s harus antara %s dan %s %s.",
                        $label,
                        rtrim(rtrim(number_format($min, 2, ',', '.'), '0'), ','),
                        rtrim(rtrim(number_format($max, 2, ',', '.'), '0'), ','),
                        $unit
                    );
                    $error_field = $field_name;
                    return null;
                }
                return $val;
            };
            $bb = $validate_num($in_bb, 'Berat badan', 'kg', $RANGE['berat_badan'][0], $RANGE['berat_badan'][1], 'berat_badan');
            if ($flash_error === '') $pb = $validate_num($in_pb, 'Panjang badan', 'cm', $RANGE['panjang_badan'][0], $RANGE['panjang_badan'][1], 'panjang_badan');
            if ($flash_error === '') $lk = $validate_num($in_lk, 'Lingkar kepala', 'cm', $RANGE['lingkar_kepala'][0], $RANGE['lingkar_kepala'][1], 'lingkar_kepala');
            if ($flash_error === '') $ll = $validate_num($in_ll, 'Lingkar lengan', 'cm', $RANGE['lingkar_lengan'][0], $RANGE['lingkar_lengan'][1], 'lingkar_lengan');
        }

        // 3. Duplikat tanggal untuk anak yang sama (kecualikan id sendiri).
        if ($flash_error === '') {
            $stmt_dup = $conn->prepare("SELECT id FROM pengukuran WHERE anak_id = ? AND tanggal_pengukuran = ? AND id != ?");
            if (!$stmt_dup) {
                error_log("[SokAnak] edit-pengukuran: prepare dup gagal: " . $conn->error);
                $flash_error = "Layanan sedang tidak tersedia.";
            } else {
                $stmt_dup->bind_param("isi", $anak_id, $tanggal_pengukuran, $measurement_id);
                $stmt_dup->execute();
                $stmt_dup->store_result();
                if ($stmt_dup->num_rows > 0) {
                    $flash_error = "Tanggal pengukuran ini sudah ada untuk anak tersebut. Silakan pilih tanggal lain.";
                    $error_field = 'tanggal_pengukuran';
                }
                $stmt_dup->close();
            }
        }

        // Deferred deletion: foto lama baru di-unlink setelah UPDATE sukses.
        // Upload baru yang terlanjur ditulis di-cleanup jika UPDATE gagal.
        $old_foto_path       = $measurement['foto_pengukuran'] ?? null;
        $foto_path           = $old_foto_path;
        $new_uploaded_path   = null;

        if ($hapus_foto && $foto_path !== null) {
            $foto_path = null;
        }

        if ($flash_error === '' && isset($_FILES['foto_pengukuran']) && $_FILES['foto_pengukuran']['error'] === UPLOAD_ERR_OK) {
            $f = $_FILES['foto_pengukuran'];
            if ($f['size'] > $MAX_UPLOAD_BYTES) {
                $flash_error = "Ukuran foto maksimal 2 MB.";
                $error_field = 'foto_pengukuran';
            } else {
                // Verifikasi MIME dari isi file, bukan nama/Content-Type klien.
                $info = @getimagesize($f['tmp_name']);
                if (!$info || !isset($ALLOWED_MIMES[$info['mime']])) {
                    $flash_error = "Format foto harus JPEG, PNG, atau WebP.";
                    $error_field = 'foto_pengukuran';
                } else {
                    $ext = $ALLOWED_MIMES[$info['mime']];
                    $target_dir = __DIR__ . '/uploads/pengukuran/';
                    if (!is_dir($target_dir)) @mkdir($target_dir, 0755, true);

                    $fname = bin2hex(random_bytes(16)) . '.' . $ext;
                    $target_file = $target_dir . $fname;

                    if (move_uploaded_file($f['tmp_name'], $target_file)) {
                        @chmod($target_file, 0644);
                        $foto_path = 'uploads/pengukuran/' . $fname;
                        $new_uploaded_path = $foto_path;
                    } else {
                        $flash_error = "Gagal menyimpan foto. Hubungi administrator.";
                        $error_field = 'foto_pengukuran';
                    }
                }
            }
        }

        // 4. Proses UPDATE.
        if ($flash_error === '') {
            $stmt = $conn->prepare(
                "UPDATE pengukuran SET
                    tanggal_pengukuran = ?, berat_badan = ?, panjang_badan = ?,
                    lingkar_kepala = ?, lingkar_lengan = ?, foto_pengukuran = ?, catatan = ?
                 WHERE id = ?"
            );

            if (!$stmt) {
                error_log("[SokAnak] edit-pengukuran: prepare update gagal: " . $conn->error);
                $flash_error = "Layanan sedang tidak tersedia.";
            } else {
                $bb_s      = $bb !== null ? (string) $bb : null;
                $pb_s      = $pb !== null ? (string) $pb : null;
                $lk_s      = $lk !== null ? (string) $lk : null;
                $ll_s      = $ll !== null ? (string) $ll : null;
                $catatan_s = $catatan !== '' ? $catatan : null;

                $stmt->bind_param(
                    "sssssssi",
                    $tanggal_pengukuran, $bb_s, $pb_s, $lk_s, $ll_s, $foto_path, $catatan_s, $measurement_id
                );

                try {
                    if ($stmt->execute()) {
                        $stmt->close();

                        // Foto lama baru di-unlink setelah commit sukses.
                        if ($old_foto_path !== null && $old_foto_path !== $foto_path) {
                            safe_upload_unlink($old_foto_path);
                        }

                        // Sync cache kolom anak — helper safe-fail, tidak throw.
                        sok_sync_anak_from_latest_pengukuran($conn, $anak_id);

                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        $_SESSION['riwayat_success'] = "Data pengukuran berhasil diperbarui.";
                        header("Location: riwayat-pengukuran.php?anak_id=" . $anak_id);
                        exit();
                    }
                } catch (mysqli_sql_exception $e) {
                    if ($e->getCode() === 1062) {
                        // Race condition: duplikat lolos cek SELECT tapi ditolak UNIQUE.
                        $flash_error = "Tanggal pengukuran ini sudah ada untuk anak tersebut.";
                        $error_field = 'tanggal_pengukuran';
                    } else {
                        error_log("[SokAnak] edit-pengukuran: update gagal: " . $e->getMessage());
                        $flash_error = "Gagal memperbarui database. Coba lagi nanti.";
                    }
                }

                // Cleanup upload baru jika UPDATE gagal.
                if ($flash_error !== '' && $new_uploaded_path !== null) {
                    safe_upload_unlink($new_uploaded_path);
                }

                $stmt->close();
            }
        }
    }
}

// Helper a11y field-level error.
$border_class = function (string $field) use ($error_field): string {
    return $field === $error_field
        ? 'border-red-300 focus:border-red-500 focus:ring-red-500/10'
        : 'border-ink-200 focus:border-brand-500 focus:ring-brand-500/10';
};
$aria_invalid = function (string $field, string $extra_desc = '') use ($error_field): string {
    if ($field !== $error_field) {
        return $extra_desc !== '' ? 'aria-describedby="' . $extra_desc . '"' : '';
    }
    $desc = $extra_desc !== '' ? $extra_desc . ' form-error' : 'form-error';
    return 'aria-invalid="true" aria-describedby="' . $desc . '"';
};

$page_title = "Edit Pengukuran";
include 'includes/header.php';
?>

<div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">

    <!-- Breadcrumb & header -->
    <nav class="mb-4" aria-label="Breadcrumb">
        <ol class="flex flex-wrap items-center gap-1.5 text-sm text-ink-500">
            <li><a href="dashboard.php" class="rounded transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Dashboard</a></li>
            <li aria-hidden="true" class="text-ink-300">/</li>
            <li><a href="riwayat-pengukuran.php?anak_id=<?php echo $anak_id; ?>" class="rounded transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Riwayat</a></li>
            <li aria-hidden="true" class="text-ink-300">/</li>
            <li><span class="font-medium text-ink-900">Edit</span></li>
        </ol>
    </nav>

    <div class="mb-6 flex items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-ink-900">Edit Pengukuran</h1>
            <p class="mt-1 text-sm text-ink-500">Perbarui data untuk <strong class="text-ink-900"><?php echo htmlspecialchars($measurement['nama_anak']); ?></strong>.</p>
        </div>
        <a href="riwayat-pengukuran.php?anak_id=<?php echo $anak_id; ?>" class="inline-flex items-center gap-2 rounded-lg border border-ink-200 bg-white px-3 py-2 text-sm font-medium text-ink-700 shadow-soft transition-colors hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">
            <?php echo sok_icon('arrow-left', 'h-4 w-4'); ?> Kembali
        </a>
    </div>

    <?php if ($flash_error !== ''): ?>
        <div id="form-error" role="alert" class="mb-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            <?php echo sok_icon('alert', 'mt-0.5 h-4 w-4 shrink-0'); ?>
            <span><?php echo htmlspecialchars($flash_error); ?></span>
        </div>
    <?php endif; ?>

    <form method="POST" action="" enctype="multipart/form-data" class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

        <div class="space-y-6">
            <!-- Tanggal -->
            <div>
                <label for="tgl" class="block text-sm font-medium text-ink-700">Tanggal Pengukuran <span class="text-brand-500">*</span></label>
                <input type="date" id="tgl" name="tanggal_pengukuran" required
                    value="<?php echo htmlspecialchars($form_values['tanggal_pengukuran']); ?>"
                    max="<?php echo date('Y-m-d', strtotime('+1 day')); ?>"
                    <?php echo $aria_invalid('tanggal_pengukuran'); ?>
                    class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('tanggal_pengukuran'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
            </div>

            <!-- Metrik -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="bb" class="block text-sm font-medium text-ink-700">Berat Badan (kg)</label>
                    <div class="relative mt-1.5">
                        <input type="number" step="0.01" min="0.5" max="35" id="bb" name="berat_badan"
                            value="<?php echo htmlspecialchars($form_values['berat_badan'] ?? ''); ?>"
                            <?php echo $aria_invalid('berat_badan'); ?>
                            class="block w-full rounded-lg border <?php echo $border_class('berat_badan'); ?> bg-white px-3.5 py-2.5 pr-10 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3">
                            <span class="text-xs font-medium text-ink-400">kg</span>
                        </div>
                    </div>
                </div>

                <div>
                    <label for="pb" class="block text-sm font-medium text-ink-700">Panjang Badan (cm)</label>
                    <div class="relative mt-1.5">
                        <input type="number" step="0.01" min="30" max="120" id="pb" name="panjang_badan"
                            value="<?php echo htmlspecialchars($form_values['panjang_badan'] ?? ''); ?>"
                            <?php echo $aria_invalid('panjang_badan'); ?>
                            class="block w-full rounded-lg border <?php echo $border_class('panjang_badan'); ?> bg-white px-3.5 py-2.5 pr-10 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3">
                            <span class="text-xs font-medium text-ink-400">cm</span>
                        </div>
                    </div>
                </div>

                <div>
                    <label for="lk" class="block text-sm font-medium text-ink-700">Lingkar Kepala (cm)</label>
                    <div class="relative mt-1.5">
                        <input type="number" step="0.01" min="25" max="60" id="lk" name="lingkar_kepala"
                            value="<?php echo htmlspecialchars($form_values['lingkar_kepala'] ?? ''); ?>"
                            <?php echo $aria_invalid('lingkar_kepala'); ?>
                            class="block w-full rounded-lg border <?php echo $border_class('lingkar_kepala'); ?> bg-white px-3.5 py-2.5 pr-10 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3">
                            <span class="text-xs font-medium text-ink-400">cm</span>
                        </div>
                    </div>
                </div>

                <div>
                    <label for="ll" class="block text-sm font-medium text-ink-700">Lingkar Lengan (cm)</label>
                    <div class="relative mt-1.5">
                        <input type="number" step="0.01" min="5" max="30" id="ll" name="lingkar_lengan"
                            value="<?php echo htmlspecialchars($form_values['lingkar_lengan'] ?? ''); ?>"
                            <?php echo $aria_invalid('lingkar_lengan'); ?>
                            class="block w-full rounded-lg border <?php echo $border_class('lingkar_lengan'); ?> bg-white px-3.5 py-2.5 pr-10 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3">
                            <span class="text-xs font-medium text-ink-400">cm</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Foto -->
            <div>
                <label for="foto_pengukuran" class="block text-sm font-medium text-ink-700 mb-2">Foto Pengukuran</label>

                <?php if ($measurement_has_foto): ?>
                    <div class="mb-3 flex items-start gap-4 rounded-xl border border-ink-200 bg-ink-50 p-3">
                        <img src="<?php echo htmlspecialchars($measurement_foto_safe, ENT_QUOTES, 'UTF-8'); ?>" alt="Foto saat ini" class="h-20 w-20 rounded-lg object-cover border border-ink-200 shadow-sm">
                        <div>
                            <p class="text-sm font-medium text-ink-900">Foto saat ini</p>
                            <label class="mt-2 inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="hapus_foto" value="1" class="rounded border-ink-300 text-brand-500 focus:ring-brand-500">
                                <span class="text-sm text-red-600 font-medium">Hapus foto ini</span>
                            </label>
                        </div>
                    </div>
                <?php endif; ?>

                <input type="file" id="foto_pengukuran" name="foto_pengukuran" accept="image/jpeg,image/png,image/webp"
                    <?php echo $aria_invalid('foto_pengukuran', 'foto-help'); ?>
                    class="block w-full text-sm text-ink-700 file:mr-3 file:rounded-md file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                <p id="foto-help" class="mt-1.5 text-xs text-ink-500">Biarkan kosong jika tidak ingin mengubah foto. (Maks 2MB, format JPG/PNG/WebP)</p>
            </div>

            <!-- Catatan -->
            <div>
                <label for="catatan" class="block text-sm font-medium text-ink-700">Catatan</label>
                <textarea id="catatan" name="catatan" rows="3" placeholder="Tambahkan catatan khusus..."
                    class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10"><?php echo htmlspecialchars($form_values['catatan'] ?? ''); ?></textarea>
            </div>
        </div>

        <div class="mt-8 flex flex-col sm:flex-row justify-end gap-3 border-t border-ink-200 pt-5">
            <a href="riwayat-pengukuran.php?anak_id=<?php echo $anak_id; ?>" class="inline-flex justify-center rounded-lg border border-ink-200 bg-white px-5 py-2.5 text-sm font-medium text-ink-700 transition-colors hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">
                Batal
            </a>
            <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-500 px-5 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                <?php echo sok_icon('save', 'h-4 w-4'); ?>
                Simpan Perubahan
            </button>
        </div>
    </form>
</div>

<script>
(function () {
    'use strict';

    // Auto-focus field error pertama (a11y). $error_field menggunakan
    // nama kolom DB, jadi dipetakan ke id DOM terlebih dahulu.
    <?php if ($error_field !== ''): ?>
    (function () {
        var fieldMap = {
            'tanggal_pengukuran': 'tgl',
            'berat_badan':        'bb',
            'panjang_badan':      'pb',
            'lingkar_kepala':     'lk',
            'lingkar_lengan':     'll',
            'foto_pengukuran':    'foto_pengukuran'
        };
        var domId = fieldMap[<?php echo json_encode($error_field); ?>] || null;
        if (!domId) return;

        var errField = document.getElementById(domId);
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