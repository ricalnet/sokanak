<?php
/**
 * export-excel.php — Sok!Anak
 *
 * Endpoint CSV export laporan pengukuran per bulan. Query builder, hitung
 * Z-score WHO, filter status gizi, lalu stream CSV (UTF-8 + BOM, delimiter
 * ';') sebagai attachment.
 *
 * Dependensi:
 *  - config/database.php : $conn, check_login(), is_kader(),
 *                          $kecamatan_list, $desa_list.
 *  - includes/who_lms.php: WHOGrowthStandards untuk Z-score BB/U, TB/U,
 *                          BB/TB, IMT/U.
 *
 * Parameter $_GET (semua divalidasi whitelist):
 *  - filter_bulan      : 01..12 (default bulan berjalan)
 *  - filter_tahun      : 2020..current+1 (default tahun berjalan)
 *  - filter_kecamatan  : dari $kecamatan_list
 *  - filter_desa       : harus di bawah kecamatan terpilih
 *  - filter_jk         : 'L' | 'P'
 *  - filter_status     : Normal | Stunting | Wasting | Underweight | Overweight
 *  - q                 : pencarian bebas (nama, NIK, nama ortu)
 *
 * Keamanan CSV:
 *  - Formula injection defense via csv_safe() untuk semua kolom text
 *    (mencegah DDE/HYPERLINK di Excel/Sheets).
 *  - Leading-zero preservation untuk NIK yang dimulai '0' agar Excel
 *    tidak mengonversi ke numeric.
 *
 * Catatan streaming:
 *  - BOM UTF-8 ditulis di awal agar Excel membaca non-ASCII dengan benar.
 *  - ob_end_clean() sebelum fopen('php://output') agar warning/notice
 *    tidak merusak isi CSV.
 */

require_once 'config/database.php';
require_once 'includes/who_lms.php';
check_login();

$is_kader_user = is_kader();
$user_desa     = $_SESSION['desa'] ?? '';

$months = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
];

// ============================================================
// Validasi parameter $_GET
// ============================================================
$filter_bulan     = $_GET['filter_bulan'] ?? date('m');
$filter_tahun     = (int) ($_GET['filter_tahun'] ?? date('Y'));
$filter_kecamatan = trim((string) ($_GET['filter_kecamatan'] ?? ''));
$filter_desa      = trim((string) ($_GET['filter_desa'] ?? ''));
$filter_jk        = trim((string) ($_GET['filter_jk'] ?? ''));
$filter_status    = trim((string) ($_GET['filter_status'] ?? ''));
$search_q         = trim((string) ($_GET['q'] ?? ''));

// Bulan harus ada di whitelist.
if (!isset($months[$filter_bulan])) {
    $filter_bulan = date('m');
}

// Tahun: range wajar 2020..current+1.
$current_year = (int) date('Y');
if ($filter_tahun < 2020 || $filter_tahun > $current_year + 1) {
    $filter_tahun = $current_year;
}

// Jenis kelamin: 'L' atau 'P' saja.
if ($filter_jk !== '' && !in_array($filter_jk, ['L', 'P'], true)) {
    $filter_jk = '';
}

// Status gizi: whitelist (harus sinkron dengan laporan-bulanan.php).
$allowed_status = ['Normal', 'Stunting', 'Wasting', 'Underweight', 'Overweight'];
if ($filter_status !== '' && !in_array($filter_status, $allowed_status, true)) {
    $filter_status = '';
}

// Kecamatan harus ada di whitelist; reset desa jika kecamatan tidak valid.
if ($filter_kecamatan !== '' && !in_array($filter_kecamatan, $kecamatan_list, true)) {
    $filter_kecamatan = '';
    $filter_desa = '';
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

// ============================================================
// Helper: CSV injection defense
// ============================================================
/**
 * Sanitasi field text untuk CSV agar aman dari formula injection
 * dan leading-zero stripping di Excel/Sheets.
 *
 * Attack vector: cell yang dimulai dengan =, +, -, @, \t, atau \r akan
 * dieksekusi sebagai formula di Excel (DDE/HYPERLINK). Prefix "'"
 * memaksa diperlakukan sebagai text.
 *
 * Leading zero: NIK "0012..." akan di-strip Excel jika diperlakukan
 * sebagai angka; prefix "'" menjaga nilainya.
 *
 * @param mixed $val Nilai dari DB (string|null)
 * @return string Nilai aman untuk fputcsv
 */
function csv_safe($val): string {
    if ($val === null || $val === '') return '';
    $s = (string) $val;

    // CSV injection: karakter awal berbahaya.
    if (preg_match('/^[=+\-@\t\r]/', $s)) {
        return "'" . $s;
    }

    // Leading zero preservation (NIK, RW seperti "001").
    if (preg_match('/^0\d+$/', $s)) {
        return "'" . $s;
    }

    return $s;
}

// ============================================================
// Query builder
// ============================================================
$where  = ["MONTH(p.tanggal_pengukuran) = ?", "YEAR(p.tanggal_pengukuran) = ?"];
$params = [$filter_bulan, $filter_tahun];
$types  = "ss";

if ($is_kader_user) {
    $where[] = "a.desa = ?";
    $params[] = $user_desa;
    $types .= "s";
} else {
    if ($filter_kecamatan !== '') {
        $where[] = "a.kecamatan = ?";
        $params[] = $filter_kecamatan;
        $types .= "s";
    }
    if ($filter_desa !== '') {
        $where[] = "a.desa = ?";
        $params[] = $filter_desa;
        $types .= "s";
    }
}

if ($filter_jk !== '') {
    $where[] = "a.jenis_kelamin = ?";
    $params[] = $filter_jk;
    $types .= "s";
}

if ($search_q !== '') {
    $where[] = "(a.nama_anak LIKE ? OR a.NIK LIKE ? OR a.nama_ortu LIKE ?)";
    $term = "%$search_q%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $types .= "sss";
}

$where_sql = implode(" AND ", $where);

$sql = "SELECT p.tanggal_pengukuran, a.id as anak_id, a.nama_anak, a.NIK, a.jenis_kelamin, a.tgl_lahir,
               a.desa, a.kecamatan, a.rw,
               p.berat_badan, p.panjang_badan, p.lingkar_kepala, p.lingkar_lengan,
               u.nama_lengkap as petugas
        FROM pengukuran p
        JOIN anak a ON p.anak_id = a.id
        LEFT JOIN users u ON p.created_by = u.id
        WHERE $where_sql
        ORDER BY p.tanggal_pengukuran DESC, p.created_at DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log("[SokAnak] export-excel: prepare failed: " . $conn->error);
    die('Layanan sedang tidak tersedia.');
}

