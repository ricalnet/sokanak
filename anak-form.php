<?php
/**
 * anak-form.php — Sok!Anak
 *
 * Form tambah / edit data anak (identitas, orang tua/wali, alamat, foto).
 * Satu file menangani dua mode via $_GET['action'] + $_GET['id'].
 *
 * Dependensi:
 *  - config/database.php       : $conn, check_login(), is_kader(),
 *                                $rw_list, $kecamatan_list, $desa_list.
 *  - includes/upload_helper.php: safe_upload_path(), safe_upload_exists(),
 *                                safe_upload_unlink() — path-traversal defense.
 *  - includes/svg_icons.php    : sok_icon() (77 ikon terpusat).
 *  - includes/who_lms.php      : (opsional) helper WHO.
 *
 * Alur POST:
 *  1. Verifikasi CSRF.
 *  2. Ambil & trim input; scoping desa/kecamatan untuk user kader.
 *  3. Validasi server-side (panjang, format, enum, duplikat NIK).
 *  4. Upload foto dengan deferred deletion (foto lama dihapus SETELAH
 *     commit DB sukses; upload baru di-cleanup jika ada error setelah upload).
 *  5. Execute INSERT/UPDATE; tangani duplicate key (error 1062) & error lain.
 *  6. Redirect ke anak.php dengan flash message, atau repopulasi form.
 *
 * Aksesibilitas:
 *  - $error_field melacak field pertama yang error → aria-invalid +
 *    aria-describedby + border merah + auto-focus.
 *  - Error banner id="form-error" menjadi target aria-describedby.
 *
 * Layout: max-w-4xl, grid sm:grid-cols-2 — kompatibel dengan sidebar layout
 * (di lg 1024px content = 768px, di xl 1280px max-w-4xl tetap 896px centered).
 */

require_once 'config/database.php';
require_once __DIR__ . '/includes/upload_helper.php';
require_once __DIR__ . '/includes/svg_icons.php';

check_login();

if (file_exists(__DIR__ . '/includes/who_lms.php')) {
    require_once __DIR__ . '/includes/who_lms.php';
}

$user_id        = (int) $_SESSION['user_id'];
$user_desa      = $_SESSION['desa'] ?? '';
$user_kecamatan = $_SESSION['kecamatan'] ?? '';
$is_kader_user  = is_kader();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$action  = $_GET['action'] ?? 'add';
$id      = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$is_edit = ($action === 'edit' && $id > 0);

$error_message = '';
$error_field   = '';
$data = [];

// ============================================================
// Fetch data (mode edit)
// ============================================================
if ($is_edit) {
    $sql = "SELECT * FROM anak WHERE id = ?";
    if ($is_kader_user) {
        $sql .= " AND desa = ?";
    }
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("[SokAnak] anak-form: prepare fetch gagal: " . $conn->error);
        header("Location: anak.php");
        exit();
    }
    if ($is_kader_user) {
        $stmt->bind_param("is", $id, $user_desa);
    } else {
        $stmt->bind_param("i", $id);
    }
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$data) {
        header("Location: anak.php");
        exit();
    }
}

