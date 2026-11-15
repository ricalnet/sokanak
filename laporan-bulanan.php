<?php
/**
 * laporan-bulanan.php — Sok!Anak
 *
 * Laporan bulanan pengukuran: filter (bulan/tahun/kecamatan/desa/RW/JK/
 * status/cari), hitung Z-score per baris, tampilan layar (list) +
 * tampilan print (tabel), statistik, pagination, export Excel, dan
 * modal foto/catatan.
 *
 * Dependensi:
 *  - config/database.php       : $conn, check_login(), is_kader(),
 *                                $kecamatan_list, $desa_list, $rw_list.
 *  - includes/who_lms.php      : WHOGrowthStandards untuk Z-score.
 *  - includes/upload_helper.php: safe_upload_path(), safe_upload_exists()
 *                                untuk foto pengukuran.
 *  - includes/svg_icons.php    : sok_icon() (77 ikon terpusat).
 *  - includes/helpers.php      : sok_build_url() untuk link pagination.
 *  - includes/header.php / footer.php : layout app-mode.
 *
 * Alur render:
 *  1. Validasi whitelist filter (bulan/tahun/kecamatan/desa/RW/JK/status).
 *  2. Query pengukuran + hitung usia & Z-score per baris.
 *  3. Filter status gizi (PHP, setelah Z-score diketahui).
 *  4. Statistik (total, anak unik, rata-rata BB/PB).
 *  5. Pagination (setelah total_pages; clamp $page).
 *  6. Render: no-print (list) + print-only (tabel A4 landscape).
 *
 * Scoping: kader hanya desa sendiri; admin lintas desa/kecamatan.
 *
 * Catatan CSP (technical debt, di luar scope pass ini):
 *  - Inline `onclick="..."` pada tombol print/showNote/showPhoto/closeModal.
 *  - Inline `<style media="print">` di bawah — pattern DS pre-existing.
 *
 * Catatan layout: grid filter & stat cards memakai breakpoint xl (bukan
 * lg) agar tidak overflow saat sidebar app-mode terlihat (content = 768px
 * di lg).
 */

require_once 'config/database.php';
require_once 'includes/who_lms.php';
require_once __DIR__ . '/includes/upload_helper.php';
require_once __DIR__ . '/includes/svg_icons.php';
require_once __DIR__ . '/includes/helpers.php';

check_login();

$user_id        = (int) $_SESSION['user_id'];
$user_desa      = $_SESSION['desa'] ?? '';
$user_kecamatan = $_SESSION['kecamatan'] ?? '';
$is_kader_user  = is_kader();

// Gabungkan desa + kecamatan, abaikan yang kosong (hindari trailing comma).
$wilayah_parts   = array_filter([$user_desa, $user_kecamatan], fn($v) => $v !== '');
$wilayah_display = implode(', ', $wilayah_parts);

// ============================================================
// Filter & pagination setup
// ============================================================
$months = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
];
$current_month = date('m');
$current_year  = date('Y');
$years         = range((int) $current_year, 2020);
$years_str     = array_map('strval', $years);

// ============================================================
// Validasi & normalize filter
// ============================================================
$filter_bulan     = (string) ($_GET['filter_bulan'] ?? $current_month);
$filter_tahun     = (string) ($_GET['filter_tahun'] ?? $current_year);
$filter_kecamatan = trim((string) ($_GET['filter_kecamatan'] ?? ''));
$filter_desa      = trim((string) ($_GET['filter_desa'] ?? ''));
$filter_rw        = trim((string) ($_GET['filter_rw'] ?? ''));
$filter_jk        = trim((string) ($_GET['filter_jk'] ?? ''));
$filter_status    = trim((string) ($_GET['filter_status'] ?? ''));
$search_q         = trim((string) ($_GET['q'] ?? ''));

if (!isset($months[$filter_bulan])) {
    $filter_bulan = $current_month;
}

if (!in_array($filter_tahun, $years_str, true)) {
    $filter_tahun = (string) $current_year;
}

// Kecamatan tidak valid → reset kecamatan DAN desa.
if ($filter_kecamatan !== '' && !in_array($filter_kecamatan, $kecamatan_list, true)) {
    $filter_kecamatan = '';
    $filter_desa      = '';
}

// Desa harus di bawah kecamatan terpilih; jika kecamatan kosong, validasi
// lintas semua kecamatan.
if ($filter_desa !== '') {
    if ($filter_kecamatan !== '' && isset($desa_list[$filter_kecamatan])) {
        if (!in_array($filter_desa, $desa_list[$filter_kecamatan], true)) {
            $filter_desa = '';
        }
    } else {
        $desa_valid = false;
        foreach ($desa_list as $kec_desa) {
            if (in_array($filter_desa, $kec_desa, true)) { $desa_valid = true; break; }
        }
        if (!$desa_valid) $filter_desa = '';
    }
}