$stmt->bind_param($types, ...$params);
if (!$stmt->execute()) {
    error_log("[SokAnak] export-excel: execute failed: " . $stmt->error);
    $stmt->close();
    die('Layanan sedang tidak tersedia.');
}
$result = $stmt->get_result();

// ============================================================
// Proses data & filter status gizi
// ============================================================
$export_data = [];

while ($row = $result->fetch_assoc()) {
    // Usia saat pengukuran. Aturan WHO: sisa hari > 15 & usia < 24 bln → bulatkan.
    $tgl_lahir = new DateTime($row['tgl_lahir']);
    $tgl_ukur  = new DateTime($row['tanggal_pengukuran']);
    $diff      = $tgl_ukur->diff($tgl_lahir);

    $usia_bulan = ($diff->y * 12) + $diff->m;
    if ($diff->d > 15 && $usia_bulan < 24) $usia_bulan++;

    // Hitung Z-score. Kegagalan satu indikator tidak menggagalkan yang lain.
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

    // Label status gizi (bisa lebih dari satu; normal jika tidak ada).
    $status_labels = [];
    if ($z_tbu !== null && $z_tbu < -2) $status_labels[] = 'Stunting';
    if ($z_bbtb !== null && $z_bbtb < -2) $status_labels[] = 'Wasting';
    if ($z_bbu !== null && $z_bbu < -2) $status_labels[] = 'Underweight';
    if (($z_bmi !== null && $z_bmi > 2) || ($z_bbu !== null && $z_bbu > 2)) $status_labels[] = 'Overweight';

    if (empty($status_labels)) {
        $status_labels[] = 'Normal';
    }

    // Filter status gizi.
    if ($filter_status !== '') {
        if ($filter_status === 'Normal') {
            if (!in_array('Normal', $status_labels)) continue;
        } else {
            if (!in_array($filter_status, $status_labels)) continue;
        }
    }

    $row['usia_bulan']    = $usia_bulan;
    $row['status_labels'] = implode(', ', $status_labels);
    $export_data[]        = $row;
}

// ============================================================
// Header download & streaming CSV
// ============================================================
$timestamp = date('dMy_His');
$filename  = "Laporan_Posyandu_{$months[$filter_bulan]}_{$filter_tahun}_{$timestamp}.csv";

// Buang output buffer aktif agar warning/notice tidak merusak isi CSV.
if (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'w');

// BOM UTF-8 agar Excel membaca karakter non-ASCII dengan benar.
fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

// Header kolom.
fputcsv($output, [
    'Tanggal Ukur', 'Nama Anak', 'NIK', 'L/P', 'Tgl Lahir',
    'Usia (Bulan)', 'Status Gizi', 'Desa', 'Kecamatan', 'RW',
    'BB (kg)', 'PB (cm)', 'LK (cm)', 'LL (cm)', 'Petugas'
], ';');

// Isi baris. Kolom text via csv_safe(); kolom numerik dibiarkan (sudah
// diformat ke string angka) agar tidak salah ditafsirkan sebagai formula.
foreach ($export_data as $row) {
    fputcsv($output, [
        date('d/m/Y', strtotime($row['tanggal_pengukuran'])),
        csv_safe($row['nama_anak']),
        csv_safe($row['NIK']),
        $row['jenis_kelamin'],
        date('d/m/Y', strtotime($row['tgl_lahir'])),
        (int) $row['usia_bulan'],
        csv_safe($row['status_labels']),
        csv_safe($row['desa']),
        csv_safe($row['kecamatan']),
        csv_safe($row['rw']),
        $row['berat_badan']    !== null ? number_format((float) $row['berat_badan'], 1, ',', '')    : '',
        $row['panjang_badan']  !== null ? number_format((float) $row['panjang_badan'], 1, ',', '')  : '',
        $row['lingkar_kepala'] !== null ? number_format((float) $row['lingkar_kepala'], 1, ',', '') : '',
        $row['lingkar_lengan'] !== null ? number_format((float) $row['lingkar_lengan'], 1, ',', '') : '',
        csv_safe($row['petugas'] ?: 'System'),
    ], ';');
}

fclose($output);
$result->free();
$stmt->close();
exit();