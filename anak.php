<?php
/**
 * anak.php — Sok!Anak
 *
 * Halaman daftar data anak dengan filter (kecamatan/desa/RW/jenis kelamin),
 * pencarian bebas, pagination, statistik global, serta aksi per-baris:
 * input pengukuran, riwayat, lihat detail (modal), dan hapus (modal + POST).
 *
 * Dependensi:
 *  - config/database.php       : $conn, check_login(), is_kader(),
 *                                $rw_list, $kecamatan_list, $desa_list.
 *  - includes/upload_helper.php: safe_upload_path(), safe_upload_exists(),
 *                                safe_upload_unlink() — path-traversal defense.
 *  - includes/svg_icons.php    : sok_icon() (77 ikon terpusat).
 *  - includes/helpers.php      : sok_build_url() untuk link pagination.
 *  - includes/who_lms.php      : (opsional) formatUsiaDisplay / hitungUsiaBulanWHO.
 *
 * Scoping:
 *  - Kader hanya melihat anak di desanya sendiri (where desa = ?).
 *  - Non-kader dapat memfilter lintas kecamatan/desa (whitelist-validated).
 *
 * Hapus (POST):
 *  - Cascade: kumpulkan semua foto (anak + semua pengukuran) → DELETE anak
 *    (FK cascade) → baru hapus file via safe_upload_unlink(). File baru
 *    dihapus SETELAH commit agar tidak ada orphan file jika query gagal.
 *
 * Layout: grid 1 → 2 (sm) → 3 (xl), filter row 1 → xl. Breakpoint xl
 * (bukan lg) dipilih agar tidak overflow saat sidebar app-mode terlihat
 * di lg (content = 768px).
 */

require_once 'config/database.php';
require_once __DIR__ . '/includes/upload_helper.php';
require_once __DIR__ . '/includes/svg_icons.php';
require_once __DIR__ . '/includes/helpers.php';

check_login();

if (file_exists(__DIR__ . '/includes/who_lms.php')) {
    require_once __DIR__ . '/includes/who_lms.php';
}

$user_id       = (int) $_SESSION['user_id'];
$user_desa     = $_SESSION['desa'] ?? '';
$is_kader_user = is_kader();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flash_success = $_SESSION['anak_success'] ?? '';
$flash_error   = $_SESSION['anak_error'] ?? '';
unset($_SESSION['anak_success'], $_SESSION['anak_error']);

// ============================================================
// Handle delete (POST)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $del_id = (int) ($_POST['id'] ?? 0);
    $token  = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $_SESSION['anak_error'] = "Sesi tidak valid. Silakan coba lagi.";
    } elseif ($del_id <= 0) {
        $_SESSION['anak_error'] = "ID Anak tidak valid.";
    } else {
        // Cek akses & ambil foto utama.
        $sql_chk = "SELECT id, foto_pengukuran FROM anak WHERE id = ?";
        if ($is_kader_user) {
            $sql_chk .= " AND desa = ?";
        }

        $stmt = $conn->prepare($sql_chk);
        if (!$stmt) {
            error_log("[SokAnak] anak.php: prepare check gagal: " . $conn->error);
            $_SESSION['anak_error'] = "Layanan sedang tidak tersedia. Coba lagi nanti.";
            header("Location: anak.php");
            exit();
        }
        if ($is_kader_user) {
            $stmt->bind_param("is", $del_id, $user_desa);
        } else {
            $stmt->bind_param("i", $del_id);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$row) {
            $_SESSION['anak_error'] = "Data tidak ditemukan atau Anda tidak memiliki akses.";
        } else {
            // Kumpulkan semua path foto yang akan dihapus (deferred deletion).
            $foto_to_delete = [];

            if (!empty($row['foto_pengukuran'])) {
                $foto_to_delete[] = $row['foto_pengukuran'];
            }

            $stmt_p = $conn->prepare(
                "SELECT foto_pengukuran FROM pengukuran
                 WHERE anak_id = ? AND foto_pengukuran IS NOT NULL AND foto_pengukuran != ''"
            );
            if ($stmt_p) {
                $stmt_p->bind_param("i", $del_id);
                $stmt_p->execute();
                $res_p = $stmt_p->get_result();
                if ($res_p) {
                    while ($rp = $res_p->fetch_assoc()) {
                        $foto_to_delete[] = $rp['foto_pengukuran'];
                    }
                }
                $stmt_p->close();
            } else {
                error_log("[SokAnak] anak.php: prepare cascade gagal: " . $conn->error . " (id=$del_id)");
            }

            $stmt = $conn->prepare("DELETE FROM anak WHERE id = ?");
            if (!$stmt) {
                error_log("[SokAnak] anak.php: prepare delete gagal: " . $conn->error . " (id=$del_id)");
                $_SESSION['anak_error'] = "Layanan sedang tidak tersedia. Coba lagi nanti.";
            } else {
                $stmt->bind_param("i", $del_id);

                try {
                    if ($stmt->execute()) {
                        $stmt->close();

                        // File baru dihapus SETELAH commit sukses.
                        foreach (array_unique($foto_to_delete) as $foto) {
                            safe_upload_unlink($foto);
                        }

                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        $_SESSION['anak_success'] = "Data anak berhasil dihapus.";
                    } else {
                        error_log("[SokAnak] delete anak gagal: " . $stmt->error . " (id=$del_id)");
                        $stmt->close();
                        $_SESSION['anak_error'] = "Gagal menghapus data. Coba lagi nanti.";
                    }
                } catch (mysqli_sql_exception $e) {
                    error_log("[SokAnak] delete anak exception: " . $e->getMessage() . " (id=$del_id)");
                    $stmt->close();
                    $_SESSION['anak_error'] = "Gagal menghapus data. Coba lagi nanti.";
                }
            }
        }
    }

    header("Location: anak.php");
    exit();
}

