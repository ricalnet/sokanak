<?php
/**
 * includes/status_gizi.php — Sok!Anak
 *
 * Modal analisis status gizi berbasis WHO Child Growth Standards (0–60 bln).
 * Menghitung Z-score BB/U, TB/U, BB/TB, IMT/U; mengklasifikasikan status;
 * menyediakan cetak (print window) dan salin ringkasan untuk AI.
 *
 * Dependensi:
 *  - who_lms.php      : WHOGrowthStandards (LMS lookup + calculateZScore +
 *                       classifyStatus), hitungUsiaBulanWHO, formatUsiaDisplay.
 *  - upload_helper.php: safe_upload_path() untuk sanitasi foto_pengukuran.
 *  - config/bootstrap (via caller): $conn, $_SESSION, is_kader().
 *
 * Akses: hanya via include dari halaman yang mendefinisikan INCLUDED.
 *
 * Keamanan:
 *  - $anak['foto_pengukuran'] disanitasi dengan safe_upload_path() di source
 *    (defense-in-depth). Jika nanti file ini render <img src="...">,
 *    nilainya sudah null atau path valid dalam uploads/. JANGAN pernah
 *    render path mentah dari DB.
 *
 * Catatan arsitektur:
 *  - Perhitungan Z-score terisolasi per indikator dengan try/catch —
 *    kegagalan satu indikator tidak menggagalkan yang lain.
 *  - Semua output dinamis (nama anak, status, rekomendasi) di-escape
 *    dengan htmlspecialchars() sebelum dirender.
 */

if (!defined('INCLUDED')) {
    die('Akses langsung tidak diizinkan.');
}

require_once __DIR__ . '/who_lms.php';
require_once __DIR__ . '/upload_helper.php';

// ===== Load data anak (dengan scoping kader per desa) =====
$anak_id = isset($_GET['anak_id']) ? (int) $_GET['anak_id'] : 0;
if ($anak_id <= 0) die('ID anak tidak valid.');

$is_kader_view  = function_exists('is_kader') && is_kader();
$user_desa_view = $_SESSION['desa'] ?? '';

$sql_anak = "SELECT * FROM anak WHERE id = ?";
if ($is_kader_view) $sql_anak .= " AND desa = ?";

$stmt = $conn->prepare($sql_anak);
if (!$stmt) die('Layanan sedang tidak tersedia.');

if ($is_kader_view) $stmt->bind_param("is", $anak_id, $user_desa_view);
else $stmt->bind_param("i", $anak_id);
$stmt->execute();
$res = $stmt->get_result();
$anak = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$anak) die('Data anak tidak ditemukan atau tidak memiliki akses.');

// Sanitasi path foto — defense-in-depth untuk render <img> di masa depan.
$anak['foto_pengukuran'] = safe_upload_path($anak['foto_pengukuran'] ?? '');

// ===== Ambil pengukuran terbaru =====
$stmt = $conn->prepare("SELECT berat_badan, panjang_badan FROM pengukuran WHERE anak_id = ? ORDER BY tanggal_pengukuran DESC, created_at DESC LIMIT 1");
$stmt->bind_param("i", $anak_id);
$stmt->execute();
$res = $stmt->get_result();
$pengukuran = $res ? $res->fetch_assoc() : null;
$stmt->close();

$berat_badan   = $pengukuran && $pengukuran['berat_badan'] !== null ? (float) $pengukuran['berat_badan'] : (float) ($anak['berat_badan'] ?? 0);
$panjang_badan = $pengukuran && $pengukuran['panjang_badan'] !== null ? (float) $pengukuran['panjang_badan'] : (float) ($anak['panjang_badan'] ?? 0);

$tgl_lahir_valid = !empty($anak['tgl_lahir']);
$usia_bulan      = $tgl_lahir_valid ? hitungUsiaBulanWHO($anak['tgl_lahir']) : 0;
$jenis_kelamin   = $anak['jenis_kelamin'];

$usia_di_luar_batas = ($usia_bulan < 0 || $usia_bulan > 60);
$data_tidak_lengkap = ($berat_badan <= 0 || $panjang_badan <= 0 || !$tgl_lahir_valid || $usia_di_luar_batas);

// ===== State awal (default: tidak dapat dihitung) =====
$bmi = 0;
$zscore_bbu = $zscore_tbu = $zscore_bbtb = $zscore_bmi = null;
$klasifikasi_bbu  = ['status' => 'Tidak dapat dihitung', 'kode' => 'ERROR', 'warna' => 'gray'];
$klasifikasi_tbu  = $klasifikasi_bbu;
$klasifikasi_bbtb = $klasifikasi_bbu;
$klasifikasi_bmi  = $klasifikasi_bbu;

$status_stunting = false;
$status_severe_stunting = false;
$status_wasting = false;
$status_severe_wasting = false;
$status_underweight = false;
$status_severe_underweight = false;
$status_overweight = false;
$status_obese = false;
$status_komposit = false;

$data_tidak_wajar = false;
$has_valid_zscore = false;