if ($filter_rw !== '' && !in_array($filter_rw, $rw_list, true)) {
    $filter_rw = '';
}

if ($filter_jk !== '' && !in_array($filter_jk, ['L', 'P'], true)) {
    $filter_jk = '';
}

$allowed_status = ['Normal', 'Stunting', 'Wasting', 'Underweight', 'Overweight'];
if ($filter_status !== '' && !in_array($filter_status, $allowed_status, true)) {
    $filter_status = '';
}

if (mb_strlen($search_q) > 100) {
    $search_q = mb_substr($search_q, 0, 100);
}

$limit = 15;
$page  = max(1, (int) ($_GET['page'] ?? 1));

// ============================================================
// Query builder
// ============================================================
$where  = ["MONTH(p.tanggal_pengukuran) = ?", "YEAR(p.tanggal_pengukuran) = ?"];
$params = [$filter_bulan, $filter_tahun];
$types  = "ss";

if ($is_kader_user) {
    $where[]  = "a.desa = ?";
    $params[] = $user_desa;
    $types   .= "s";
} else {
    if ($filter_kecamatan !== '') {
        $where[]  = "a.kecamatan = ?";
        $params[] = $filter_kecamatan;
        $types   .= "s";
    }
    if ($filter_desa !== '') {
        $where[]  = "a.desa = ?";
        $params[] = $filter_desa;
        $types   .= "s";
    }
}

if ($filter_rw !== '') {
    $where[]  = "a.rw = ?";
    $params[] = $filter_rw;
    $types   .= "s";
}

if ($filter_jk !== '') {
    $where[]  = "a.jenis_kelamin = ?";
    $params[] = $filter_jk;
    $types   .= "s";
}

if ($search_q !== '') {
    $where[]  = "(a.nama_anak LIKE ? OR a.NIK LIKE ? OR a.nama_ortu LIKE ?)";
    $term     = "%$search_q%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $types   .= "sss";
}

$where_sql = implode(" AND ", $where);

$sql_data = "SELECT p.*, a.nama_anak, a.NIK, a.jenis_kelamin, a.tgl_lahir, a.desa, a.kecamatan, a.rw,
                    u.nama_lengkap as petugas
             FROM pengukuran p
             JOIN anak a ON p.anak_id = a.id
             LEFT JOIN users u ON p.created_by = u.id
             WHERE $where_sql
             ORDER BY p.tanggal_pengukuran DESC, p.created_at DESC";

$stmt = $conn->prepare($sql_data);
if (!$stmt) {
    error_log("[SokAnak] laporan-bulanan: prepare gagal: " . $conn->error);
    die('Layanan sedang tidak tersedia.');
}

$stmt->bind_param($types, ...$params);

$execute_ok = false;
try {
    $execute_ok = $stmt->execute();
} catch (mysqli_sql_exception $e) {
    error_log("[SokAnak] laporan-bulanan: execute exception: " . $e->getMessage());
    $stmt->close();
    die('Layanan sedang tidak tersedia.');
}

if (!$execute_ok) {
    error_log("[SokAnak] laporan-bulanan: execute false: " . $stmt->error);
    $stmt->close();
    die('Layanan sedang tidak tersedia.');
}

$result = $stmt->get_result();
if (!$result) {
    error_log("[SokAnak] laporan-bulanan: get_result gagal: " . $stmt->error);
    $stmt->close();
    die('Layanan sedang tidak tersedia.');
}