// ============================================================
// Query & filter
// ============================================================
$q           = trim($_GET['q'] ?? '');
$f_kecamatan = trim($_GET['kecamatan'] ?? '');
$f_desa      = trim($_GET['desa'] ?? '');
$f_rw        = trim($_GET['rw'] ?? '');
$f_jk        = trim($_GET['jk'] ?? '');

// Whitelist kecamatan/desa — reset jika tidak valid.
if ($f_kecamatan !== '' && !in_array($f_kecamatan, $kecamatan_list, true)) {
    $f_kecamatan = '';
    $f_desa = '';
}
// Desa harus berada di bawah kecamatan terpilih; jika kecamatan kosong,
// validasi lintas semua kecamatan.
if ($f_desa !== '') {
    if ($f_kecamatan !== '' && isset($desa_list[$f_kecamatan]) && !in_array($f_desa, $desa_list[$f_kecamatan], true)) {
        $f_desa = '';
    } elseif ($f_kecamatan === '') {
        $desa_valid = false;
        foreach ($desa_list as $kec_desa) {
            if (in_array($f_desa, $kec_desa, true)) { $desa_valid = true; break; }
        }
        if (!$desa_valid) $f_desa = '';
    }
}

$limit  = 12;
$page   = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

$where  = ["1=1"];
$params = [];
$types  = "";

if ($is_kader_user) {
    $where[]  = "desa = ?";
    $params[] = $user_desa;
    $types   .= "s";
} else {
    if ($f_kecamatan !== '') {
        $where[]  = "kecamatan = ?";
        $params[] = $f_kecamatan;
        $types   .= "s";
    }
    if ($f_desa !== '') {
        $where[]  = "desa = ?";
        $params[] = $f_desa;
        $types   .= "s";
    }
}

if ($f_rw !== '') {
    $where[]  = "rw = ?";
    $params[] = $f_rw;
    $types   .= "s";
}

if ($f_jk !== '') {
    $where[]  = "jenis_kelamin = ?";
    $params[] = $f_jk;
    $types   .= "s";
}

if ($q !== '') {
    $where[]  = "(nama_anak LIKE ? OR NIK LIKE ? OR nama_ortu LIKE ?)";
    $search_term = "%$q%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types   .= "sss";
}

$where_sql = implode(" AND ", $where);

// Count total.
$sql_count = "SELECT COUNT(*) AS total FROM anak WHERE $where_sql";
$stmt = $conn->prepare($sql_count);
if (!$stmt) {
    error_log("[SokAnak] anak.php: prepare count gagal: " . $conn->error);
    die('Layanan sedang tidak tersedia.');
}
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res_count = $stmt->get_result();
$total_data = $res_count ? (int) ($res_count->fetch_assoc()['total'] ?? 0) : 0;
$stmt->close();

$total_pages = (int) ceil($total_data / $limit);

// Fetch data per halaman.
$sql_data = "SELECT * FROM anak WHERE $where_sql ORDER BY created_at DESC LIMIT ? OFFSET ?";
$params_data   = $params;
$types_data    = $types . "ii";
$params_data[] = $limit;
$params_data[] = $offset;