// ===== Perhitungan Z-score per indikator =====
// Setiap indikator independen — kegagalan satu tidak menggagalkan yang lain.
if (!$data_tidak_lengkap) {
    try {
        $lms = WHOGrowthStandards::getWFA($usia_bulan, $jenis_kelamin);
        if ($lms) {
            $raw_z = WHOGrowthStandards::calculateZScore($berat_badan, $lms[0], $lms[1], $lms[2]);
            $zscore_bbu = $raw_z;
            if ($raw_z !== null) $has_valid_zscore = true;
            if ($raw_z !== null && ($raw_z < -6 || $raw_z > 5)) $data_tidak_wajar = true;
            $klasifikasi_bbu = WHOGrowthStandards::classifyStatus($zscore_bbu, 'BB/U');
        }
    } catch (Throwable $e) {}

    try {
        $lms = WHOGrowthStandards::getLFA($usia_bulan, $jenis_kelamin);
        if ($lms) {
            $raw_z = WHOGrowthStandards::calculateZScore($panjang_badan, $lms[0], $lms[1], $lms[2]);
            $zscore_tbu = $raw_z;
            if ($raw_z !== null) $has_valid_zscore = true;
            if ($raw_z !== null && ($raw_z < -6 || $raw_z > 6)) $data_tidak_wajar = true;
            $klasifikasi_tbu = WHOGrowthStandards::classifyStatus($zscore_tbu, 'TB/U');
        }
    } catch (Throwable $e) {}

    try {
        $lms = WHOGrowthStandards::getWFL($panjang_badan, $jenis_kelamin);
        if ($lms) {
            $raw_z = WHOGrowthStandards::calculateZScore($berat_badan, $lms[0], $lms[1], $lms[2]);
            $zscore_bbtb = $raw_z;
            if ($raw_z !== null) $has_valid_zscore = true;
            if ($raw_z !== null && ($raw_z < -5 || $raw_z > 5)) $data_tidak_wajar = true;
            $klasifikasi_bbtb = WHOGrowthStandards::classifyStatus($zscore_bbtb, 'BB/TB');
        } else {
            $klasifikasi_bbtb = ['status' => 'Tinggi di luar tabel WHO', 'kode' => 'OUT_OF_RANGE', 'warna' => 'gray'];
        }
    } catch (Throwable $e) {}

    try {
        $bmi = WHOGrowthStandards::calculateBMI($berat_badan, $panjang_badan);
        if ($bmi > 0 && $usia_bulan >= 0 && $usia_bulan <= 60) {
            $lms = WHOGrowthStandards::getBFA($usia_bulan, $jenis_kelamin);
            if ($lms) {
                $raw_z = WHOGrowthStandards::calculateZScore($bmi, $lms[0], $lms[1], $lms[2]);
                $zscore_bmi = $raw_z;
                if ($raw_z !== null) $has_valid_zscore = true;
                if ($raw_z !== null && ($raw_z < -5 || $raw_z > 5)) $data_tidak_wajar = true;
                $klasifikasi_bmi = WHOGrowthStandards::classifyStatus($zscore_bmi, 'IMT/U');
            }
        }
    } catch (Throwable $e) {}

    $status_stunting           = ($zscore_tbu !== null && $zscore_tbu < -2);
    $status_severe_stunting    = ($zscore_tbu !== null && $zscore_tbu < -3);
    $status_wasting            = ($zscore_bbtb !== null && $zscore_bbtb < -2);
    $status_severe_wasting     = ($zscore_bbtb !== null && $zscore_bbtb < -3);
    $status_underweight        = ($zscore_bbu !== null && $zscore_bbu < -2);
    $status_severe_underweight = ($zscore_bbu !== null && $zscore_bbu < -3);
    $status_overweight         = ($zscore_bbu !== null && $zscore_bbu > 2) || ($zscore_bmi !== null && $zscore_bmi > 2);
    $status_obese              = ($zscore_bbu !== null && $zscore_bbu > 3) || ($zscore_bmi !== null && $zscore_bmi > 3);
    $status_komposit           = ($status_wasting && $status_stunting && $status_underweight);
}

// ===== Presentasi helpers =====

/**
 * Kelas Tailwind (bg/text/border) untuk kartu status gizi.
 */
function getStatusColor(array $klasifikasi): string
{
    $map = [
        'red'    => 'bg-red-50 text-red-800 border-red-200',
        'orange' => 'bg-orange-50 text-orange-800 border-orange-200',
        'green'  => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        'yellow' => 'bg-amber-50 text-amber-800 border-amber-200',
        'blue'   => 'bg-blue-50 text-blue-800 border-blue-200',
        'purple' => 'bg-purple-50 text-purple-800 border-purple-200',
        'gray'   => 'bg-ink-50 text-ink-800 border-ink-200',
    ];
    return $map[$klasifikasi['warna']] ?? $map['gray'];
}

/**
 * Kelas warna teks (currentColor) untuk wrapper ikon SVG.
 */
function getStatusIconColorClass(array $klasifikasi): string
{
    $map = [
        'red'    => 'text-red-600',
        'orange' => 'text-orange-600',
        'green'  => 'text-emerald-600',
        'yellow' => 'text-amber-600',
        'blue'   => 'text-blue-600',
        'purple' => 'text-purple-600',
        'gray'   => 'text-ink-500',
    ];
    return $map[$klasifikasi['warna']] ?? $map['gray'];
}

/**
 * SVG path per kode klasifikasi. Semua memakai stroke="currentColor"
 * sehingga warna mengikuti wrapper.
 */
