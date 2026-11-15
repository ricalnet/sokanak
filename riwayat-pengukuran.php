<?php
/**
 * riwayat-pengukuran.php — Sok!Anak
 *
 * Halaman riwayat pengukuran per anak: profil, statistik terakhir,
 * chart tren pertumbuhan (Chart.js), timeline 5 pengukuran terakhir,
 * list riwayat lengkap dengan aksi (foto, catatan, edit, hapus), dan
 * modal Cek Status Gizi (via includes/status_gizi.php).
 *
 * Dependensi:
 *  - config/database.php       : $conn, check_login(), is_kader().
 *  - includes/upload_helper.php: safe_upload_path(), safe_upload_exists(),
 *                                safe_upload_unlink() — path-traversal defense.
 *  - includes/svg_icons.php    : sok_icon() (77 ikon terpusat).
 *  - includes/helpers.php      : sok_sync_anak_from_latest_pengukuran().
 *  - includes/who_lms.php      : formatUsiaDisplay / hitungUsiaBulanWHO.
 *  - includes/status_gizi.php  : modal analisis gizi (di-include dengan
 *                                konstanta INCLUDED).
 *  - assets/js/chart.min.js    : Chart.js (lokal, bukan CDN).
 *
 * Alur POST (hapus):
 *  1. Verifikasi CSRF.
 *  2. Cek akses (kader hanya desa sendiri).
 *  3. DELETE; foto dihapus SETELAH commit (deferred deletion).
 *  4. Sync cache anak via helper safe-fail.
 *  5. Rotate CSRF; flash success; redirect (PRG).
 *
 * Scoping: kader hanya desa sendiri; admin lintas desa.
 *
 * Catatan CSP (technical debt, di luar scope pass ini):
 *  - Inline `onclick="..."` pada beberapa tombol (showStatusGizi,
 *    switchChart, closeModal, showPhoto, showNote, confirmDelete).
 *    Konversi ke addEventListener memerlukan rewrite besar.
 *
 * Catatan layout: chart + timeline grid memakai breakpoint xl (bukan lg)
 * agar tidak overflow saat sidebar app-mode terlihat (content = 768px).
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

$flash_success = $_SESSION['riwayat_success'] ?? '';
$flash_error   = $_SESSION['riwayat_error'] ?? '';
unset($_SESSION['riwayat_success'], $_SESSION['riwayat_error']);

$anak_id = isset($_GET['anak_id']) ? (int) $_GET['anak_id'] : 0;

if ($anak_id <= 0) {
    header("Location: anak.php");
    exit();
}

// ============================================================
// Handler hapus (POST)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $del_id = (int) ($_POST['id'] ?? 0);
    $token  = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $_SESSION['riwayat_error'] = "Sesi tidak valid. Silakan coba lagi.";
    } elseif ($del_id <= 0) {
        $_SESSION['riwayat_error'] = "ID pengukuran tidak valid.";
    } else {
        // Scope check: kader hanya desa sendiri.
        $sql_chk = "SELECT p.id, p.foto_pengukuran FROM pengukuran p JOIN anak a ON p.anak_id = a.id WHERE p.id = ? AND p.anak_id = ?";
        if ($is_kader_user) $sql_chk .= " AND a.desa = ?";

        $stmt = $conn->prepare($sql_chk);
        if (!$stmt) {
            error_log("[SokAnak] riwayat: prepare chk gagal: " . $conn->error);
            $_SESSION['riwayat_error'] = "Layanan sedang tidak tersedia.";
        } else {
            if ($is_kader_user) $stmt->bind_param("iis", $del_id, $anak_id, $user_desa);
            else $stmt->bind_param("ii", $del_id, $anak_id);

            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res->fetch_assoc();
            $stmt->close();

            if (!$row) {
                $_SESSION['riwayat_error'] = "Data tidak ditemukan atau Anda tidak memiliki akses.";
            } else {
                // Deferred deletion: file baru dihapus SETELAH commit sukses.
                $foto_to_delete = !empty($row['foto_pengukuran']) ? $row['foto_pengukuran'] : null;

                $stmt = $conn->prepare("DELETE FROM pengukuran WHERE id = ?");
                if (!$stmt) {
                    error_log("[SokAnak] riwayat: prepare delete gagal: " . $conn->error);
                    $_SESSION['riwayat_error'] = "Layanan sedang tidak tersedia.";
                } else {
                    $stmt->bind_param("i", $del_id);

                    try {
                        if ($stmt->execute()) {
                            $stmt->close();

                            if ($foto_to_delete !== null) {
                                safe_upload_unlink($foto_to_delete);
                            }

                            // Sync cache kolom anak — helper safe-fail.
                            sok_sync_anak_from_latest_pengukuran($conn, $anak_id);

                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $_SESSION['riwayat_success'] = "Data pengukuran berhasil dihapus.";
                        } else {
                            error_log("[SokAnak] delete pengukuran gagal: " . $stmt->error . " (id=$del_id, anak_id=$anak_id)");
                            $stmt->close();
                            $_SESSION['riwayat_error'] = "Gagal menghapus data. Coba lagi nanti.";
                        }
                    } catch (mysqli_sql_exception $e) {
                        error_log("[SokAnak] delete pengukuran exception: " . $e->getMessage() . " (id=$del_id, anak_id=$anak_id)");
                        $stmt->close();
                        $_SESSION['riwayat_error'] = "Gagal menghapus data. Coba lagi nanti.";
                    }
                }
            }
        }
    }
    header("Location: riwayat-pengukuran.php?anak_id=" . $anak_id);
    exit();
}

// ============================================================
// Fetch data anak
// ============================================================
$sql_anak = "SELECT * FROM anak WHERE id = ?";
if ($is_kader_user) $sql_anak .= " AND desa = ?";

$stmt = $conn->prepare($sql_anak);
if ($is_kader_user) $stmt->bind_param("is", $anak_id, $user_desa);
else $stmt->bind_param("i", $anak_id);

$stmt->execute();
$anak = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$anak) {
    header("Location: anak.php");
    exit();
}

// Sanitasi path foto profil anak.
$anak_foto_safe = safe_upload_path($anak['foto_pengukuran'] ?? '');
$anak_has_foto  = ($anak_foto_safe !== null && safe_upload_exists($anak_foto_safe));

// Usia saat ini.
$age_str = '';
if (!empty($anak['tgl_lahir'])) {
    if (function_exists('formatUsiaDisplay') && function_exists('hitungUsiaBulanWHO')) {
        $age_str = formatUsiaDisplay(hitungUsiaBulanWHO($anak['tgl_lahir']));
    } else {
        $diff = (new DateTime('today'))->diff(new DateTime($anak['tgl_lahir']));
        $age_str = $diff->y > 0 ? $diff->y . ' thn' : ($diff->m > 0 ? $diff->m . ' bln' : $diff->d . ' hr');
    }
}

// ============================================================
// Fetch & proses riwayat
// ============================================================
$riwayat_data = [];
$sql_riwayat = "SELECT p.*, u.nama_lengkap as petugas
                FROM pengukuran p
                LEFT JOIN users u ON p.created_by = u.id
                WHERE p.anak_id = ?
                ORDER BY p.tanggal_pengukuran ASC, p.created_at ASC";
$stmt = $conn->prepare($sql_riwayat);
$stmt->bind_param("i", $anak_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $riwayat_data[] = $row;
}
$stmt->close();

$num_riwayat = count($riwayat_data);

// Chart arrays & statistik selisih antar pengukuran.
$chart_dates = []; $chart_bb = []; $chart_pb = []; $chart_lk = []; $chart_ll = [];
$sum_bb = 0; $count_bb = 0; $sum_pb = 0; $count_pb = 0;
$prev_bb = null; $prev_pb = null;

foreach ($riwayat_data as $index => $r) {
    // Chart data — hanya baris yang punya minimal satu metrik.
    if ($r['berat_badan'] !== null || $r['panjang_badan'] !== null || $r['lingkar_kepala'] !== null || $r['lingkar_lengan'] !== null) {
        $chart_dates[] = date('d/m/y', strtotime($r['tanggal_pengukuran']));
        $chart_bb[] = $r['berat_badan'];
        $chart_pb[] = $r['panjang_badan'];
        $chart_lk[] = $r['lingkar_kepala'];
        $chart_ll[] = $r['lingkar_lengan'];
    }

    // Statistik & selisih antar pengukuran.
    if ($r['berat_badan'] !== null) { $sum_bb += $r['berat_badan']; $count_bb++; }
    if ($r['panjang_badan'] !== null) { $sum_pb += $r['panjang_badan']; $count_pb++; }

    $diff_bb = ($prev_bb !== null && $r['berat_badan'] !== null) ? $r['berat_badan'] - $prev_bb : null;
    $diff_pb = ($prev_pb !== null && $r['panjang_badan'] !== null) ? $r['panjang_badan'] - $prev_pb : null;

    $riwayat_data[$index]['diff_bb'] = $diff_bb;
    $riwayat_data[$index]['diff_pb'] = $diff_pb;

    // Sanitasi path foto per baris.
    $riwayat_data[$index]['foto_safe'] = safe_upload_path($r['foto_pengukuran'] ?? '');

    $prev_bb = $r['berat_badan'];
    $prev_pb = $r['panjang_badan'];
}

$avg_bb = $count_bb > 0 ? $sum_bb / $count_bb : 0;
$avg_pb = $count_pb > 0 ? $sum_pb / $count_pb : 0;

// List tampil terbaru di atas; timeline 5 terbaru.
$list_data = array_reverse($riwayat_data);
$timeline_data = array_slice($list_data, 0, 5);

// ============================================================
// Integrasi modal status gizi
// ============================================================
define('INCLUDED', true);
include 'includes/status_gizi.php';

$page_title = "Riwayat: " . htmlspecialchars($anak['nama_anak']);
include 'includes/header.php';
?>

<script src="assets/js/chart.min.js"></script>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">

    <!-- Header & breadcrumb -->
    <nav class="mb-4" aria-label="Breadcrumb">
        <ol class="flex flex-wrap items-center gap-1.5 text-sm text-ink-500">
            <li><a href="dashboard.php" class="hover:text-brand-600">Dashboard</a></li>
            <li aria-hidden="true" class="text-ink-300">/</li>
            <li><a href="anak.php" class="hover:text-brand-600">Data Anak</a></li>
            <li aria-hidden="true" class="text-ink-300">/</li>
            <li><span class="font-medium text-ink-900">Riwayat</span></li>
        </ol>
    </nav>

    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">Riwayat Pengukuran</h1>
            <p class="mt-1 text-sm text-ink-500">Monitor tren pertumbuhan dan status gizi anak.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="anak.php" class="inline-flex items-center justify-center gap-2 rounded-lg border border-ink-200 bg-white px-3 py-2 text-sm font-medium text-ink-700 shadow-soft transition-colors hover:bg-ink-50">
                <?php echo sok_icon('arrow-left', 'h-4 w-4'); ?> Kembali
            </a>
            <button type="button" onclick="showStatusGizi()" class="inline-flex items-center justify-center gap-2 rounded-lg bg-ink-800 px-3 py-2 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-ink-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink-800">
                <?php echo sok_icon('stethoscope', 'h-4 w-4'); ?> Cek Status Gizi
            </button>
            <a href="input-pengukuran.php?anak_id=<?php echo $anak_id; ?>" class="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-500 px-3 py-2 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600">
                <?php echo sok_icon('plus', 'h-4 w-4'); ?> Ukur Baru
            </a>
        </div>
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

    <!-- Profil anak -->
    <div class="mb-6 rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
        <div class="flex flex-col md:flex-row items-start md:items-center gap-6">

            <div class="relative shrink-0">
                <?php if ($anak_has_foto): ?>
                    <img src="<?php echo htmlspecialchars($anak_foto_safe, ENT_QUOTES, 'UTF-8'); ?>" class="h-20 w-20 rounded-2xl object-cover border-4 border-white shadow-sm" alt="<?php echo htmlspecialchars($anak['nama_anak']); ?>">
                <?php else: ?>
                    <div class="flex h-20 w-20 items-center justify-center rounded-2xl border-4 border-white bg-brand-50 shadow-sm text-brand-400">
                        <?php echo sok_icon('child', 'h-10 w-10'); ?>
                    </div>
                <?php endif; ?>
                <div class="absolute -bottom-1 -right-1 flex h-6 w-6 items-center justify-center rounded-full bg-brand-500 border-2 border-white">
                    <span class="h-2 w-2 rounded-full bg-white"></span>
                </div>
            </div>

            <div class="flex-1">
                <h2 class="text-xl font-bold text-ink-900"><?php echo htmlspecialchars($anak['nama_anak']); ?></h2>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                    <span class="inline-flex items-center rounded-md bg-ink-100 px-2 py-0.5 font-medium text-ink-700">
                        <?php echo $anak['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan'; ?>
                    </span>
                    <span class="inline-flex items-center rounded-md bg-ink-100 px-2 py-0.5 font-medium text-ink-700">
                        Usia: <?php echo htmlspecialchars($age_str); ?>
                    </span>
                    <span class="inline-flex items-center rounded-md bg-ink-100 px-2 py-0.5 font-medium text-ink-700 font-mono">
                        NIK: <?php echo htmlspecialchars($anak['NIK']); ?>
                    </span>
                </div>
                <p class="mt-2 text-sm text-ink-500">
                    Orang Tua: <span class="font-medium text-ink-900"><?php echo htmlspecialchars($anak['nama_ortu']); ?></span>
                    (<?php echo htmlspecialchars($anak['hp_ortu']); ?>)
                </p>
            </div>

            <div class="w-full md:w-auto text-left md:text-right border-t md:border-t-0 md:border-l border-ink-100 pt-4 md:pt-0 md:pl-6">
                <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Total Pengukuran</p>
                <p class="text-3xl font-bold text-brand-600"><?php echo $num_riwayat; ?><span class="text-base font-medium text-ink-400 ml-1">kali</span></p>
            </div>
        </div>
    </div>

    <!-- Stat cards: null ditampilkan sebagai "—", bukan "0.0". -->
    <div class="mb-8 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <!-- BB -->
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                    <?php echo sok_icon('scale', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Berat Badan</p>
                    <p class="text-xl font-bold text-ink-900">
                        <?php if ($anak['berat_badan'] !== null && (float) $anak['berat_badan'] > 0): ?>
                            <?php echo number_format((float) $anak['berat_badan'], 1, ',', '.'); ?> <span class="text-sm font-normal">kg</span>
                        <?php else: ?>
                            <span class="text-ink-300">—</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <?php if ($avg_bb > 0): ?>
                <p class="mt-2 text-xs text-ink-500 border-t border-ink-100 pt-2">Rata-rata: <?php echo number_format($avg_bb, 1, ',', '.'); ?> kg</p>
            <?php endif; ?>
        </div>

        <!-- PB -->
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                    <?php echo sok_icon('ruler', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Panjang Badan</p>
                    <p class="text-xl font-bold text-ink-900">
                        <?php if ($anak['panjang_badan'] !== null && (float) $anak['panjang_badan'] > 0): ?>
                            <?php echo number_format((float) $anak['panjang_badan'], 1, ',', '.'); ?> <span class="text-sm font-normal">cm</span>
                        <?php else: ?>
                            <span class="text-ink-300">—</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <?php if ($avg_pb > 0): ?>
                <p class="mt-2 text-xs text-ink-500 border-t border-ink-100 pt-2">Rata-rata: <?php echo number_format($avg_pb, 1, ',', '.'); ?> cm</p>
            <?php endif; ?>
        </div>

        <!-- LK -->
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-purple-50 text-purple-600">
                    <?php echo sok_icon('brain', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Lingkar Kepala</p>
                    <p class="text-xl font-bold text-ink-900">
                        <?php if ($anak['lingkar_kepala'] !== null && (float) $anak['lingkar_kepala'] > 0): ?>
                            <?php echo number_format((float) $anak['lingkar_kepala'], 1, ',', '.'); ?> <span class="text-sm font-normal">cm</span>
                        <?php else: ?>
                            <span class="text-ink-300">—</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        </div>

        <!-- LL -->
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                    <?php echo sok_icon('hand', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Lingkar Lengan</p>
                    <p class="text-xl font-bold text-ink-900">
                        <?php if ($anak['lingkar_lengan'] !== null && (float) $anak['lingkar_lengan'] > 0): ?>
                            <?php echo number_format((float) $anak['lingkar_lengan'], 1, ',', '.'); ?> <span class="text-sm font-normal">cm</span>
                        <?php else: ?>
                            <span class="text-ink-300">—</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Chart + timeline — breakpoint xl (bukan lg) untuk sidebar compat. -->
    <?php if ($num_riwayat >= 2): ?>
        <div class="mb-8 grid grid-cols-1 gap-6 xl:grid-cols-2">
            <!-- Chart tren -->
            <div class="rounded-2xl border border-ink-200 bg-white p-5 shadow-soft">
                <div class="mb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <h3 class="text-base font-semibold text-ink-900">Tren Pertumbuhan</h3>
                    <div class="flex rounded-lg bg-ink-100 p-1" role="group" aria-label="Pilih jenis data grafik">
                        <button type="button" onclick="switchChart('anthropometry')" id="btnChartAnthro"
                            class="rounded-md bg-white px-3 py-1 text-xs font-medium text-ink-900 shadow-soft transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1">BB & PB</button>
                        <button type="button" onclick="switchChart('circumference')" id="btnChartCirc"
                            class="rounded-md px-3 py-1 text-xs font-medium text-ink-600 transition-colors hover:text-ink-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1">Lingkar</button>
                    </div>
                </div>
                <div class="h-72 w-full">
                    <canvas id="mainChart"></canvas>
                </div>
            </div>

            <!-- Timeline 5 terakhir -->
            <div class="rounded-2xl border border-ink-200 bg-white p-5 shadow-soft flex flex-col">
                <h3 class="mb-4 text-base font-semibold text-ink-900 shrink-0">5 Pengukuran Terakhir</h3>
                <div class="relative border-l border-ink-200 ml-3 space-y-6 pb-2 max-h-[18rem] overflow-y-auto pr-2">
                    <?php foreach ($timeline_data as $row): ?>
                        <div class="relative pl-6">
                            <span class="absolute -left-1.5 top-1.5 h-3 w-3 rounded-full border-2 border-white bg-brand-500"></span>
                            <div class="text-sm font-medium text-ink-900"><?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?></div>
                            <div class="mt-1 text-xs text-ink-600">
                                <?php
                                $m = [];
                                if ($row['berat_badan']) $m[] = 'BB: ' . number_format($row['berat_badan'], 1, ',', '.') . ' kg';
                                if ($row['panjang_badan']) $m[] = 'PB: ' . number_format($row['panjang_badan'], 1, ',', '.') . ' cm';
                                echo implode(' • ', $m);
                                ?>
                            </div>
                            <?php if ($row['catatan']): ?>
                                <div class="mt-1 text-xs text-ink-400 italic truncate max-w-xs">"<?php echo htmlspecialchars($row['catatan']); ?>"</div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- List riwayat -->
    <div class="rounded-2xl border border-ink-200 bg-white shadow-soft overflow-hidden">
        <div class="border-b border-ink-200 px-6 py-4 bg-ink-50">
            <h3 class="text-base font-semibold text-ink-900">Detail Riwayat Pengukuran</h3>
        </div>

        <?php if ($num_riwayat === 0): ?>
            <div class="p-12 text-center">
                <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-ink-50 text-ink-400 mb-4">
                    <?php echo sok_icon('chart', 'h-8 w-8'); ?>
                </div>
                <h4 class="text-lg font-semibold text-ink-900">Belum ada data pengukuran</h4>
                <p class="mt-1 text-sm text-ink-500">Mulai dengan menambahkan pengukuran pertama untuk anak ini.</p>
                <a href="input-pengukuran.php?anak_id=<?php echo $anak_id; ?>" class="mt-4 inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">
                    <?php echo sok_icon('plus', 'h-4 w-4'); ?> Tambah Pengukuran
                </a>
            </div>
        <?php else: ?>
            <div class="divide-y divide-ink-100">
                <?php foreach ($list_data as $row):
                    $row_foto_safe = $row['foto_safe'] ?? null;
                    $row_has_foto  = ($row_foto_safe !== null && safe_upload_exists($row_foto_safe));
                ?>
                    <div class="p-5 hover:bg-ink-50/50 transition-colors flex flex-col md:flex-row md:items-center justify-between gap-4">

                        <!-- Tanggal & petugas -->
                        <div class="md:w-1/4">
                            <p class="text-sm font-bold text-ink-900"><?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?></p>
                            <p class="text-xs text-ink-500">Petugas: <?php echo htmlspecialchars($row['petugas'] ?: 'System'); ?></p>
                        </div>

                        <!-- Metrik + selisih antar pengukuran -->
                        <div class="md:w-1/2 grid grid-cols-4 gap-2 text-xs">
                            <div class="rounded-lg bg-blue-50/50 p-2 border border-blue-100">
                                <span class="block text-[10px] font-semibold text-blue-600 uppercase">BB</span>
                                <span class="font-bold text-ink-900"><?php echo $row['berat_badan'] ? number_format($row['berat_badan'], 1, ',', '.') : '-'; ?></span>
                                <?php if ($row['diff_bb'] !== null && $row['diff_bb'] != 0): ?>
                                    <span class="block <?php echo $row['diff_bb'] > 0 ? 'text-emerald-600' : 'text-red-600'; ?>">
                                        <?php echo $row['diff_bb'] > 0 ? '+' : ''; ?><?php echo number_format($row['diff_bb'], 1, ',', '.'); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="rounded-lg bg-emerald-50/50 p-2 border border-emerald-100">
                                <span class="block text-[10px] font-semibold text-emerald-600 uppercase">PB</span>
                                <span class="font-bold text-ink-900"><?php echo $row['panjang_badan'] ? number_format($row['panjang_badan'], 1, ',', '.') : '-'; ?></span>
                                <?php if ($row['diff_pb'] !== null && $row['diff_pb'] != 0): ?>
                                    <span class="block <?php echo $row['diff_pb'] > 0 ? 'text-emerald-600' : 'text-red-600'; ?>">
                                        <?php echo $row['diff_pb'] > 0 ? '+' : ''; ?><?php echo number_format($row['diff_pb'], 1, ',', '.'); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="rounded-lg bg-purple-50/50 p-2 border border-purple-100">
                                <span class="block text-[10px] font-semibold text-purple-600 uppercase">LK</span>
                                <span class="font-bold text-ink-900"><?php echo $row['lingkar_kepala'] ? number_format($row['lingkar_kepala'], 1, ',', '.') : '-'; ?></span>
                            </div>
                            <div class="rounded-lg bg-amber-50/50 p-2 border border-amber-100">
                                <span class="block text-[10px] font-semibold text-amber-600 uppercase">LL</span>
                                <span class="font-bold text-ink-900"><?php echo $row['lingkar_lengan'] ? number_format($row['lingkar_lengan'], 1, ',', '.') : '-'; ?></span>
                            </div>
                        </div>

                        <!-- Aksi per baris -->
                        <div class="md:w-1/4 flex items-center md:justify-end gap-1">
                            <?php if ($row_has_foto): ?>
                                <button type="button"
                                    data-photo="<?php echo htmlspecialchars($row_foto_safe, ENT_QUOTES, 'UTF-8'); ?>"
                                    data-date="<?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?>"
                                    onclick="showPhoto(this)"
                                    class="rounded-lg p-2 text-ink-500 hover:bg-ink-200 hover:text-ink-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink-600"
                                    title="Foto" aria-label="Foto pengukuran <?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?>">
                                    <?php echo sok_icon('eye', 'h-4 w-4'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if ($row['catatan']): ?>
                                <button type="button"
                                    data-note="<?php echo htmlspecialchars($row['catatan'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-date="<?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?>"
                                    onclick="showNote(this)"
                                    class="rounded-lg p-2 text-ink-500 hover:bg-ink-200 hover:text-ink-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink-600"
                                    title="Catatan" aria-label="Catatan pengukuran <?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?>">
                                    <?php echo sok_icon('note', 'h-4 w-4'); ?>
                                </button>
                            <?php endif; ?>

                            <a href="edit-pengukuran.php?id=<?php echo (int) $row['id']; ?>"
                               class="rounded-lg p-2 text-brand-500 hover:bg-brand-50 hover:text-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                               title="Edit" aria-label="Edit pengukuran <?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?>">
                                <?php echo sok_icon('edit', 'h-4 w-4'); ?>
                            </a>

                            <button type="button"
                                data-id="<?php echo (int) $row['id']; ?>"
                                data-date="<?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?>"
                                onclick="confirmDelete(this)"
                                class="rounded-lg p-2 text-red-500 hover:bg-red-50 hover:text-red-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600"
                                title="Hapus" aria-label="Hapus pengukuran <?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?>">
                                <?php echo sok_icon('trash', 'h-4 w-4'); ?>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal foto -->
<div id="photoModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/80 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="photoModalTitle">
    <div class="relative mx-auto my-10 w-full max-w-2xl rounded-2xl bg-white shadow-2xl overflow-hidden">
        <div class="flex items-center justify-between border-b border-ink-200 p-4">
            <div>
                <h3 id="photoModalTitle" class="text-lg font-bold text-ink-900">Foto Pengukuran</h3>
                <p id="photoDate" class="text-xs text-ink-500">Tanggal</p>
            </div>
            <button type="button" onclick="closeModal('photoModal')" class="rounded-lg p-2 text-ink-500 hover:bg-ink-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink-600" aria-label="Tutup foto">
                <?php echo sok_icon('x', 'h-5 w-5'); ?>
            </button>
        </div>
        <div class="p-4 bg-ink-50 flex justify-center">
            <img id="photoImg" src="" class="max-h-[60vh] w-auto rounded-lg shadow-sm" alt="Foto pengukuran">
        </div>
    </div>
</div>

<!-- Modal catatan -->
<div id="noteModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/70 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="noteModalTitle">
    <div class="relative mx-auto my-10 w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
        <div class="flex items-center justify-between mb-4">
            <h3 id="noteModalTitle" class="text-lg font-bold text-ink-900">Catatan Pengukuran</h3>
            <button type="button" onclick="closeModal('noteModal')" class="rounded-lg p-1.5 text-ink-500 hover:bg-ink-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink-600" aria-label="Tutup catatan">
                <?php echo sok_icon('x', 'h-5 w-5'); ?>
            </button>
        </div>
        <p id="noteDate" class="text-xs font-semibold text-brand-600 mb-2">Tanggal</p>
        <div id="noteText" class="text-sm text-ink-700 whitespace-pre-wrap rounded-xl bg-ink-50 p-4 border border-ink-100"></div>
        <div class="mt-6 flex justify-end">
            <button type="button" onclick="closeModal('noteModal')" class="rounded-lg bg-ink-900 px-4 py-2 text-sm font-semibold text-white hover:bg-ink-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink-800">Tutup</button>
        </div>
    </div>
</div>

<!-- Modal hapus (POST) -->
<div id="deleteModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/70 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">
    <div class="relative mx-auto my-10 w-full max-w-sm rounded-2xl bg-white p-6 shadow-2xl text-center">
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-red-50 text-red-600 ring-4 ring-red-100 mb-4">
            <?php echo sok_icon('alert', 'h-7 w-7'); ?>
        </div>
        <h3 id="deleteModalTitle" class="text-lg font-bold text-ink-900">Hapus Pengukuran?</h3>
        <p class="mt-2 text-sm text-ink-600">
            Anda akan menghapus data pengukuran tanggal <strong id="deleteDate" class="text-ink-900"></strong>. Data yang dihapus tidak dapat dikembalikan.
        </p>

        <form method="POST" action="riwayat-pengukuran.php?anak_id=<?php echo $anak_id; ?>" class="mt-6 flex justify-center gap-2">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" id="deleteId" value="">

            <button type="button" onclick="closeModal('deleteModal')" class="flex-1 rounded-lg border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 hover:bg-ink-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink-600">Batal</button>
            <button type="submit" class="flex-1 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">Ya, Hapus</button>
        </form>
    </div>
</div>

<script>
(function() {
    'use strict';

    // ============================================================
    // Chart.js init
    // ============================================================
    var mainChart = null;
    var labels   = <?php echo json_encode($chart_dates); ?>;
    var dataBB   = <?php echo json_encode($chart_bb); ?>;
    var dataPB   = <?php echo json_encode($chart_pb); ?>;
    var dataLK   = <?php echo json_encode($chart_lk); ?>;
    var dataLL   = <?php echo json_encode($chart_ll); ?>;

    function initChart() {
        var ctx = document.getElementById('mainChart');
        if (!ctx || labels.length < 2) return;

        mainChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Berat Badan (kg)',
                        data: dataBB,
                        borderColor: '#e2001a',
                        backgroundColor: 'rgba(226, 0, 26, 0.1)',
                        tension: 0.3, fill: true, yAxisID: 'y'
                    },
                    {
                        label: 'Panjang Badan (cm)',
                        data: dataPB,
                        borderColor: '#059669',
                        backgroundColor: 'rgba(5, 150, 105, 0.1)',
                        tension: 0.3, fill: true, yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'top', labels: { usePointStyle: true, boxWidth: 8, font: {size: 11} } }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { font: {size: 10} } },
                    y: { type: 'linear', display: true, position: 'left', title: {display: true, text: 'Berat (kg)'}, grid: {color: 'rgba(226,232,240,0.5)'} },
                    y1: { type: 'linear', display: true, position: 'right', title: {display: true, text: 'Tinggi (cm)'}, grid: {drawOnChartArea: false} }
                }
            }
        });
    }

    // Toggle dataset chart: antropometri (BB/PB) vs lingkar (LK/LL).
    window.switchChart = function (type) {
        if (!mainChart) return;
        var btnAnthro = document.getElementById('btnChartAnthro');
        var btnCirc   = document.getElementById('btnChartCirc');

        var activeCls   = 'rounded-md bg-white px-3 py-1 text-xs font-medium text-ink-900 shadow-soft transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1';
        var inactiveCls = 'rounded-md px-3 py-1 text-xs font-medium text-ink-600 transition-colors hover:text-ink-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1';

        if (type === 'anthropometry') {
            mainChart.data.datasets = [
                { label: 'Berat Badan (kg)', data: dataBB, borderColor: '#e2001a', backgroundColor: 'rgba(226,0,26,0.1)', tension: 0.3, fill: true, yAxisID: 'y' },
                { label: 'Panjang Badan (cm)', data: dataPB, borderColor: '#059669', backgroundColor: 'rgba(5,150,105,0.1)', tension: 0.3, fill: true, yAxisID: 'y1' }
            ];
            mainChart.options.scales.y.title.text  = 'Berat (kg)';
            mainChart.options.scales.y1.title.text = 'Tinggi (cm)';
            btnAnthro.className = activeCls;
            btnCirc.className   = inactiveCls;
        } else {
            mainChart.data.datasets = [
                { label: 'Lingkar Kepala (cm)', data: dataLK, borderColor: '#7c3aed', backgroundColor: 'rgba(124,58,237,0.1)', tension: 0.3, fill: true, yAxisID: 'y' },
                { label: 'Lingkar Lengan (cm)', data: dataLL, borderColor: '#d97706', backgroundColor: 'rgba(217,119,6,0.1)', tension: 0.3, fill: true, yAxisID: 'y1' }
            ];
            mainChart.options.scales.y.title.text  = 'Lingkar Kepala (cm)';
            mainChart.options.scales.y1.title.text = 'Lingkar Lengan (cm)';
            btnAnthro.className = inactiveCls;
            btnCirc.className   = activeCls;
        }

        mainChart.update();
        mainChart.resize();
    };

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

    // Klik backdrop → tutup modal.
    document.querySelectorAll('.fixed.inset-0').forEach(function (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === this) window.closeModal(this.id);
        });
    });

    // ============================================================
    // Show foto & catatan — XSS-safe via textContent.
    // ============================================================
    window.showPhoto = function (btn) {
        var img = document.getElementById('photoImg');
        img.style.display = 'block';

        img.onerror = function () {
            this.style.display = 'none';
            var wrap = this.parentElement;
            var old = wrap.querySelector('.photo-fallback');
            if (old) return;
            var p = document.createElement('p');
            p.className = 'photo-fallback text-sm text-ink-500';
            p.textContent = 'Foto tidak dapat dimuat.';
            wrap.appendChild(p);
        };
        img.onload = function () {
            var wrap = this.parentElement;
            var old = wrap.querySelector('.photo-fallback');
            if (old) old.remove();
            this.style.display = 'block';
        };

        img.src = btn.getAttribute('data-photo');
        document.getElementById('photoDate').textContent = 'Tanggal: ' + btn.getAttribute('data-date');
        openModal('photoModal');
    };

    window.showNote = function (btn) {
        document.getElementById('noteText').textContent = btn.getAttribute('data-note');
        document.getElementById('noteDate').textContent = 'Tanggal: ' + btn.getAttribute('data-date');
        openModal('noteModal');
    };

    // ============================================================
    // Konfirmasi hapus — isi tanggal + id di modal, lalu submit POST.
    // ============================================================
    window.confirmDelete = function (btn) {
        document.getElementById('deleteId').value = btn.getAttribute('data-id');
        document.getElementById('deleteDate').textContent = btn.getAttribute('data-date');
        openModal('deleteModal');
    };

    // Init chart saat DOM siap.
    document.addEventListener('DOMContentLoaded', initChart);

})();
</script>

<?php include 'includes/footer.php'; ?>