$stmt = $conn->prepare($sql_data);
if (!$stmt) {
    error_log("[SokAnak] anak.php: prepare fetch gagal: " . $conn->error);
    die('Layanan sedang tidak tersedia.');
}
$stmt->bind_param($types_data, ...$params_data);
$stmt->execute();
$result = $stmt->get_result();

// Statistik global (di-scope per desa untuk kader).
if ($is_kader_user) {
    $sql_stats = "SELECT COUNT(*) as total, SUM(CASE WHEN jenis_kelamin = 'L' THEN 1 ELSE 0 END) as total_l, SUM(CASE WHEN jenis_kelamin = 'P' THEN 1 ELSE 0 END) as total_p FROM anak WHERE desa = ?";
    $stmt_stats = $conn->prepare($sql_stats);
    if ($stmt_stats) $stmt_stats->bind_param("s", $user_desa);
} else {
    $sql_stats = "SELECT COUNT(*) as total, SUM(CASE WHEN jenis_kelamin = 'L' THEN 1 ELSE 0 END) as total_l, SUM(CASE WHEN jenis_kelamin = 'P' THEN 1 ELSE 0 END) as total_p FROM anak";
    $stmt_stats = $conn->prepare($sql_stats);
}
if (!$stmt_stats) {
    error_log("[SokAnak] anak.php: prepare stats gagal: " . $conn->error);
    $stats = ['total' => 0, 'total_l' => 0, 'total_p' => 0];
} else {
    $stmt_stats->execute();
    $res_stats = $stmt_stats->get_result();
    $stats = $res_stats ? $res_stats->fetch_assoc() : ['total' => 0, 'total_l' => 0, 'total_p' => 0];
    $stmt_stats->close();
}

// Filter aktif? (dipakai untuk tombol reset & empty state)
$has_active_filter = ($q !== '' || $f_kecamatan !== '' || $f_desa !== '' || $f_rw !== '' || $f_jk !== '');