function getStatusIconPath(string $kode): string
{
    $paths = [
        'SEVERE_UNDERWEIGHT' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>',
        'SEVERE_STUNTING'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>',
        'SEVERE_WASTING'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>',
        'SEVERE_THINNESS'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>',

        'UNDERWEIGHT' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
        'STUNTING'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
        'WASTING'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
        'THINNESS'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',

        'NORMAL' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>',

        'RISK_OVERWEIGHT' => '<path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',

        'OVERWEIGHT' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/>',
        'OBESE'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/>',

        'TALL' => '<path stroke-linecap="round" stroke-linejoin="round" d="M5 10l7-7m0 0l7 7m-7-7v18"/>',

        'OUT_OF_RANGE' => '<path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2zm7-8l-2-2m0 0l-2-2m2 2l2-2m-2 2l-2 2"/>',

        'ERROR' => '<path stroke-linecap="round" stroke-linejoin="round" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
    ];

    return $paths[$kode] ?? $paths['ERROR'];
}

/**
 * Render ikon status gizi: <span> wrapper (warna) + SVG inline (path).
 *
 * @param array  $klasifikasi Hasil WHOGrowthStandards::classifyStatus()
 * @param string $svgClass    Kelas Tailwind untuk ukuran SVG (default h-4 w-4)
 */
function getStatusIconHtml(array $klasifikasi, string $svgClass = 'h-4 w-4'): string
{
    $colorClass = getStatusIconColorClass($klasifikasi);
    $svgClassSafe = htmlspecialchars($svgClass, ENT_QUOTES, 'UTF-8');
    $path = getStatusIconPath($klasifikasi['kode'] ?? 'ERROR');

    return '<span class="' . $colorClass . ' inline-flex shrink-0" aria-hidden="true" focusable="false">'
        . '<svg class="' . $svgClassSafe . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" focusable="false">'
        . $path
        . '</svg>'
        . '</span>';
}

/**
 * Konversi Z-score ke persentil via pendekatan normal CDF.
 * Clamp ke [0.1, 99.9] agar tidak menampilkan 0% atau 100%.
 */
function zscoreToPercentile($zscore)
{
    if ($zscore === null) return null;
    $z = abs((float) $zscore);
    $p = exp(-0.717 * $z - 0.416 * $z * $z);
    $percentile = $zscore >= 0 ? 100 * (1 - $p) : 100 * $p;
    return round(max(0.1, min(99.9, $percentile)), 1);
}

function formatZScore($zscore): string
{
    return $zscore === null ? '—' : number_format((float) $zscore, 2);
}

function formatPercentile($zscore): string
{
    $p = zscoreToPercentile($zscore);
    return $p === null ? '—' : number_format($p, 1) . '%';
}

// ===== Data siap-render =====
$nama_anak_safe = htmlspecialchars($anak['nama_anak'], ENT_QUOTES, 'UTF-8');
$jk_label       = $jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan';
$usia_display   = formatUsiaDisplay($usia_bulan);
$tgl_cetak      = date('d F Y');
$tgl_cetak_full = date('d F Y H:i');

$masalah_list = [];
if ($status_stunting)    $masalah_list[] = 'Stunting';
if ($status_wasting)     $masalah_list[] = 'Wasting';
if ($status_underweight) $masalah_list[] = 'Underweight';
if ($status_overweight)  $masalah_list[] = 'Overweight';
if ($status_obese)       $masalah_list[] = 'Obesitas';

$masalah_text = empty($masalah_list) ? 'Tidak ada' : implode(', ', $masalah_list);
if ($data_tidak_wajar) $masalah_text .= ' (Data Ekstrem / Periksa Input)';

// Rekomendasi ringkas — dipakai di modal, print, dan teks salin-AI.
if ($usia_di_luar_batas) {
    $rekomendasi_ringkas = 'Usia di luar standar 0-60 bulan.';
} elseif (!$has_valid_zscore) {
    $rekomendasi_ringkas = 'Data tidak valid. Lengkapi BB/PB/Tgl Lahir.';
} elseif ($status_komposit) {
    $rekomendasi_ringkas = 'Rujuk segera ke rumah sakit';
} elseif ($status_severe_stunting || $status_severe_wasting) {
    $rekomendasi_ringkas = 'Intervensi gizi khusus dan monitoring intensif';
} elseif ($status_stunting || $status_wasting || $status_underweight) {
    $rekomendasi_ringkas = 'Konseling gizi dan follow-up rutin';
} elseif ($status_overweight || $status_obese) {
    $rekomendasi_ringkas = 'Konseling gizi seimbang dan aktivitas fisik';
} else {
    $rekomendasi_ringkas = 'Pertahankan pola asuh yang baik';
}

if ($data_tidak_wajar && !$usia_di_luar_batas) {
    $rekomendasi_ringkas = 'Periksa kembali data ukur. ' . $rekomendasi_ringkas;
}

// Teks ringkas untuk tombol "Salin untuk AI".
$gpt_text = "Status Gizi Anak\n================\nNama: {$anak['nama_anak']}\nUsia: {$usia_display} ({$usia_bulan} bulan)\nJenis Kelamin: {$jk_label}\nBB: " . number_format($berat_badan, 1) . " kg\nTB: " . number_format($panjang_badan, 1) . " cm\nIMT: " . number_format($bmi, 1) . " kg/m²\n\nStatus Per Parameter:\n- BB/U:  {$klasifikasi_bbu['status']} (Z: " . formatZScore($zscore_bbu) . ")\n- TB/U:  {$klasifikasi_tbu['status']} (Z: " . formatZScore($zscore_tbu) . ")\n- BB/TB: {$klasifikasi_bbtb['status']} (Z: " . formatZScore($zscore_bbtb) . ")\n- IMT/U: {$klasifikasi_bmi['status']} (Z: " . formatZScore($zscore_bmi) . ")\n\nMasalah Utama: {$masalah_text}\nRekomendasi: {$rekomendasi_ringkas}\n\nStandar: WHO Child Growth Standards (0-60 bulan)\n";

