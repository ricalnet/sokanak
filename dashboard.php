<?php
/**
 * dashboard.php — Sok!Anak
 *
 * Dashboard app-mode (setelah login). Menampilkan statistik ringkas,
 * aksi cepat, status gizi, anak belum diukur bulan ini, chart, dan
 * aktivitas terkini — bervariasi menurut role (admin vs kader) dan
 * ketersediaan desa user.
 *
 * Dependensi:
 *  - config/database.php : $conn, check_login(), is_admin(), is_kader().
 *  - includes/svg_icons.php : sok_icon() (dibutuhkan header; defensive
 *                             require di sini agar konsisten).
 *  - includes/who_lms.php   : hitungUsiaBulanWHO, formatUsiaDisplay,
 *                             WHOGrowthStandards untuk status gizi.
 *  - includes/header.php / footer.php : layout app-mode (sidebar + main).
 *
 * Alur render:
 *  1. Guard force_password_change → redirect ke change-password.php.
 *  2. Deteksi desa_kosong (kader tanpa desa) → empty-state + exit.
 *  3. Hitung statistik dasar, status gizi (TL), chart data, aktivitas.
 *  4. Render cabang admin vs kader, dengan branch desa_kosong terpisah.
 *
 * Catatan layout:
 *  - Wrapper `max-w-7xl` dibuka DI DALAM setiap branch (desa_kosong &
 *    normal) lalu ditutup sebelum include footer. Ini mencegah HTML
 *    unbalanced yang sebelumnya merusak sidebar layout untuk user
 *    tanpa desa.
 *
 * Catatan CSP:
 *  - Progress bar gender memakai Tailwind arbitrary `w-[X%]` (bukan
 *    inline style) agar kompatibel dengan CSP strict `style-src 'self'`.
 *
 * Chart:
 *  - Chart.js di-load dari CDN hanya jika ada data chart (js_chart /
 *    js_side_chart). Tidak ada dependency Chart.js untuk empty state.
 */

require_once 'config/database.php';
require_once 'includes/svg_icons.php';
require_once 'includes/who_lms.php';
check_login();

if (!empty($_SESSION['force_password_change'])) {
    header("Location: change-password.php");
    exit;
}

$user_id        = (int) $_SESSION['user_id'];
$user_desa      = $_SESSION['desa']      ?? '';
$user_kecamatan = $_SESSION['kecamatan'] ?? '';
$user_nama      = $_SESSION['nama_lengkap'] ?? 'User';
$is_admin_user  = is_admin();
$desa_kosong    = (!$is_admin_user && $user_desa === '');

// Gabungkan desa + kecamatan, abaikan yang kosong (hindari trailing comma).
$wilayah_parts   = array_filter([$user_desa, $user_kecamatan], fn($v) => $v !== '');
$wilayah_display = implode(', ', $wilayah_parts);

$bulan_id    = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$bulan_short = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$hari_id     = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

$now              = new DateTime();
$today_display    = $hari_id[(int) $now->format('w')] . ', ' . (int) $now->format('j') . ' ' . $bulan_id[(int) $now->format('n')] . ' ' . $now->format('Y');
$current_month_id = $bulan_id[(int) $now->format('n')] . ' ' . $now->format('Y');
$month_start      = date('Y-m-01');
$month_end        = date('Y-m-01', strtotime('+1 month'));
$three_months_ago = date('Y-m-d', strtotime('-3 months'));
$today_ymd        = date('Y-m-d');

// Batas fetch untuk query per-tindak-lanjut (safety limit).
$TL_LIMIT = 200;

// Tanggal bergabung user (untuk meta di header).
$joined_display = null;
$stmt = $conn->prepare("SELECT created_at FROM users WHERE id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("i", $user_id); $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $u = $res->fetch_assoc()) {
        if (!empty($u['created_at'])) {
            try {
                $j = new DateTime($u['created_at']);
                $joined_display = (int) $j->format('j') . ' ' . $bulan_id[(int) $j->format('n')] . ' ' . $j->format('Y');
            } catch (Throwable $e) {}
        }
    }
    $stmt->close();
}