// ============================================================
// Proses data & hitung Z-score
// ============================================================
$all_data = [];
while ($row = $result->fetch_assoc()) {
    // Usia saat pengukuran. Aturan WHO: sisa hari > 15 & usia < 24 bln → bulatkan.
    $tgl_lahir = new DateTime($row['tgl_lahir']);
    $tgl_ukur  = new DateTime($row['tanggal_pengukuran']);
    $diff      = $tgl_ukur->diff($tgl_lahir);

    $usia_bulan = ($diff->y * 12) + $diff->m;
    if ($diff->d > 15 && $usia_bulan < 24) $usia_bulan++;

    $row['usia_bulan'] = $usia_bulan;
    $row['usia_str']   = $diff->y > 0 ? $diff->y . ' thn' : ($diff->m > 0 ? $diff->m . ' bln' : $diff->d . ' hr');

    // Sanitasi path foto — defense-in-depth sebelum render <img>.
    $row['foto_safe'] = safe_upload_path($row['foto_pengukuran'] ?? '');

    // Hitung Z-score. Satu indikator gagal tidak menggagalkan yang lain.
    $z_bbu = $z_tbu = $z_bbtb = $z_bmi = null;
    if (!empty($row['berat_badan']) && !empty($row['panjang_badan'])) {
        try {
            $lms = WHOGrowthStandards::getWFA($usia_bulan, $row['jenis_kelamin']);
            if ($lms) $z_bbu = WHOGrowthStandards::calculateZScore((float) $row['berat_badan'], $lms[0], $lms[1], $lms[2]);

            $lms = WHOGrowthStandards::getLFA($usia_bulan, $row['jenis_kelamin']);
            if ($lms) $z_tbu = WHOGrowthStandards::calculateZScore((float) $row['panjang_badan'], $lms[0], $lms[1], $lms[2]);

            $lms = WHOGrowthStandards::getWFL((float) $row['panjang_badan'], $row['jenis_kelamin']);
            if ($lms) $z_bbtb = WHOGrowthStandards::calculateZScore((float) $row['berat_badan'], $lms[0], $lms[1], $lms[2]);

            $bmi = WHOGrowthStandards::calculateBMI((float) $row['berat_badan'], (float) $row['panjang_badan']);
            if ($bmi > 0 && $usia_bulan >= 0 && $usia_bulan <= 60) {
                $lms = WHOGrowthStandards::getBFA($usia_bulan, $row['jenis_kelamin']);
                if ($lms) $z_bmi = WHOGrowthStandards::calculateZScore($bmi, $lms[0], $lms[1], $lms[2]);
            }
        } catch (Throwable $e) {}
    }

    // Label status gizi. "Normal" hanya jika ada minimal satu Z-score valid;
    // jika semua null, hasilnya "Tidak Dapat Dinilai".
    $status_labels   = [];
    $status_severity = 0;

    if ($z_tbu !== null && $z_tbu < -2) { $status_labels[] = 'Stunting';    $status_severity = max($status_severity, 1); }
    if ($z_bbtb !== null && $z_bbtb < -2) { $status_labels[] = 'Wasting';    $status_severity = max($status_severity, 1); }
    if ($z_bbu !== null && $z_bbu < -2) { $status_labels[] = 'Underweight'; $status_severity = max($status_severity, 1); }
    if (($z_bmi !== null && $z_bmi > 2) || ($z_bbu !== null && $z_bbu > 2)) {
        $status_labels[] = 'Overweight';
        $status_severity = max($status_severity, 1);
    }
    if ($z_tbu !== null && $z_tbu < -3) { $status_severity = 2; }

    if (empty($status_labels)) {
        $semua_zscore_null = ($z_bbu === null && $z_tbu === null && $z_bbtb === null && $z_bmi === null);
        if ($semua_zscore_null) {
            $status_labels[] = 'Tidak Dapat Dinilai';
            $row['badge_color'] = 'bg-ink-100 text-ink-700 ring-ink-200';
        } else {
            $status_labels[] = 'Normal';
            $row['badge_color'] = 'bg-emerald-100 text-emerald-800 ring-emerald-200';
        }
    } elseif (in_array('Wasting', $status_labels, true) || in_array('Underweight', $status_labels, true) || $status_severity >= 2) {
        $row['badge_color'] = 'bg-red-100 text-red-800 ring-red-200';
    } else {
        $row['badge_color'] = 'bg-amber-100 text-amber-800 ring-amber-200';
    }

    $row['status_labels'] = $status_labels;
    $all_data[] = $row;
}
$result->free();
$stmt->close();

// ============================================================
// Filter status gizi (PHP, setelah Z-score diketahui)
// ============================================================
if ($filter_status !== '') {
    $all_data = array_values(array_filter($all_data, function ($r) use ($filter_status) {
        return in_array($filter_status, $r['status_labels'], true);
    }));
}

// ============================================================
// Pagination — clamp $page setelah total_pages dihitung
// ============================================================
$total_data   = count($all_data);
$total_pages  = $total_data > 0 ? (int) ceil($total_data / $limit) : 1;
if ($page > $total_pages) {
    $page = $total_pages;
}
$offset     = ($page - 1) * $limit;
$paged_data = array_slice($all_data, $offset, $limit);

// ============================================================
// Statistik
// ============================================================
$sum_bb = 0; $count_bb = 0;
$sum_pb = 0; $count_pb = 0;
$unique_anak = [];

