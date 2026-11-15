<?php
/**
 * kalkulator.php — Sok!Anak
 *
 * Kalkulator status gizi publik (tanpa login). Input tgl lahir, jenis
 * kelamin, BB, PB; hitung Z-score WHO (BB/U, TB/U, BB/TB, IMT/U) di
 * server-side; tampilkan klasifikasi. Tidak menyimpan data pribadi.
 *
 * Dependensi:
 *  - includes/who_lms.php : WHOGrowthStandards, hitungUsiaBulanWHO.
 *  - includes/header.php / footer.php : layout publik.
 *  - sok_icon()           : dari includes/svg_icons.php (di-load header).
 *
 * Catatan server-side validation (jangan andalkan HTML min/max — bisa
 * di-bypass):
 *  - BB 0.5–35 kg, PB 30–120 cm, usia 0–60 bln, tgl lahir tidak di
 *    masa depan, jenis_kelamin 'L' atau 'P'.
 *  - Required check strict `=== ''` agar nilai '0' tetap divalidasi.
 *
 * Keamanan & higiene:
 *  - CSRF token + verifikasi; dirotasi saat gagal.
 *  - Rate limit 20 percobaan / 5 menit (session-based).
 *  - Tidak ada penulisan ke DB — kalkulator murni read-only.
 *
 * Catatan locale: semua `number_format()` memakai locale ID (koma
 * desimal). Pengecualian: `placeholder="misal 12.5"` pada input
 * type="number" — HTML spec mewajibkan dot sebagai decimal separator.
 */

$page_title = 'Kalkulator Status Gizi Anak';
require_once 'includes/who_lms.php';
include 'includes/header.php';

// ============================================================
// Helper ikon
// ============================================================
if (!function_exists('sok_icon')) {
    function sok_icon(string $name, string $class = 'h-4 w-4'): string
    {
        $c = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');
        $icons = [
            'heartbeat' => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>',
            'calc'      => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m-6 4h6m-6 4h3m6 4H6a2 2 0 01-2-2V5a2 2 0 012-2h7l5 5v11a2 2 0 01-2 2z"/></svg>',
            'lock'      => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>',
            'check'     => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            'alert'     => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>',
        ];
        return $icons[$name] ?? '';
    }
}

// ============================================================
// CSRF & state
// ============================================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_calculated = false;
$error_msg     = '';
$error_field   = '';   // 'tgl_lahir' | 'jenis_kelamin' | 'berat_badan' | 'panjang_badan' | ''

$data = [
    'tgl_lahir'     => '',
    'jenis_kelamin' => '',
    'berat_badan'   => '',
    'panjang_badan' => '',
];

$z_bbu = $z_tbu = $z_bbtb = $z_bmi = null;
$klas_bbu  = ['status' => 'Tidak dihitung', 'warna' => 'gray'];
$klas_tbu  = $klas_bbu;
$klas_bbtb = $klas_bbu;
$klas_bmi  = $klas_bbu;

$usia_bulan       = 0;
$bmi              = 0;
$data_tidak_wajar = false;

// ============================================================
// Rate limit — 20 percobaan / 5 menit
// ============================================================
if (!isset($_SESSION['kalkulator_attempts'])) {
    $_SESSION['kalkulator_attempts'] = 0;
    $_SESSION['kalkulator_window']   = time();
}
if (time() - (int) $_SESSION['kalkulator_window'] > 300) {
    $_SESSION['kalkulator_attempts'] = 0;
    $_SESSION['kalkulator_window']   = time();
}