// Query helper: satu baris.
function db_one($conn, string $sql, string $types = '', array $params = []): ?array {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return null;
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

// Query helper: semua baris.
function db_all($conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    if ($res) { while ($r = $res->fetch_assoc()) $rows[] = $r; }
    $stmt->close();
    return $rows;
}

// Tanggal relatif (Hari ini / Kemarin / N hari lalu / ...).
function relative_date(string $date_str): string {
    try {
        $d   = new DateTime($date_str);
        $now = new DateTime();
        $diff = $now->diff($d);
        if ($diff->days === 0) return 'Hari ini';
        if ($diff->days === 1) return 'Kemarin';
        if ($diff->days < 7)  return $diff->days . ' hari lalu';
        if ($diff->days < 30) return floor($diff->days / 7) . ' minggu lalu';
        return floor($diff->days / 30) . ' bulan lalu';
    } catch (Throwable $e) {
        return '';
    }
}

/* ===== Statistik dasar ===== */
$total_anak = 0;
if (!$desa_kosong) {
    $row = $is_admin_user
        ? db_one($conn, "SELECT COUNT(*) AS total FROM anak")
        : db_one($conn, "SELECT COUNT(*) AS total FROM anak WHERE desa = ?", 's', [$user_desa]);
    $total_anak = $row ? (int) $row['total'] : 0;
}

$total_l = $total_p = 0;
if (!$desa_kosong) {
    $row = $is_admin_user
        ? db_one($conn, "SELECT COALESCE(SUM(jenis_kelamin = 'L'), 0) AS laki, COALESCE(SUM(jenis_kelamin = 'P'), 0) AS perempuan FROM anak")
        : db_one($conn, "SELECT COALESCE(SUM(jenis_kelamin = 'L'), 0) AS laki, COALESCE(SUM(jenis_kelamin = 'P'), 0) AS perempuan FROM anak WHERE desa = ?", 's', [$user_desa]);
    if ($row) { $total_l = (int) $row['laki']; $total_p = (int) $row['perempuan']; }
}

$measurements_this_month = 0;
if (!$desa_kosong) {
    $row = $is_admin_user
        ? db_one($conn, "SELECT COUNT(*) AS total FROM pengukuran WHERE tanggal_pengukuran >= ? AND tanggal_pengukuran < ?", 'ss', [$month_start, $month_end])
        : db_one($conn, "SELECT COUNT(*) AS total FROM pengukuran p JOIN anak a ON p.anak_id = a.id WHERE p.tanggal_pengukuran >= ? AND p.tanggal_pengukuran < ? AND a.desa = ?", 'sss', [$month_start, $month_end, $user_desa]);
    $measurements_this_month = $row ? (int) $row['total'] : 0;
}

$measurements_today = 0;
if (!$desa_kosong) {
    $row = $is_admin_user
        ? db_one($conn, "SELECT COUNT(*) AS total FROM pengukuran WHERE tanggal_pengukuran = ?", 's', [$today_ymd])
        : db_one($conn, "SELECT COUNT(*) AS total FROM pengukuran p JOIN anak a ON p.anak_id = a.id WHERE p.tanggal_pengukuran = ? AND a.desa = ?", 'ss', [$today_ymd, $user_desa]);
    $measurements_today = $row ? (int) $row['total'] : 0;
}

$kader_aktif = 0;
if ($is_admin_user && !$desa_kosong) {
    $row = db_one($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'kader' AND status = 'active'");
    $kader_aktif = $row ? (int) $row['total'] : 0;
}

/* ===== Anak belum diukur bulan ini (kader panel) ===== */
$belum_diukur_count = 0;
$belum_diukur_list  = [];
if (!$desa_kosong) {
    $row = $is_admin_user
        ? db_one($conn,
            "SELECT COUNT(*) AS total FROM anak a
             WHERE NOT EXISTS (
                 SELECT 1 FROM pengukuran p
                 WHERE p.anak_id = a.id AND p.tanggal_pengukuran >= ? AND p.tanggal_pengukuran < ?
             )",
            'ss', [$month_start, $month_end])
        : db_one($conn,
            "SELECT COUNT(*) AS total FROM anak a
             WHERE a.desa = ? AND NOT EXISTS (
                 SELECT 1 FROM pengukuran p
                 WHERE p.anak_id = a.id AND p.tanggal_pengukuran >= ? AND p.tanggal_pengukuran < ?
             )",
            'sss', [$user_desa, $month_start, $month_end]);
    $belum_diukur_count = $row ? (int) $row['total'] : 0;

    if ($belum_diukur_count > 0) {
        $belum_diukur_list = $is_admin_user
            ? db_all($conn,
                "SELECT a.id, a.nama_anak, a.jenis_kelamin, a.tgl_lahir FROM anak a
                 WHERE NOT EXISTS (
                     SELECT 1 FROM pengukuran p
                     WHERE p.anak_id = a.id AND p.tanggal_pengukuran >= ? AND p.tanggal_pengukuran < ?
                 )
                 ORDER BY a.nama_anak ASC LIMIT 5",
                'ss', [$month_start, $month_end])
            : db_all($conn,
                "SELECT a.id, a.nama_anak, a.jenis_kelamin, a.tgl_lahir FROM anak a
                 WHERE a.desa = ? AND NOT EXISTS (
                     SELECT 1 FROM pengukuran p
                     WHERE p.anak_id = a.id AND p.tanggal_pengukuran >= ? AND p.tanggal_pengukuran < ?
                 )
                 ORDER BY a.nama_anak ASC LIMIT 5",
                'sss', [$user_desa, $month_start, $month_end]);
    }
}

/* ===== Perlu tindak lanjut gizi =====
   Ambil pengukuran terbaru per anak (≤3 bulan), hitung Z-score WHO,
   pilah menjadi:
   - perlu_tindak_lanjut_count : ada satu atau lebih indikator bermasalah
   - gizi_baik_count           : semua indikator normal
   - evaluasi_gizi_count       : total anak yang berhasil dievaluasi
   Truncation guard: TL_LIMIT untuk membatasi biaya query; flag
   $tl_truncated dipakai saat menampilkan count supaya jujur bahwa
   angka bisa lebih besar dari yang ditampilkan. */
$perlu_tindak_lanjut_count = 0;
$perlu_tindak_lanjut_list  = [];
$gizi_baik_count           = 0;
$evaluasi_gizi_count       = 0;
$tl_fetched_count          = 0;
$tl_truncated              = false;

if (!$desa_kosong) {
    $sql_tl = "SELECT a.id, a.nama_anak, a.tgl_lahir, a.jenis_kelamin, a.desa,
                      p.berat_badan, p.panjang_badan, p.tanggal_pengukuran
               FROM anak a
               INNER JOIN pengukuran p ON p.id = (
                   SELECT p2.id FROM pengukuran p2
                   WHERE p2.anak_id = a.id AND p2.tanggal_pengukuran >= ?
                   ORDER BY p2.tanggal_pengukuran DESC, p2.created_at DESC
                   LIMIT 1
               )";

    if ($is_admin_user) {
        $sql_tl .= " ORDER BY p.tanggal_pengukuran DESC LIMIT " . (int) $TL_LIMIT;
        $stmt = $conn->prepare($sql_tl);
        if ($stmt) $stmt->bind_param("s", $three_months_ago);
    } else {
        $sql_tl .= " WHERE a.desa = ? ORDER BY p.tanggal_pengukuran DESC LIMIT " . (int) $TL_LIMIT;
        $stmt = $conn->prepare($sql_tl);
        if ($stmt) $stmt->bind_param("ss", $three_months_ago, $user_desa);
    }

    if ($stmt) {
        $stmt->execute();
        $res = $stmt->get_result();

        $tl_fetched_count = $res->num_rows;
        $tl_truncated     = ($tl_fetched_count >= $TL_LIMIT);

        while ($row = $res->fetch_assoc()) {
            if (empty($row['tgl_lahir'])) continue;
            $usia_bulan = hitungUsiaBulanWHO($row['tgl_lahir']);
            if ($usia_bulan > 60) continue;

            $evaluasi_gizi_count++;

            // Hitung Z-score per indikator. Kegagalan satu indikator
            // membuat baris ini di-skip (bukan menggagalkan seluruh batch).
            $z_bbu = $z_tbu = $z_bbtb = null;
            try {
                $lms = WHOGrowthStandards::getWFA($usia_bulan, $row['jenis_kelamin']);
                if ($lms) $z_bbu = WHOGrowthStandards::calculateZScore((float) $row['berat_badan'], $lms[0], $lms[1], $lms[2]);

                $lms = WHOGrowthStandards::getLFA($usia_bulan, $row['jenis_kelamin']);
                if ($lms) $z_tbu = WHOGrowthStandards::calculateZScore((float) $row['panjang_badan'], $lms[0], $lms[1], $lms[2]);

                $lms = WHOGrowthStandards::getWFL((float) $row['panjang_badan'], $row['jenis_kelamin']);
                if ($lms) $z_bbtb = WHOGrowthStandards::calculateZScore((float) $row['berat_badan'], $lms[0], $lms[1], $lms[2]);
            } catch (Throwable $e) { continue; }

            $labels = [];
            $severity = 0;

            // Severity: 2 = berat, 1 = sedang. Diambil nilai max dari
            // semua indikator bermasalah untuk dipakai sorting.
            if ($z_tbu !== null && $z_tbu < -3)      { $labels[] = 'Stunting berat'; $severity = max($severity, 2); }
            elseif ($z_tbu !== null && $z_tbu < -2)  { $labels[] = 'Stunting'; $severity = max($severity, 1); }

            if ($z_bbtb !== null && $z_bbtb < -3)     { $labels[] = 'Wasting berat'; $severity = max($severity, 2); }
            elseif ($z_bbtb !== null && $z_bbtb < -2) { $labels[] = 'Wasting'; $severity = max($severity, 1); }

            if ($z_bbu !== null && $z_bbu < -3)       { $labels[] = 'Gizi buruk'; $severity = max($severity, 2); }
            elseif ($z_bbu !== null && $z_bbu < -2)   { $labels[] = 'Gizi kurang'; $severity = max($severity, 1); }

            if ($severity > 0) {
                $perlu_tindak_lanjut_count++;
                $perlu_tindak_lanjut_list[] = [
                    'id'                 => (int) $row['id'],
                    'nama_anak'          => $row['nama_anak'],
                    'jenis_kelamin'      => $row['jenis_kelamin'],
                    'usia_bulan'         => $usia_bulan,
                    'desa'               => $row['desa'] ?? '',
                    'labels'             => $labels,
                    'severity'           => $severity,
                    'tanggal_pengukuran' => $row['tanggal_pengukuran'],
                ];
            } else {
                $gizi_baik_count++;
            }
        }
        $stmt->close();
    }

    // Urutkan: severity tertinggi → pengukuran terbaru → nama.
    usort($perlu_tindak_lanjut_list, function ($a, $b) {
        if ($a['severity'] !== $b['severity']) return $b['severity'] - $a['severity'];
        $cmp = strcmp($b['tanggal_pengukuran'] ?? '', $a['tanggal_pengukuran'] ?? '');
        if ($cmp !== 0) return $cmp;
        return strcmp($a['nama_anak'], $b['nama_anak']);
    });
    $perlu_tindak_lanjut_list = array_slice($perlu_tindak_lanjut_list, 0, 5);
}

// Helper display untuk count yang mungkin terpotong oleh TL_LIMIT.
$tl_count_display = function (int $n) use ($tl_truncated, $TL_LIMIT): string {
    if ($tl_truncated && $n >= $TL_LIMIT) {
        return $TL_LIMIT . '+';
    }
    return (string) $n;
};

/* ===== Chart data — admin: pendaftaran anak per bulan ===== */
$chart_labels = []; $chart_data = []; $chart_total_year = 0; $chart_has_data = false; $chart_year_label = date('Y');
$chart_checked_prev_year = false;

if ($is_admin_user && !$desa_kosong) {
    $rows = db_all($conn, "SELECT MONTH(created_at) AS m, COUNT(*) AS jumlah FROM anak WHERE YEAR(created_at) = YEAR(CURDATE()) GROUP BY MONTH(created_at)");
    $map = [];
    foreach ($rows as $r) $map[(int) $r['m']] = (int) $r['jumlah'];
    for ($i = 1; $i <= 12; $i++) { $chart_labels[] = $bulan_short[$i]; $chart_data[] = $map[$i] ?? 0; }
    $chart_total_year = array_sum($chart_data);
    $chart_has_data   = $chart_total_year > 0;

    // Fallback ke tahun lalu jika tahun ini kosong.
    if (!$chart_has_data) {
        $chart_checked_prev_year = true;
        $rows = db_all($conn, "SELECT MONTH(created_at) AS m, COUNT(*) AS jumlah FROM anak WHERE YEAR(created_at) = YEAR(CURDATE()) - 1 GROUP BY MONTH(created_at)");
        $map_prev = [];
        foreach ($rows as $r) $map_prev[(int) $r['m']] = (int) $r['jumlah'];
        if (array_sum($map_prev) > 0) {
            $chart_labels = []; $chart_data = [];
            for ($i = 1; $i <= 12; $i++) { $chart_labels[] = $bulan_short[$i]; $chart_data[] = $map_prev[$i] ?? 0; }
            $chart_total_year = array_sum($map_prev);
            $chart_has_data   = true;
            $chart_year_label = date('Y') - 1;
        }
    }
}

/* ===== Chart data — kader: pengukuran 6 bulan terakhir ===== */
$chart_measure_labels = []; $chart_measure_data = []; $chart_measure_total = 0; $chart_measure_has = false;
if (!$is_admin_user && !$desa_kosong) {
    $rows = db_all($conn,
        "SELECT YEAR(p.tanggal_pengukuran) AS y, MONTH(p.tanggal_pengukuran) AS m, COUNT(*) AS jumlah
         FROM pengukuran p JOIN anak a ON p.anak_id = a.id
         WHERE a.desa = ? AND p.tanggal_pengukuran >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
         GROUP BY YEAR(p.tanggal_pengukuran), MONTH(p.tanggal_pengukuran)",
        's', [$user_desa]);
    $map = [];
    foreach ($rows as $r) $map[$r['y'] . '-' . str_pad((string) $r['m'], 2, '0', STR_PAD_LEFT)] = (int) $r['jumlah'];
    for ($i = 5; $i >= 0; $i--) {
        $d = new DateTime("first day of -$i month");
        $chart_measure_labels[] = $bulan_short[(int) $d->format('n')];
        $chart_measure_data[]   = $map[$d->format('Y-m')] ?? 0;
    }
    $chart_measure_total = array_sum($chart_measure_data);
    $chart_measure_has   = $chart_measure_total > 0;
}

/* ===== Distribusi desa (admin) ===== */
$desa_labels = []; $desa_values = [];
if ($is_admin_user && !$desa_kosong) {
    $rows = db_all($conn, "SELECT desa, COUNT(*) AS jumlah FROM anak GROUP BY desa ORDER BY jumlah DESC LIMIT 5");
    foreach ($rows as $r) { $desa_labels[] = $r['desa']; $desa_values[] = (int) $r['jumlah']; }
}

/* ===== Aktivitas terkini (kader) ===== */
$activities = [];
if (!$is_admin_user && !$desa_kosong) {
    $activities = db_all($conn,
        "SELECT a.nama_anak, p.tanggal_pengukuran, p.berat_badan, u.nama_lengkap AS petugas
         FROM pengukuran p JOIN anak a ON p.anak_id = a.id
         LEFT JOIN users u ON p.created_by = u.id
         WHERE a.desa = ? ORDER BY p.created_at DESC LIMIT 5",
        's', [$user_desa]);
}

/* ===== Ringkasan admin (hari ini) ===== */
$admin_summary = null;
if ($is_admin_user && !$desa_kosong) {
    $admin_summary = db_one($conn,
        "SELECT
           (SELECT COUNT(*) FROM pengukuran WHERE DATE(tanggal_pengukuran) = CURDATE()) AS today_measurements,
           (SELECT COUNT(*) FROM anak WHERE DATE(created_at) = CURDATE()) AS today_registrations,
           (SELECT COUNT(DISTINCT desa) FROM anak) AS active_desa");
}

$page_title = "Dashboard";
include 'includes/header.php';
?>

<?php if ($desa_kosong): ?>
<!-- Branch kader tanpa desa: wrapper dibuka & ditutup di sini agar
     tidak ada tag unbalanced saat footer menutup </main>. -->
<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-6">
        <div class="flex items-start gap-3">
            <svg class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
            </svg>
            <div>
                <h2 class="text-sm font-semibold text-amber-900">Akun Anda belum ditugaskan ke wilayah</h2>
                <p class="mt-1 text-sm text-amber-800">Dashboard akan menampilkan data setelah administrator menetapkan desa kerja Anda. Hubungi puskesmas atau dinas setempat untuk informasi lebih lanjut.</p>
                <a href="bantuan.php#kontak" class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-amber-900 hover:text-amber-700">Hubungi tim →</a>
            </div>
        </div>
    </div>
</div>
<?php include 'includes/footer.php'; exit; ?>
<?php endif; ?>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">

    <!-- Header & aksi cepat -->
    <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">Dashboard Posyandu</h1>
            <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                <span class="text-ink-600">Selamat datang, <span class="font-semibold text-ink-900"><?php echo htmlspecialchars($user_nama, ENT_QUOTES, 'UTF-8'); ?></span></span>
                <?php if ($wilayah_display !== ''): ?>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-ink-200 bg-ink-50 px-2.5 py-0.5 text-xs font-medium text-ink-700">
                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <?php echo htmlspecialchars($wilayah_display, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                <?php endif; ?>
                <?php if ($is_admin_user): ?>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-brand-200 bg-brand-50 px-2.5 py-0.5 text-xs font-medium text-brand-700">
                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        Administrator
                    </span>
                <?php endif; ?>
            </div>
            <p class="mt-2 text-xs text-ink-500">
                <?php echo htmlspecialchars($today_display, ENT_QUOTES, 'UTF-8'); ?>
                <?php if ($joined_display !== null): ?>
                    <span class="mx-1.5 text-ink-300" aria-hidden="true">·</span>
                    Bergabung <?php echo htmlspecialchars($joined_display, ENT_QUOTES, 'UTF-8'); ?>
                <?php endif; ?>
            </p>
        </div>

        <div class="flex gap-2">
            <?php if (!$is_admin_user): ?>
                <a href="input-pengukuran.php" class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    Ukur Baru
                </a>
            <?php endif; ?>
            <a href="anak-form.php?action=add" class="inline-flex items-center gap-2 rounded-lg border border-ink-200 bg-white px-4 py-2.5 text-sm font-medium text-ink-700 shadow-soft transition-colors hover:bg-ink-50">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                Daftar Anak
            </a>
        </div>
    </div>

    <!-- Stat cards -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">

        <!-- Card 1: Total anak + progress bar gender -->
        <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0 w-full">
                    <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Total Anak</p>
                    <p class="mt-2 text-3xl font-bold tracking-tight text-ink-900"><?php echo $total_anak; ?></p>

                    <?php
                    $total_gender = $total_l + $total_p;
                    $persen_l = $total_gender > 0 ? round(($total_l / $total_gender) * 100, 2) : 0;
                    $persen_p = $total_gender > 0 ? round(($total_p / $total_gender) * 100, 2) : 0;
                    ?>
                    <!-- Progress bar gender: Tailwind arbitrary w-[X%] agar
                         kompatibel dengan CSP strict style-src 'self'. -->
                    <div class="mt-4 flex h-1.5 w-full overflow-hidden rounded-full bg-ink-100">
                        <div class="bg-blue-500 w-[<?php echo $persen_l; ?>%]"></div>
                        <div class="bg-pink-500 w-[<?php echo $persen_p; ?>%]"></div>
                    </div>
                    <div class="mt-2 flex justify-between text-[10px] text-ink-500 font-medium">
                        <span><?php echo $total_l; ?> Laki-laki</span>
                        <span><?php echo $total_p; ?> Perempuan</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 2: Pengukuran bulan ini -->
        <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Pengukuran Bulan Ini</p>
                    <p class="mt-2 text-3xl font-bold tracking-tight text-ink-900"><?php echo $measurements_this_month; ?></p>
                    <p class="mt-2 text-xs text-ink-500">
                        <?php echo htmlspecialchars($current_month_id, ENT_QUOTES, 'UTF-8'); ?>
                        <span class="mx-1 text-ink-300">·</span>
                        Hari ini: <?php echo $measurements_today; ?>
                    </p>
                </div>
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
            </div>
        </div>

        <?php if ($is_admin_user): ?>
            <!-- Card 3 admin: Kader aktif -->
            <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Kader Aktif</p>
                        <p class="mt-2 text-3xl font-bold tracking-tight text-ink-900"><?php echo $kader_aktif; ?></p>
                        <p class="mt-2 text-xs text-ink-500">Seluruh wilayah</p>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-ink-100 text-ink-600">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                    </div>
                </div>
            </div>

            <!-- Card 4 admin: Desa tercover -->
            <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Desa Tercover</p>
                        <p class="mt-2 text-3xl font-bold tracking-tight text-ink-900"><?php echo (int) ($admin_summary['active_desa'] ?? 0); ?></p>
                        <p class="mt-2 text-xs text-ink-500">Wilayah terdata</p>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064"/></svg>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- Card 3 kader: Perlu tindak lanjut -->
            <?php
            $tl_border   = $perlu_tindak_lanjut_count > 0 ? 'border-amber-200 bg-amber-50/60' : 'border-emerald-200 bg-emerald-50/60';
            $tl_icon_bg  = $perlu_tindak_lanjut_count > 0 ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700';
            $tl_text     = $perlu_tindak_lanjut_count > 0 ? 'text-amber-900' : 'text-emerald-900';
            $tl_label    = $perlu_tindak_lanjut_count > 0 ? 'text-amber-800' : 'text-emerald-800';
            ?>
            <div class="rounded-2xl border <?php echo $tl_border; ?> p-6 shadow-soft">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider <?php echo $tl_label; ?>">Perlu Tindak Lanjut</p>
                        <p class="mt-2 text-3xl font-bold tracking-tight <?php echo $tl_text; ?>"><?php echo htmlspecialchars($tl_count_display($perlu_tindak_lanjut_count)); ?></p>
                        <p class="mt-2 text-xs <?php echo $tl_label; ?>">
                            <?php if ($evaluasi_gizi_count > 0): ?>
                                dari <?php echo htmlspecialchars($tl_count_display($evaluasi_gizi_count)); ?> anak diukur
                            <?php else: ?>
                                Belum ada data pengukuran
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl <?php echo $tl_icon_bg; ?>">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                    </div>
                </div>
            </div>

            <!-- Card 4 kader: Status gizi baik -->
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-6 shadow-soft">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">Status Gizi Baik</p>
                        <p class="mt-2 text-3xl font-bold tracking-tight text-emerald-900"><?php echo htmlspecialchars($tl_count_display($gizi_baik_count)); ?></p>
                        <p class="mt-2 text-xs text-emerald-700">
                            dari <?php echo htmlspecialchars($tl_count_display($evaluasi_gizi_count)); ?> anak diukur
                        </p>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    </div>

    <!-- Perlu tindak lanjut gizi (admin & kader) -->
    <?php if ($perlu_tindak_lanjut_count > 0): ?>
        <div class="mt-8 rounded-2xl border border-amber-200 bg-white shadow-soft">
            <div class="flex items-center justify-between border-b border-ink-100 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-ink-900">Anak Perlu Tindak Lanjut Gizi</h2>
                    <p class="mt-0.5 text-xs text-ink-500">
                        <?php echo count($perlu_tindak_lanjut_list); ?> dari <?php echo htmlspecialchars($tl_count_display($perlu_tindak_lanjut_count)); ?> anak
                        <span class="mx-1 text-ink-300">·</span>
                        <?php echo $is_admin_user ? 'Semua wilayah, pengukuran ≤3 bulan terakhir' : 'Pengukuran ≤3 bulan terakhir'; ?>
                    </p>
                </div>
                <a href="laporan-bulanan.php?filter_status=Stunting" class="text-xs font-semibold text-brand-600 hover:text-brand-700">Lihat Laporan →</a>
            </div>
            <ul class="divide-y divide-ink-100">
                <?php foreach ($perlu_tindak_lanjut_list as $anak):
                    $is_severe = $anak['severity'] >= 2;
                ?>
                    <li class="flex items-center justify-between gap-4 px-6 py-3">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-ink-900"><?php echo htmlspecialchars($anak['nama_anak'], ENT_QUOTES, 'UTF-8'); ?></p>
                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                                <span class="text-ink-500"><?php echo formatUsiaDisplay($anak['usia_bulan']); ?></span>
                                <?php if ($is_admin_user && !empty($anak['desa'])): ?>
                                    <span class="text-ink-300" aria-hidden="true">·</span>
                                    <span class="text-ink-500"><?php echo htmlspecialchars($anak['desa'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                                <span class="text-ink-300" aria-hidden="true">·</span>
                                <span class="text-ink-500"><?php echo htmlspecialchars(relative_date($anak['tanggal_pengukuran']), ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="text-ink-300" aria-hidden="true">·</span>
                                <?php foreach ($anak['labels'] as $label):
                                    $cls = $is_severe
                                        ? 'bg-red-100 text-red-700 ring-red-200'
                                        : 'bg-amber-100 text-amber-800 ring-amber-200';
                                ?>
                                    <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-[11px] font-medium ring-1 <?php echo $cls; ?>"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <a href="riwayat-pengukuran.php?anak_id=<?php echo (int) $anak['id']; ?>"
                           title="Lihat riwayat dan analisis gizi"
                           class="shrink-0 rounded-lg bg-brand-500 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-brand-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                            Analisis Gizi
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="border-t border-ink-100 bg-ink-50/50 px-6 py-2.5 text-xs text-ink-500">
                Status gizi dihitung dengan standar WHO dari pengukuran terakhir.
                <?php if ($tl_truncated): ?>
                    <span class="ml-1 text-amber-700 font-medium">Menampilkan maks <?php echo $TL_LIMIT; ?> anak terbaru — buka Laporan untuk data lengkap.</span>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Belum diukur bulan ini (kader only) -->
    <?php if (!$is_admin_user && $belum_diukur_count > 0): ?>
        <div class="mt-8 rounded-2xl border border-ink-200 bg-white shadow-soft">
            <div class="flex items-center justify-between border-b border-ink-100 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-ink-900">Anak Belum Diukur Bulan Ini</h2>
                    <p class="mt-0.5 text-xs text-ink-500">
                        <?php echo count($belum_diukur_list); ?> dari <?php echo $belum_diukur_count; ?> anak
                    </p>
                </div>
                <a href="anak.php" class="text-xs font-semibold text-brand-600 hover:text-brand-700">Lihat semua →</a>
            </div>
            <ul class="divide-y divide-ink-100">
                <?php foreach ($belum_diukur_list as $anak): ?>
                    <li class="flex items-center justify-between gap-4 px-6 py-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-ink-900"><?php echo htmlspecialchars($anak['nama_anak'], ENT_QUOTES, 'UTF-8'); ?></p>
                            <p class="mt-0.5 text-xs text-ink-500">
                                <?php echo $anak['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan'; ?>
                                <?php if (!empty($anak['tgl_lahir'])):
                                    try {
                                        $b = new DateTime($anak['tgl_lahir']);
                                        $diff = (new DateTime())->diff($b);
                                        $usia = $diff->y > 0 ? $diff->y . ' tahun' : ($diff->m > 0 ? $diff->m . ' bulan' : $diff->d . ' hari');
                                        echo '<span class="mx-1 text-ink-300">·</span>' . $usia;
                                    } catch (Throwable $e) {}
                                endif; ?>
                            </p>
                        </div>
                        <a href="input-pengukuran.php?anak_id=<?php echo (int) $anak['id']; ?>"
                           class="shrink-0 rounded-lg bg-brand-500 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-brand-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                            Ukur Sekarang
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Chart row -->
    <div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-2">

        <?php if ($is_admin_user): ?>
            <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                <div class="mb-4 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold text-ink-900">Pendaftaran Anak <?php echo htmlspecialchars($chart_year_label, ENT_QUOTES, 'UTF-8'); ?></h2>
                        <p class="mt-0.5 text-xs text-ink-500">Data registrasi per bulan</p>
                    </div>
                    <span class="shrink-0 text-xs font-medium text-ink-600">Total: <?php echo $chart_total_year; ?></span>
                </div>
                <?php if ($chart_has_data): ?>
                    <div class="h-64" role="img" aria-label="Grafik pendaftaran anak per bulan tahun <?php echo htmlspecialchars($chart_year_label, ENT_QUOTES, 'UTF-8'); ?>">
                        <canvas id="mainChart"></canvas>
                    </div>
                    <!-- Data tabel sebagai fallback aksesibel untuk canvas. -->
                    <details class="mt-4 text-xs text-ink-500">
                        <summary class="cursor-pointer select-none hover:text-ink-700">Lihat data tabel</summary>
                        <table class="mt-2 w-full text-left">
                            <thead><tr class="border-b border-ink-200"><th class="py-1">Bulan</th><th class="py-1 text-right">Jumlah</th></tr></thead>
                            <tbody>
                                <?php foreach ($chart_labels as $i => $lbl): ?>
                                    <tr class="border-b border-ink-100"><td class="py-1"><?php echo $lbl; ?></td><td class="py-1 text-right"><?php echo $chart_data[$i]; ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </details>
                <?php else: ?>
                    <div class="flex h-64 flex-col items-center justify-center rounded-xl border-2 border-dashed border-ink-200">
                        <svg class="h-8 w-8 text-ink-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V9m4 8v-4m4 4V7M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                        </svg>
                        <p class="mt-2 text-sm font-medium text-ink-700">Belum ada pendaftaran</p>
                        <p class="mt-1 text-xs text-ink-500">
                            <?php if ($chart_checked_prev_year): ?>
                                Tidak ada data tahun ini maupun tahun lalu
                            <?php else: ?>
                                Tidak ada data tahun ini
                            <?php endif; ?>
                        </p>
                        <a href="anak-form.php?action=add" class="mt-3 text-xs font-semibold text-brand-600 hover:text-brand-700">
                            Tambah anak pertama →
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($desa_labels)): ?>
                <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                    <div class="mb-4 flex items-center justify-between gap-4">
                        <div class="min-w-0">
                            <h2 class="text-base font-semibold text-ink-900">Distribusi per Desa</h2>
                            <p class="mt-0.5 text-xs text-ink-500">5 desa dengan anak terbanyak</p>
                        </div>
                    </div>
                    <div class="h-64" role="img" aria-label="Grafik distribusi anak per desa">
                        <canvas id="sideChart"></canvas>
                    </div>
                    <details class="mt-4 text-xs text-ink-500">
                        <summary class="cursor-pointer select-none hover:text-ink-700">Lihat data tabel</summary>
                        <table class="mt-2 w-full text-left">
                            <thead><tr class="border-b border-ink-200"><th class="py-1">Desa</th><th class="py-1 text-right">Jumlah</th></tr></thead>
                            <tbody>
                                <?php foreach ($desa_labels as $i => $lbl): ?>
                                    <tr class="border-b border-ink-100"><td class="py-1"><?php echo htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8'); ?></td><td class="py-1 text-right"><?php echo $desa_values[$i]; ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </details>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                <div class="mb-4 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold text-ink-900">Pengukuran 6 Bulan Terakhir</h2>
                        <p class="mt-0.5 text-xs text-ink-500">Aktivitas di desa <?php echo htmlspecialchars($user_desa, ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                    <span class="shrink-0 text-xs font-medium text-ink-600">Total: <?php echo $chart_measure_total; ?></span>
                </div>
                <?php if ($chart_measure_has): ?>
                    <div class="h-64" role="img" aria-label="Grafik pengukuran 6 bulan terakhir">
                        <canvas id="mainChart"></canvas>
                    </div>
                    <details class="mt-4 text-xs text-ink-500">
                        <summary class="cursor-pointer select-none hover:text-ink-700">Lihat data tabel</summary>
                        <table class="mt-2 w-full text-left">
                            <thead><tr class="border-b border-ink-200"><th class="py-1">Bulan</th><th class="py-1 text-right">Jumlah</th></tr></thead>
                            <tbody>
                                <?php foreach ($chart_measure_labels as $i => $lbl): ?>
                                    <tr class="border-b border-ink-100"><td class="py-1"><?php echo $lbl; ?></td><td class="py-1 text-right"><?php echo $chart_measure_data[$i]; ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </details>
                <?php else: ?>
                    <div class="flex h-64 flex-col items-center justify-center rounded-xl border-2 border-dashed border-ink-200">
                        <svg class="h-8 w-8 text-ink-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V9m4 8v-4m4 4V7M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                        </svg>
                        <p class="mt-2 text-sm font-medium text-ink-700">Belum ada pengukuran</p>
                        <a href="input-pengukuran.php" class="mt-2 inline-block text-xs font-semibold text-brand-600 hover:text-brand-700">Tambah pengukuran →</a>
                    </div>
                <?php endif; ?>
            </div>

            <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                <div class="mb-4 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold text-ink-900">Aktivitas Terkini</h2>
                        <p class="mt-0.5 text-xs text-ink-500">Pengukuran terbaru di <?php echo htmlspecialchars($user_desa, ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                </div>
                <?php if (!empty($activities)): ?>
                    <ul class="divide-y divide-ink-100">
                        <?php foreach ($activities as $act): ?>
                            <li class="flex items-start justify-between gap-4 py-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-ink-900"><?php echo htmlspecialchars($act['nama_anak'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
                                    <p class="mt-0.5 text-xs text-ink-600">
                                        BB: <?php echo $act['berat_badan'] ? number_format((float) $act['berat_badan'], 1, ',', '.') . ' kg' : '—'; ?>
                                        <?php if (!empty($act['petugas'])): ?>
                                            <span class="mx-1.5 text-ink-300" aria-hidden="true">·</span>
                                            <?php echo htmlspecialchars($act['petugas'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <p class="shrink-0 text-xs text-ink-500">
                                    <?php if (!empty($act['tanggal_pengukuran'])) {
                                        try { $t = new DateTime($act['tanggal_pengukuran']);
                                            echo (int) $t->format('j') . ' ' . $bulan_short[(int) $t->format('n')];
                                        } catch (Throwable $e) {}
                                    } ?>
                                </p>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="mt-4 border-t border-ink-100 pt-3 text-center">
                        <a href="laporan-bulanan.php" class="text-xs font-semibold text-brand-600 hover:text-brand-700">Lihat laporan lengkap →</a>
                    </div>
                <?php else: ?>
                    <div class="flex h-64 items-center justify-center rounded-xl border-2 border-dashed border-ink-200">
                        <div class="text-center">
                            <svg class="mx-auto h-8 w-8 text-ink-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                            </svg>
                            <p class="mt-2 text-sm font-medium text-ink-700">Belum ada pengukuran</p>
                            <a href="input-pengukuran.php" class="mt-2 inline-block text-xs font-semibold text-brand-600 hover:text-brand-700">Tambah pengukuran →</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

        <?php endif; ?>

    </div>

</div>

<?php
// Siapkan payload chart untuk JS. Kedua chart tidak pernah aktif
// bersamaan (branch admin vs kader), tapi id-nya sama ('mainChart')
// agar markup tidak perlu berubah antar branch.
$js_chart = null;
if ($is_admin_user && $chart_has_data) {
    $js_chart = ['id' => 'mainChart', 'labels' => $chart_labels, 'data' => $chart_data];
} elseif (!$is_admin_user && $chart_measure_has) {
    $js_chart = ['id' => 'mainChart', 'labels' => $chart_measure_labels, 'data' => $chart_measure_data];
}
$js_side_chart = null;
if ($is_admin_user && !empty($desa_labels)) {
    $js_side_chart = ['id' => 'sideChart', 'labels' => $desa_labels, 'data' => $desa_values];
}
?>

<?php if ($js_chart || $js_side_chart): ?>
<script src="assets/js/chart.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Palet konsisten dengan design system (brand + ink).
    var brandColor = '#e2001a';
    var inkMuted   = '#64748b';
    var gridColor  = 'rgba(226, 232, 240, 0.6)';
    var opts = {
        responsive: true, maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: { backgroundColor: 'rgba(15, 23, 42, 0.9)', padding: 10, titleFont: { size: 12 }, bodyFont: { size: 12 } }
        },
        scales: {
            x: { grid: { display: false }, ticks: { font: { size: 11 }, color: inkMuted } },
            y: { beginAtZero: true, grid: { color: gridColor, drawBorder: false }, ticks: { font: { size: 11 }, color: inkMuted, precision: 0 } }
        }
    };
    <?php if ($js_chart): ?>
    var el = document.getElementById(<?php echo json_encode($js_chart['id']); ?>);
    if (el) {
        new Chart(el, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($js_chart['labels']); ?>,
                datasets: [{
                    label: 'Jumlah',
                    data: <?php echo json_encode($js_chart['data']); ?>,
                    borderColor: brandColor,
                    backgroundColor: 'rgba(226, 0, 26, 0.08)',
                    borderWidth: 2, tension: 0.3, fill: true,
                    pointBackgroundColor: brandColor, pointBorderColor: '#ffffff', pointBorderWidth: 2,
                    pointRadius: 3, pointHoverRadius: 5
                }]
            },
            options: opts
        });
    }
    <?php endif; ?>
    <?php if ($js_side_chart): ?>
    var el2 = document.getElementById(<?php echo json_encode($js_side_chart['id']); ?>);
    if (el2) {
        new Chart(el2, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode($js_side_chart['labels']); ?>,
                datasets: [{
                    data: <?php echo json_encode($js_side_chart['data']); ?>,
                    backgroundColor: ['#e2001a', '#475569', '#64748b', '#94a3b8', '#cbd5e1'],
                    borderWidth: 2, borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'right', labels: { boxWidth: 10, padding: 12, usePointStyle: true, font: { size: 11 } } },
                    tooltip: { backgroundColor: 'rgba(15, 23, 42, 0.9)', padding: 10, bodyFont: { size: 12 } }
                },
                cutout: '65%'
            }
        });
    }
    <?php endif; ?>
});
</script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>