foreach ($all_data as $r) {
    if (!in_array($r['anak_id'], $unique_anak, true)) {
        $unique_anak[] = $r['anak_id'];
    }
    if ($r['berat_badan'] !== null)    { $sum_bb += (float) $r['berat_badan'];    $count_bb++; }
    if ($r['panjang_badan'] !== null)  { $sum_pb += (float) $r['panjang_badan'];  $count_pb++; }
}
$total_anak_unik = count($unique_anak);
$avg_bb = $count_bb > 0 ? $sum_bb / $count_bb : 0;
$avg_pb = $count_pb > 0 ? $sum_pb / $count_pb : 0;

// Export URL: 'page' tidak relevan untuk export.
$export_params = $_GET;
unset($export_params['page']);
$export_url = 'export-excel.php?' . http_build_query($export_params);

// Label tanda tangan print — role-based.
$print_signature_role = $is_kader_user ? 'Kader Posyandu' : 'Koordinator / Administrator';

$has_active_filter = (
    $search_q !== '' || $filter_kecamatan !== '' || $filter_desa !== '' ||
    $filter_rw !== '' || $filter_jk !== '' || $filter_status !== '' ||
    $filter_bulan !== $current_month || $filter_tahun !== (string) $current_year
);

$page_title = "Laporan Bulanan";
include 'includes/header.php';
?>