$page_title = "Data Anak";
include 'includes/header.php';
?>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">

    <!-- Header -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">Data Anak Posyandu</h1>
            <p class="mt-1 text-sm text-ink-500">
                Wilayah: <span class="font-semibold text-brand-600"><?php echo $is_kader_user ? htmlspecialchars($user_desa) : 'Semua Desa'; ?></span>
            </p>
        </div>
        <a href="anak-form.php?action=add" class="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
            <?php echo sok_icon('plus', 'h-4 w-4'); ?>
            Tambah Anak
        </a>
    </div>

    <!-- Flash messages -->
    <?php if ($flash_success !== ''): ?>
        <div role="status" class="mb-6 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
            <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span><?php echo htmlspecialchars($flash_success); ?></span>
        </div>
    <?php endif; ?>
    <?php if ($flash_error !== ''): ?>
        <div role="alert" class="mb-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            <?php echo sok_icon('alert', 'mt-0.5 h-4 w-4 shrink-0'); ?>
            <span><?php echo htmlspecialchars($flash_error); ?></span>
        </div>
    <?php endif; ?>

    <!-- Statistik -->
    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-ink-200 bg-white p-5 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                    <?php echo sok_icon('child', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Total Anak</p>
                    <p class="text-2xl font-bold text-ink-900"><?php echo number_format($stats['total'] ?? 0); ?></p>
                </div>
            </div>
        </div>
        <div class="rounded-2xl border border-ink-200 bg-white p-5 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Laki-laki</p>
                    <p class="text-2xl font-bold text-ink-900"><?php echo number_format($stats['total_l'] ?? 0); ?></p>
                </div>
            </div>
        </div>
        <div class="rounded-2xl border border-ink-200 bg-white p-5 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-pink-50 text-pink-600">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Perempuan</p>
                    <p class="text-2xl font-bold text-ink-900"><?php echo number_format($stats['total_p'] ?? 0); ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter & search — breakpoint xl (bukan lg) agar tidak overflow
         saat sidebar app-mode terlihat (content = 768px di lg). -->
    <div class="mb-6 rounded-2xl border border-ink-200 bg-white p-4 shadow-soft">
        <form method="GET" action="anak.php" class="flex flex-col gap-4 xl:flex-row xl:items-end">

            <div class="flex-1">
                <label for="q" class="sr-only">Cari Anak</label>
                <div class="relative">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-ink-400">
                        <?php echo sok_icon('search', 'h-4 w-4'); ?>
                    </div>
                    <input type="text" id="q" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Cari nama anak, NIK, atau nama orang tua..."
                        class="block w-full rounded-lg border border-ink-200 bg-ink-50 py-2.5 pl-10 pr-3 text-sm text-ink-900 focus:border-brand-500 focus:bg-white focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:w-auto">
                <?php if (!$is_kader_user): ?>
                    <select name="kecamatan" id="filterKecamatan" aria-label="Filter kecamatan"
                        class="block w-full rounded-lg border border-ink-200 bg-white py-2.5 pl-3 pr-8 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                        <option value="">Kecamatan</option>
                        <?php foreach ($kecamatan_list as $kec): ?>
                            <option value="<?php echo htmlspecialchars($kec); ?>" <?php echo $f_kecamatan === $kec ? 'selected' : ''; ?>><?php echo htmlspecialchars($kec); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="desa" id="filterDesa" aria-label="Filter desa"
                        class="block w-full rounded-lg border border-ink-200 bg-white py-2.5 pl-3 pr-8 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                        <option value="">Desa</option>
                        <?php
                        if ($f_kecamatan !== '' && isset($desa_list[$f_kecamatan])) {
                            foreach ($desa_list[$f_kecamatan] as $d) {
                                $sel = ($f_desa === $d) ? 'selected' : '';
                                echo '<option value="' . htmlspecialchars($d, ENT_QUOTES, 'UTF-8') . '" ' . $sel . '>' . htmlspecialchars($d, ENT_QUOTES, 'UTF-8') . '</option>';
                            }
                        }
                        ?>
                    </select>
                <?php endif; ?>

                <select name="rw" aria-label="Filter RW" onchange="this.form.submit()"
                    class="block w-full rounded-lg border border-ink-200 bg-white py-2.5 pl-3 pr-8 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                    <option value="">RW</option>
                    <?php foreach ($rw_list as $rw): ?>
                        <option value="<?php echo htmlspecialchars($rw); ?>" <?php echo $f_rw === $rw ? 'selected' : ''; ?>>RW <?php echo htmlspecialchars($rw); ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="jk" aria-label="Filter jenis kelamin" onchange="this.form.submit()"
                    class="block w-full rounded-lg border border-ink-200 bg-white py-2.5 pl-3 pr-8 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                    <option value="">Gender</option>
                    <option value="L" <?php echo $f_jk === 'L' ? 'selected' : ''; ?>>Laki-laki</option>
                    <option value="P" <?php echo $f_jk === 'P' ? 'selected' : ''; ?>>Perempuan</option>
                </select>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                    <?php echo sok_icon('filter', 'h-4 w-4'); ?> Filter
                </button>
                <?php if ($has_active_filter): ?>
                    <a href="anak.php" class="inline-flex items-center justify-center rounded-lg border border-ink-200 bg-white px-4 py-2.5 text-sm font-medium text-ink-700 hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2" title="Reset Filter" aria-label="Reset filter">
                        <?php echo sok_icon('x', 'h-4 w-4'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- List data -->
    <?php if ($result->num_rows === 0): ?>
        <div class="rounded-2xl border border-ink-200 bg-white py-16 text-center shadow-soft">
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-ink-50 text-ink-400 mb-4">
                <?php echo sok_icon('child', 'h-8 w-8'); ?>
            </div>
            <h3 class="text-lg font-semibold text-ink-900">Tidak ada data ditemukan</h3>
            <p class="mt-1 text-sm text-ink-500">Coba ubah kriteria pencarian atau tambah data anak baru.</p>
            <?php if ($has_active_filter): ?>
                <a href="anak.php" class="mt-4 inline-flex items-center gap-2 rounded-lg border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">
                    Reset Filter
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <!-- Grid card — xl:grid-cols-3 (bukan lg) untuk sidebar compat -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <?php while ($row = $result->fetch_assoc()):
                // Usia: pakai helper WHO jika tersedia; fallback hitung kasar.
                $age_str = '';
                if (!empty($row['tgl_lahir'])) {
                    if (function_exists('formatUsiaDisplay') && function_exists('hitungUsiaBulanWHO')) {
                        $age_str = formatUsiaDisplay(hitungUsiaBulanWHO($row['tgl_lahir']));
                    } else {
                        $diff = (new DateTime('today'))->diff(new DateTime($row['tgl_lahir']));
                        $age_str = $diff->y > 0 ? $diff->y . ' thn' : ($diff->m > 0 ? $diff->m . ' bln' : $diff->d . ' hr');
                    }
                }

                // Sanitasi path foto — defense-in-depth sebelum render <img>.
                $foto_safe = safe_upload_path($row['foto_pengukuran'] ?? '');
                $has_foto  = ($foto_safe !== null && safe_upload_exists($foto_safe));
            ?>
                <div class="flex flex-col justify-between rounded-2xl border border-ink-200 bg-white p-5 shadow-soft transition-all hover:-translate-y-0.5 hover:shadow-lift">

                    <div class="flex items-start gap-4">
                        <?php if ($has_foto): ?>
                            <img src="<?php echo htmlspecialchars($foto_safe, ENT_QUOTES, 'UTF-8'); ?>" class="h-14 w-14 shrink-0 rounded-xl object-cover border border-ink-100" alt="Foto <?php echo htmlspecialchars($row['nama_anak']); ?>" onerror="this.onerror=null;this.style.display='none';">
                        <?php else: ?>
                            <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-500 border border-brand-100">
                                <?php echo sok_icon('child', 'h-6 w-6'); ?>
                            </div>
                        <?php endif; ?>

                        <div class="min-w-0 flex-1">
                            <h3 class="truncate text-base font-bold text-ink-900"><?php echo htmlspecialchars($row['nama_anak']); ?></h3>
                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                                <span class="inline-flex items-center rounded-md bg-ink-100 px-2 py-0.5 font-medium text-ink-700">
                                    <?php echo $row['jenis_kelamin'] === 'L' ? 'L' : 'P'; ?>
                                </span>
                                <span class="inline-flex items-center rounded-md bg-ink-100 px-2 py-0.5 font-medium text-ink-700">
                                    <?php echo htmlspecialchars($age_str); ?>
                                </span>
                                <span class="inline-flex items-center rounded-md bg-ink-100 px-2 py-0.5 font-medium text-ink-700">
                                    RW <?php echo htmlspecialchars($row['rw']); ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 grid grid-cols-2 gap-2 text-sm">
                        <div class="rounded-lg bg-ink-50 p-2">
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">BB Terakhir</p>
                            <p class="font-bold text-ink-900"><?php echo $row['berat_badan'] ? number_format((float) $row['berat_badan'], 1, ',', '.') . ' <span class="text-xs font-normal">kg</span>' : '<span class="text-ink-300">-</span>'; ?></p>
                        </div>
                        <div class="rounded-lg bg-ink-50 p-2">
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">TB Terakhir</p>
                            <p class="font-bold text-ink-900"><?php echo $row['panjang_badan'] ? number_format((float) $row['panjang_badan'], 1, ',', '.') . ' <span class="text-xs font-normal">cm</span>' : '<span class="text-ink-300">-</span>'; ?></p>
                        </div>
                    </div>

                    <div class="mt-3 flex items-center gap-1.5 text-xs text-ink-500">
                        <span class="truncate"><span class="font-medium text-ink-700">Ortu:</span> <?php echo htmlspecialchars($row['nama_ortu']); ?></span>
                    </div>

                    <!-- Actions per-baris -->
                    <div class="mt-4 flex items-center justify-between border-t border-ink-100 pt-3">
                        <div class="flex gap-1">
                            <a href="input-pengukuran.php?anak_id=<?php echo (int) $row['id']; ?>"
                               class="rounded-lg p-2 text-emerald-600 hover:bg-emerald-50 hover:text-emerald-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-1"
                               title="Input Pengukuran" aria-label="Input pengukuran untuk <?php echo htmlspecialchars($row['nama_anak']); ?>">
                                <?php echo sok_icon('plus', 'h-4 w-4'); ?>
                            </a>
                            <a href="riwayat-pengukuran.php?anak_id=<?php echo (int) $row['id']; ?>"
                               class="rounded-lg p-2 text-brand-500 hover:bg-brand-50 hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1"
                               title="Riwayat & Grafik" aria-label="Riwayat pengukuran <?php echo htmlspecialchars($row['nama_anak']); ?>">
                                <?php echo sok_icon('chart', 'h-4 w-4'); ?>
                            </a>
                            <button type="button" onclick="showDetail(this)"
                                data-id="<?php echo (int) $row['id']; ?>"
                                data-nama="<?php echo htmlspecialchars($row['nama_anak'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-nik="<?php echo htmlspecialchars($row['NIK'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-kk="<?php echo htmlspecialchars($row['nomor_KK'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-jk="<?php echo $row['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan'; ?>"
                                data-tgl="<?php echo date('d M Y', strtotime($row['tgl_lahir'])); ?>"
                                data-usia="<?php echo htmlspecialchars($age_str, ENT_QUOTES, 'UTF-8'); ?>"
                                data-ortu="<?php echo htmlspecialchars($row['nama_ortu'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-nik_ortu="<?php echo htmlspecialchars($row['nik_ortu'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-hp="<?php echo htmlspecialchars($row['hp_ortu'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-wali="<?php echo htmlspecialchars($row['nama_wali'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>"
                                data-hp_wali="<?php echo htmlspecialchars($row['hp_wali'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>"
                                data-alamat="<?php echo htmlspecialchars($row['rw'] . ', ' . $row['desa'] . ', ' . $row['kecamatan'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-foto="<?php echo htmlspecialchars($foto_safe ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                class="rounded-lg p-2 text-ink-500 hover:bg-ink-100 hover:text-ink-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-1"
                                title="Lihat Detail" aria-label="Lihat detail <?php echo htmlspecialchars($row['nama_anak']); ?>">
                                <?php echo sok_icon('eye', 'h-4 w-4'); ?>
                            </button>
                        </div>

                        <button type="button" onclick="confirmDelete(this)"
                            data-id="<?php echo (int) $row['id']; ?>"
                            data-nama="<?php echo htmlspecialchars($row['nama_anak'], ENT_QUOTES, 'UTF-8'); ?>"
                            class="rounded-lg p-2 text-red-500 hover:bg-red-50 hover:text-red-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-1"
                            title="Hapus" aria-label="Hapus data <?php echo htmlspecialchars($row['nama_anak']); ?>">
                            <?php echo sok_icon('trash', 'h-4 w-4'); ?>
                        </button>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <div class="mt-8 flex items-center justify-between border-t border-ink-200 pt-4">
                <p class="text-sm text-ink-500">
                    Menampilkan <span class="font-medium text-ink-900"><?php echo $offset + 1; ?></span> -
                    <span class="font-medium text-ink-900"><?php echo min($offset + $limit, $total_data); ?></span> dari
                    <span class="font-medium text-ink-900"><?php echo $total_data; ?></span> data
                </p>
                <div class="flex gap-1">
                    <?php if ($page > 1): ?>
                        <a href="<?php echo htmlspecialchars(sok_build_url('anak.php', ['page' => $page - 1])); ?>" class="rounded-lg border border-ink-200 bg-white px-3 py-1.5 text-sm font-medium text-ink-700 hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">Sebelumnya</a>
                    <?php endif; ?>

                    <?php if ($page < $total_pages): ?>
                        <a href="<?php echo htmlspecialchars(sok_build_url('anak.php', ['page' => $page + 1])); ?>" class="rounded-lg border border-ink-200 bg-white px-3 py-1.5 text-sm font-medium text-ink-700 hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">Berikutnya</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

    <?php endif; ?>
</div>

<!-- Modal detail profil -->
<div id="detailModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/70 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="detailModalTitle">
    <div class="relative mx-auto my-8 w-full max-w-lg rounded-2xl border border-ink-200 bg-white shadow-2xl">

        <div class="flex items-center justify-between border-b border-ink-200 bg-ink-50 px-6 py-4 rounded-t-2xl">
            <h3 id="detailModalTitle" class="text-lg font-bold text-ink-900">Detail Profil Anak</h3>
            <button type="button" onclick="closeModal('detailModal')" class="rounded-lg p-1.5 text-ink-500 hover:bg-ink-200 hover:text-ink-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600" aria-label="Tutup detail">
                <?php echo sok_icon('x', 'h-5 w-5'); ?>
            </button>
        </div>

        <div class="p-6">
            <div class="flex flex-col items-center pb-6 border-b border-ink-100">
                <div id="modalAvatarWrap" class="h-24 w-24 rounded-full border-4 border-white shadow-lg bg-brand-50 flex items-center justify-center overflow-hidden mb-3">
                    <?php echo sok_icon('child', 'h-10 w-10 text-brand-300'); ?>
                </div>
                <h4 id="modalNama" class="text-xl font-bold text-ink-900">-</h4>
                <p id="modalNik" class="text-sm font-mono text-ink-500 mt-1">NIK: -</p>
                <div class="mt-2 flex gap-2">
                    <span id="modalJk" class="rounded-full bg-ink-100 px-2.5 py-0.5 text-xs font-medium text-ink-700">-</span>
                    <span id="modalUsia" class="rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-medium text-brand-700">-</span>
                </div>
            </div>

            <div class="mt-6 space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <p class="text-xs text-ink-500">Tanggal Lahir</p>
                        <p id="modalTgl" class="text-sm font-medium text-ink-900">-</p>
                    </div>
                    <div>
                        <p class="text-xs text-ink-500">Nomor KK</p>
                        <p id="modalKk" class="text-sm font-medium text-ink-900 font-mono">-</p>
                    </div>
                    <div>
                        <p class="text-xs text-ink-500">Nama Orang Tua</p>
                        <p id="modalOrtu" class="text-sm font-medium text-ink-900">-</p>
                    </div>
                    <div>
                        <p class="text-xs text-ink-500">NIK Orang Tua</p>
                        <p id="modalNikOrtu" class="text-sm font-medium text-ink-900 font-mono">-</p>
                    </div>
                    <div>
                        <p class="text-xs text-ink-500">No. HP Orang Tua</p>
                        <p id="modalHp" class="text-sm font-medium text-ink-900">-</p>
                    </div>
                    <div>
                        <p class="text-xs text-ink-500">Nama Wali</p>
                        <p id="modalWali" class="text-sm font-medium text-ink-900">-</p>
                    </div>
                </div>
                <div>
                    <p class="text-xs text-ink-500">Alamat (RW, Desa, Kecamatan)</p>
                    <p id="modalAlamat" class="text-sm font-medium text-ink-900">-</p>
                </div>
            </div>
        </div>

        <div class="flex justify-end border-t border-ink-200 bg-ink-50 px-6 py-4 rounded-b-2xl">
            <button type="button" onclick="closeModal('detailModal')" class="rounded-lg border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">Tutup</button>
        </div>
    </div>
</div>

<!-- Modal hapus (POST) -->
<div id="deleteModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/70 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">
    <div class="relative mx-auto my-8 w-full max-w-sm rounded-2xl border border-ink-200 bg-white p-6 shadow-2xl text-center">

        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-red-50 text-red-600 ring-4 ring-red-100 mb-4">
            <?php echo sok_icon('alert', 'h-7 w-7'); ?>
        </div>

        <h3 id="deleteModalTitle" class="text-lg font-bold text-ink-900">Hapus Data Anak?</h3>
        <p class="mt-2 text-sm text-ink-600">
            Anda akan menghapus data <strong id="deleteNama" class="text-ink-900"></strong> secara permanen.
            Semua riwayat pengukurannya juga akan terhapus.
        </p>

        <form method="POST" action="anak.php" class="mt-6 flex justify-center gap-2">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" id="deleteId" value="">

            <button type="button" onclick="closeModal('deleteModal')" class="flex-1 rounded-lg border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">Batal</button>
            <button type="submit" class="flex-1 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow-soft hover:bg-red-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:ring-offset-2">Ya, Hapus</button>
        </form>
    </div>
</div>

<script>
(function() {
    'use strict';

    // ============================================================
    // Dropdown dinamis: Kecamatan → Desa (auto-submit form filter)
    // ============================================================
    var desaData = <?php echo json_encode($desa_list, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var kecSelect = document.getElementById('filterKecamatan');
    var desaSelect = document.getElementById('filterDesa');

    if (kecSelect && desaSelect) {
        kecSelect.addEventListener('change', function () {
            var kec = this.value;
            desaSelect.innerHTML = '';
            var placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Desa';
            desaSelect.appendChild(placeholder);

            if (kec && desaData[kec] && desaData[kec].length > 0) {
                desaData[kec].forEach(function (d) {
                    var opt = document.createElement('option');
                    opt.value = d;
                    opt.textContent = d;
                    desaSelect.appendChild(opt);
                });
            }
            this.form.submit();
        });

        desaSelect.addEventListener('change', function () {
            this.form.submit();
        });
    }

    // ============================================================
    // Manajemen modal (a11y: focus trap + focus return)
    // ============================================================
    var lastFocused = null;
    var activeModal = null;

    function focusables(modal) {
        return modal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
    }

    function openModal(id) {
        var m = document.getElementById(id);
        if (!m) return;

        lastFocused = document.activeElement;
        m.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        activeModal = m;

        var f = focusables(m);
        if (f.length) setTimeout(function () { f[0].focus(); }, 50);

        document.addEventListener('keydown', onKeydown);
    }

    window.closeModal = function (id) {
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
    };

    function onKeydown(e) {
        if (!activeModal) return;

        if (e.key === 'Escape') {
            window.closeModal(activeModal.id);
            return;
        }
        if (e.key !== 'Tab') return;

        var f = focusables(activeModal);
        if (f.length === 0) return;
        var first = f[0], last = f[f.length - 1];

        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault(); last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault(); first.focus();
        }
    }

    // Klik di backdrop → tutup modal.
    document.querySelectorAll('.fixed.inset-0').forEach(function (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === this) window.closeModal(this.id);
        });
    });

    // ============================================================
    // Modal detail — render via createElement (bukan innerHTML) untuk
    // menghindari XSS dari nilai data-* dan aman untuk fallback SVG.
    // ============================================================
    var FALLBACK_AVATAR_SVG_NS = 'http://www.w3.org/2000/svg';

    function renderAvatar(fotoUrl) {
        var wrap = document.getElementById('modalAvatarWrap');
        if (!wrap) return;
        wrap.innerHTML = '';

        if (fotoUrl && fotoUrl !== '') {
            var img = document.createElement('img');
            img.src = fotoUrl;
            img.className = 'h-full w-full object-cover';
            img.alt = 'Foto anak';
            img.onerror = function () {
                wrap.innerHTML = '';
                var svg = document.createElementNS(FALLBACK_AVATAR_SVG_NS, 'svg');
                svg.setAttribute('class', 'h-10 w-10 text-brand-300');
                svg.setAttribute('fill', 'none');
                svg.setAttribute('viewBox', '0 0 24 24');
                svg.setAttribute('stroke', 'currentColor');
                svg.setAttribute('stroke-width', '2');
                svg.setAttribute('aria-hidden', 'true');
                var path = document.createElementNS(FALLBACK_AVATAR_SVG_NS, 'path');
                path.setAttribute('stroke-linecap', 'round');
                path.setAttribute('stroke-linejoin', 'round');
                path.setAttribute('d', 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z');
                svg.appendChild(path);
                wrap.appendChild(svg);
            };
            wrap.appendChild(img);
        } else {
            var svg = document.createElementNS(FALLBACK_AVATAR_SVG_NS, 'svg');
            svg.setAttribute('class', 'h-10 w-10 text-brand-300');
            svg.setAttribute('fill', 'none');
            svg.setAttribute('viewBox', '0 0 24 24');
            svg.setAttribute('stroke', 'currentColor');
            svg.setAttribute('stroke-width', '2');
            svg.setAttribute('aria-hidden', 'true');
            var path = document.createElementNS(FALLBACK_AVATAR_SVG_NS, 'path');
            path.setAttribute('stroke-linecap', 'round');
            path.setAttribute('stroke-linejoin', 'round');
            path.setAttribute('d', 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z');
            svg.appendChild(path);
            wrap.appendChild(svg);
        }
    }

    window.showDetail = function (btn) {
        var nama   = btn.getAttribute('data-nama');
        var nik    = btn.getAttribute('data-nik');
        var kk     = btn.getAttribute('data-kk');
        var jk     = btn.getAttribute('data-jk');
        var tgl    = btn.getAttribute('data-tgl');
        var usia   = btn.getAttribute('data-usia');
        var ortu   = btn.getAttribute('data-ortu');
        var nikOrtu = btn.getAttribute('data-nik_ortu');
        var hp     = btn.getAttribute('data-hp');
        var wali   = btn.getAttribute('data-wali');
        var alamat = btn.getAttribute('data-alamat');
        var foto   = btn.getAttribute('data-foto');

        document.getElementById('modalNama').textContent = nama;
        document.getElementById('modalNik').textContent = 'NIK: ' + nik;
        document.getElementById('modalKk').textContent = kk;
        document.getElementById('modalJk').textContent = jk;
        document.getElementById('modalTgl').textContent = tgl;
        document.getElementById('modalUsia').textContent = usia;
        document.getElementById('modalOrtu').textContent = ortu;
        document.getElementById('modalNikOrtu').textContent = nikOrtu;
        document.getElementById('modalHp').textContent = hp;
        document.getElementById('modalWali').textContent = wali;
        document.getElementById('modalAlamat').textContent = alamat;

        renderAvatar(foto);

        openModal('detailModal');
    };

    // ============================================================
    // Konfirmasi hapus — isi nama + id di modal, lalu submit POST.
    // ============================================================
    window.confirmDelete = function (btn) {
        document.getElementById('deleteId').value = btn.getAttribute('data-id');
        document.getElementById('deleteNama').textContent = btn.getAttribute('data-nama');
        openModal('deleteModal');
    };

})();
</script>

<?php include 'includes/footer.php'; ?>