// ============================================================
// Proses POST
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error_message = "Sesi tidak valid. Silakan muat ulang halaman.";
    } else {
        $tgl_lahir     = trim($_POST['tgl_lahir'] ?? '');
        $jenis_kelamin = trim($_POST['jenis_kelamin'] ?? '');
        $nomor_KK      = trim($_POST['nomor_KK'] ?? '');
        $NIK           = trim($_POST['NIK'] ?? '');
        $nama_anak     = trim($_POST['nama_anak'] ?? '');
        $nama_ortu     = trim($_POST['nama_ortu'] ?? '');
        $nik_ortu      = trim($_POST['nik_ortu'] ?? '');
        $hp_ortu       = trim($_POST['hp_ortu'] ?? '');
        $nama_wali     = trim($_POST['nama_wali'] ?? '');
        $hp_wali       = trim($_POST['hp_wali'] ?? '');
        $rw            = trim($_POST['rw'] ?? '');

        // Kader terikat ke desa/kecamatan sesi; admin/non-kader ambil dari form.
        if ($is_kader_user) {
            $desa      = $user_desa;
            $kecamatan = $user_kecamatan;
        } else {
            $desa      = trim($_POST['desa'] ?? '');
            $kecamatan = trim($_POST['kecamatan'] ?? '');
        }

        // Validasi server-side — urutan penting agar $error_field menunjuk
        // field pertama yang gagal (dipakai untuk auto-focus).
        if ($tgl_lahir === '' || $jenis_kelamin === '' || $nomor_KK === '' || $NIK === '' || $nama_anak === '' || $nama_ortu === '' || $nik_ortu === '' || $hp_ortu === '' || $rw === '') {
            $error_message = "Harap lengkapi semua field yang wajib (bertanda *).";
            if ($tgl_lahir === '') {
                $error_field = 'tgl_lahir';
            } elseif ($jenis_kelamin === '') {
                $error_field = 'jenis_kelamin';
            } elseif ($nomor_KK === '') {
                $error_field = 'nomor_KK';
            } elseif ($NIK === '') {
                $error_field = 'NIK';
            } elseif ($nama_anak === '') {
                $error_field = 'nama_anak';
            } elseif ($nama_ortu === '') {
                $error_field = 'nama_ortu';
            } elseif ($nik_ortu === '') {
                $error_field = 'nik_ortu';
            } elseif ($hp_ortu === '') {
                $error_field = 'hp_ortu';
            } elseif ($rw === '') {
                $error_field = 'rw';
            }
        } elseif (!preg_match('/^[0-9]{16}$/', $nomor_KK)) {
            $error_message = "Nomor KK harus 16 digit angka.";
            $error_field = 'nomor_KK';
        } elseif (!preg_match('/^[0-9]{16}$/', $NIK)) {
            $error_message = "NIK Anak harus 16 digit angka.";
            $error_field = 'NIK';
        } elseif (!preg_match('/^[0-9]{16}$/', $nik_ortu)) {
            $error_message = "NIK Orang Tua harus 16 digit angka.";
            $error_field = 'nik_ortu';
        } elseif (!preg_match('/^[0-9]{10,13}$/', $hp_ortu)) {
            $error_message = "Nomor HP Orang Tua harus 10-13 digit angka.";
            $error_field = 'hp_ortu';
        } elseif ($hp_wali !== '' && !preg_match('/^[0-9]{10,13}$/', $hp_wali)) {
            $error_message = "Nomor HP Wali harus 10-13 digit angka.";
            $error_field = 'hp_wali';
        } elseif (!in_array($jenis_kelamin, ['L', 'P'], true)) {
            $error_message = "Jenis kelamin tidak valid.";
            $error_field = 'jenis_kelamin';
        } elseif (!in_array($rw, $rw_list, true)) {
            $error_message = "RW tidak valid.";
            $error_field = 'rw';
        } else {
            // Cek duplikat NIK (kecualikan id sendiri saat edit).
            $sql_dup = "SELECT id FROM anak WHERE NIK = ?";
            $params_dup = [$NIK];
            $types_dup  = "s";
            if ($is_edit) {
                $sql_dup     .= " AND id != ?";
                $params_dup[] = $id;
                $types_dup   .= "i";
            }
            $stmt_dup = $conn->prepare($sql_dup);
            if (!$stmt_dup) {
                error_log("[SokAnak] anak-form: prepare dup gagal: " . $conn->error);
                $error_message = "Layanan sedang tidak tersedia.";
            } else {
                $stmt_dup->bind_param($types_dup, ...$params_dup);
                $stmt_dup->execute();
                $res_dup = $stmt_dup->get_result();
                if ($res_dup && $res_dup->num_rows > 0) {
                    $error_message = "NIK Anak sudah terdaftar di sistem.";
                    $error_field = 'NIK';
                }
                $stmt_dup->close();
            }
        }

        // Deferred deletion: foto lama baru dihapus SETELAH commit DB sukses.
        // Upload baru yang sudah terlanjur ditulis di-cleanup jika terjadi error.
        $old_foto_path     = $is_edit ? ($data['foto_pengukuran'] ?? '') : '';
        $foto_pengukuran   = $old_foto_path;
        $new_uploaded_path = null;
        $hapus_foto        = isset($_POST['hapus_foto']) && $_POST['hapus_foto'] === '1';

        if ($error_message === '') {
            if ($hapus_foto && $foto_pengukuran !== '') {
                $foto_pengukuran = '';
            }

            if (isset($_FILES['foto_pengukuran']) && $_FILES['foto_pengukuran']['error'] === UPLOAD_ERR_OK) {
                $f = $_FILES['foto_pengukuran'];
                $max_size = 2 * 1024 * 1024;
                $allowed_mimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

                if ($f['size'] > $max_size) {
                    $error_message = "Ukuran foto maksimal 2 MB.";
                    $error_field = 'foto_pengukuran';
                } else {
                    // Verifikasi MIME dari isi file, bukan dari nama/Content-Type klien.
                    $info = @getimagesize($f['tmp_name']);
                    if (!$info || !isset($allowed_mimes[$info['mime']])) {
                        $error_message = "Format foto harus JPG, PNG, atau WebP.";
                        $error_field = 'foto_pengukuran';
                    } else {
                        $ext = $allowed_mimes[$info['mime']];
                        $target_dir = __DIR__ . '/uploads/anak/';
                        if (!is_dir($target_dir)) @mkdir($target_dir, 0755, true);

                        $fname = bin2hex(random_bytes(16)) . '.' . $ext;
                        $target_file = $target_dir . $fname;

                        if (move_uploaded_file($f['tmp_name'], $target_file)) {
                            @chmod($target_file, 0644);
                            $foto_pengukuran   = 'uploads/anak/' . $fname;
                            $new_uploaded_path = $foto_pengukuran;
                        } else {
                            $error_message = "Gagal menyimpan foto. Hubungi administrator.";
                            $error_field = 'foto_pengukuran';
                        }
                    }
                }
            }
        }

        // Eksekusi database.
        if ($error_message === '') {
            try {
                if ($is_edit) {
                    $sql = "UPDATE anak SET
                                tgl_lahir = ?, jenis_kelamin = ?, nomor_KK = ?, NIK = ?, nama_anak = ?,
                                nama_ortu = ?, nik_ortu = ?, hp_ortu = ?, nama_wali = ?, hp_wali = ?,
                                rw = ?, desa = ?, kecamatan = ?, foto_pengukuran = ?
                            WHERE id = ?";
                    $stmt = $conn->prepare($sql);
                    if (!$stmt) {
                        error_log("[SokAnak] anak-form: prepare update gagal: " . $conn->error);
                        $error_message = "Layanan sedang tidak tersedia.";
                    } else {
                        $stmt->bind_param("ssssssssssssssi", $tgl_lahir, $jenis_kelamin, $nomor_KK, $NIK, $nama_anak, $nama_ortu, $nik_ortu, $hp_ortu, $nama_wali, $hp_wali, $rw, $desa, $kecamatan, $foto_pengukuran, $id);
                    }
                } else {
                    $sql = "INSERT INTO anak
                                (tgl_lahir, jenis_kelamin, nomor_KK, NIK, nama_anak,
                                 nama_ortu, nik_ortu, hp_ortu, nama_wali, hp_wali,
                                 rw, desa, kecamatan, foto_pengukuran, created_by)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmt = $conn->prepare($sql);
                    if (!$stmt) {
                        error_log("[SokAnak] anak-form: prepare insert gagal: " . $conn->error);
                        $error_message = "Layanan sedang tidak tersedia.";
                    } else {
                        $stmt->bind_param("ssssssssssssssi", $tgl_lahir, $jenis_kelamin, $nomor_KK, $NIK, $nama_anak, $nama_ortu, $nik_ortu, $hp_ortu, $nama_wali, $hp_wali, $rw, $desa, $kecamatan, $foto_pengukuran, $user_id);
                    }
                }

                if (isset($stmt) && $error_message === '') {
                    if ($stmt->execute()) {
                        $stmt->close();

                        // Foto lama baru dihapus SETELAH commit sukses.
                        if ($old_foto_path !== '' && $old_foto_path !== $foto_pengukuran) {
                            safe_upload_unlink($old_foto_path);
                        }

                        $_SESSION['anak_success'] = $is_edit ? "Data anak berhasil diperbarui." : "Data anak berhasil ditambahkan.";
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        header("Location: anak.php");
                        exit();
                    }
                    $stmt->close();
                }
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    // Race condition: duplikat NIK lolos cek SELECT tapi ditolak UNIQUE.
                    $error_message = "NIK sudah terdaftar. Silakan periksa kembali.";
                    $error_field = 'NIK';
                } else {
                    error_log("[SokAnak] anak-form: execute gagal: " . $e->getMessage());
                    $error_message = "Gagal menyimpan data. Coba lagi nanti.";
                }
            }

            // Cleanup upload baru jika ada error setelah upload.
            if ($error_message !== '' && $new_uploaded_path !== null) {
                safe_upload_unlink($new_uploaded_path);
            }
        }

        // Repopulasi form jika error.
        if ($error_message !== '') {
            $data = array_merge($data, [
                'tgl_lahir'     => $tgl_lahir,
                'jenis_kelamin' => $jenis_kelamin,
                'nomor_KK'      => $nomor_KK,
                'NIK'           => $NIK,
                'nama_anak'     => $nama_anak,
                'nama_ortu'     => $nama_ortu,
                'nik_ortu'      => $nik_ortu,
                'hp_ortu'       => $hp_ortu,
                'nama_wali'     => $nama_wali,
                'hp_wali'       => $hp_wali,
                'rw'            => $rw,
                'desa'          => $desa,
                'kecamatan'     => $kecamatan,
            ]);
        }
    }
}