// ============================================================
// Handler POST
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. CSRF.
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])) {
        $error_msg = "Sesi tidak valid. Silakan muat ulang halaman.";
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    // 2. Rate limit.
    elseif ($_SESSION['kalkulator_attempts'] >= 20) {
        $error_msg = "Terlalu banyak percobaan. Tunggu beberapa menit lagi.";
    }
    else {
        // 3. Ambil input.
        $data['tgl_lahir']     = trim((string) ($_POST['tgl_lahir'] ?? ''));
        $data['jenis_kelamin'] = trim((string) ($_POST['jenis_kelamin'] ?? ''));
        $data['berat_badan']   = trim((string) ($_POST['berat_badan'] ?? ''));
        $data['panjang_badan'] = trim((string) ($_POST['panjang_badan'] ?? ''));

        // 4. Required strict (pakai === '', bukan empty() — '0' valid).
        if ($data['tgl_lahir'] === '' || $data['jenis_kelamin'] === '' || $data['berat_badan'] === '' || $data['panjang_badan'] === '') {
            $error_msg = "Harap lengkapi semua data.";
        }

        // 5. Validasi tgl_lahir (format + bukan masa depan).
        if ($error_msg === '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['tgl_lahir'])) {
                $error_msg   = "Format tanggal lahir tidak valid.";
                $error_field = 'tgl_lahir';
            } else {
                $birthDate = DateTime::createFromFormat('Y-m-d', $data['tgl_lahir']);
                $today     = new DateTime('today');
                if (!$birthDate || $birthDate->format('Y-m-d') !== $data['tgl_lahir']) {
                    $error_msg   = "Tanggal lahir tidak valid.";
                    $error_field = 'tgl_lahir';
                } elseif ($birthDate > $today) {
                    $error_msg   = "Tanggal lahir tidak boleh di masa depan.";
                    $error_field = 'tgl_lahir';
                }
            }
        }

        // 6. Validasi jenis_kelamin (whitelist).
        if ($error_msg === '' && !in_array($data['jenis_kelamin'], ['L', 'P'], true)) {
            $error_msg   = "Jenis kelamin tidak valid.";
            $error_field = 'jenis_kelamin';
        }

        // 7. Validasi BB (range) — jangan andalkan atribut HTML.
        $bb = null;
        if ($error_msg === '') {
            if (!is_numeric($data['berat_badan'])) {
                $error_msg   = "Berat badan harus berupa angka.";
                $error_field = 'berat_badan';
            } else {
                $bb = (float) $data['berat_badan'];
                if ($bb < 0.5 || $bb > 35.0) {
                    $error_msg   = "Berat badan harus antara 0,5 dan 35 kg.";
                    $error_field = 'berat_badan';
                }
            }
        }

        // 8. Validasi PB (range).
        $pb = null;
        if ($error_msg === '') {
            if (!is_numeric($data['panjang_badan'])) {
                $error_msg   = "Panjang/tinggi badan harus berupa angka.";
                $error_field = 'panjang_badan';
            } else {
                $pb = (float) $data['panjang_badan'];
                if ($pb < 30.0 || $pb > 120.0) {
                    $error_msg   = "Panjang/tinggi badan harus antara 30 dan 120 cm.";
                    $error_field = 'panjang_badan';
                }
            }
        }

        // 9. Validasi usia (0–60 bln).
        if ($error_msg === '') {
            $usia_bulan = hitungUsiaBulanWHO($data['tgl_lahir']);
            if ($usia_bulan < 0 || $usia_bulan > 60) {
                $error_msg   = "Kalkulator ini hanya berlaku untuk anak berusia 0–60 bulan (5 tahun). Usia anak saat ini: {$usia_bulan} bulan.";
                $error_field = 'tgl_lahir';
            }
        }

        // 10. Hitung Z-score. Satu indikator gagal tidak menggagalkan yang lain.
        if ($error_msg === '') {
            $_SESSION['kalkulator_attempts']++;

            $is_calculated = true;
            $jk = $data['jenis_kelamin'];

            // 10a. BB/U.
            try {
                $lms = WHOGrowthStandards::getWFA($usia_bulan, $jk);
                if ($lms) {
                    $z_bbu = WHOGrowthStandards::calculateZScore($bb, $lms[0], $lms[1], $lms[2]);
                    if ($z_bbu !== null && ($z_bbu < -6 || $z_bbu > 5)) $data_tidak_wajar = true;
                    $klas_bbu = WHOGrowthStandards::classifyStatus($z_bbu, 'BB/U');
                }
            } catch (Throwable $e) {}

            // 10b. TB/U.
            try {
                $lms = WHOGrowthStandards::getLFA($usia_bulan, $jk);
                if ($lms) {
                    $z_tbu = WHOGrowthStandards::calculateZScore($pb, $lms[0], $lms[1], $lms[2]);
                    if ($z_tbu !== null && ($z_tbu < -6 || $z_tbu > 6)) $data_tidak_wajar = true;
                    $klas_tbu = WHOGrowthStandards::classifyStatus($z_tbu, 'TB/U');
                }
            } catch (Throwable $e) {}

            // 10c. BB/TB.
            try {
                $lms = WHOGrowthStandards::getWFL($pb, $jk);
                if ($lms) {
                    $z_bbtb = WHOGrowthStandards::calculateZScore($bb, $lms[0], $lms[1], $lms[2]);
                    if ($z_bbtb !== null && ($z_bbtb < -5 || $z_bbtb > 5)) $data_tidak_wajar = true;
                    $klas_bbtb = WHOGrowthStandards::classifyStatus($z_bbtb, 'BB/TB');
                } else {
                    $klas_bbtb = ['status' => 'Tinggi di luar tabel WHO', 'warna' => 'gray'];
                }
            } catch (Throwable $e) {}

            // 10d. IMT/U.
            try {
                $bmi = WHOGrowthStandards::calculateBMI($bb, $pb);
                if ($bmi > 0 && $usia_bulan >= 0 && $usia_bulan <= 60) {
                    $lms = WHOGrowthStandards::getBFA($usia_bulan, $jk);
                    if ($lms) {
                        $z_bmi = WHOGrowthStandards::calculateZScore($bmi, $lms[0], $lms[1], $lms[2]);
                        if ($z_bmi !== null && ($z_bmi < -5 || $z_bmi > 5)) $data_tidak_wajar = true;
                        $klas_bmi = WHOGrowthStandards::classifyStatus($z_bmi, 'IMT/U');
                    }
                }
            } catch (Throwable $e) {}
        }
    }
}