<!-- CSS khusus print (pattern DS pre-existing). -->
<style media="print">
    @page { margin: 15mm; size: A4 landscape; }
    body { background: white !important; }
    .no-print { display: none !important; }
    .print-only { display: block !important; }
    .print-table { width: 100%; border-collapse: collapse; font-size: 11px; }
    .print-table th, .print-table td { border: 1px solid #cbd5e1; padding: 6px; text-align: left; }
    .print-table th { background: #f1f5f9; font-weight: bold; }
    .print-table .print-no-data { text-align: center; padding: 20px; color: #64748b; font-style: italic; }
    .card-print { border: none !important; box-shadow: none !important; padding: 0 !important; }
</style>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">

    <!-- Header (no-print) + badge wilayah -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between no-print">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">Laporan Bulanan</h1>
            <div class="mt-1 flex flex-wrap items-center gap-2 text-sm">
                <p class="text-ink-500">Rekapitulasi data pengukuran posyandu.</p>
                <?php if (!$is_kader_user): ?>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-brand-200 bg-brand-50 px-2.5 py-0.5 text-xs font-medium text-brand-700">
                        <?php echo sok_icon('map', 'h-3 w-3'); ?>
                        Semua Wilayah
                    </span>
                <?php elseif ($wilayah_display !== ''): ?>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-ink-200 bg-ink-50 px-2.5 py-0.5 text-xs font-medium text-ink-700">
                        <?php echo sok_icon('map', 'h-3 w-3'); ?>
                        <?php echo htmlspecialchars($wilayah_display, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="anak.php" class="inline-flex items-center justify-center gap-2 rounded-lg border border-ink-200 bg-white px-3 py-2 text-sm font-medium text-ink-700 shadow-soft transition-colors hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">
                Data Anak
            </a>
            <a href="input-pengukuran.php" class="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-500 px-3 py-2 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                <?php echo sok_icon('plus', 'h-4 w-4'); ?> Pengukuran Baru
            </a>
            <a href="<?php echo htmlspecialchars($export_url, ENT_QUOTES, 'UTF-8'); ?>" class="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-emerald-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">
                <?php echo sok_icon('download', 'h-4 w-4'); ?>
                Export Excel
            </a>
            <button type="button" onclick="window.print()" class="inline-flex items-center justify-center gap-2 rounded-lg bg-ink-800 px-3 py-2 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-ink-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-800 focus-visible:ring-offset-2">
                <?php echo sok_icon('print', 'h-4 w-4'); ?> Cetak
            </button>
        </div>
    </div>

    <!-- Print header -->
    <div class="hidden print-only mb-6 text-center">
        <h2 class="text-2xl font-bold">Laporan Bulanan Posyandu Sok!Anak</h2>
        <p class="text-lg">Periode: <?php echo htmlspecialchars($months[$filter_bulan] . ' ' . $filter_tahun, ENT_QUOTES, 'UTF-8'); ?></p>
        <p class="text-sm text-gray-500">
            Wilayah: <?php echo $is_kader_user ? htmlspecialchars($wilayah_display !== '' ? $wilayah_display : '-', ENT_QUOTES, 'UTF-8') : 'Semua Wilayah'; ?>
        </p>
    </div>

    <!-- Filter bar — breakpoint xl (bukan lg) agar tidak overflow saat
         sidebar app-mode terlihat (content = 768px di lg). -->
    <div class="mb-6 rounded-2xl border border-ink-200 bg-white p-4 shadow-soft no-print">
        <form method="GET" action="laporan-bulanan.php" class="flex flex-col gap-4 xl:flex-row xl:items-end">

            <div class="flex-1">
                <label for="q" class="sr-only">Cari Anak atau Orang Tua</label>
                <div class="relative">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-ink-400">
                        <?php echo sok_icon('search', 'h-4 w-4'); ?>
                    </div>
                    <input type="text" id="q" name="q" value="<?php echo htmlspecialchars($search_q); ?>" placeholder="Cari nama anak, NIK, atau ortu..."
                        maxlength="100"
                        class="block w-full rounded-lg border border-ink-200 bg-ink-50 py-2.5 pl-10 pr-3 text-sm text-ink-900 focus:border-brand-500 focus:bg-white focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-5 xl:w-auto">
                <select name="filter_bulan" aria-label="Filter bulan" onchange="this.form.submit()"
                    class="block w-full rounded-lg border border-ink-200 bg-white py-2.5 pl-3 pr-8 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                    <?php foreach ($months as $k => $v): ?>
                        <option value="<?php echo $k; ?>" <?php echo $filter_bulan === (string) $k ? 'selected' : ''; ?>><?php echo $v; ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="filter_tahun" aria-label="Filter tahun" onchange="this.form.submit()"
                    class="block w-full rounded-lg border border-ink-200 bg-white py-2.5 pl-3 pr-8 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                    <?php foreach ($years_str as $y): ?>
                        <option value="<?php echo $y; ?>" <?php echo $filter_tahun === $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="filter_status" aria-label="Filter status gizi" onchange="this.form.submit()"
                    class="block w-full rounded-lg border border-ink-200 bg-white py-2.5 pl-3 pr-8 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                    <option value="">Status Gizi</option>
                    <option value="Normal"      <?php echo $filter_status === 'Normal'      ? 'selected' : ''; ?>>Normal</option>
                    <option value="Stunting"    <?php echo $filter_status === 'Stunting'    ? 'selected' : ''; ?>>Stunting</option>
                    <option value="Wasting"     <?php echo $filter_status === 'Wasting'     ? 'selected' : ''; ?>>Wasting</option>
                    <option value="Underweight" <?php echo $filter_status === 'Underweight' ? 'selected' : ''; ?>>Underweight</option>
                    <option value="Overweight"  <?php echo $filter_status === 'Overweight'  ? 'selected' : ''; ?>>Overweight</option>
                </select>

                <?php if (!$is_kader_user): ?>
                    <select name="filter_kecamatan" id="filter_kecamatan" aria-label="Filter kecamatan"
                        class="block w-full rounded-lg border border-ink-200 bg-white py-2.5 pl-3 pr-8 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                        <option value="">Kecamatan</option>
                        <?php foreach ($kecamatan_list as $kec): ?>
                            <option value="<?php echo htmlspecialchars($kec, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $filter_kecamatan === $kec ? 'selected' : ''; ?>><?php echo htmlspecialchars($kec, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select name="filter_desa" id="filter_desa" aria-label="Filter desa"
                        class="block w-full rounded-lg border border-ink-200 bg-white py-2.5 pl-3 pr-8 text-sm text-ink-900 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10">
                        <option value="">Desa</option>
                        <?php
                        if ($filter_kecamatan !== '' && isset($desa_list[$filter_kecamatan])) {
                            foreach ($desa_list[$filter_kecamatan] as $d) {
                                $sel = ($filter_desa === $d) ? 'selected' : '';
                                echo '<option value="' . htmlspecialchars($d, ENT_QUOTES, 'UTF-8') . '" ' . $sel . '>' . htmlspecialchars($d, ENT_QUOTES, 'UTF-8') . '</option>';
                            }
                        }
                        ?>
                    </select>
                <?php endif; ?>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                    <?php echo sok_icon('filter', 'h-4 w-4'); ?> Filter
                </button>
                <?php if ($has_active_filter): ?>
                    <a href="laporan-bulanan.php" class="inline-flex items-center justify-center rounded-lg border border-ink-200 bg-white px-4 py-2.5 text-sm font-medium text-ink-700 hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2" title="Reset Filter" aria-label="Reset filter">
                        <?php echo sok_icon('x', 'h-4 w-4'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Stat cards — breakpoint xl (bukan lg) untuk sidebar compat. -->
    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4 no-print">
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                    <?php echo sok_icon('chart', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Total Pengukuran</p>
                    <p class="text-xl font-bold text-ink-900"><?php echo number_format($total_data, 0, ',', '.'); ?></p>
                </div>
            </div>
        </div>
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                    <?php echo sok_icon('child', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Anak Terukur</p>
                    <p class="text-xl font-bold text-ink-900"><?php echo number_format($total_anak_unik, 0, ',', '.'); ?></p>
                </div>
            </div>
        </div>
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                    <?php echo sok_icon('scale', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Rata-rata Berat</p>
                    <p class="text-xl font-bold text-ink-900"><?php echo $avg_bb > 0 ? number_format($avg_bb, 1, ',', '.') . ' kg' : '-'; ?></p>
                </div>
            </div>
        </div>
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-soft">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-purple-50 text-purple-600">
                    <?php echo sok_icon('ruler', 'h-5 w-5'); ?>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Rata-rata Tinggi</p>
                    <p class="text-xl font-bold text-ink-900"><?php echo $avg_pb > 0 ? number_format($avg_pb, 1, ',', '.') . ' cm' : '-'; ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Data list -->
    <div class="rounded-2xl border border-ink-200 bg-white shadow-soft card-print">

        <!-- Layar -->
        <div class="block print:hidden">
            <?php if (empty($paged_data)): ?>
                <div class="p-12 text-center">
                    <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-ink-50 text-ink-400 mb-4">
                        <?php echo sok_icon('alert', 'h-8 w-8'); ?>
                    </div>
                    <h4 class="text-lg font-semibold text-ink-900">Tidak ada data pengukuran</h4>
                    <p class="mt-1 text-sm text-ink-500">Tidak ditemukan data untuk periode dan filter yang dipilih.</p>
                    <?php if ($has_active_filter): ?>
                        <a href="laporan-bulanan.php" class="mt-4 inline-flex items-center gap-2 rounded-lg border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">
                            Reset Filter
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="divide-y divide-ink-100">
                    <?php foreach ($paged_data as $row):
                        $row_foto_safe = $row['foto_safe'] ?? null;
                        $row_has_foto  = ($row_foto_safe !== null && safe_upload_exists($row_foto_safe));
                    ?>
                        <div class="p-4 sm:p-5 hover:bg-ink-50/50 transition-colors flex flex-col md:flex-row md:items-center justify-between gap-4">

                            <div class="md:w-1/4">
                                <p class="text-sm font-bold text-ink-900"><?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?></p>
                                <p class="text-xs text-ink-500">Petugas: <?php echo htmlspecialchars($row['petugas'] ?: 'System'); ?></p>
                                <p class="text-xs text-ink-400">RW <?php echo htmlspecialchars($row['rw']); ?>, <?php echo htmlspecialchars($row['desa']); ?></p>
                            </div>

                            <div class="md:w-1/4">
                                <div class="flex items-center gap-3 mb-1">
                                    <?php if ($row_has_foto): ?>
                                        <img src="<?php echo htmlspecialchars($row_foto_safe, ENT_QUOTES, 'UTF-8'); ?>" class="h-8 w-8 shrink-0 rounded-full object-cover border border-ink-200" alt="Foto <?php echo htmlspecialchars($row['nama_anak']); ?>">
                                    <?php else: ?>
                                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-500 border border-brand-100">
                                            <?php echo sok_icon('child', 'h-4 w-4'); ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-ink-900 truncate"><?php echo htmlspecialchars($row['nama_anak']); ?></p>
                                        <p class="text-xs text-ink-500"><?php echo $row['jenis_kelamin'] === 'L' ? 'L' : 'P'; ?> • <?php echo htmlspecialchars($row['usia_str']); ?></p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap gap-1 mt-1">
                                    <?php foreach ($row['status_labels'] as $label): ?>
                                        <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-[10px] font-medium ring-1 <?php echo $row['badge_color']; ?>">
                                            <?php echo htmlspecialchars($label); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="md:w-1/3 grid grid-cols-4 gap-2 text-xs">
                                <div class="rounded-lg bg-blue-50/50 p-2 border border-blue-100">
                                    <span class="block text-[10px] font-semibold text-blue-600 uppercase">BB</span>
                                    <span class="font-bold text-ink-900"><?php echo $row['berat_badan'] !== null ? number_format((float) $row['berat_badan'], 1, ',', '.') : '-'; ?></span>
                                </div>
                                <div class="rounded-lg bg-emerald-50/50 p-2 border border-emerald-100">
                                    <span class="block text-[10px] font-semibold text-emerald-600 uppercase">PB</span>
                                    <span class="font-bold text-ink-900"><?php echo $row['panjang_badan'] !== null ? number_format((float) $row['panjang_badan'], 1, ',', '.') : '-'; ?></span>
                                </div>
                                <div class="rounded-lg bg-purple-50/50 p-2 border border-purple-100">
                                    <span class="block text-[10px] font-semibold text-purple-600 uppercase">LK</span>
                                    <span class="font-bold text-ink-900"><?php echo $row['lingkar_kepala'] !== null ? number_format((float) $row['lingkar_kepala'], 1, ',', '.') : '-'; ?></span>
                                </div>
                                <div class="rounded-lg bg-amber-50/50 p-2 border border-amber-100">
                                    <span class="block text-[10px] font-semibold text-amber-600 uppercase">LL</span>
                                    <span class="font-bold text-ink-900"><?php echo $row['lingkar_lengan'] !== null ? number_format((float) $row['lingkar_lengan'], 1, ',', '.') : '-'; ?></span>
                                </div>
                            </div>

                            <div class="md:w-1/6 flex items-center md:justify-end gap-1">
                                <a href="riwayat-pengukuran.php?anak_id=<?php echo (int) $row['anak_id']; ?>"
                                   class="rounded-lg p-2 text-ink-500 hover:bg-ink-200 hover:text-ink-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-1"
                                   title="Riwayat" aria-label="Riwayat <?php echo htmlspecialchars($row['nama_anak']); ?>">
                                    <?php echo sok_icon('chart', 'h-4 w-4'); ?>
                                </a>
                                <?php if (!empty($row['catatan'])): ?>
                                    <button type="button"
                                        data-note="<?php echo htmlspecialchars($row['catatan'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-date="<?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?>"
                                        onclick="showNote(this)"
                                        class="rounded-lg p-2 text-ink-500 hover:bg-ink-200 hover:text-ink-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-1"
                                        title="Catatan" aria-label="Catatan <?php echo htmlspecialchars($row['nama_anak']); ?>">
                                        <?php echo sok_icon('note', 'h-4 w-4'); ?>
                                    </button>
                                <?php endif; ?>
                                <?php if ($row_has_foto): ?>
                                    <button type="button"
                                        data-photo="<?php echo htmlspecialchars($row_foto_safe, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-date="<?php echo date('d M Y', strtotime($row['tanggal_pengukuran'])); ?>"
                                        onclick="showPhoto(this)"
                                        class="rounded-lg p-2 text-ink-500 hover:bg-ink-200 hover:text-ink-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-1"
                                        title="Foto" aria-label="Foto <?php echo htmlspecialchars($row['nama_anak']); ?>">
                                        <?php echo sok_icon('eye', 'h-4 w-4'); ?>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Print (tabel A4 landscape) -->
        <div class="hidden print-only">
            <table class="print-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Tanggal</th>
                        <th>Nama Anak</th>
                        <th>L/P</th>
                        <th>Usia</th>
                        <th>Status Gizi</th>
                        <th>BB (kg)</th>
                        <th>PB (cm)</th>
                        <th>Petugas</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $no_print = $offset + 1;
                    if (empty($paged_data)):
                    ?>
                        <tr>
                            <td colspan="9" class="print-no-data">
                                Tidak ada data pengukuran untuk periode dan filter yang dipilih.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($paged_data as $row): ?>
                        <tr>
                            <td><?php echo $no_print++; ?></td>
                            <td><?php echo date('d/m/Y', strtotime($row['tanggal_pengukuran'])); ?></td>
                            <td><?php echo htmlspecialchars($row['nama_anak']); ?></td>
                            <td><?php echo $row['jenis_kelamin']; ?></td>
                            <td><?php echo htmlspecialchars($row['usia_str']); ?></td>
                            <td><?php echo htmlspecialchars(implode(', ', $row['status_labels'])); ?></td>
                            <td><?php echo $row['berat_badan'] !== null ? number_format((float) $row['berat_badan'], 1, ',', '.') : '-'; ?></td>
                            <td><?php echo $row['panjang_badan'] !== null ? number_format((float) $row['panjang_badan'], 1, ',', '.') : '-'; ?></td>
                            <td><?php echo htmlspecialchars($row['petugas'] ?: 'System'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- Tanda tangan print (role-based) -->
            <div class="mt-12 flex justify-between text-center text-sm">
                <div class="w-64">
                    <p>Mengetahui,</p>
                    <p>Kepala Puskesmas / Koordinator</p>
                    <div class="h-20"></div>
                    <p class="border-t border-black pt-1 font-bold">(............................................)</p>
                </div>
                <div class="w-64">
                    <p><?php echo date('d F Y'); ?></p>
                    <p><?php echo htmlspecialchars($print_signature_role, ENT_QUOTES, 'UTF-8'); ?></p>
                    <div class="h-20"></div>
                    <p class="border-t border-black pt-1 font-bold">(............................................)</p>
                </div>
            </div>
        </div>

        <!-- Pagination (no-print) -->
        <?php if ($total_pages > 1): ?>
            <div class="border-t border-ink-200 bg-ink-50 px-4 py-3 sm:px-6 no-print">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <p class="text-sm text-ink-500">
                        Menampilkan <span class="font-medium text-ink-900"><?php echo $offset + 1; ?></span> -
                        <span class="font-medium text-ink-900"><?php echo min($offset + $limit, $total_data); ?></span> dari
                        <span class="font-medium text-ink-900"><?php echo $total_data; ?></span> data
                    </p>
                    <div class="flex gap-1">
                        <?php if ($page > 1): ?>
                            <a href="<?php echo htmlspecialchars(sok_build_url('laporan-bulanan.php', ['page' => $page - 1])); ?>" class="rounded-lg border border-ink-200 bg-white px-3 py-1.5 text-sm font-medium text-ink-700 hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">Sebelumnya</a>
                        <?php endif; ?>

                        <?php if ($page < $total_pages): ?>
                            <a href="<?php echo htmlspecialchars(sok_build_url('laporan-bulanan.php', ['page' => $page + 1])); ?>" class="rounded-lg border border-ink-200 bg-white px-3 py-1.5 text-sm font-medium text-ink-700 hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">Berikutnya</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal foto -->
<div id="photoModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/80 p-4 backdrop-blur-sm no-print" role="dialog" aria-modal="true" aria-labelledby="photoModalTitle">
    <div class="relative mx-auto my-10 w-full max-w-2xl rounded-2xl bg-white shadow-2xl overflow-hidden">
        <div class="flex items-center justify-between border-b border-ink-200 p-4">
            <div>
                <h3 id="photoModalTitle" class="text-lg font-bold text-ink-900">Foto Pengukuran</h3>
                <p id="photoDate" class="text-xs text-ink-500">Tanggal</p>
            </div>
            <button type="button" onclick="closeModal('photoModal')" class="rounded-lg p-2 text-ink-500 hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600" aria-label="Tutup foto">
                <?php echo sok_icon('x', 'h-5 w-5'); ?>
            </button>
        </div>
        <div class="p-4 bg-ink-50 flex justify-center">
            <img id="photoImg" src="" class="max-h-[60vh] w-auto rounded-lg shadow-sm" alt="Foto pengukuran">
        </div>
    </div>
</div>

<!-- Modal catatan -->
<div id="noteModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/70 p-4 backdrop-blur-sm no-print" role="dialog" aria-modal="true" aria-labelledby="noteModalTitle">
    <div class="relative mx-auto my-10 w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
        <div class="flex items-center justify-between mb-4">
            <h3 id="noteModalTitle" class="text-lg font-bold text-ink-900">Catatan Pengukuran</h3>
            <button type="button" onclick="closeModal('noteModal')" class="rounded-lg p-1.5 text-ink-500 hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600" aria-label="Tutup catatan">
                <?php echo sok_icon('x', 'h-5 w-5'); ?>
            </button>
        </div>
        <p id="noteDate" class="text-xs font-semibold text-brand-600 mb-2">Tanggal</p>
        <div id="noteText" class="text-sm text-ink-700 whitespace-pre-wrap rounded-xl bg-ink-50 p-4 border border-ink-100"></div>
        <div class="mt-6 flex justify-end">
            <button type="button" onclick="closeModal('noteModal')" class="rounded-lg bg-ink-900 px-4 py-2 text-sm font-semibold text-white hover:bg-ink-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">Tutup</button>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    // Dropdown dinamis kecamatan → desa (auto-submit form filter).
    var desaData = <?php echo json_encode($desa_list, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var kecSelect = document.getElementById('filter_kecamatan');
    var desaSelect = document.getElementById('filter_desa');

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

    // Manajemen modal (a11y: focus trap + focus return).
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
        document.addEventListener('keydown', onKeydown);
        var f = focusables(m);
        if (f.length) setTimeout(function () { f[0].focus(); }, 50);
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

    // Show photo — fallback text jika gambar gagal dimuat.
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

    // Show note.
    window.showNote = function (btn) {
        document.getElementById('noteText').textContent = btn.getAttribute('data-note');
        document.getElementById('noteDate').textContent = 'Tanggal: ' + btn.getAttribute('data-date');
        openModal('noteModal');
    };
})();
</script>

<?php include 'includes/footer.php'; ?>