// Sanitasi path foto — defense-in-depth sebelum render <img>.
$data_foto_safe = safe_upload_path($data['foto_pengukuran'] ?? '');
$data_has_foto  = ($data_foto_safe !== null && safe_upload_exists($data_foto_safe));

// Helper a11y field-level error (dipakai di markup).
$is_invalid = function (string $field) use ($error_field): bool {
    return $field === $error_field;
};
$border_class = function (string $field) use ($error_field): string {
    return $field === $error_field
        ? 'border-red-300 focus:border-red-500 focus:ring-red-500/10'
        : 'border-ink-200 focus:border-brand-500 focus:ring-brand-500/10';
};
$aria_invalid = function (string $field) use ($error_field): string {
    return $field === $error_field
        ? 'aria-invalid="true" aria-describedby="form-error"'
        : '';
};

$page_title = $is_edit ? "Edit Data Anak" : "Tambah Data Anak";
include 'includes/header.php';
?>

<div class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8">

    <nav class="mb-4" aria-label="Breadcrumb">
        <ol class="flex flex-wrap items-center gap-1.5 text-sm text-ink-500">
            <li><a href="dashboard.php" class="rounded transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Dashboard</a></li>
            <li aria-hidden="true" class="text-ink-300">/</li>
            <li><a href="anak.php" class="rounded transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Data Anak</a></li>
            <li aria-hidden="true" class="text-ink-300">/</li>
            <li><span class="font-medium text-ink-900"><?php echo $is_edit ? 'Edit' : 'Tambah'; ?></span></li>
        </ol>
    </nav>

    <div class="mb-6 flex items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl"><?php echo $is_edit ? 'Edit Data Anak' : 'Tambah Data Anak'; ?></h1>
            <p class="mt-1 text-sm text-ink-500">Isi formulir di bawah ini dengan data yang valid.</p>
        </div>
        <a href="anak.php" class="inline-flex items-center gap-2 rounded-lg border border-ink-200 bg-white px-3 py-2 text-sm font-medium text-ink-700 shadow-soft hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">
            <?php echo sok_icon('arrow-left', 'h-4 w-4'); ?> Kembali
        </a>
    </div>

    <?php if ($error_message): ?>
        <div id="form-error" role="alert" class="mb-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            <?php echo sok_icon('alert', 'mt-0.5 h-4 w-4 shrink-0'); ?>
            <span><?php echo htmlspecialchars($error_message); ?></span>
        </div>
    <?php endif; ?>

    <form method="POST" action="" enctype="multipart/form-data" class="space-y-6">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

        <!-- Identitas anak -->
        <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
            <h2 class="mb-4 flex items-center gap-2 text-base font-semibold text-ink-900">
                <?php echo sok_icon('child', 'h-5 w-5 text-brand-500'); ?> Identitas Anak
            </h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="tgl_lahir" class="block text-sm font-medium text-ink-700">Tanggal Lahir <span class="text-brand-500">*</span></label>
                    <input type="date" id="tgl_lahir" name="tgl_lahir" required
                        value="<?php echo htmlspecialchars($data['tgl_lahir'] ?? ''); ?>"
                        max="<?php echo date('Y-m-d'); ?>"
                        <?php echo $aria_invalid('tgl_lahir'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('tgl_lahir'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                </div>
                <div>
                    <label for="jenis_kelamin" class="block text-sm font-medium text-ink-700">Jenis Kelamin <span class="text-brand-500">*</span></label>
                    <select id="jenis_kelamin" name="jenis_kelamin" required
                        <?php echo $aria_invalid('jenis_kelamin'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('jenis_kelamin'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                        <option value="">— Pilih —</option>
                        <option value="L" <?php echo (($data['jenis_kelamin'] ?? '') === 'L') ? 'selected' : ''; ?>>Laki-laki</option>
                        <option value="P" <?php echo (($data['jenis_kelamin'] ?? '') === 'P') ? 'selected' : ''; ?>>Perempuan</option>
                    </select>
                </div>
                <div>
                    <label for="nomor_KK" class="block text-sm font-medium text-ink-700">Nomor KK <span class="text-brand-500">*</span></label>
                    <input type="text" id="nomor_KK" name="nomor_KK" required maxlength="16" inputmode="numeric"
                        value="<?php echo htmlspecialchars($data['nomor_KK'] ?? ''); ?>"
                        placeholder="16 digit angka"
                        <?php echo $aria_invalid('nomor_KK'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('nomor_KK'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                </div>
                <div>
                    <label for="NIK" class="block text-sm font-medium text-ink-700">NIK Anak <span class="text-brand-500">*</span></label>
                    <input type="text" id="NIK" name="NIK" required maxlength="16" inputmode="numeric"
                        value="<?php echo htmlspecialchars($data['NIK'] ?? ''); ?>"
                        placeholder="16 digit angka"
                        <?php echo $aria_invalid('NIK'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('NIK'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                </div>
                <div class="sm:col-span-2">
                    <label for="nama_anak" class="block text-sm font-medium text-ink-700">Nama Lengkap Anak <span class="text-brand-500">*</span></label>
                    <input type="text" id="nama_anak" name="nama_anak" required maxlength="100"
                        value="<?php echo htmlspecialchars($data['nama_anak'] ?? ''); ?>"
                        <?php echo $aria_invalid('nama_anak'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('nama_anak'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                </div>
            </div>
        </div>

        <!-- Data orang tua / wali -->
        <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
            <h2 class="mb-4 flex items-center gap-2 text-base font-semibold text-ink-900">
                <?php echo sok_icon('users', 'h-5 w-5 text-brand-500'); ?> Data Orang Tua / Wali
            </h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="nama_ortu" class="block text-sm font-medium text-ink-700">Nama Orang Tua <span class="text-brand-500">*</span></label>
                    <input type="text" id="nama_ortu" name="nama_ortu" required maxlength="100"
                        value="<?php echo htmlspecialchars($data['nama_ortu'] ?? ''); ?>"
                        <?php echo $aria_invalid('nama_ortu'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('nama_ortu'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                </div>
                <div>
                    <label for="nik_ortu" class="block text-sm font-medium text-ink-700">NIK Orang Tua <span class="text-brand-500">*</span></label>
                    <input type="text" id="nik_ortu" name="nik_ortu" required maxlength="16" inputmode="numeric"
                        value="<?php echo htmlspecialchars($data['nik_ortu'] ?? ''); ?>"
                        placeholder="16 digit angka"
                        <?php echo $aria_invalid('nik_ortu'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('nik_ortu'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                </div>
                <div>
                    <label for="hp_ortu" class="block text-sm font-medium text-ink-700">No. HP Orang Tua <span class="text-brand-500">*</span></label>
                    <input type="tel" id="hp_ortu" name="hp_ortu" required maxlength="13" inputmode="numeric"
                        value="<?php echo htmlspecialchars($data['hp_ortu'] ?? ''); ?>"
                        placeholder="10-13 digit angka"
                        <?php echo $aria_invalid('hp_ortu'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('hp_ortu'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                </div>
                <div>
                    <label for="nama_wali" class="block text-sm font-medium text-ink-700">Nama Wali <span class="text-xs font-normal text-ink-500">(Opsional)</span></label>
                    <input type="text" id="nama_wali" name="nama_wali" maxlength="100"
                        value="<?php echo htmlspecialchars($data['nama_wali'] ?? ''); ?>"
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('nama_wali'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                </div>
                <div class="sm:col-span-2">
                    <label for="hp_wali" class="block text-sm font-medium text-ink-700">No. HP Wali <span class="text-xs font-normal text-ink-500">(Opsional)</span></label>
                    <input type="tel" id="hp_wali" name="hp_wali" maxlength="13" inputmode="numeric"
                        value="<?php echo htmlspecialchars($data['hp_wali'] ?? ''); ?>"
                        placeholder="10-13 digit angka"
                        <?php echo $aria_invalid('hp_wali'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('hp_wali'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                </div>
            </div>
        </div>

        <!-- Alamat & foto -->
        <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
            <h2 class="mb-4 flex items-center gap-2 text-base font-semibold text-ink-900">
                <?php echo sok_icon('map', 'h-5 w-5 text-brand-500'); ?> Alamat & Foto Profil
            </h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <?php if (!$is_kader_user): ?>
                    <div>
                        <label for="kecamatan" class="block text-sm font-medium text-ink-700">Kecamatan <span class="text-brand-500">*</span></label>
                        <select id="kecamatan" name="kecamatan" required
                            class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                            <option value="">Pilih Kecamatan</option>
                            <?php foreach ($kecamatan_list as $kec): ?>
                                <option value="<?php echo htmlspecialchars($kec); ?>" <?php echo (($data['kecamatan'] ?? '') === $kec) ? 'selected' : ''; ?>><?php echo htmlspecialchars($kec); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="desa" class="block text-sm font-medium text-ink-700">Desa <span class="text-brand-500">*</span></label>
                        <select id="desa" name="desa" required
                            class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                            <option value="">Pilih Desa</option>
                            <?php
                            $sel_kec = $data['kecamatan'] ?? '';
                            if ($sel_kec && isset($desa_list[$sel_kec])) {
                                foreach ($desa_list[$sel_kec] as $d) {
                                    $sel = (($data['desa'] ?? '') === $d) ? 'selected' : '';
                                    echo '<option value="' . htmlspecialchars($d, ENT_QUOTES, 'UTF-8') . '" ' . $sel . '>' . htmlspecialchars($d, ENT_QUOTES, 'UTF-8') . '</option>';
                                }
                            }
                            ?>
                        </select>
                    </div>
                <?php else: ?>
                    <div>
                        <label class="block text-sm font-medium text-ink-700">Kecamatan</label>
                        <input type="text" readonly value="<?php echo htmlspecialchars($user_kecamatan); ?>"
                            class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-ink-50 px-3.5 py-2.5 text-sm text-ink-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-ink-700">Desa</label>
                        <input type="text" readonly value="<?php echo htmlspecialchars($user_desa); ?>"
                            class="mt-1.5 block w-full rounded-lg border border-ink-200 bg-ink-50 px-3.5 py-2.5 text-sm text-ink-500">
                    </div>
                <?php endif; ?>

                <div>
                    <label for="rw" class="block text-sm font-medium text-ink-700">RW <span class="text-brand-500">*</span></label>
                    <select id="rw" name="rw" required
                        <?php echo $aria_invalid('rw'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_class('rw'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft focus:outline-none focus:ring-4">
                        <option value="">Pilih RW</option>
                        <?php foreach ($rw_list as $rw_item): ?>
                            <option value="<?php echo htmlspecialchars($rw_item); ?>" <?php echo (($data['rw'] ?? '') === $rw_item) ? 'selected' : ''; ?>>RW <?php echo htmlspecialchars($rw_item); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sm:col-span-2 border-t border-ink-200 pt-4 mt-2">
                    <label for="foto_pengukuran" class="block text-sm font-medium text-ink-700 mb-2">Foto Profil Anak</label>
                    <?php if ($data_has_foto): ?>
                        <div class="mb-3 flex items-start gap-4 rounded-xl border border-ink-200 bg-ink-50 p-3">
                            <img src="<?php echo htmlspecialchars($data_foto_safe, ENT_QUOTES, 'UTF-8'); ?>" alt="Foto saat ini" class="h-16 w-16 rounded-lg object-cover border border-ink-200 shadow-sm">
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
                        <?php echo $aria_invalid('foto_pengukuran'); ?>
                        class="block w-full text-sm text-ink-700 file:mr-3 file:rounded-md file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                    <p id="foto-help" class="mt-1.5 text-xs text-ink-500">Maksimal 2 MB, format JPG/PNG/WebP.</p>
                </div>
            </div>
        </div>

        <div class="mt-8 flex flex-col sm:flex-row justify-end gap-3 border-t border-ink-200 pt-5">
            <a href="anak.php" class="inline-flex justify-center rounded-lg border border-ink-200 bg-white px-5 py-2.5 text-sm font-medium text-ink-700 transition-colors hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">Batal</a>
            <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-500 px-5 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                <?php echo sok_icon('save', 'h-4 w-4'); ?>
                <?php echo $is_edit ? 'Simpan Perubahan' : 'Simpan Data Anak'; ?>
            </button>
        </div>
    </form>
</div>

<script>
(function () {
    'use strict';

    // Filter input strictly numeric: NIK, NIK ortu, No. KK (max 16 digit).
    var numInputs = document.querySelectorAll('input[name="NIK"], input[name="nik_ortu"], input[name="nomor_KK"]');
    numInputs.forEach(function (input) {
        input.addEventListener('input', function () {
            this.value = this.value.replace(/\D/g, '').slice(0, 16);
        });
    });

    // Filter No. HP (max 13 digit).
    var hpInputs = document.querySelectorAll('input[name="hp_ortu"], input[name="hp_wali"]');
    hpInputs.forEach(function (input) {
        input.addEventListener('input', function () {
            this.value = this.value.replace(/\D/g, '').slice(0, 13);
        });
    });

    // Dropdown dinamis Kecamatan → Desa.
    var kecSelect  = document.getElementById('kecamatan');
    var desaSelect = document.getElementById('desa');

    if (kecSelect && desaSelect) {
        var desaData     = <?php echo json_encode($desa_list, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        var selectedDesa = <?php echo json_encode($data['desa'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        kecSelect.addEventListener('change', function () {
            var kec = this.value;
            desaSelect.innerHTML = '';

            var placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Pilih Desa';
            desaSelect.appendChild(placeholder);

            if (kec && desaData[kec]) {
                desaData[kec].forEach(function (d) {
                    var opt = document.createElement('option');
                    opt.value = d;
                    opt.textContent = d;
                    if (d === selectedDesa) opt.selected = true;
                    desaSelect.appendChild(opt);
                });
            }
        });
    }

    // Auto-focus field error pertama (a11y).
    <?php if ($error_field !== ''): ?>
    (function () {
        var errField = document.getElementById(<?php echo json_encode($error_field); ?>);
        if (!errField) return;
        var errBox = document.getElementById('form-error');
        if (errBox) {
            errBox.scrollIntoView({
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                block: 'center'
            });
        }
        setTimeout(function () {
            errField.focus({ preventScroll: true });
        }, 100);
    })();
    <?php endif; ?>
})();
</script>

<?php include 'includes/footer.php'; ?>