// ============================================================
// Helper warna & Z-score
// ============================================================
function get_color($warna): string {
    $map = [
        'red'    => 'text-red-700 bg-red-50 border-red-200',
        'orange' => 'text-orange-700 bg-orange-50 border-orange-200',
        'green'  => 'text-emerald-700 bg-emerald-50 border-emerald-200',
        'yellow' => 'text-amber-700 bg-amber-50 border-amber-200',
        'purple' => 'text-purple-700 bg-purple-50 border-purple-200',
        'gray'   => 'text-ink-700 bg-ink-50 border-ink-200',
    ];
    return $map[$warna] ?? 'text-ink-700 bg-ink-50 border-ink-200';
}

// Helper a11y field-level error.
$border_for = function (string $field) use ($error_field): string {
    return $field === $error_field
        ? 'border-red-300 focus:border-red-500 focus:ring-red-500/10'
        : 'border-ink-200 focus:border-brand-500 focus:ring-brand-500/10';
};

$aria_invalid = function (string $field) use ($error_field): string {
    return $field === $error_field ? 'aria-invalid="true" aria-describedby="kalkulator-error"' : '';
};
?>

<div class="mx-auto max-w-5xl px-4 py-12 sm:px-6 lg:px-8">

    <!-- Hero -->
    <div class="text-center mb-12">
        <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-brand-50 px-3.5 py-1.5 text-xs font-semibold text-brand-700 mb-4">
            <?php echo sok_icon('heartbeat', 'h-4 w-4'); ?>
            Layanan Publik Gratis
        </span>
        <h1 class="text-3xl font-extrabold tracking-tight text-ink-900 sm:text-5xl">
            Kalkulator Status Gizi
        </h1>
        <p class="mt-4 text-lg text-ink-600 max-w-2xl mx-auto">
            Pantau pertumbuhan anak dengan standar <strong class="text-brand-600">WHO Growth (LMS)</strong>.
            Cepat, akurat, dan tanpa menyimpan data pribadi Anda.
        </p>
    </div>

    <!-- Form -->
    <div class="rounded-3xl border border-ink-200 bg-white shadow-lift overflow-hidden mb-8">
        <div class="border-b border-ink-100 bg-ink-50/50 px-6 py-4">
            <h2 class="text-base font-bold text-ink-900 flex items-center gap-2">
                <?php echo sok_icon('calc', 'h-5 w-5 text-brand-500'); ?> Masukkan Data Anak
            </h2>
        </div>
        <div class="p-6 sm:p-8">
            <?php if ($error_msg): ?>
                <div id="kalkulator-error" role="alert" class="mb-6 flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    <?php echo sok_icon('alert', 'h-4 w-4 shrink-0 mt-0.5'); ?>
                    <span><?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="kalkulator.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                <div>
                    <label for="tgl_lahir" class="block text-sm font-medium text-ink-700">
                        Tanggal Lahir <span class="text-brand-500">*</span>
                    </label>
                    <input type="date" id="tgl_lahir" name="tgl_lahir" required
                        value="<?php echo htmlspecialchars($data['tgl_lahir'], ENT_QUOTES, 'UTF-8'); ?>"
                        max="<?php echo date('Y-m-d'); ?>"
                        <?php echo $aria_invalid('tgl_lahir'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_for('tgl_lahir'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4">
                </div>

                <div>
                    <label for="jenis_kelamin" class="block text-sm font-medium text-ink-700">
                        Jenis Kelamin <span class="text-brand-500">*</span>
                    </label>
                    <select id="jenis_kelamin" name="jenis_kelamin" required
                        <?php echo $aria_invalid('jenis_kelamin'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_for('jenis_kelamin'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4">
                        <option value="">— Pilih —</option>
                        <option value="L" <?php echo $data['jenis_kelamin'] === 'L' ? 'selected' : ''; ?>>Laki-laki</option>
                        <option value="P" <?php echo $data['jenis_kelamin'] === 'P' ? 'selected' : ''; ?>>Perempuan</option>
                    </select>
                </div>

                <div>
                    <label for="berat_badan" class="block text-sm font-medium text-ink-700">
                        Berat Badan (kg) <span class="text-brand-500">*</span>
                    </label>
                    <input type="number" id="berat_badan" name="berat_badan" step="0.01" min="0.5" max="35"
                        inputmode="decimal" placeholder="misal 12.5" required
                        value="<?php echo htmlspecialchars($data['berat_badan'], ENT_QUOTES, 'UTF-8'); ?>"
                        <?php echo $aria_invalid('berat_badan'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_for('berat_badan'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4">
                </div>

                <div>
                    <label for="panjang_badan" class="block text-sm font-medium text-ink-700">
                        Tinggi Badan (cm) <span class="text-brand-500">*</span>
                    </label>
                    <input type="number" id="panjang_badan" name="panjang_badan" step="0.01" min="30" max="120"
                        inputmode="decimal" placeholder="misal 85.0" required
                        value="<?php echo htmlspecialchars($data['panjang_badan'], ENT_QUOTES, 'UTF-8'); ?>"
                        <?php echo $aria_invalid('panjang_badan'); ?>
                        class="mt-1.5 block w-full rounded-lg border <?php echo $border_for('panjang_badan'); ?> bg-white px-3.5 py-2.5 text-sm text-ink-900 shadow-soft transition-colors focus:outline-none focus:ring-4">
                </div>

                <div class="sm:col-span-2 lg:col-span-4 flex flex-col sm:flex-row justify-between items-center mt-4 gap-4">
                    <div class="flex items-center gap-2 text-xs text-emerald-700 font-medium">
                        <?php echo sok_icon('lock', 'h-4 w-4'); ?>
                        Data Anda tidak disimpan di server.
                    </div>
                    <div class="flex gap-2 w-full sm:w-auto">
                        <a href="kalkulator.php"
                           class="w-full sm:w-auto text-center rounded-lg border border-ink-200 bg-white px-5 py-2.5 text-sm font-medium text-ink-700 hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-600 focus-visible:ring-offset-2">
                            Reset
                        </a>
                        <button type="submit"
                                class="w-full sm:w-auto rounded-lg bg-brand-500 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-600 shadow-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                            Analisis Sekarang
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Hasil kalkulasi -->
    <?php if ($is_calculated): ?>
        <div class="space-y-6">

            <?php if ($data_tidak_wajar): ?>
                <div class="rounded-xl border-2 border-red-500 bg-red-50 p-4">
                    <div class="flex items-start gap-3">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-red-500 text-white">
                            <?php echo sok_icon('alert', 'h-5 w-5'); ?>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-red-900">Perhatian: Z-Score Ekstrem Terdeteksi</p>
                            <p class="mt-1 text-xs text-red-800">
                                Hasil perhitungan berada di luar batas biologis normal. Harap periksa kembali satuan (cm/m) atau pastikan tidak ada kesalahan ketik pada data BB/TB/Usia.
                            </p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Ringkasan: number_format sudah locale ID (koma desimal). -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="rounded-2xl border border-ink-200 bg-white p-4 text-center shadow-soft">
                    <p class="text-xs font-semibold text-ink-500 uppercase">Usia</p>
                    <p class="mt-1 text-xl font-bold text-ink-900"><?php echo (int) $usia_bulan; ?> bln</p>
                </div>
                <div class="rounded-2xl border border-ink-200 bg-white p-4 text-center shadow-soft">
                    <p class="text-xs font-semibold text-ink-500 uppercase">Berat Badan</p>
                    <p class="mt-1 text-xl font-bold text-ink-900"><?php echo number_format((float) $data['berat_badan'], 1, ',', '.'); ?> kg</p>
                </div>
                <div class="rounded-2xl border border-ink-200 bg-white p-4 text-center shadow-soft">
                    <p class="text-xs font-semibold text-ink-500 uppercase">Tinggi Badan</p>
                    <p class="mt-1 text-xl font-bold text-ink-900"><?php echo number_format((float) $data['panjang_badan'], 1, ',', '.'); ?> cm</p>
                </div>
                <div class="rounded-2xl border border-ink-200 bg-white p-4 text-center shadow-soft">
                    <p class="text-xs font-semibold text-ink-500 uppercase">IMT</p>
                    <p class="mt-1 text-xl font-bold text-ink-900">
                        <?php echo $bmi > 0 ? number_format($bmi, 1, ',', '.') : '—'; ?> <span class="text-xs font-normal text-ink-500">kg/m²</span>
                    </p>
                </div>
            </div>

            <!-- Indikator Z-Score -->
            <div class="rounded-3xl border border-ink-200 bg-white p-6 sm:p-8 shadow-soft">
                <h3 class="text-lg font-bold text-ink-900 mb-6">Hasil Analisis Z-Score</h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <?php
                    $indicators = [
                        ['label' => 'BB/U',  'z' => $z_bbu,  'k' => $klas_bbu],
                        ['label' => 'TB/U',  'z' => $z_tbu,  'k' => $klas_tbu],
                        ['label' => 'BB/TB', 'z' => $z_bbtb, 'k' => $klas_bbtb],
                        ['label' => 'IMT/U', 'z' => $z_bmi,  'k' => $klas_bmi],
                    ];
                    foreach ($indicators as $ind):
                        $border = get_color($ind['k']['warna']);
                    ?>
                        <div class="rounded-xl border p-4 <?php echo $border; ?>">
                            <div class="flex justify-between items-start mb-2">
                                <span class="text-xs font-bold uppercase tracking-wider"><?php echo $ind['label']; ?></span>
                                <?php if ($ind['z'] !== null): ?>
                                    <span class="text-xs font-mono font-bold"><?php echo number_format((float) $ind['z'], 2, ',', '.'); ?></span>
                                <?php endif; ?>
                            </div>
                            <p class="text-sm font-semibold leading-tight">
                                <?php echo htmlspecialchars($ind['k']['status'], ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Disclaimer -->
                <div class="mt-8 rounded-xl bg-ink-50 p-4 text-xs leading-relaxed text-ink-600">
                    <p class="font-semibold text-ink-900">Catatan Penting:</p>
                    <p class="mt-1">Kalkulator ini menggunakan standar WHO Growth dan bersifat informatif. Hasil perhitungan bukanlah diagnosis medis. Untuk keputusan klinis, selalu konsultasikan dengan dokter atau tenaga kesehatan di Posyandu/Puskesmas.</p>
                </div>
            </div>

        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>