// ===== Template cetak (HTML standalone, di-render di window baru) =====
ob_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Laporan Status Gizi — <?php echo $nama_anak_safe; ?></title>
<style>
  @page { margin: 18mm; }
  body { font-family: Arial, Helvetica, sans-serif; color: #1e293b; line-height: 1.55; font-size: 13px; }
  h1 { font-size: 18px; margin: 0 0 4px; }
  h2 { font-size: 14px; margin: 20px 0 8px; border-bottom: 2px solid #e2001a; padding-bottom: 4px; }
  .meta { color: #64748b; font-size: 11px; margin-bottom: 16px; }
  .patient-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px; margin-bottom: 16px; }
  .patient-box table { width: 100%; font-size: 12px; }
  .patient-box td { padding: 3px 0; }
  .patient-box td:first-child { width: 32%; color: #64748b; }
  .result-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin: 12px 0; }
  .result-box { border: 1px solid #e2e8f0; padding: 10px; border-radius: 6px; }
  .result-box.critical { border-color: #dc2626; background: #fef2f2; }
  .result-box.warning  { border-color: #ea580c; background: #fff7ed; }
  .result-box.normal   { border-color: #059669; background: #ecfdf5; }
  .result-box h3 { font-size: 12px; margin: 0 0 6px; }
  .result-box p { margin: 2px 0; font-size: 11px; }
  .recommendation { background: #eff6ff; border-left: 4px solid #2563eb; padding: 10px 14px; margin: 12px 0; font-size: 12px; }
  .footer { margin-top: 24px; padding-top: 12px; border-top: 1px solid #e2e8f0; font-size: 10px; color: #94a3b8; }
</style>
</head>
<body>
<h1>Laporan Status Gizi Anak</h1>
<div class="meta">WHO Child Growth Standards · Tanggal cetak: <?php echo $tgl_cetak; ?></div>

<div class="patient-box">
<table>
  <tr><td>Nama</td><td><strong><?php echo $nama_anak_safe; ?></strong></td></tr>
  <tr><td>Jenis Kelamin</td><td><?php echo $jk_label; ?></td></tr>
  <tr><td>Usia</td><td><?php echo $usia_display; ?> (<?php echo $usia_bulan; ?> bulan)</td></tr>
  <tr><td>Berat Badan</td><td><?php echo number_format($berat_badan, 1); ?> kg</td></tr>
  <tr><td>Panjang/Tinggi</td><td><?php echo number_format($panjang_badan, 1); ?> cm</td></tr>
  <tr><td>IMT</td><td><?php echo number_format($bmi, 1); ?> kg/m²</td></tr>
</table>
</div>

<h2>Hasil Analisis</h2>
<div class="result-grid">
<?php
$print_indicators = [
    ['label' => 'BB/U',  'z' => $zscore_bbu,  'k' => $klasifikasi_bbu],
    ['label' => 'TB/U',  'z' => $zscore_tbu,  'k' => $klasifikasi_tbu],
    ['label' => 'BB/TB', 'z' => $zscore_bbtb, 'k' => $klasifikasi_bbtb],
    ['label' => 'IMT/U', 'z' => $zscore_bmi,  'k' => $klasifikasi_bmi],
];
foreach ($print_indicators as $pi):
    $cls = in_array($pi['k']['warna'], ['red', 'dark-red'], true)
        ? 'critical'
        : (in_array($pi['k']['warna'], ['orange', 'yellow'], true) ? 'warning' : 'normal');
?>
  <div class="result-box <?php echo $cls; ?>">
    <h3><?php echo $pi['label']; ?></h3>
    <p><strong>Status:</strong> <?php echo htmlspecialchars($pi['k']['status'], ENT_QUOTES, 'UTF-8'); ?></p>
    <p><strong>Z-Score:</strong> <?php echo formatZScore($pi['z']); ?></p>
    <p><strong>Persentil:</strong> <?php echo formatPercentile($pi['z']); ?></p>
  </div>
<?php endforeach; ?>
</div>

<h2>Kesimpulan & Rekomendasi</h2>
<div class="recommendation">
  <p><strong>Status Per Parameter:</strong></p>
  <ul>
    <li>BB/U: <?php echo htmlspecialchars($klasifikasi_bbu['status'], ENT_QUOTES, 'UTF-8'); ?></li>
    <li>TB/U: <?php echo htmlspecialchars($klasifikasi_tbu['status'], ENT_QUOTES, 'UTF-8'); ?></li>
    <li>BB/TB: <?php echo htmlspecialchars($klasifikasi_bbtb['status'], ENT_QUOTES, 'UTF-8'); ?></li>
    <li>IMT/U: <?php echo htmlspecialchars($klasifikasi_bmi['status'], ENT_QUOTES, 'UTF-8'); ?></li>
  </ul>
  <p style="margin-top:10px;"><strong>Masalah Utama:</strong> <?php echo htmlspecialchars($masalah_text, ENT_QUOTES, 'UTF-8'); ?></p>
  <p><strong>Rekomendasi:</strong> <?php echo htmlspecialchars($rekomendasi_ringkas, ENT_QUOTES, 'UTF-8'); ?></p>
</div>

<div class="footer">
  <p>Laporan dibuat otomatis oleh Sok!Anak. Referensi: WHO Child Growth Standards (0–60 bulan).</p>
  <p>Hasil bersifat informatif; keputusan klinis tetap pada tenaga kesehatan.</p>
  <p>Dicetak: <?php echo $tgl_cetak_full; ?> WIB</p>
</div>
</body>
</html>
<?php
$print_html = ob_get_clean();
?>

<div id="statusGiziModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-ink-900/70 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="statusGiziTitle">
  <div class="relative mx-auto my-4 w-full max-w-5xl" id="statusGiziContainer">
    <div class="flex max-h-[90vh] flex-col overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-2xl">
      <div class="flex items-start justify-between gap-4 border-b border-ink-200 bg-ink-50 px-6 py-4">
        <div class="min-w-0">
          <h3 id="statusGiziTitle" class="text-lg font-bold text-ink-900">Analisis Status Gizi</h3>
          <p class="mt-0.5 text-xs text-ink-500">Standar WHO Growth · usia 0–60 bulan</p>
        </div>
        <button type="button" onclick="closeStatusGizi()" class="shrink-0 rounded-lg p-2 text-ink-500 transition-colors hover:bg-ink-100 hover:text-ink-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500" aria-label="Tutup analisis">
          <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
      </div>

      <div class="flex-1 overflow-y-auto px-6 py-6">
        <?php if ($data_tidak_lengkap): ?>
          <div class="py-10 text-center">
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-amber-50 text-amber-600 ring-4 ring-amber-100">
              <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
            </div>
            <?php if ($usia_di_luar_batas): ?>
              <h4 class="mt-4 text-lg font-semibold text-ink-900">Usia di Luar Standar WHO</h4>
              <p class="mx-auto mt-2 max-w-md text-sm text-ink-600">Analisis status gizi hanya dapat dilakukan untuk anak berusia 0–60 bulan. Usia anak saat ini adalah <?php echo $usia_bulan; ?> bulan.</p>
            <?php else: ?>
              <h4 class="mt-4 text-lg font-semibold text-ink-900">Data pengukuran belum lengkap</h4>
              <p class="mx-auto mt-2 max-w-md text-sm text-ink-600">Analisis status gizi memerlukan data berat badan, panjang/tinggi badan, dan usia yang valid. Lengkapi data pengukuran terlebih dahulu.</p>
            <?php endif; ?>
            <a href="input-pengukuran.php?anak_id=<?php echo (int) $anak_id; ?>" class="mt-6 inline-flex items-center gap-2 rounded-lg bg-brand-500 px-5 py-2.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
              Lengkapi data pengukuran
            </a>
          </div>
        <?php else: ?>
          <?php if ($data_tidak_wajar): ?>
            <div class="mb-6 rounded-xl border-2 border-red-500 bg-red-50 p-4">
              <div class="flex items-start gap-3">
                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-red-500 text-white">
                  <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                </div>
                <div>
                  <p class="text-sm font-bold text-red-900">Perhatian: Z-Score Ekstrem Terdeteksi</p>
                  <p class="mt-1 text-xs text-red-800">Sistem mendeteksi nilai yang berada di luar batas biologis normal. Harap periksa kembali apakah ada kesalahan ketik satuan (cm/m) atau alat ukur. Jika data sudah benar, anak ini memerlukan evaluasi medis segera.</p>
                </div>
              </div>
            </div>
          <?php endif; ?>

          <div class="mb-6 flex flex-col gap-4 rounded-xl border border-ink-200 bg-ink-50 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
              <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-600 ring-1 ring-brand-100">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
              </div>
              <div class="min-w-0">
                <p class="truncate text-base font-semibold text-ink-900"><?php echo $nama_anak_safe; ?></p>
                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-ink-600">
                  <span class="inline-flex items-center gap-1 rounded-full bg-white px-2 py-0.5 ring-1 ring-ink-200"><?php echo $jk_label; ?></span>
                  <span class="inline-flex items-center gap-1 rounded-full bg-white px-2 py-0.5 ring-1 ring-ink-200"><?php echo $usia_display; ?></span>
                </div>
              </div>
            </div>
            <div class="text-right text-xs text-ink-500">
              <p>Analisis per</p>
              <p class="font-medium text-ink-900"><?php echo $tgl_cetak; ?></p>
            </div>
          </div>

          <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-xl border border-ink-200 bg-white p-3">
              <p class="text-xs font-medium uppercase tracking-wider text-ink-500">Berat Badan</p>
              <p class="mt-1 text-xl font-bold text-ink-900"><?php echo number_format($berat_badan, 1); ?> <span class="text-sm font-medium text-ink-500">kg</span></p>
            </div>
            <div class="rounded-xl border border-ink-200 bg-white p-3">
              <p class="text-xs font-medium uppercase tracking-wider text-ink-500">Panjang Badan</p>
              <p class="mt-1 text-xl font-bold text-ink-900"><?php echo number_format($panjang_badan, 1); ?> <span class="text-sm font-medium text-ink-500">cm</span></p>
            </div>
            <div class="rounded-xl border border-ink-200 bg-white p-3">
              <p class="text-xs font-medium uppercase tracking-wider text-ink-500">IMT</p>
              <p class="mt-1 text-xl font-bold text-ink-900"><?php echo number_format($bmi, 1); ?> <span class="text-sm font-medium text-ink-500">kg/m²</span></p>
            </div>
            <div class="rounded-xl border border-ink-200 bg-white p-3">
              <p class="text-xs font-medium uppercase tracking-wider text-ink-500">Usia</p>
              <p class="mt-1 text-xl font-bold text-ink-900"><?php echo $usia_bulan; ?> <span class="text-sm font-medium text-ink-500">bln</span></p>
            </div>
          </div>

          <div class="mb-6">
            <h4 class="mb-3 text-sm font-semibold text-ink-900">Hasil Analisis Z-Score</h4>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <?php
              $indicators = [
                  ['label' => 'BB/U',  'z' => $zscore_bbu,  'k' => $klasifikasi_bbu],
                  ['label' => 'TB/U',  'z' => $zscore_tbu,  'k' => $klasifikasi_tbu],
                  ['label' => 'BB/TB', 'z' => $zscore_bbtb, 'k' => $klasifikasi_bbtb],
                  ['label' => 'IMT/U', 'z' => $zscore_bmi,  'k' => $klasifikasi_bmi],
              ];
              foreach ($indicators as $ind):
              ?>
                <div class="rounded-xl border p-3 <?php echo getStatusColor($ind['k']); ?>">
                  <div class="flex items-center justify-between">
                    <p class="text-xs font-bold uppercase tracking-wider"><?php echo $ind['label']; ?></p>
                    <?php echo getStatusIconHtml($ind['k'], 'h-4 w-4'); ?>
                  </div>
                  <p class="mt-2 text-sm font-semibold"><?php echo htmlspecialchars($ind['k']['status'], ENT_QUOTES, 'UTF-8'); ?></p>
                  <dl class="mt-2 space-y-1 text-xs">
                    <div class="flex items-center justify-between">
                      <dt class="opacity-75">Z-Score</dt>
                      <dd class="font-mono font-semibold"><?php echo formatZScore($ind['z']); ?></dd>
                    </div>
                    <div class="flex items-center justify-between">
                      <dt class="opacity-75">Persentil</dt>
                      <dd class="font-semibold"><?php echo formatPercentile($ind['z']); ?></dd>
                    </div>
                  </dl>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="mb-6">
            <h4 class="mb-3 text-sm font-semibold text-ink-900">Kesimpulan & Rekomendasi</h4>

            <div class="mb-4 rounded-xl border border-ink-200 bg-white p-4">
              <p class="mb-2 text-sm font-semibold text-ink-900">Status Berdasarkan Parameter:</p>
              <ul class="space-y-1.5 text-sm text-ink-700">
                <li class="flex items-center gap-2"><span class="w-16 font-medium">BB/U</span> <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium border <?php echo getStatusColor($klasifikasi_bbu); ?>"><?php echo htmlspecialchars($klasifikasi_bbu['status'], ENT_QUOTES, 'UTF-8'); ?></span></li>
                <li class="flex items-center gap-2"><span class="w-16 font-medium">TB/U</span> <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium border <?php echo getStatusColor($klasifikasi_tbu); ?>"><?php echo htmlspecialchars($klasifikasi_tbu['status'], ENT_QUOTES, 'UTF-8'); ?></span></li>
                <li class="flex items-center gap-2"><span class="w-16 font-medium">BB/TB</span> <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium border <?php echo getStatusColor($klasifikasi_bbtb); ?>"><?php echo htmlspecialchars($klasifikasi_bbtb['status'], ENT_QUOTES, 'UTF-8'); ?></span></li>
                <li class="flex items-center gap-2"><span class="w-16 font-medium">IMT/U</span> <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium border <?php echo getStatusColor($klasifikasi_bmi); ?>"><?php echo htmlspecialchars($klasifikasi_bmi['status'], ENT_QUOTES, 'UTF-8'); ?></span></li>
              </ul>
            </div>

            <?php if (!$has_valid_zscore): ?>
              <div class="rounded-xl border-2 border-gray-400 bg-gray-50 p-4">
                <div class="flex items-start gap-3">
                  <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gray-500 text-white">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                  </div>
                  <div>
                    <p class="text-base font-bold text-gray-900">Diagnosis Utama: Tidak dapat dianalisis</p>
                    <p class="mt-1 text-sm text-gray-800">Data pengukuran tidak valid atau tidak lengkap untuk menghitung status gizi.</p>
                  </div>
                </div>
              </div>
            <?php elseif ($status_komposit): ?>
              <div class="rounded-xl border-2 border-red-500 bg-red-50 p-4">
                <div class="flex items-start gap-3">
                  <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-red-500 text-white">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                  </div>
                  <div>
                    <p class="text-base font-bold text-red-900">Diagnosis Utama: Gizi buruk komposit</p>
                    <p class="mt-1 text-sm text-red-800">Stunting + wasting + underweight secara bersamaan. Perlu rujukan segera ke fasilitas kesehatan.</p>
                  </div>
                </div>
              </div>
            <?php elseif ($status_severe_stunting && $status_severe_wasting): ?>
              <div class="rounded-xl border-2 border-orange-500 bg-orange-50 p-4">
                <div class="flex items-start gap-3">
                  <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-orange-500 text-white">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                  </div>
                  <div>
                    <p class="text-base font-bold text-orange-900">Diagnosis Utama: Stunting berat + wasting berat</p>
                    <p class="mt-1 text-sm text-orange-800">Memerlukan monitoring intensif dan intervensi gizi khusus.</p>
                  </div>
                </div>
              </div>
            <?php elseif ($status_severe_stunting): ?>
              <div class="rounded-xl border-2 border-orange-500 bg-orange-50 p-4">
                <div class="flex items-start gap-3">
                  <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-orange-500 text-white">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                  </div>
                  <div>
                    <p class="text-base font-bold text-orange-900">Diagnosis Utama: Stunting berat</p>
                    <p class="mt-1 text-sm text-orange-800">Dampak jangka panjang pada perkembangan kognitif. Intervensi gizi dan stimulasi diperlukan.</p>
                  </div>
                </div>
              </div>
            <?php elseif ($status_severe_wasting): ?>
              <div class="rounded-xl border-2 border-orange-500 bg-orange-50 p-4">
                <div class="flex items-start gap-3">
                  <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-orange-500 text-white">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                  </div>
                  <div>
                    <p class="text-base font-bold text-orange-900">Diagnosis Utama: Wasting berat</p>
                    <p class="mt-1 text-sm text-orange-800">Risiko tinggi morbiditas. Perlu terapi gizi khusus dan pemantauan ketat.</p>
                  </div>
                </div>
              </div>
            <?php elseif ($status_stunting || $status_wasting || $status_underweight): ?>
              <div class="rounded-xl border-2 border-amber-500 bg-amber-50 p-4">
                <div class="flex items-start gap-3">
                  <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-500 text-white">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                  </div>
                  <div>
                    <p class="text-base font-bold text-amber-900">Diagnosis Utama: Masalah gizi (<?php echo htmlspecialchars($masalah_text, ENT_QUOTES, 'UTF-8'); ?>)</p>
                    <p class="mt-1 text-sm text-amber-800">Perlu intervensi gizi dan konseling dengan tenaga kesehatan.</p>
                  </div>
                </div>
              </div>
            <?php elseif ($status_overweight || $status_obese): ?>
              <div class="rounded-xl border-2 border-purple-500 bg-purple-50 p-4">
                <div class="flex items-start gap-3">
                  <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-purple-500 text-white">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/></svg>
                  </div>
                  <div>
                    <p class="text-base font-bold text-purple-900">Diagnosis Utama: <?php echo $status_obese ? 'Obesitas' : 'Risiko berat badan lebih'; ?></p>
                    <p class="mt-1 text-sm text-purple-800">Risiko penyakit degeneratif dini. Konseling gizi seimbang dan aktivitas fisik disarankan.</p>
                  </div>
                </div>
              </div>
            <?php else: ?>
              <div class="rounded-xl border-2 border-emerald-500 bg-emerald-50 p-4">
                <div class="flex items-start gap-3">
                  <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-emerald-500 text-white">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                  </div>
                  <div>
                    <p class="text-base font-bold text-emerald-900">Diagnosis Utama: Status gizi baik</p>
                    <p class="mt-1 text-sm text-emerald-800">Semua parameter dalam batas normal sesuai standar WHO. Lanjutkan pola asuh yang baik.</p>
                  </div>
                </div>
              </div>
            <?php endif; ?>
          </div>

          <div class="mb-6 rounded-xl border border-ink-200 bg-white p-4">
            <h4 class="mb-3 text-sm font-semibold text-ink-900">Distribusi Z-Score</h4>
            <div class="space-y-3">
              <?php foreach ($indicators as $ind):
                if ($ind['z'] === null) continue;
                $z = (float) $ind['z'];
                $width = ($z + 4) * 12.5;
                $width = max(0, min(100, $width));
                $bar_color = $z < -2 ? 'bg-red-500' : ($z < 0 ? 'bg-amber-500' : ($z <= 2 ? 'bg-emerald-500' : 'bg-purple-500'));
              ?>
                <div class="flex items-center gap-3">
                  <p class="w-10 shrink-0 text-xs font-medium text-ink-700"><?php echo $ind['label']; ?></p>
                  <div class="relative h-2 flex-1 overflow-hidden rounded-full bg-ink-100">
                    <div class="absolute top-0 h-full <?php echo $bar_color; ?>" style="left: 50%; width: <?php echo $width; ?>%; transform: translateX(-50%);"></div>
                  </div>
                  <p class="w-12 shrink-0 text-right text-xs font-mono text-ink-700"><?php echo formatZScore($ind['z']); ?></p>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="mt-3 flex justify-between text-[10px] text-ink-400">
              <span>−4</span><span>−3</span><span>−2</span><span>0</span><span>+2</span><span>+3</span><span>+4</span>
            </div>
          </div>

          <div class="mb-6 rounded-xl border border-ink-200 bg-white p-4">
            <h4 class="mb-3 text-sm font-semibold text-ink-900">Rekomendasi Tindak Lanjut</h4>
            <div class="space-y-2 text-sm text-ink-700">
              <?php if (!$has_valid_zscore): ?>
                <div class="rounded-lg border-l-4 border-gray-500 bg-gray-50 p-3 text-gray-800">
                  <p class="font-semibold">Lengkapi Data</p>
                  <p class="mt-1">Data pengukuran belum lengkap atau tidak valid untuk dianalisis.</p>
                </div>
              <?php elseif ($status_komposit || $status_severe_stunting || $status_severe_wasting): ?>
                <div class="rounded-lg border-l-4 border-red-500 bg-red-50 p-3 text-red-800">
                  <p class="font-semibold">Tindak lanjut segera</p>
                  <p class="mt-1">Rujuk ke fasilitas kesehatan. Evaluasi komprehensif oleh dokter anak dan ahli gizi.</p>
                  <?php if ($data_tidak_wajar): ?>
                    <p class="mt-2 border-t border-red-200 pt-1 text-xs font-medium text-red-900">Catatan: Pastikan data (BB/PB/Usia) sudah diinput dengan benar sebelum merujuk.</p>
                  <?php endif; ?>
                </div>
              <?php elseif ($status_stunting || $status_wasting || $status_underweight): ?>
                <div class="rounded-lg border-l-4 border-amber-500 bg-amber-50 p-3 text-amber-800">
                  <p class="font-semibold">Intervensi gizi</p>
                  <p class="mt-1">Konseling gizi dan follow-up rutin dengan tenaga kesehatan.</p>
                </div>
              <?php elseif ($status_overweight || $status_obese): ?>
                <div class="rounded-lg border-l-4 border-purple-500 bg-purple-50 p-3 text-purple-800">
                  <p class="font-semibold">Konseling gizi seimbang</p>
                  <p class="mt-1">Atur pola makan dan dorong aktivitas fisik sesuai usia.</p>
                </div>
              <?php else: ?>
                <div class="rounded-lg border-l-4 border-emerald-500 bg-emerald-50 p-3 text-emerald-800">
                  <p class="font-semibold">Pemantauan rutin</p>
                  <p class="mt-1">Lanjutkan pola asuh yang baik. Ukur kembali bulan depan sesuai jadwal posyandu.</p>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <div class="rounded-xl border border-ink-200 bg-ink-50 p-4 text-xs leading-relaxed text-ink-600">
            <p class="font-semibold text-ink-900">Catatan</p>
            <p class="mt-1.5">Analisis menggunakan WHO Growth Standards dengan metode LMS (Z-score = ((X/M)<sup>L</sup> − 1) / (S·L)).</p>
            <p class="mt-1.5">Hasil bersifat informatif dan tidak menggantikan penilaian klinis tenaga kesehatan. Keputusan diagnosis dan terapi tetap pada dokter atau tenaga kesehatan yang berwenang.</p>
          </div>
        <?php endif; ?>
      </div>

      <div class="flex flex-col gap-3 border-t border-ink-200 bg-ink-50 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-xs text-ink-500">WHO Growth Standards · usia 0–60 bulan</p>
        <?php if (!$data_tidak_lengkap): ?>
          <div class="flex flex-wrap gap-2">
            <button type="button" onclick="closeStatusGizi()" class="rounded-lg border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 transition-colors hover:bg-ink-100">Tutup</button>
            <button type="button" onclick="printStatusGizi()" class="inline-flex items-center gap-2 rounded-lg bg-ink-800 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-ink-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
              Cetak
            </button>
            <button type="button" onclick="copySimpleGPT()" class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
              Salin untuk AI
            </button>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div id="copyNotification" class="pointer-events-none fixed right-4 top-4 z-[60] flex -translate-y-24 items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-medium text-white opacity-0 shadow-lg transition-all duration-300">
  <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
  <span>Tersalin ke clipboard</span>
</div>

<script>
(function () {
    'use strict';
    var modal = document.getElementById('statusGiziModal');
    var lastFocused = null;
    var PRINT_HTML = <?php echo json_encode($print_html, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
    var GPT_TEXT   = <?php echo json_encode($gpt_text, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;

    window.showStatusGizi = function () {
        lastFocused = document.activeElement;
        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        var closeBtn = modal.querySelector('[onclick="closeStatusGizi()"]');
        if (closeBtn) closeBtn.focus();
        document.addEventListener('keydown', onKeydown);
    };

    window.closeStatusGizi = function () {
        modal.classList.add('hidden');
        document.body.style.overflow = '';
        document.removeEventListener('keydown', onKeydown);
        if (lastFocused && typeof lastFocused.focus === 'function') lastFocused.focus();
    };

    // Focus trap untuk navigasi keyboard di dalam modal.
    function onKeydown(e) {
        if (e.key === 'Escape') { window.closeStatusGizi(); return; }
        if (e.key !== 'Tab') return;
        var focusable = modal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
        if (focusable.length === 0) return;
        var first = focusable[0], last = focusable[focusable.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }

    modal.addEventListener('click', function (e) { if (e.target === modal) window.closeStatusGizi(); });

    // Cetak: buka window baru, tulis HTML standalone, lalu print.
    window.printStatusGizi = function () {
        var win = window.open('', '_blank');
        if (!win) { alert('Popup diblokir browser.'); return; }
        win.document.open(); win.document.write(PRINT_HTML); win.document.close(); win.focus();
        setTimeout(function () { win.print(); setTimeout(function () { win.close(); }, 300); }, 400);
    };

    // Salin teks ringkas untuk AI. Fallback ke textarea + execCommand
    // jika Clipboard API tidak tersedia.
    window.copySimpleGPT = function () {
        var notif = document.getElementById('copyNotification');
        function showNotif() {
            notif.classList.remove('opacity-0', '-translate-y-24');
            notif.classList.add('translate-y-0', 'opacity-100');
            setTimeout(function () {
                notif.classList.remove('translate-y-0', 'opacity-100');
                notif.classList.add('opacity-0', '-translate-y-24');
            }, 2500);
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(GPT_TEXT).then(showNotif).catch(fallback);
        } else { fallback(); }
        function fallback() {
            var ta = document.createElement('textarea');
            ta.value = GPT_TEXT; ta.style.position = 'fixed'; ta.style.left = '-9999px';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); showNotif(); } catch (e) { alert('Gagal menyalin.'); }
            document.body.removeChild(ta);
        }
    };
})();
</script>