<?php
/**
 * index.php — Sok!Anak
 *
 * Landing page publik. Menampilkan hero dengan mockup dashboard, trust
 * bar, pilot strip, 3 pilar sistem, carousel 8 fitur inti aplikasi,
 * grid 6 fitur teknis, alur kerja, section on-premise, tier akses, FAQ,
 * dan CTA.
 *
 * Dependensi:
 *  - includes/svg_icons.php : sok_icon() (77 ikon terpusat).
 *  - includes/header.php / footer.php : layout publik.
 *
 * Catatan CSP:
 *  - Tidak ada inline style maupun inline onclick. Semua behavior via
 *    addEventListener.
 *
 * Catatan a11y:
 *  - Mockup dekoratif di dalam aria-hidden; figcaption di luar wrapper
 *    agar tetap terbaca screen reader.
 *  - Carousel: keyboard (Arrow/Home/End), focus pause autoplay, dan
 *    live region untuk announce slide aktif.
 *
 * Catatan marketing:
 *  - Angka pilot jujur (1 desa, 10 posyandu, 2025), spesifikasi server
 *    realistis, caption "Angka bersifat contoh" untuk mockup.
 */

require_once __DIR__ . '/includes/svg_icons.php';

include 'includes/header.php';

// ============================================================
// Helper mockup UI
// ============================================================

/**
 * Mockup browser chrome (3 dots + URL bar).
 */
if (!function_exists('mock_chrome')) {
    function mock_chrome(string $url = 'sokanak.id/'): string
    {
        return '<div class="flex items-center gap-2 border-b border-ink-200 bg-ink-50 px-2.5 py-1.5">'
            . '<div class="flex gap-1">'
            . '<span class="h-1.5 w-1.5 rounded-full bg-ink-300"></span>'
            . '<span class="h-1.5 w-1.5 rounded-full bg-ink-300"></span>'
            . '<span class="h-1.5 w-1.5 rounded-full bg-ink-300"></span>'
            . '</div>'
            . '<div class="ml-1 flex min-w-0 flex-1 items-center gap-1.5 rounded bg-white px-1.5 py-0.5 text-[8px] text-ink-500 ring-1 ring-ink-200">'
            . '<span class="truncate">' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '</span>'
            . '</div>'
            . '</div>';
    }
}

/**
 * Mockup sidebar app (ikon + label via title attr). Grup: main + secondary.
 */
if (!function_exists('mock_sidebar')) {
    function mock_sidebar(string $active = ''): string
    {
        $main = [
            ['home', 'dashboard', 'Dashboard'],
            ['users', 'anak', 'Data Anak'],
            ['scale', 'pengukuran', 'Pengukuran'],
            ['file-text', 'laporan', 'Laporan'],
        ];
        $secondary = [
            ['settings', 'settings', 'Pengaturan'],
            ['key', 'password', 'Ganti Password'],
            ['help-circle', 'bantuan', 'Bantuan'],
        ];

        $out = '<aside class="flex w-9 shrink-0 flex-col items-center gap-0.5 border-r border-ink-100 bg-ink-50/60 py-1.5" aria-hidden="true">';

        foreach ($main as $item) {
            $is_active = $item[1] === $active;
            $cls = $is_active ? 'bg-brand-50 text-brand-600' : 'text-ink-400';
            $out .= '<div class="flex h-6 w-6 items-center justify-center rounded-md ' . $cls . '" title="' . htmlspecialchars($item[2], ENT_QUOTES, 'UTF-8') . '">'
                . sok_icon($item[0], 'h-3 w-3') . '</div>';
        }

        $out .= '<div class="my-0.5 h-px w-5 bg-ink-200"></div>';

        foreach ($secondary as $item) {
            $is_active = $item[1] === $active;
            $cls = $is_active ? 'bg-brand-50 text-brand-600' : 'text-ink-400';
            $out .= '<div class="flex h-6 w-6 items-center justify-center rounded-md ' . $cls . '" title="' . htmlspecialchars($item[2], ENT_QUOTES, 'UTF-8') . '">'
                . sok_icon($item[0], 'h-3 w-3') . '</div>';
        }

        $out .= '<div class="mt-auto flex h-6 w-6 items-center justify-center rounded-md text-brand-500" title="Keluar">'
            . sok_icon('logout', 'h-3 w-3') . '</div>';

        $out .= '</aside>';
        return $out;
    }
}

/**
 * Mockup topbar dengan breadcrumb opsional.
 */
if (!function_exists('mock_topbar')) {
    function mock_topbar(string $crumb = 'Dashboard'): string
    {
        return '<div class="flex h-7 items-center gap-1.5 border-b border-ink-100 bg-white px-3 text-[9px]">'
            . '<span class="text-ink-500">Dashboard</span>'
            . ($crumb !== '' && $crumb !== 'Dashboard'
                ? '<span class="text-ink-300">/</span><span class="font-medium text-ink-900">' . htmlspecialchars($crumb, ENT_QUOTES, 'UTF-8') . '</span>'
                : '')
            . '</div>';
    }
}

/**
 * Mockup status badge (pill kecil dengan warna per variant).
 */
if (!function_exists('mock_status_badge')) {
    function mock_status_badge(string $label, string $variant = 'green'): string
    {
        $map = [
            'green'  => 'bg-emerald-100 text-emerald-700 ring-emerald-200',
            'amber'  => 'bg-amber-100 text-amber-800 ring-amber-200',
            'orange' => 'bg-orange-100 text-orange-800 ring-orange-200',
            'red'    => 'bg-red-100 text-red-700 ring-red-200',
            'purple' => 'bg-purple-100 text-purple-700 ring-purple-200',
            'ink'    => 'bg-ink-100 text-ink-700 ring-ink-200',
            'brand'  => 'bg-brand-50 text-brand-700 ring-brand-200',
        ];
        $cls = $map[$variant] ?? $map['ink'];
        return '<span class="inline-flex items-center rounded px-1.5 py-0.5 text-[8px] font-medium ring-1 ' . $cls . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span>';
    }
}
?>

<!-- Hero: split copy + mockup dashboard -->
<section class="relative overflow-hidden border-b border-ink-200 bg-white">
    <div class="pointer-events-none absolute inset-x-0 top-0 h-72 bg-gradient-to-b from-ink-50 to-white" aria-hidden="true"></div>
    <div class="hero-pattern pointer-events-none absolute inset-x-0 top-0 h-72 opacity-[0.035]" aria-hidden="true"></div>

    <div class="relative mx-auto max-w-7xl px-4 pt-16 pb-20 sm:px-6 sm:pt-20 sm:pb-24 lg:px-8 lg:pt-24">
        <div class="grid items-center gap-12 lg:grid-cols-[1fr_1.1fr] lg:gap-16">
            <div class="max-w-xl">
                <a href="#on-premise" class="inline-flex items-center gap-2 rounded-full border border-ink-200 bg-white px-3.5 py-1.5 text-xs font-medium text-ink-600 shadow-soft transition-colors hover:border-brand-200 hover:text-brand-700">
                    <span class="inline-flex h-1.5 w-1.5 rounded-full bg-brand-500"></span>
                    IoT + LMS WHO + AI lokal · On-premise
                    <?php echo sok_icon('arrow-right', 'h-3 w-3 text-ink-400'); ?>
                </a>

                <h1 class="mt-6 text-3xl font-extrabold leading-[1.1] tracking-tight text-ink-900 sm:text-5xl lg:text-[3.25rem]">
                    Ukur otomatis.<br>
                    Analisis dengan standar WHO.<br>
                    <span class="text-brand-500">Data tetap di instansi Anda.</span>
                </h1>

                <p class="mt-6 text-base leading-relaxed text-ink-600 sm:text-lg">
                    Timbangan dan pengukur tinggi otomatis. Status gizi dihitung dengan LMS WHO resmi. Rekomendasi dibuat oleh model AI lokal. Data anak tersimpan di server instansi, siap dilaporkan.
                </p>

                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="bantuan.php#akses" class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-500 px-6 py-3.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                        Minta akses kader
                        <?php echo sok_icon('arrow-right', 'h-4 w-4'); ?>
                    </a>
                    <a href="#fitur-app" class="inline-flex items-center justify-center gap-2 rounded-xl border border-ink-200 bg-white px-6 py-3.5 text-sm font-semibold text-ink-800 transition-colors hover:border-brand-200 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                        <?php echo sok_icon('play', 'h-4 w-4 text-ink-500'); ?>
                        Lihat fitur
                    </a>
                </div>

                <p class="mt-6 text-xs text-ink-500">
                    <span class="font-medium text-ink-700">LMS WHO resmi</span>
                    <span class="mx-1.5 text-ink-300">·</span>
                    AI lokal (open-source)
                    <span class="mx-1.5 text-ink-300">·</span>
                    On-premise
                </p>
            </div>

            <div class="relative">
                <div class="absolute -inset-4 rounded-3xl bg-ink-900/5 blur-2xl" aria-hidden="true"></div>
                <figure class="relative overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-lift">
                    <div aria-hidden="true">
                        <?php echo mock_chrome('sokanak.id/dashboard'); ?>
                        <div class="flex min-h-[280px]">
                            <?php echo mock_sidebar('dashboard'); ?>
                            <div class="min-w-0 flex-1">
                                <?php echo mock_topbar('Dashboard'); ?>
                                <div class="p-3">
                                    <div class="mb-2">
                                        <p class="text-[8px] font-semibold uppercase tracking-wider text-ink-500">Dashboard</p>
                                        <p class="truncate text-[11px] font-bold text-ink-900">Posyandu Desa Sukarame</p>
                                    </div>
                                    <div class="grid grid-cols-3 gap-1.5">
                                        <div class="rounded border border-ink-200 bg-white p-1.5">
                                            <p class="text-[7px] font-semibold uppercase tracking-wider text-ink-500">Total Anak</p>
                                            <p class="text-[13px] font-bold text-ink-900">127</p>
                                        </div>
                                        <div class="rounded border border-ink-200 bg-white p-1.5">
                                            <p class="text-[7px] font-semibold uppercase tracking-wider text-ink-500">Bulan Ini</p>
                                            <p class="text-[13px] font-bold text-ink-900">43</p>
                                        </div>
                                        <div class="rounded border border-amber-200 bg-amber-50 p-1.5">
                                            <p class="text-[7px] font-semibold uppercase tracking-wider text-amber-800">Tindak Lanjut</p>
                                            <p class="text-[13px] font-bold text-amber-900">6</p>
                                        </div>
                                    </div>
                                    <div class="mt-1.5 rounded border border-ink-200 bg-white p-1.5">
                                        <div class="flex items-center justify-between">
                                            <p class="text-[7px] font-semibold uppercase tracking-wider text-ink-500">Pengukuran 6 bulan</p>
                                            <span class="text-[6px] text-ink-400">218</span>
                                        </div>
                                        <div class="mt-1 flex h-8 items-end gap-0.5">
                                            <div class="h-[40%] w-full rounded-t bg-brand-200"></div>
                                            <div class="h-[65%] w-full rounded-t bg-brand-300"></div>
                                            <div class="h-[85%] w-full rounded-t bg-brand-500"></div>
                                            <div class="h-[55%] w-full rounded-t bg-brand-400"></div>
                                            <div class="h-[90%] w-full rounded-t bg-brand-500"></div>
                                            <div class="h-[70%] w-full rounded-t bg-brand-400"></div>
                                        </div>
                                    </div>
                                    <div class="mt-1.5 rounded border border-amber-200 bg-amber-50/60 p-1.5">
                                        <p class="text-[7px] font-semibold text-amber-800">Budi S. — Wasting</p>
                                        <p class="text-[6px] text-amber-700">Perlu kunjungan · 2 hari lalu</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Figcaption di luar aria-hidden: tetap terbaca screen reader. -->
                    <figcaption class="border-t border-ink-200 bg-ink-50 px-3 py-1.5 text-[9px] text-ink-500">
                        Ilustrasi dashboard. Angka bersifat contoh.
                    </figcaption>
                </figure>
            </div>
        </div>
    </div>
</section>

<!-- Trust bar: acuan standar + dukungan -->
<section class="border-b border-ink-200 bg-ink-50/60">
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="flex flex-col items-center gap-6 sm:flex-row sm:justify-between">
            <div class="flex flex-wrap items-center justify-center gap-x-6 gap-y-3 sm:justify-start">
                <span class="text-xs font-semibold uppercase tracking-wider text-ink-500">Mengacu pada</span>
                <span class="hidden h-4 w-px bg-ink-300 sm:block" aria-hidden="true"></span>
                <span class="text-sm font-semibold text-ink-700">WHO Child Growth Standards (LMS)</span>
                <span class="hidden h-4 w-px bg-ink-300 sm:block" aria-hidden="true"></span>
                <span class="text-sm font-semibold text-ink-700">Permenkes Antropometri</span>
            </div>
            <div class="flex flex-wrap items-center justify-center gap-2 sm:justify-end">
                <span class="text-xs font-semibold uppercase tracking-wider text-ink-500">Didukung</span>
                <span class="inline-flex h-7 items-center rounded-md border border-ink-200 bg-white px-2.5 text-xs font-bold uppercase tracking-wider text-ink-500">Innovillage</span>
                <span class="inline-flex h-7 items-center rounded-md border border-ink-200 bg-white px-2.5 text-xs font-bold uppercase tracking-wider text-ink-500">Telkom University</span>
            </div>
        </div>
    </div>
</section>

<!-- Pilot strip: wilayah pilot + 3 angka jujur -->
<section class="border-b border-ink-200 bg-white py-10 sm:py-12">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="overflow-hidden rounded-2xl border border-ink-200 bg-ink-50/60">
            <div class="grid gap-6 p-6 sm:p-8 md:grid-cols-[1.4fr_1fr] md:items-center md:gap-10">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-brand-600">Pilot</p>
                    <h2 class="mt-2 text-lg font-bold tracking-tight text-ink-900 sm:text-xl">Desa Sukarame, Kecamatan Pacet</h2>
                    <p class="mt-2 text-sm leading-relaxed text-ink-600">Fokus: alur pengukuran otomatis, kalkulasi LMS WHO, dan laporan bulanan.</p>
                    <a href="about.php" class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-600 hover:text-brand-700">
                        Selengkapnya tentang proyek
                        <?php echo sok_icon('arrow-right', 'h-3.5 w-3.5'); ?>
                    </a>
                </div>
                <div class="grid grid-cols-3 gap-4 border-t border-ink-200 pt-6 md:border-l md:border-t-0 md:pl-8 md:pt-0">
                    <div><p class="text-2xl font-bold text-ink-900 sm:text-3xl">1</p><p class="mt-1 text-xs text-ink-500">Desa pilot</p></div>
                    <div><p class="text-2xl font-bold text-ink-900 sm:text-3xl">10</p><p class="mt-1 text-xs text-ink-500">Posyandu aktif</p></div>
                    <div><p class="text-2xl font-bold text-ink-900 sm:text-3xl"><time datetime="2025">2025</time></p><p class="mt-1 text-xs text-ink-500">Sejak</p></div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Sistem — 3 pilar: ukur, analisis, laporkan -->
<section id="sistem" class="scroll-mt-20 bg-white py-20 sm:py-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand-600">Sistem</p>
            <h2 class="mt-3 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">Perangkat, LMS WHO, dan AI lokal dalam satu alur</h2>
            <p class="mt-4 text-base leading-relaxed text-ink-600">Setiap pengukuran mengalir ke sistem, dihitung dengan standar resmi, dan disertai rekomendasi.</p>
        </div>
        <div class="mt-14 grid gap-6 lg:grid-cols-3">
            <div class="relative overflow-hidden rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-50 text-brand-600 ring-1 ring-brand-100"><?php echo sok_icon('scale', 'h-5 w-5'); ?></div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Ukur otomatis</h3>
                <p class="mt-2 text-sm leading-relaxed text-ink-600">Timbangan dan pengukur tinggi membaca berat dan tinggi badan, lalu mengirim hasil ke sistem di server instansi.</p>
            </div>
            <div class="relative rounded-2xl border-2 border-brand-500 bg-white p-6 shadow-lift">
                <span class="absolute -top-3 left-6 inline-flex items-center gap-1 rounded-full bg-brand-500 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-white">Fitur utama</span>
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-50 text-brand-600 ring-1 ring-brand-100"><?php echo sok_icon('brain', 'h-5 w-5'); ?></div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Analisis dengan standar WHO</h3>
                <p class="mt-2 text-sm leading-relaxed text-ink-600">Status gizi dihitung dengan LMS WHO resmi. Model AI lokal menyusun rekomendasi tindak lanjut tanpa mengirim data ke pihak ketiga.</p>
            </div>
            <div class="relative overflow-hidden rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-50 text-brand-600 ring-1 ring-brand-100"><?php echo sok_icon('file-text', 'h-5 w-5'); ?></div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Laporkan</h3>
                <p class="mt-2 text-sm leading-relaxed text-ink-600">Data tersaji dalam dashboard, siap diunduh sebagai laporan bulanan PDF untuk puskesmas atau dinas.</p>
            </div>
        </div>
    </div>
</section>

<!-- Carousel 8 fitur inti aplikasi -->
<section id="fitur-app" class="scroll-mt-20 border-t border-ink-200 bg-ink-50/60 py-20 sm:py-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand-600">Fitur Inti Aplikasi</p>
            <h2 class="mt-3 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">Semua yang kader butuhkan, dalam satu aplikasi</h2>
            <p class="mt-4 text-base leading-relaxed text-ink-600">Dari pengukuran otomatis hingga laporan bulanan. Geser untuk melihat setiap layar.</p>
        </div>

        <div class="relative mt-14" id="featureCarousel" role="region" aria-roledescription="carousel" aria-label="Fitur inti aplikasi Sok!Anak">
            <div class="overflow-hidden rounded-2xl">
                <div id="featureTrack" tabindex="0" class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [-ms-overflow-style:none] [&::-webkit-scrollbar]:hidden">

                    <!-- Slide 1: Dashboard -->
                    <article class="w-full shrink-0 snap-center px-1" role="group" aria-roledescription="slide" aria-label="1 dari 8: Dashboard">
                        <div class="overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-lift">
                            <div class="border-b border-ink-200 bg-ink-50 px-5 py-3 sm:px-6">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-xs font-bold text-white">1</span>
                                    <div>
                                        <p class="text-sm font-semibold text-ink-900">Dashboard Posyandu</p>
                                        <p class="mt-0.5 text-xs text-ink-500">Statistik wilayah, anak perlu tindak lanjut, aktivitas terbaru, dan chart distribusi.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-white">
                                <?php echo mock_chrome('sokanak.id/dashboard'); ?>
                                <div class="flex min-h-[360px]">
                                    <?php echo mock_sidebar('dashboard'); ?>
                                    <div class="min-w-0 flex-1">
                                        <?php echo mock_topbar('Dashboard'); ?>
                                        <div class="p-3">
                                            <div class="mb-2">
                                                <p class="text-[8px] font-semibold uppercase tracking-wider text-ink-500">Dashboard</p>
                                                <p class="truncate text-[11px] font-bold text-ink-900">Posyandu Desa Sukarame</p>
                                                <p class="text-[7px] text-ink-500">Sabtu, 15 November 2026</p>
                                            </div>
                                            <div class="grid grid-cols-4 gap-1.5">
                                                <div class="rounded border border-ink-200 bg-white p-1.5">
                                                    <p class="text-[7px] font-semibold uppercase tracking-wider text-ink-500">Total Anak</p>
                                                    <p class="text-[13px] font-bold text-ink-900">127</p>
                                                    <div class="mt-1 flex h-1 overflow-hidden rounded bg-ink-100">
                                                        <div class="w-[50%] bg-blue-500"></div>
                                                        <div class="w-[50%] bg-pink-500"></div>
                                                    </div>
                                                    <div class="mt-0.5 flex justify-between text-[6px] text-ink-500"><span>64 L</span><span>63 P</span></div>
                                                </div>
                                                <div class="rounded border border-ink-200 bg-white p-1.5">
                                                    <p class="text-[7px] font-semibold uppercase tracking-wider text-ink-500">Bulan Ini</p>
                                                    <p class="text-[13px] font-bold text-ink-900">43</p>
                                                    <p class="text-[6px] text-ink-500">Hari ini: 5</p>
                                                </div>
                                                <div class="rounded border border-amber-200 bg-amber-50 p-1.5">
                                                    <p class="text-[7px] font-semibold uppercase tracking-wider text-amber-800">Tindak Lanjut</p>
                                                    <p class="text-[13px] font-bold text-amber-900">6</p>
                                                    <p class="text-[6px] text-amber-700">dari 118 anak</p>
                                                </div>
                                                <div class="rounded border border-emerald-200 bg-emerald-50 p-1.5">
                                                    <p class="text-[7px] font-semibold uppercase tracking-wider text-emerald-800">Gizi Baik</p>
                                                    <p class="text-[13px] font-bold text-emerald-900">112</p>
                                                    <p class="text-[6px] text-emerald-700">dari 118 anak</p>
                                                </div>
                                            </div>
                                            <div class="mt-2 grid grid-cols-2 gap-1.5">
                                                <div class="rounded border border-ink-200 bg-white p-1.5">
                                                    <div class="flex items-center justify-between">
                                                        <p class="text-[7px] font-semibold uppercase tracking-wider text-ink-500">Pengukuran 6 bulan</p>
                                                        <span class="text-[6px] text-ink-400">218</span>
                                                    </div>
                                                    <div class="mt-1 flex h-10 items-end gap-0.5">
                                                        <div class="h-[40%] w-full rounded-t bg-brand-200"></div>
                                                        <div class="h-[65%] w-full rounded-t bg-brand-300"></div>
                                                        <div class="h-[85%] w-full rounded-t bg-brand-500"></div>
                                                        <div class="h-[55%] w-full rounded-t bg-brand-400"></div>
                                                        <div class="h-[90%] w-full rounded-t bg-brand-500"></div>
                                                        <div class="h-[70%] w-full rounded-t bg-brand-400"></div>
                                                    </div>
                                                </div>
                                                <div class="rounded border border-ink-200 bg-white p-1.5">
                                                    <p class="text-[7px] font-semibold uppercase tracking-wider text-ink-500">Distribusi Desa</p>
                                                    <div class="mt-1 flex items-center justify-center">
                                                        <!-- Doughnut SVG: 2-unit gap antar segmen (mirip Chart.js borderWidth). -->
                                                        <svg class="h-12 w-12" viewBox="0 0 36 36" aria-hidden="true">
                                                            <circle cx="18" cy="18" r="14" fill="none" stroke="#e2e8f0" stroke-width="4"/>
                                                            <circle cx="18" cy="18" r="14" fill="none" stroke="#e2001a" stroke-width="4" stroke-dasharray="20 68" transform="rotate(-90 18 18)"/>
                                                            <circle cx="18" cy="18" r="14" fill="none" stroke="#475569" stroke-width="4" stroke-dasharray="20 68" stroke-dashoffset="-22" transform="rotate(-90 18 18)"/>
                                                            <circle cx="18" cy="18" r="14" fill="none" stroke="#94a3b8" stroke-width="4" stroke-dasharray="20 68" stroke-dashoffset="-44" transform="rotate(-90 18 18)"/>
                                                            <circle cx="18" cy="18" r="14" fill="none" stroke="#cbd5e1" stroke-width="4" stroke-dasharray="20 68" stroke-dashoffset="-66" transform="rotate(-90 18 18)"/>
                                                        </svg>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="mt-2 rounded border border-amber-200 bg-white p-1.5">
                                                <div class="mb-1 flex items-center justify-between">
                                                    <p class="text-[7px] font-semibold text-ink-900">Anak Perlu Tindak Lanjut</p>
                                                    <span class="text-[6px] text-brand-600">Lihat →</span>
                                                </div>
                                                <div class="space-y-0.5">
                                                    <div class="flex items-center justify-between text-[7px]">
                                                        <span class="font-medium text-ink-900">Budi S. · 18 bln</span>
                                                        <?php echo mock_status_badge('Wasting', 'red'); ?>
                                                    </div>
                                                    <div class="flex items-center justify-between text-[7px]">
                                                        <span class="font-medium text-ink-900">Dewi R. · 24 bln</span>
                                                        <?php echo mock_status_badge('Stunting', 'orange'); ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                    <!-- Slide 2: Data Anak -->
                    <article class="w-full shrink-0 snap-center px-1" role="group" aria-roledescription="slide" aria-label="2 dari 8: Data Anak">
                        <div class="overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-lift">
                            <div class="border-b border-ink-200 bg-ink-50 px-5 py-3 sm:px-6">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-xs font-bold text-white">2</span>
                                    <div>
                                        <p class="text-sm font-semibold text-ink-900">Data Anak Posyandu</p>
                                        <p class="mt-0.5 text-xs text-ink-500">Cari cepat, filter wilayah, kelola profil, dan akses semua aksi per anak.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-white">
                                <?php echo mock_chrome('sokanak.id/anak'); ?>
                                <div class="flex min-h-[360px]">
                                    <?php echo mock_sidebar('anak'); ?>
                                    <div class="min-w-0 flex-1">
                                        <?php echo mock_topbar('Data Anak'); ?>
                                        <div class="p-3">
                                            <div class="mb-2 flex items-center justify-between">
                                                <div>
                                                    <p class="text-[11px] font-bold text-ink-900">Data Anak Posyandu</p>
                                                    <p class="text-[7px] text-ink-500">Wilayah: <span class="font-semibold text-brand-600">Sukarame</span></p>
                                                </div>
                                                <span class="inline-flex items-center gap-1 rounded bg-brand-500 px-1.5 py-0.5 text-[7px] font-semibold text-white"><?php echo sok_icon('plus', 'h-2 w-2'); ?> Tambah</span>
                                            </div>
                                            <div class="grid grid-cols-3 gap-1.5">
                                                <div class="rounded border border-ink-200 bg-white p-1.5">
                                                    <p class="text-[7px] font-semibold uppercase text-ink-500">Total</p>
                                                    <p class="text-[12px] font-bold text-ink-900">127</p>
                                                </div>
                                                <div class="rounded border border-ink-200 bg-white p-1.5">
                                                    <p class="text-[7px] font-semibold uppercase text-ink-500">Laki-laki</p>
                                                    <p class="text-[12px] font-bold text-ink-900">64</p>
                                                </div>
                                                <div class="rounded border border-ink-200 bg-white p-1.5">
                                                    <p class="text-[7px] font-semibold uppercase text-ink-500">Perempuan</p>
                                                    <p class="text-[12px] font-bold text-ink-900">63</p>
                                                </div>
                                            </div>
                                            <div class="mt-1.5 rounded border border-ink-200 bg-white p-1.5">
                                                <div class="flex items-center gap-1">
                                                    <div class="flex flex-1 items-center gap-1 rounded border border-ink-200 bg-ink-50 px-1.5 py-0.5 text-[7px] text-ink-400"><?php echo sok_icon('search', 'h-2 w-2'); ?> Cari nama...</div>
                                                    <div class="rounded border border-ink-200 bg-white px-1.5 py-0.5 text-[7px] text-ink-600">RW</div>
                                                    <div class="rounded border border-ink-200 bg-white px-1.5 py-0.5 text-[7px] text-ink-600">Gender</div>
                                                    <div class="rounded bg-brand-500 px-1.5 py-0.5 text-[7px] font-semibold text-white">Filter</div>
                                                </div>
                                            </div>
                                            <div class="mt-1.5 grid grid-cols-2 gap-1.5">
                                                <div class="rounded border border-ink-200 bg-white p-1.5">
                                                    <div class="flex items-start gap-1.5">
                                                        <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded bg-brand-50 text-brand-500"><?php echo sok_icon('child', 'h-3 w-3'); ?></div>
                                                        <div class="min-w-0">
                                                            <p class="truncate text-[9px] font-bold text-ink-900">Aisyah P.</p>
                                                            <div class="mt-0.5 flex gap-0.5">
                                                                <span class="rounded bg-ink-100 px-1 text-[6px] text-ink-700">P</span>
                                                                <span class="rounded bg-ink-100 px-1 text-[6px] text-ink-700">24 bln</span>
                                                                <span class="rounded bg-ink-100 px-1 text-[6px] text-ink-700">RW 001</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="mt-1 grid grid-cols-2 gap-1">
                                                        <div class="rounded bg-ink-50 p-1"><p class="text-[6px] text-ink-500">BB</p><p class="text-[8px] font-bold text-ink-900">11,2 kg</p></div>
                                                        <div class="rounded bg-ink-50 p-1"><p class="text-[6px] text-ink-500">TB</p><p class="text-[8px] font-bold text-ink-900">84,5 cm</p></div>
                                                    </div>
                                                    <div class="mt-1 flex items-center justify-between border-t border-ink-100 pt-1">
                                                        <div class="flex gap-0.5">
                                                            <span class="rounded bg-emerald-50 p-0.5 text-emerald-600"><?php echo sok_icon('plus', 'h-2 w-2'); ?></span>
                                                            <span class="rounded bg-brand-50 p-0.5 text-brand-500"><?php echo sok_icon('chart', 'h-2 w-2'); ?></span>
                                                            <span class="rounded bg-ink-100 p-0.5 text-ink-500"><?php echo sok_icon('eye', 'h-2 w-2'); ?></span>
                                                        </div>
                                                        <span class="rounded bg-red-50 p-0.5 text-red-500"><?php echo sok_icon('trash', 'h-2 w-2'); ?></span>
                                                    </div>
                                                </div>
                                                <div class="rounded border border-ink-200 bg-white p-1.5">
                                                    <div class="flex items-start gap-1.5">
                                                        <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded bg-brand-50 text-brand-500"><?php echo sok_icon('child', 'h-3 w-3'); ?></div>
                                                        <div class="min-w-0">
                                                            <p class="truncate text-[9px] font-bold text-ink-900">Budi S.</p>
                                                            <div class="mt-0.5 flex gap-0.5">
                                                                <span class="rounded bg-ink-100 px-1 text-[6px] text-ink-700">L</span>
                                                                <span class="rounded bg-ink-100 px-1 text-[6px] text-ink-700">18 bln</span>
                                                                <span class="rounded bg-ink-100 px-1 text-[6px] text-ink-700">RW 002</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="mt-1 grid grid-cols-2 gap-1">
                                                        <div class="rounded bg-ink-50 p-1"><p class="text-[6px] text-ink-500">BB</p><p class="text-[8px] font-bold text-ink-900">8,4 kg</p></div>
                                                        <div class="rounded bg-ink-50 p-1"><p class="text-[6px] text-ink-500">TB</p><p class="text-[8px] font-bold text-ink-900">76,2 cm</p></div>
                                                    </div>
                                                    <div class="mt-1 flex items-center justify-between border-t border-ink-100 pt-1">
                                                        <div class="flex gap-0.5">
                                                            <span class="rounded bg-emerald-50 p-0.5 text-emerald-600"><?php echo sok_icon('plus', 'h-2 w-2'); ?></span>
                                                            <span class="rounded bg-brand-50 p-0.5 text-brand-500"><?php echo sok_icon('chart', 'h-2 w-2'); ?></span>
                                                            <span class="rounded bg-ink-100 p-0.5 text-ink-500"><?php echo sok_icon('eye', 'h-2 w-2'); ?></span>
                                                        </div>
                                                        <span class="rounded bg-red-50 p-0.5 text-red-500"><?php echo sok_icon('trash', 'h-2 w-2'); ?></span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                    <!-- Slide 3: Input Pengukuran + IoT Sync -->
                    <article class="w-full shrink-0 snap-center px-1" role="group" aria-roledescription="slide" aria-label="3 dari 8: Input Pengukuran dan IoT">
                        <div class="overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-lift">
                            <div class="border-b border-ink-200 bg-ink-50 px-5 py-3 sm:px-6">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-xs font-bold text-white">3</span>
                                    <div>
                                        <p class="text-sm font-semibold text-ink-900">Input Pengukuran + IoT Sync</p>
                                        <p class="mt-0.5 text-xs text-ink-500">Timbangan & pengukur tinggi otomatis — tekan <span class="font-semibold text-brand-600">Sinkron</span> untuk baca sensor via MQTT.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-white">
                                <?php echo mock_chrome('sokanak.id/input-pengukuran'); ?>
                                <div class="flex min-h-[360px]">
                                    <?php echo mock_sidebar('pengukuran'); ?>
                                    <div class="min-w-0 flex-1">
                                        <?php echo mock_topbar('Pengukuran'); ?>
                                        <div class="p-3">
                                            <p class="mb-1 text-[10px] font-bold text-ink-900">Input Pengukuran Anak</p>
                                            <div class="grid grid-cols-3 gap-1.5">
                                                <div class="col-span-2 space-y-1.5">
                                                    <div class="rounded border border-ink-200 bg-white p-1.5">
                                                        <p class="text-[7px] font-semibold text-ink-700">Identitas Pengukuran</p>
                                                        <div class="mt-1 space-y-1">
                                                            <div class="flex items-center justify-between rounded border border-ink-200 bg-white px-1.5 py-0.5 text-[7px]">
                                                                <span class="text-ink-900">Aisyah P. (P, 24 bln)</span>
                                                                <span class="text-ink-400"><?php echo sok_icon('chevron-down', 'h-2 w-2'); ?></span>
                                                            </div>
                                                            <div class="rounded border border-ink-200 bg-white px-1.5 py-0.5 text-[7px] text-ink-900">15/11/2026</div>
                                                        </div>
                                                    </div>
                                                    <div class="rounded border border-ink-200 bg-white p-1.5">
                                                        <p class="text-[7px] font-semibold text-ink-700">Hasil Pengukuran</p>
                                                        <div class="mt-1 grid grid-cols-2 gap-1">
                                                            <div>
                                                                <p class="text-[6px] text-ink-500">Berat Badan</p>
                                                                <div class="mt-0.5 flex">
                                                                    <div class="flex-1 rounded-l border border-ink-200 bg-white px-1 py-0.5 text-[8px] font-medium text-ink-900">11,20</div>
                                                                    <div class="inline-flex items-center gap-0.5 rounded-r bg-brand-500 px-1 py-0.5 text-[6px] font-semibold text-white"><?php echo sok_icon('sync', 'h-2 w-2'); ?> Sinkron</div>
                                                                </div>
                                                                <p class="mt-0.5 text-[6px] text-emerald-700">✓ Berhasil: 11,2 kg (14:32)</p>
                                                            </div>
                                                            <div>
                                                                <p class="text-[6px] text-ink-500">Panjang Badan</p>
                                                                <div class="mt-0.5 flex">
                                                                    <div class="flex-1 rounded-l border border-ink-200 bg-white px-1 py-0.5 text-[8px] font-medium text-ink-900">84,50</div>
                                                                    <div class="inline-flex items-center gap-0.5 rounded-r bg-brand-500 px-1 py-0.5 text-[6px] font-semibold text-white"><?php echo sok_icon('sync', 'h-2 w-2'); ?> Sinkron</div>
                                                                </div>
                                                                <p class="mt-0.5 text-[6px] text-emerald-700">✓ Berhasil: 84,5 cm (14:32)</p>
                                                            </div>
                                                            <div>
                                                                <p class="text-[6px] text-ink-500">Lingkar Kepala</p>
                                                                <div class="mt-0.5 rounded border border-ink-200 bg-white px-1 py-0.5 text-[8px] font-medium text-ink-900">48,20</div>
                                                            </div>
                                                            <div>
                                                                <p class="text-[6px] text-ink-500">Lingkar Lengan</p>
                                                                <div class="mt-0.5 rounded border border-ink-200 bg-white px-1 py-0.5 text-[8px] font-medium text-ink-900">14,50</div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="rounded border border-ink-200 bg-white p-1.5">
                                                        <p class="text-[7px] font-semibold text-ink-700">Foto Pengukuran <span class="text-[6px] font-normal text-ink-500">(opsional)</span></p>
                                                        <div class="mt-1 flex gap-0.5 rounded bg-ink-100 p-0.5 text-[6px]">
                                                            <div class="flex-1 rounded bg-white py-0.5 text-center font-medium text-ink-900"><?php echo sok_icon('upload', 'inline h-2 w-2'); ?> Unggah</div>
                                                            <div class="flex-1 rounded py-0.5 text-center text-ink-600"><?php echo sok_icon('camera', 'inline h-2 w-2'); ?> Kamera</div>
                                                        </div>
                                                        <div class="mt-1 rounded border border-dashed border-ink-200 bg-ink-50 p-1 text-center text-[6px] text-ink-500"><?php echo sok_icon('image', 'mx-auto h-3 w-3 text-ink-300'); ?>Belum ada foto</div>
                                                    </div>
                                                    <div class="rounded border border-ink-200 bg-white p-1.5">
                                                        <p class="text-[7px] font-semibold text-ink-700">Catatan <span class="text-[6px] font-normal text-ink-500">(opsional)</span></p>
                                                        <div class="mt-1 rounded border border-ink-200 bg-ink-50 p-1 text-[6px] text-ink-400">Tambahkan catatan khusus...</div>
                                                    </div>
                                                </div>
                                                <div class="space-y-1.5">
                                                    <div class="rounded border border-brand-200 bg-brand-50 p-1.5">
                                                        <p class="text-[7px] font-semibold text-brand-900"><?php echo sok_icon('child', 'inline h-2 w-2'); ?> Info Anak</p>
                                                        <p class="mt-0.5 text-[7px] text-brand-800">Aisyah P.</p>
                                                        <p class="text-[6px] text-brand-700">Perempuan · 24 bulan</p>
                                                    </div>
                                                    <div class="rounded border border-ink-200 bg-white p-1.5">
                                                        <div class="rounded bg-brand-500 py-1 text-center text-[7px] font-semibold text-white"><?php echo sok_icon('save', 'inline h-2 w-2'); ?> Simpan</div>
                                                        <div class="mt-0.5 rounded border border-ink-200 py-0.5 text-center text-[7px] text-ink-700">Batal</div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="mt-1.5 rounded border border-ink-200 bg-white p-1.5">
                                                <p class="text-[6px] font-semibold uppercase text-ink-400">IoT sensor · MQTT realtime</p>
                                                <div class="mt-0.5 flex items-center gap-1 text-[6px] text-ink-500">
                                                    <span class="inline-block h-1 w-1 rounded-full bg-emerald-500"></span>
                                                    Terhubung ke broker iot/sensor_tinggi dan iot/sensor_berat
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                    <!-- Slide 4: Modal AI Status Gizi -->
                    <article class="w-full shrink-0 snap-center px-1" role="group" aria-roledescription="slide" aria-label="4 dari 8: AI Status Gizi">
                        <div class="overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-lift">
                            <div class="border-b border-ink-200 bg-ink-50 px-5 py-3 sm:px-6">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-xs font-bold text-white">4</span>
                                    <div>
                                        <p class="text-sm font-semibold text-ink-900">AI Status Gizi (Modal)</p>
                                        <p class="mt-0.5 text-xs text-ink-500">4 Z-score WHO (BB/U, TB/U, BB/TB, IMT/U) + diagnosis komposit + rekomendasi tindak lanjut.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-white">
                                <?php echo mock_chrome('sokanak.id/riwayat-pengukuran?anak_id=1'); ?>
                                <div class="flex min-h-[400px]">
                                    <?php echo mock_sidebar('pengukuran'); ?>
                                    <div class="relative min-w-0 flex-1">
                                        <?php echo mock_topbar('Data Anak'); ?>
                                        <div class="p-3 opacity-30">
                                            <div class="rounded border border-ink-200 bg-white p-1.5"><p class="text-[8px] font-bold text-ink-900">Aisyah P.</p></div>
                                            <div class="mt-1.5 grid grid-cols-4 gap-1">
                                                <div class="rounded border border-ink-200 p-1"><p class="text-[6px] text-ink-500">BB</p><p class="text-[8px] font-bold">11,2</p></div>
                                                <div class="rounded border border-ink-200 p-1"><p class="text-[6px] text-ink-500">PB</p><p class="text-[8px] font-bold">84,5</p></div>
                                                <div class="rounded border border-ink-200 p-1"><p class="text-[6px] text-ink-500">LK</p><p class="text-[8px] font-bold">48,2</p></div>
                                                <div class="rounded border border-ink-200 p-1"><p class="text-[6px] text-ink-500">LL</p><p class="text-[8px] font-bold">14,5</p></div>
                                            </div>
                                        </div>
                                        <div class="absolute inset-0 flex items-start justify-center overflow-y-auto bg-ink-900/60 p-2">
                                            <div class="w-full max-w-[95%] rounded border border-ink-200 bg-white shadow-2xl">
                                                <div class="flex items-center justify-between border-b border-ink-200 bg-ink-50 px-2 py-1.5">
                                                    <div>
                                                        <p class="text-[9px] font-bold text-ink-900">Analisis Status Gizi</p>
                                                        <p class="text-[6px] text-ink-500">Standar WHO Growth · usia 0–60 bulan</p>
                                                    </div>
                                                    <span class="text-ink-400"><?php echo sok_icon('x', 'h-2.5 w-2.5'); ?></span>
                                                </div>
                                                <div class="max-h-[280px] overflow-y-auto p-2">
                                                    <div class="flex items-center gap-1 rounded border border-ink-200 bg-ink-50 p-1.5">
                                                        <div class="flex h-5 w-5 items-center justify-center rounded-full bg-brand-50 text-brand-500"><?php echo sok_icon('child', 'h-3 w-3'); ?></div>
                                                        <div class="min-w-0">
                                                            <p class="text-[7px] font-semibold text-ink-900">Aisyah P.</p>
                                                            <p class="text-[6px] text-ink-500">Perempuan · 24 bulan</p>
                                                        </div>
                                                    </div>
                                                    <div class="mt-1 grid grid-cols-4 gap-1">
                                                        <div class="rounded border border-ink-200 p-1"><p class="text-[6px] text-ink-500">BB</p><p class="text-[8px] font-bold">11,2</p></div>
                                                        <div class="rounded border border-ink-200 p-1"><p class="text-[6px] text-ink-500">PB</p><p class="text-[8px] font-bold">84,5</p></div>
                                                        <div class="rounded border border-ink-200 p-1"><p class="text-[6px] text-ink-500">IMT</p><p class="text-[8px] font-bold">15,7</p></div>
                                                        <div class="rounded border border-ink-200 p-1"><p class="text-[6px] text-ink-500">Usia</p><p class="text-[8px] font-bold">24</p></div>
                                                    </div>
                                                    <p class="mt-1.5 text-[7px] font-semibold text-ink-900">Hasil Analisis Z-Score</p>
                                                    <div class="mt-1 grid grid-cols-4 gap-1">
                                                        <div class="rounded border border-emerald-200 bg-emerald-50 p-1">
                                                            <div class="flex justify-between text-[6px] font-bold text-emerald-800"><span>BB/U</span><?php echo sok_icon('check-circle', 'h-2 w-2'); ?></div>
                                                            <p class="mt-0.5 text-[6px] font-semibold text-emerald-900">Normal</p>
                                                            <p class="text-[6px] text-emerald-700">Z: -0,45</p>
                                                        </div>
                                                        <div class="rounded border border-orange-200 bg-orange-50 p-1">
                                                            <div class="flex justify-between text-[6px] font-bold text-orange-800"><span>TB/U</span><?php echo sok_icon('alert', 'h-2 w-2'); ?></div>
                                                            <p class="mt-0.5 text-[6px] font-semibold text-orange-900">Stunting</p>
                                                            <p class="text-[6px] text-orange-700">Z: -2,14</p>
                                                        </div>
                                                        <div class="rounded border border-emerald-200 bg-emerald-50 p-1">
                                                            <div class="flex justify-between text-[6px] font-bold text-emerald-800"><span>BB/TB</span><?php echo sok_icon('check-circle', 'h-2 w-2'); ?></div>
                                                            <p class="mt-0.5 text-[6px] font-semibold text-emerald-900">Normal</p>
                                                            <p class="text-[6px] text-emerald-700">Z: 0,21</p>
                                                        </div>
                                                        <div class="rounded border border-emerald-200 bg-emerald-50 p-1">
                                                            <div class="flex justify-between text-[6px] font-bold text-emerald-800"><span>IMT/U</span><?php echo sok_icon('check-circle', 'h-2 w-2'); ?></div>
                                                            <p class="mt-0.5 text-[6px] font-semibold text-emerald-900">Normal</p>
                                                            <p class="text-[6px] text-emerald-700">Z: -0,12</p>
                                                        </div>
                                                    </div>
                                                    <div class="mt-1.5 rounded border-2 border-orange-500 bg-orange-50 p-1.5">
                                                        <p class="text-[8px] font-bold text-orange-900">Diagnosis Utama: Masalah gizi (Stunting)</p>
                                                        <p class="mt-0.5 text-[6px] text-orange-800">Perlu intervensi gizi dan konseling dengan tenaga kesehatan.</p>
                                                    </div>
                                                    <div class="mt-1 rounded border border-ink-200 bg-white p-1.5">
                                                        <p class="text-[7px] font-semibold text-ink-900">Rekomendasi Tindak Lanjut</p>
                                                        <div class="mt-0.5 rounded border-l-2 border-orange-500 bg-orange-50 p-1">
                                                            <p class="text-[6px] font-semibold text-orange-800">Intervensi gizi</p>
                                                            <p class="text-[6px] text-orange-700">Konseling gizi dan follow-up rutin dengan tenaga kesehatan.</p>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="flex items-center justify-between border-t border-ink-200 bg-ink-50 px-2 py-1.5">
                                                    <p class="text-[6px] text-ink-500">WHO Growth Standards</p>
                                                    <div class="flex gap-1">
                                                        <span class="rounded border border-ink-200 bg-white px-1.5 py-0.5 text-[6px] text-ink-700"><?php echo sok_icon('print', 'inline h-2 w-2'); ?> Cetak</span>
                                                        <span class="rounded bg-brand-500 px-1.5 py-0.5 text-[6px] font-semibold text-white">Salin untuk AI</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                    <!-- Slide 5: Riwayat + Chart -->
                    <article class="w-full shrink-0 snap-center px-1" role="group" aria-roledescription="slide" aria-label="5 dari 8: Riwayat dan Chart">
                        <div class="overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-lift">
                            <div class="border-b border-ink-200 bg-ink-50 px-5 py-3 sm:px-6">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-xs font-bold text-white">5</span>
                                    <div>
                                        <p class="text-sm font-semibold text-ink-900">Riwayat Pengukuran &amp; Chart</p>
                                        <p class="mt-0.5 text-xs text-ink-500">Tren pertumbuhan BB &amp; PB dual-axis, timeline 5 terakhir, detail pengukuran.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-white">
                                <?php echo mock_chrome('sokanak.id/riwayat-pengukuran?anak_id=1'); ?>
                                <div class="flex min-h-[360px]">
                                    <?php echo mock_sidebar('pengukuran'); ?>
                                    <div class="min-w-0 flex-1">
                                        <?php echo mock_topbar('Data Anak'); ?>
                                        <div class="p-3">
                                            <div class="mb-1.5 flex items-center justify-between">
                                                <div class="flex items-center gap-1.5">
                                                    <div class="flex h-8 w-8 items-center justify-center rounded bg-brand-50 text-brand-500"><?php echo sok_icon('child', 'h-4 w-4'); ?></div>
                                                    <div>
                                                        <p class="text-[10px] font-bold text-ink-900">Aisyah P.</p>
                                                        <div class="mt-0.5 flex gap-0.5 text-[6px]">
                                                            <span class="rounded bg-ink-100 px-1 text-ink-700">Perempuan</span>
                                                            <span class="rounded bg-ink-100 px-1 text-ink-700">24 bln</span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="text-right">
                                                    <p class="text-[6px] uppercase text-ink-500">Total</p>
                                                    <p class="text-[10px] font-bold text-brand-600">8<span class="text-[6px] text-ink-400"> kali</span></p>
                                                </div>
                                            </div>
                                            <div class="grid grid-cols-4 gap-1">
                                                <div class="rounded border border-blue-100 bg-blue-50 p-1">
                                                    <p class="text-[6px] font-semibold uppercase text-blue-700">BB</p>
                                                    <p class="text-[9px] font-bold text-ink-900">11,2 <span class="text-[6px] font-normal">kg</span></p>
                                                    <p class="text-[6px] text-ink-500">Rata: 10,8</p>
                                                </div>
                                                <div class="rounded border border-emerald-100 bg-emerald-50 p-1">
                                                    <p class="text-[6px] font-semibold uppercase text-emerald-700">PB</p>
                                                    <p class="text-[9px] font-bold text-ink-900">84,5 <span class="text-[6px] font-normal">cm</span></p>
                                                    <p class="text-[6px] text-ink-500">Rata: 80,3</p>
                                                </div>
                                                <div class="rounded border border-purple-100 bg-purple-50 p-1">
                                                    <p class="text-[6px] font-semibold uppercase text-purple-700">LK</p>
                                                    <p class="text-[9px] font-bold text-ink-900">48,2 <span class="text-[6px] font-normal">cm</span></p>
                                                </div>
                                                <div class="rounded border border-amber-100 bg-amber-50 p-1">
                                                    <p class="text-[6px] font-semibold uppercase text-amber-700">LL</p>
                                                    <p class="text-[9px] font-bold text-ink-900">14,5 <span class="text-[6px] font-normal">cm</span></p>
                                                </div>
                                            </div>
                                            <div class="mt-1.5 grid grid-cols-2 gap-1.5">
                                                <div class="rounded border border-ink-200 bg-white p-1.5">
                                                    <div class="flex items-center justify-between">
                                                        <p class="text-[7px] font-semibold text-ink-900">Tren Pertumbuhan</p>
                                                        <div class="flex gap-0.5 text-[6px]">
                                                            <span class="rounded bg-white px-1 py-0.5 font-medium text-ink-900 shadow">BB & PB</span>
                                                            <span class="rounded px-1 py-0.5 text-ink-600">Lingkar</span>
                                                        </div>
                                                    </div>
                                                    <svg class="mt-1 h-14 w-full" viewBox="0 0 200 60" preserveAspectRatio="none" aria-hidden="true">
                                                        <line x1="0" y1="55" x2="200" y2="55" stroke="#e2e8f0" stroke-width="0.5"/>
                                                        <line x1="0" y1="35" x2="200" y2="35" stroke="#e2e8f0" stroke-width="0.5"/>
                                                        <line x1="0" y1="15" x2="200" y2="15" stroke="#e2e8f0" stroke-width="0.5"/>
                                                        <polyline points="10,45 50,42 90,38 130,35 170,30 190,28" fill="none" stroke="#e2001a" stroke-width="2"/>
                                                        <polyline points="10,50 50,45 90,40 130,32 170,25 190,20" fill="none" stroke="#059669" stroke-width="2"/>
                                                        <circle cx="10" cy="45" r="2" fill="#e2001a"/>
                                                        <circle cx="50" cy="42" r="2" fill="#e2001a"/>
                                                        <circle cx="90" cy="38" r="2" fill="#e2001a"/>
                                                        <circle cx="130" cy="35" r="2" fill="#e2001a"/>
                                                        <circle cx="170" cy="30" r="2" fill="#e2001a"/>
                                                        <circle cx="190" cy="28" r="2" fill="#e2001a"/>
                                                        <circle cx="10" cy="50" r="2" fill="#059669"/>
                                                        <circle cx="50" cy="45" r="2" fill="#059669"/>
                                                        <circle cx="90" cy="40" r="2" fill="#059669"/>
                                                        <circle cx="130" cy="32" r="2" fill="#059669"/>
                                                        <circle cx="170" cy="25" r="2" fill="#059669"/>
                                                        <circle cx="190" cy="20" r="2" fill="#059669"/>
                                                    </svg>
                                                    <div class="flex justify-between text-[5px] text-ink-400"><span>Jan</span><span>Mar</span><span>Mei</span><span>Jul</span><span>Sep</span><span>Nov</span></div>
                                                </div>
                                                <div class="rounded border border-ink-200 bg-white p-1.5">
                                                    <p class="text-[7px] font-semibold text-ink-900">5 Pengukuran Terakhir</p>
                                                    <div class="mt-1 space-y-0.5 border-l border-ink-200 pl-1.5 text-[6px]">
                                                        <div><span class="inline-block h-1 w-1 rounded-full bg-brand-500"></span> 15 Nov 2026 · 11,2 kg · 84,5 cm</div>
                                                        <div><span class="inline-block h-1 w-1 rounded-full bg-brand-500"></span> 15 Okt 2026 · 10,9 kg · 83,2 cm</div>
                                                        <div><span class="inline-block h-1 w-1 rounded-full bg-brand-500"></span> 15 Sep 2026 · 10,5 kg · 81,8 cm</div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="mt-1.5 rounded border border-ink-200 bg-white p-1.5">
                                                <p class="text-[7px] font-semibold text-ink-900">Detail Riwayat Pengukuran</p>
                                                <div class="mt-0.5 flex items-center gap-1 text-[6px]">
                                                    <span class="w-12 text-ink-500">15 Nov 2026</span>
                                                    <span class="rounded bg-blue-50 px-1 py-0.5 text-ink-900">BB: 11,2 <span class="text-emerald-600">+0,3</span></span>
                                                    <span class="rounded bg-emerald-50 px-1 py-0.5 text-ink-900">PB: 84,5 <span class="text-emerald-600">+1,3</span></span>
                                                    <span class="rounded bg-purple-50 px-1 py-0.5 text-ink-900">LK: 48,2</span>
                                                    <span class="rounded bg-amber-50 px-1 py-0.5 text-ink-900">LL: 14,5</span>
                                                    <span class="ml-auto text-brand-500"><?php echo sok_icon('edit', 'inline h-2 w-2'); ?></span>
                                                    <span class="text-red-500"><?php echo sok_icon('trash', 'inline h-2 w-2'); ?></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                    <!-- Slide 6: Laporan Bulanan -->
                    <article class="w-full shrink-0 snap-center px-1" role="group" aria-roledescription="slide" aria-label="6 dari 8: Laporan Bulanan">
                        <div class="overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-lift">
                            <div class="border-b border-ink-200 bg-ink-50 px-5 py-3 sm:px-6">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-xs font-bold text-white">6</span>
                                    <div>
                                        <p class="text-sm font-semibold text-ink-900">Laporan Bulanan</p>
                                        <p class="mt-0.5 text-xs text-ink-500">Rekap per wilayah, filter status gizi, export Excel, cetak PDF.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-white">
                                <?php echo mock_chrome('sokanak.id/laporan-bulanan'); ?>
                                <div class="flex min-h-[360px]">
                                    <?php echo mock_sidebar('laporan'); ?>
                                    <div class="min-w-0 flex-1">
                                        <?php echo mock_topbar('Laporan'); ?>
                                        <div class="p-3">
                                            <div class="mb-1.5 flex items-center justify-between">
                                                <div>
                                                    <p class="text-[11px] font-bold text-ink-900">Laporan Bulanan</p>
                                                    <div class="mt-0.5 flex items-center gap-1">
                                                        <p class="text-[7px] text-ink-500">Rekap posyandu.</p>
                                                        <span class="inline-flex items-center gap-0.5 rounded-full border border-ink-200 bg-ink-50 px-1 py-0.5 text-[6px] font-medium text-ink-700"><?php echo sok_icon('map', 'h-1.5 w-1.5'); ?> Sukarame, Pacet</span>
                                                    </div>
                                                </div>
                                                <div class="flex gap-0.5">
                                                    <span class="rounded border border-ink-200 bg-white px-1.5 py-0.5 text-[6px] text-ink-700">Data Anak</span>
                                                    <span class="rounded bg-emerald-600 px-1.5 py-0.5 text-[6px] font-semibold text-white"><?php echo sok_icon('download', 'inline h-2 w-2'); ?> Excel</span>
                                                    <span class="rounded bg-ink-800 px-1.5 py-0.5 text-[6px] font-semibold text-white"><?php echo sok_icon('print', 'inline h-2 w-2'); ?> Cetak</span>
                                                </div>
                                            </div>
                                            <div class="rounded border border-ink-200 bg-white p-1.5">
                                                <div class="flex items-center gap-0.5">
                                                    <div class="flex flex-1 items-center gap-0.5 rounded border border-ink-200 bg-ink-50 px-1 py-0.5 text-[6px] text-ink-400"><?php echo sok_icon('search', 'h-2 w-2'); ?> Cari...</div>
                                                    <div class="rounded border border-ink-200 bg-white px-1 py-0.5 text-[6px] text-ink-600">Nov</div>
                                                    <div class="rounded border border-ink-200 bg-white px-1 py-0.5 text-[6px] text-ink-600">2026</div>
                                                    <div class="rounded border border-ink-200 bg-white px-1 py-0.5 text-[6px] text-ink-600">Status</div>
                                                    <div class="rounded bg-brand-500 px-1.5 py-0.5 text-[6px] font-semibold text-white">Filter</div>
                                                </div>
                                            </div>
                                            <div class="mt-1.5 grid grid-cols-4 gap-1">
                                                <div class="rounded border border-ink-200 bg-white p-1">
                                                    <p class="text-[6px] font-semibold uppercase text-ink-500">Total</p>
                                                    <p class="text-[10px] font-bold text-ink-900">43</p>
                                                </div>
                                                <div class="rounded border border-ink-200 bg-white p-1">
                                                    <p class="text-[6px] font-semibold uppercase text-ink-500">Diukur</p>
                                                    <p class="text-[10px] font-bold text-ink-900">38</p>
                                                </div>
                                                <div class="rounded border border-ink-200 bg-white p-1">
                                                    <p class="text-[6px] font-semibold uppercase text-ink-500">Rata BB</p>
                                                    <p class="text-[10px] font-bold text-ink-900">10,4 kg</p>
                                                </div>
                                                <div class="rounded border border-ink-200 bg-white p-1">
                                                    <p class="text-[6px] font-semibold uppercase text-ink-500">Rata TB</p>
                                                    <p class="text-[10px] font-bold text-ink-900">81,2 cm</p>
                                                </div>
                                            </div>
                                            <div class="mt-1.5 rounded border border-ink-200 bg-white">
                                                <div class="divide-y divide-ink-100">
                                                    <div class="flex flex-col gap-1 p-1.5 md:flex-row md:items-center md:justify-between">
                                                        <div class="md:w-1/4">
                                                            <p class="text-[7px] font-bold text-ink-900">15 Nov 2026</p>
                                                            <p class="text-[6px] text-ink-500">Petugas: Rina</p>
                                                            <p class="text-[6px] text-ink-400">RW 001, Sukarame</p>
                                                        </div>
                                                        <div class="md:w-1/4">
                                                            <div class="flex items-center gap-1 mb-0.5">
                                                                <div class="flex h-4 w-4 items-center justify-center rounded-full bg-brand-50 text-brand-500"><?php echo sok_icon('child', 'h-2 w-2'); ?></div>
                                                                <div class="min-w-0">
                                                                    <p class="truncate text-[7px] font-semibold text-ink-900">Aisyah P.</p>
                                                                    <p class="text-[6px] text-ink-500">P · 24 bln</p>
                                                                </div>
                                                            </div>
                                                            <div class="flex flex-wrap gap-0.5"><?php echo mock_status_badge('Normal', 'green'); ?></div>
                                                        </div>
                                                        <div class="md:w-1/3 grid grid-cols-4 gap-1">
                                                            <div class="rounded bg-blue-50/50 border border-blue-100 p-1"><p class="text-[6px] font-semibold text-blue-600 uppercase">BB</p><p class="text-[7px] font-bold text-ink-900">11,2</p></div>
                                                            <div class="rounded bg-emerald-50/50 border border-emerald-100 p-1"><p class="text-[6px] font-semibold text-emerald-600 uppercase">PB</p><p class="text-[7px] font-bold text-ink-900">84,5</p></div>
                                                            <div class="rounded bg-purple-50/50 border border-purple-100 p-1"><p class="text-[6px] font-semibold text-purple-600 uppercase">LK</p><p class="text-[7px] font-bold text-ink-900">48,2</p></div>
                                                            <div class="rounded bg-amber-50/50 border border-amber-100 p-1"><p class="text-[6px] font-semibold text-amber-600 uppercase">LL</p><p class="text-[7px] font-bold text-ink-900">14,5</p></div>
                                                        </div>
                                                        <div class="md:w-1/6 flex items-center md:justify-end gap-0.5">
                                                            <span class="rounded p-0.5 text-ink-500"><?php echo sok_icon('chart', 'h-2 w-2'); ?></span>
                                                            <span class="rounded p-0.5 text-ink-500"><?php echo sok_icon('note', 'h-2 w-2'); ?></span>
                                                            <span class="rounded p-0.5 text-ink-500"><?php echo sok_icon('eye', 'h-2 w-2'); ?></span>
                                                        </div>
                                                    </div>
                                                    <div class="flex flex-col gap-1 p-1.5 md:flex-row md:items-center md:justify-between">
                                                        <div class="md:w-1/4">
                                                            <p class="text-[7px] font-bold text-ink-900">15 Nov 2026</p>
                                                            <p class="text-[6px] text-ink-500">Petugas: Rina</p>
                                                            <p class="text-[6px] text-ink-400">RW 002, Sukarame</p>
                                                        </div>
                                                        <div class="md:w-1/4">
                                                            <div class="flex items-center gap-1 mb-0.5">
                                                                <div class="flex h-4 w-4 items-center justify-center rounded-full bg-brand-50 text-brand-500"><?php echo sok_icon('child', 'h-2 w-2'); ?></div>
                                                                <div class="min-w-0">
                                                                    <p class="truncate text-[7px] font-semibold text-ink-900">Budi S.</p>
                                                                    <p class="text-[6px] text-ink-500">L · 18 bln</p>
                                                                </div>
                                                            </div>
                                                            <div class="flex flex-wrap gap-0.5"><?php echo mock_status_badge('Wasting', 'red'); ?></div>
                                                        </div>
                                                        <div class="md:w-1/3 grid grid-cols-4 gap-1">
                                                            <div class="rounded bg-blue-50/50 border border-blue-100 p-1"><p class="text-[6px] font-semibold text-blue-600 uppercase">BB</p><p class="text-[7px] font-bold text-ink-900">8,4</p></div>
                                                            <div class="rounded bg-emerald-50/50 border border-emerald-100 p-1"><p class="text-[6px] font-semibold text-emerald-600 uppercase">PB</p><p class="text-[7px] font-bold text-ink-900">76,2</p></div>
                                                            <div class="rounded bg-purple-50/50 border border-purple-100 p-1"><p class="text-[6px] font-semibold text-purple-600 uppercase">LK</p><p class="text-[7px] font-bold text-ink-900">45,1</p></div>
                                                            <div class="rounded bg-amber-50/50 border border-amber-100 p-1"><p class="text-[6px] font-semibold text-amber-600 uppercase">LL</p><p class="text-[7px] font-bold text-ink-900">13,1</p></div>
                                                        </div>
                                                        <div class="md:w-1/6 flex items-center md:justify-end gap-0.5">
                                                            <span class="rounded p-0.5 text-ink-500"><?php echo sok_icon('chart', 'h-2 w-2'); ?></span>
                                                            <span class="rounded p-0.5 text-ink-500"><?php echo sok_icon('note', 'h-2 w-2'); ?></span>
                                                            <span class="rounded p-0.5 text-ink-500"><?php echo sok_icon('eye', 'h-2 w-2'); ?></span>
                                                        </div>
                                                    </div>
                                                    <div class="flex flex-col gap-1 p-1.5 md:flex-row md:items-center md:justify-between">
                                                        <div class="md:w-1/4">
                                                            <p class="text-[7px] font-bold text-ink-900">14 Nov 2026</p>
                                                            <p class="text-[6px] text-ink-500">Petugas: Dewi</p>
                                                            <p class="text-[6px] text-ink-400">RW 003, Sukarame</p>
                                                        </div>
                                                        <div class="md:w-1/4">
                                                            <div class="flex items-center gap-1 mb-0.5">
                                                                <div class="flex h-4 w-4 items-center justify-center rounded-full bg-brand-50 text-brand-500"><?php echo sok_icon('child', 'h-2 w-2'); ?></div>
                                                                <div class="min-w-0">
                                                                    <p class="truncate text-[7px] font-semibold text-ink-900">Citra D.</p>
                                                                    <p class="text-[6px] text-ink-500">P · 36 bln</p>
                                                                </div>
                                                            </div>
                                                            <div class="flex flex-wrap gap-0.5"><?php echo mock_status_badge('Normal', 'green'); ?></div>
                                                        </div>
                                                        <div class="md:w-1/3 grid grid-cols-4 gap-1">
                                                            <div class="rounded bg-blue-50/50 border border-blue-100 p-1"><p class="text-[6px] font-semibold text-blue-600 uppercase">BB</p><p class="text-[7px] font-bold text-ink-900">13,1</p></div>
                                                            <div class="rounded bg-emerald-50/50 border border-emerald-100 p-1"><p class="text-[6px] font-semibold text-emerald-600 uppercase">PB</p><p class="text-[7px] font-bold text-ink-900">92,8</p></div>
                                                            <div class="rounded bg-purple-50/50 border border-purple-100 p-1"><p class="text-[6px] font-semibold text-purple-600 uppercase">LK</p><p class="text-[7px] font-bold text-ink-900">49,0</p></div>
                                                            <div class="rounded bg-amber-50/50 border border-amber-100 p-1"><p class="text-[6px] font-semibold text-amber-600 uppercase">LL</p><p class="text-[7px] font-bold text-ink-900">15,2</p></div>
                                                        </div>
                                                        <div class="md:w-1/6 flex items-center md:justify-end gap-0.5">
                                                            <span class="rounded p-0.5 text-ink-500"><?php echo sok_icon('chart', 'h-2 w-2'); ?></span>
                                                            <span class="rounded p-0.5 text-ink-500"><?php echo sok_icon('note', 'h-2 w-2'); ?></span>
                                                            <span class="rounded p-0.5 text-ink-500"><?php echo sok_icon('eye', 'h-2 w-2'); ?></span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                    <!-- Slide 7: Kalkulator Publik -->
                    <article class="w-full shrink-0 snap-center px-1" role="group" aria-roledescription="slide" aria-label="7 dari 8: Kalkulator Publik">
                        <div class="overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-lift">
                            <div class="border-b border-ink-200 bg-ink-50 px-5 py-3 sm:px-6">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-xs font-bold text-white">7</span>
                                    <div>
                                        <p class="text-sm font-semibold text-ink-900">Kalkulator Status Gizi (Publik)</p>
                                        <p class="mt-0.5 text-xs text-ink-500">Gratis, tanpa login, tidak menyimpan data. Hitung Z-score WHO untuk siapapun.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-white">
                                <?php echo mock_chrome('sokanak.id/kalkulator'); ?>
                                <div class="min-h-[360px]">
                                    <!-- Mock public header (top nav) — konsisten header.php v11.2. -->
                                    <div class="flex items-center justify-between border-b border-ink-200 bg-white px-2 py-1.5">
                                        <div class="flex items-center gap-1">
                                            <div class="flex h-3.5 w-3.5 items-center justify-center rounded bg-brand-500 text-[5px] font-bold text-white">S</div>
                                            <span class="text-[8px] font-bold text-ink-900">Sok<span class="text-brand-500">!</span>Anak</span>
                                        </div>
                                        <div class="hidden items-center gap-2 text-[6px] font-medium text-ink-600 sm:flex">
                                            <span>Sistem</span>
                                            <span>Cara Kerja</span>
                                            <span>On-premise</span>
                                            <span class="border-b border-brand-500 pb-0.5 font-semibold text-brand-700">Kalkulator</span>
                                        </div>
                                        <div class="flex items-center gap-1">
                                            <span class="rounded px-1 py-0.5 text-[6px] text-ink-600">Bantuan</span>
                                            <span class="rounded px-1 py-0.5 text-[6px] text-ink-700">Masuk</span>
                                            <span class="rounded bg-brand-500 px-1.5 py-0.5 text-[6px] font-semibold text-white">Minta akses</span>
                                        </div>
                                    </div>
                                    <div class="p-3">
                                        <div class="text-center">
                                            <p class="inline-flex items-center gap-0.5 rounded-full border border-brand-200 bg-brand-50 px-1.5 py-0.5 text-[6px] font-semibold text-brand-700"><?php echo sok_icon('heartbeat', 'h-2 w-2'); ?> Gratis</p>
                                            <p class="mt-1 text-[12px] font-extrabold text-ink-900">Kalkulator Status Gizi</p>
                                            <p class="text-[6px] text-ink-500">Standar WHO Growth (LMS)</p>
                                        </div>
                                        <div class="mt-2 grid grid-cols-2 gap-1.5">
                                            <div class="rounded border border-ink-200 bg-white p-1.5">
                                                <p class="text-[6px] font-semibold text-ink-700">Tanggal Lahir</p>
                                                <div class="mt-0.5 rounded border border-ink-200 bg-white px-1 py-0.5 text-[7px] text-ink-900">15/11/2024</div>
                                                <p class="mt-1 text-[6px] font-semibold text-ink-700">Jenis Kelamin</p>
                                                <div class="mt-0.5 rounded border border-ink-200 bg-white px-1 py-0.5 text-[7px] text-ink-900">Laki-laki</div>
                                            </div>
                                            <div class="rounded border border-ink-200 bg-white p-1.5">
                                                <p class="text-[6px] font-semibold text-ink-700">Berat Badan (kg)</p>
                                                <div class="mt-0.5 rounded border border-ink-200 bg-white px-1 py-0.5 text-[7px] text-ink-900">11,2</div>
                                                <p class="mt-1 text-[6px] font-semibold text-ink-700">Tinggi Badan (cm)</p>
                                                <div class="mt-0.5 rounded border border-ink-200 bg-white px-1 py-0.5 text-[7px] text-ink-900">84,5</div>
                                            </div>
                                        </div>
                                        <div class="mt-1.5 flex items-center justify-between rounded border border-ink-200 bg-white p-1.5">
                                            <p class="text-[6px] text-emerald-700"><?php echo sok_icon('lock', 'inline h-2 w-2'); ?> Data tidak disimpan di server</p>
                                            <div class="flex gap-1">
                                                <span class="rounded border border-ink-200 bg-white px-1.5 py-0.5 text-[6px] text-ink-700">Reset</span>
                                                <span class="rounded bg-brand-500 px-1.5 py-0.5 text-[6px] font-semibold text-white">Analisis</span>
                                            </div>
                                        </div>
                                        <p class="mt-1.5 text-[7px] font-semibold text-ink-900">Hasil Analisis</p>
                                        <div class="mt-0.5 grid grid-cols-4 gap-1">
                                            <div class="rounded border border-ink-200 bg-white p-1">
                                                <p class="text-[6px] uppercase text-ink-500">Usia</p>
                                                <p class="text-[8px] font-bold">24 bln</p>
                                            </div>
                                            <div class="rounded border border-ink-200 bg-white p-1">
                                                <p class="text-[6px] uppercase text-ink-500">BB</p>
                                                <p class="text-[8px] font-bold">11,2 kg</p>
                                            </div>
                                            <div class="rounded border border-ink-200 bg-white p-1">
                                                <p class="text-[6px] uppercase text-ink-500">TB</p>
                                                <p class="text-[8px] font-bold">84,5 cm</p>
                                            </div>
                                            <div class="rounded border border-ink-200 bg-white p-1">
                                                <p class="text-[6px] uppercase text-ink-500">IMT</p>
                                                <p class="text-[8px] font-bold">15,7</p>
                                            </div>
                                        </div>
                                        <div class="mt-1 grid grid-cols-4 gap-1">
                                            <div class="rounded border border-emerald-200 bg-emerald-50 p-1">
                                                <div class="flex justify-between text-[6px] font-bold text-emerald-800"><span>BB/U</span><span class="font-mono">-0,45</span></div>
                                                <p class="mt-0.5 text-[6px] font-semibold text-emerald-900">Normal</p>
                                            </div>
                                            <div class="rounded border border-emerald-200 bg-emerald-50 p-1">
                                                <div class="flex justify-between text-[6px] font-bold text-emerald-800"><span>TB/U</span><span class="font-mono">-0,21</span></div>
                                                <p class="mt-0.5 text-[6px] font-semibold text-emerald-900">Normal</p>
                                            </div>
                                            <div class="rounded border border-emerald-200 bg-emerald-50 p-1">
                                                <div class="flex justify-between text-[6px] font-bold text-emerald-800"><span>BB/TB</span><span class="font-mono">0,21</span></div>
                                                <p class="mt-0.5 text-[6px] font-semibold text-emerald-900">Normal</p>
                                            </div>
                                            <div class="rounded border border-emerald-200 bg-emerald-50 p-1">
                                                <div class="flex justify-between text-[6px] font-bold text-emerald-800"><span>IMT/U</span><span class="font-mono">-0,12</span></div>
                                                <p class="mt-0.5 text-[6px] font-semibold text-emerald-900">Normal</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                    <!-- Slide 8: Manajemen Kader (Admin) -->
                    <article class="w-full shrink-0 snap-center px-1" role="group" aria-roledescription="slide" aria-label="8 dari 8: Manajemen Kader">
                        <div class="overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-lift">
                            <div class="border-b border-ink-200 bg-ink-50 px-5 py-3 sm:px-6">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-xs font-bold text-white">8</span>
                                    <div>
                                        <p class="text-sm font-semibold text-ink-900">Manajemen Kader (Admin)</p>
                                        <p class="mt-0.5 text-xs text-ink-500">Kelola akun, wilayah kerja, aktif/nonaktif, reset password, dan audit log.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-white">
                                <?php echo mock_chrome('sokanak.id/settings'); ?>
                                <div class="flex min-h-[360px]">
                                    <?php echo mock_sidebar('settings'); ?>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex h-7 items-center justify-between border-b border-ink-100 bg-white px-3">
                                            <span class="text-[9px] font-medium text-ink-900">Pengaturan</span>
                                            <span class="inline-flex items-center gap-0.5 rounded bg-brand-50 px-1 py-0.5 text-[6px] font-medium text-brand-700"><?php echo sok_icon('shield-check', 'h-1.5 w-1.5'); ?> Admin</span>
                                        </div>
                                        <div class="p-3">
                                            <div class="mb-1.5 flex items-center justify-between">
                                                <div>
                                                    <p class="text-[11px] font-bold text-ink-900">Manajemen Kader</p>
                                                    <p class="text-[6px] text-ink-500">Kelola akun dan wilayah.</p>
                                                </div>
                                                <span class="inline-flex items-center gap-0.5 rounded bg-brand-500 px-1.5 py-0.5 text-[6px] font-semibold text-white"><?php echo sok_icon('plus', 'h-2 w-2'); ?> Tambah</span>
                                            </div>
                                            <div class="grid grid-cols-3 gap-1">
                                                <div class="rounded border border-ink-200 bg-white p-1">
                                                    <p class="text-[6px] uppercase text-ink-500">Total</p>
                                                    <p class="text-[10px] font-bold text-ink-900">12</p>
                                                </div>
                                                <div class="rounded border border-ink-200 bg-white p-1">
                                                    <p class="text-[6px] uppercase text-ink-500">Aktif</p>
                                                    <p class="text-[10px] font-bold text-emerald-600">10</p>
                                                </div>
                                                <div class="rounded border border-ink-200 bg-white p-1">
                                                    <p class="text-[6px] uppercase text-ink-500">Nonaktif</p>
                                                    <p class="text-[10px] font-bold text-ink-500">2</p>
                                                </div>
                                            </div>
                                            <div class="mt-1.5 overflow-hidden rounded border border-ink-200 bg-white">
                                                <table class="w-full text-[6px]">
                                                    <thead class="bg-ink-50">
                                                        <tr class="text-left">
                                                            <th class="px-1 py-0.5 font-semibold uppercase text-ink-500">Kader</th>
                                                            <th class="px-1 py-0.5 font-semibold uppercase text-ink-500">Wilayah</th>
                                                            <th class="px-1 py-0.5 font-semibold uppercase text-ink-500">Status</th>
                                                            <th class="px-1 py-0.5 font-semibold uppercase text-ink-500">Login</th>
                                                            <th class="px-1 py-0.5 text-right font-semibold uppercase text-ink-500">Aksi</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-ink-100">
                                                        <tr>
                                                            <td class="px-1 py-0.5">
                                                                <div class="flex items-center gap-1">
                                                                    <div class="flex h-4 w-4 items-center justify-center rounded-full bg-brand-500 text-[6px] font-semibold text-white">R</div>
                                                                    <div>
                                                                        <p class="font-semibold text-ink-900">Rina S.</p>
                                                                        <p class="text-ink-500">@rina</p>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                            <td class="px-1 py-0.5"><p class="text-ink-900">Sukarame</p><p class="text-ink-500">Pacet</p></td>
                                                            <td class="px-1 py-0.5"><?php echo mock_status_badge('Aktif', 'green'); ?></td>
                                                            <td class="px-1 py-0.5 text-ink-600">14 Nov 2026, 08:23</td>
                                                            <td class="px-1 py-0.5 text-right">
                                                                <div class="flex justify-end gap-0.5">
                                                                    <span class="text-ink-500"><?php echo sok_icon('edit', 'h-2 w-2'); ?></span>
                                                                    <span class="text-amber-600"><?php echo sok_icon('key', 'h-2 w-2'); ?></span>
                                                                    <span class="text-red-500"><?php echo sok_icon('trash', 'h-2 w-2'); ?></span>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <td class="px-1 py-0.5">
                                                                <div class="flex items-center gap-1">
                                                                    <div class="flex h-4 w-4 items-center justify-center rounded-full bg-brand-500 text-[6px] font-semibold text-white">D</div>
                                                                    <div>
                                                                        <p class="font-semibold text-ink-900">Dewi M.</p>
                                                                        <p class="text-ink-500">@dewi</p>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                            <td class="px-1 py-0.5"><p class="text-ink-900">Cikawao</p><p class="text-ink-500">Pacet</p></td>
                                                            <td class="px-1 py-0.5"><?php echo mock_status_badge('Aktif', 'green'); ?></td>
                                                            <td class="px-1 py-0.5 text-ink-600">14 Nov 2026, 09:11</td>
                                                            <td class="px-1 py-0.5 text-right">
                                                                <div class="flex justify-end gap-0.5">
                                                                    <span class="text-ink-500"><?php echo sok_icon('edit', 'h-2 w-2'); ?></span>
                                                                    <span class="text-amber-600"><?php echo sok_icon('key', 'h-2 w-2'); ?></span>
                                                                    <span class="text-red-500"><?php echo sok_icon('trash', 'h-2 w-2'); ?></span>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <td class="px-1 py-0.5">
                                                                <div class="flex items-center gap-1">
                                                                    <div class="flex h-4 w-4 items-center justify-center rounded-full bg-ink-400 text-[6px] font-semibold text-white">B</div>
                                                                    <div>
                                                                        <p class="font-semibold text-ink-900">Bayu A.</p>
                                                                        <p class="text-ink-500">@bayu</p>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                            <td class="px-1 py-0.5"><p class="text-ink-900">Cikitu</p><p class="text-ink-500">Pacet</p></td>
                                                            <td class="px-1 py-0.5"><?php echo mock_status_badge('Nonaktif', 'ink'); ?></td>
                                                            <td class="px-1 py-0.5 text-ink-600">12 Nov 2026, 16:04</td>
                                                            <td class="px-1 py-0.5 text-right">
                                                                <div class="flex justify-end gap-0.5">
                                                                    <span class="text-ink-500"><?php echo sok_icon('edit', 'h-2 w-2'); ?></span>
                                                                    <span class="text-amber-600"><?php echo sok_icon('key', 'h-2 w-2'); ?></span>
                                                                    <span class="text-emerald-600"><?php echo sok_icon('user-check', 'h-2 w-2'); ?></span>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                </div>
            </div>

            <!-- Kontrol carousel -->
            <div class="mt-6 flex flex-col items-center gap-4 sm:flex-row sm:justify-between">
                <button type="button" id="featurePrev" class="order-2 inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 shadow-soft transition-colors hover:border-brand-200 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 sm:order-1">
                    <?php echo sok_icon('arrow-left', 'h-4 w-4'); ?>
                    Sebelumnya
                </button>
                <div class="order-1 flex flex-wrap items-center justify-center gap-1.5 sm:order-2" role="tablist" aria-label="Navigasi slide fitur">
                    <button type="button" class="feature-dot h-2.5 w-8 rounded-full bg-brand-500 transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2" data-slide="0" role="tab" aria-label="Slide 1: Dashboard" aria-selected="true"></button>
                    <button type="button" class="feature-dot h-2.5 w-2.5 rounded-full bg-ink-300 transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2" data-slide="1" role="tab" aria-label="Slide 2: Data Anak" aria-selected="false"></button>
                    <button type="button" class="feature-dot h-2.5 w-2.5 rounded-full bg-ink-300 transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2" data-slide="2" role="tab" aria-label="Slide 3: Input Pengukuran" aria-selected="false"></button>
                    <button type="button" class="feature-dot h-2.5 w-2.5 rounded-full bg-ink-300 transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2" data-slide="3" role="tab" aria-label="Slide 4: AI Status Gizi" aria-selected="false"></button>
                    <button type="button" class="feature-dot h-2.5 w-2.5 rounded-full bg-ink-300 transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2" data-slide="4" role="tab" aria-label="Slide 5: Riwayat" aria-selected="false"></button>
                    <button type="button" class="feature-dot h-2.5 w-2.5 rounded-full bg-ink-300 transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2" data-slide="5" role="tab" aria-label="Slide 6: Laporan" aria-selected="false"></button>
                    <button type="button" class="feature-dot h-2.5 w-2.5 rounded-full bg-ink-300 transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2" data-slide="6" role="tab" aria-label="Slide 7: Kalkulator" aria-selected="false"></button>
                    <button type="button" class="feature-dot h-2.5 w-2.5 rounded-full bg-ink-300 transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2" data-slide="7" role="tab" aria-label="Slide 8: Manajemen Kader" aria-selected="false"></button>
                </div>
                <button type="button" id="featureNext" class="order-3 inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 shadow-soft transition-colors hover:border-brand-200 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    Selanjutnya
                    <?php echo sok_icon('arrow-right', 'h-4 w-4'); ?>
                </button>
            </div>
            <div id="featureLive" class="sr-only" aria-live="polite" aria-atomic="true"></div>
            <p class="mt-4 text-center text-xs text-ink-400">Geser atau gunakan tombol untuk melihat semua fitur.</p>
        </div>
    </div>
</section>

<script>
(function () {
    'use strict';
    var carousel = document.getElementById('featureCarousel');
    if (!carousel) return;
    var track    = document.getElementById('featureTrack');
    var prevBtn  = document.getElementById('featurePrev');
    var nextBtn  = document.getElementById('featureNext');
    var live     = document.getElementById('featureLive');
    var dots     = Array.prototype.slice.call(carousel.querySelectorAll('.feature-dot'));
    var total    = dots.length;
    var current  = 0;
    var autoplayTimer = null;
    var prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var isHovering = false;
    var isFocusing = false;
    if (!track || !prevBtn || !nextBtn || total === 0) return;

    function getSlideWidth() { return track.clientWidth; }
    function goTo(index) {
        if (index < 0) index = total - 1;
        if (index >= total) index = 0;
        current = index;
        track.scrollTo({ left: current * getSlideWidth(), behavior: prefersReducedMotion ? 'auto' : 'smooth' });
        updateDots();
    }
    function updateDots() {
        dots.forEach(function (dot, i) {
            var active = i === current;
            dot.className = 'feature-dot h-2.5 rounded-full transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 ' +
                (active ? 'w-8 bg-brand-500' : 'w-2.5 bg-ink-300');
            dot.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        // Live region: announce slide aktif untuk screen reader.
        if (live) {
            live.textContent = 'Slide ' + (current + 1) + ' dari ' + total + ': ' + (dots[current].getAttribute('aria-label') || '');
        }
    }
    function syncFromScroll() {
        var width = getSlideWidth();
        if (width === 0) return;
        var idx = Math.round(track.scrollLeft / width);
        if (idx !== current) { current = idx; updateDots(); }
    }
    prevBtn.addEventListener('click', function () { stopAutoplay(); goTo(current - 1); });
    nextBtn.addEventListener('click', function () { stopAutoplay(); goTo(current + 1); });
    dots.forEach(function (dot) {
        dot.addEventListener('click', function () {
            stopAutoplay();
            var i = parseInt(dot.getAttribute('data-slide'), 10);
            if (!isNaN(i)) goTo(i);
        });
    });
    track.addEventListener('scroll', function () { window.requestAnimationFrame(syncFromScroll); }, { passive: true });
    // Navigasi keyboard: Arrow kiri/kanan, Home, End.
    carousel.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowLeft') { e.preventDefault(); stopAutoplay(); goTo(current - 1); }
        else if (e.key === 'ArrowRight') { e.preventDefault(); stopAutoplay(); goTo(current + 1); }
        else if (e.key === 'Home') { e.preventDefault(); stopAutoplay(); goTo(0); }
        else if (e.key === 'End') { e.preventDefault(); stopAutoplay(); goTo(total - 1); }
    });
    // Pause autoplay saat hover atau focus.
    carousel.addEventListener('mouseenter', function () { isHovering = true; stopAutoplay(); });
    carousel.addEventListener('mouseleave', function () { isHovering = false; startAutoplay(); });
    carousel.addEventListener('focusin', function () { isFocusing = true; stopAutoplay(); });
    carousel.addEventListener('focusout', function (e) { if (!carousel.contains(e.relatedTarget)) { isFocusing = false; startAutoplay(); } });
    function startAutoplay() {
        if (prefersReducedMotion) return;
        if (isHovering || isFocusing) return;
        stopAutoplay();
        autoplayTimer = setInterval(function () { goTo(current + 1); }, 6500);
    }
    function stopAutoplay() { if (autoplayTimer) { clearInterval(autoplayTimer); autoplayTimer = null; } }
    // Resize: re-sync posisi scroll agar tidak salah slide.
    window.addEventListener('resize', function () { track.scrollLeft = current * getSlideWidth(); });
    updateDots();
    startAutoplay();
})();
</script>

<!-- Feature grid — 6 fitur teknis -->
<section class="border-t border-ink-200 bg-ink-50/60 py-20 sm:py-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand-600">Arsitektur</p>
            <h2 class="mt-3 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">Dirancang untuk lapangan &amp; kantor</h2>
            <p class="mt-4 text-base leading-relaxed text-ink-600">Fondasi teknis yang membuat Sok!Anak bisa jalan tanpa internet.</p>
        </div>
        <div class="mt-14 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <?php
            $features = [
                ['icon' => 'child', 'title' => 'Data lengkap anak', 'desc' => 'Identitas, riwayat pengukuran, tren pertumbuhan, dan status gizi dalam satu profil.'],
                ['icon' => 'chart-line', 'title' => 'Riwayat pertumbuhan', 'desc' => 'Tren pengukuran per kunjungan, mudah ditinjau sebelum konsultasi atau tindak lanjut.'],
                ['icon' => 'shield-check', 'title' => 'Akses berbasis peran', 'desc' => 'Kader melihat wilayahnya, admin melihat seluruh wilayah. Semua aktivitas tercatat untuk audit internal.'],
                ['icon' => 'server', 'title' => 'Server instansi', 'desc' => 'Diinstal di infrastruktur puskesmas, dinas, atau posyandu. Tidak menggunakan cloud pihak ketiga.'],
                ['icon' => 'lock', 'title' => 'Keamanan data', 'desc' => 'Password hashing, CSRF, rate limit, dan audit log. Data tidak keluar dari infrastruktur instansi.'],
                ['icon' => 'clock', 'title' => 'Laporan bulanan', 'desc' => 'Rekap per desa, RW, dan posyandu dalam format PDF, siap diserahkan ke puskesmas atau dinas.'],
            ];
            foreach ($features as $f): ?>
                <div class="rounded-2xl border border-ink-200 bg-white p-6 transition-colors hover:border-brand-200">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 ring-1 ring-brand-100"><?php echo sok_icon($f['icon'], 'h-5 w-5'); ?></div>
                    <h3 class="mt-4 text-base font-semibold text-ink-900"><?php echo $f['title']; ?></h3>
                    <p class="mt-2 text-sm leading-relaxed text-ink-600"><?php echo $f['desc']; ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Cara kerja — 3 langkah -->
<section id="cara-kerja" class="scroll-mt-20 bg-white py-20 sm:py-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand-600">Cara kerja</p>
            <h2 class="mt-3 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">Tiga langkah dari pengukuran ke laporan</h2>
            <p class="mt-4 text-base leading-relaxed text-ink-600">Sensor, LMS WHO, dan AI lokal bekerja dalam satu alur di server instansi.</p>
        </div>
        <div class="mt-14 grid gap-6 md:grid-cols-3">
            <?php
            $steps = [
                ['n' => '1', 'title' => 'Ukur dengan perangkat', 'desc' => 'Timbangan dan pengukur tinggi otomatis membaca berat dan tinggi badan. Hasil terkirim langsung ke sistem di server instansi.'],
                ['n' => '2', 'title' => 'Hitung & rekomendasikan', 'desc' => 'Status gizi dihitung dengan LMS WHO resmi. Model AI lokal menyusun rekomendasi tindak lanjut — tanpa mengirim data ke pihak ketiga.'],
                ['n' => '3', 'title' => 'Tinjau & laporkan', 'desc' => 'Data tersaji dalam dashboard, siap diunduh sebagai laporan bulanan PDF untuk puskesmas atau dinas.'],
            ];
            foreach ($steps as $s): ?>
                <div class="relative rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-brand-500 text-sm font-bold text-white"><?php echo $s['n']; ?></span>
                    <h3 class="mt-4 text-base font-semibold text-ink-900"><?php echo $s['title']; ?></h3>
                    <p class="mt-2 text-sm leading-relaxed text-ink-600"><?php echo $s['desc']; ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- On-premise (dark section) -->
<section id="on-premise" class="scroll-mt-20 bg-ink-900 py-20 sm:py-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand-300">On-premise</p>
            <h2 class="mt-3 text-3xl font-bold tracking-tight text-white sm:text-4xl">Data anak tetap di infrastruktur instansi</h2>
            <p class="mt-4 text-base leading-relaxed text-white/70">Sok!Anak diinstal di server puskesmas, dinas, atau posyandu. Data tidak keluar ke cloud pihak ketiga.</p>
        </div>
        <div class="mt-14 grid gap-6 lg:grid-cols-3">
            <div class="rounded-2xl border border-white/10 bg-white/5 p-6">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 text-white ring-1 ring-white/20"><?php echo sok_icon('server', 'h-5 w-5'); ?></div>
                <h3 class="mt-4 text-base font-semibold text-white">Server instansi</h3>
                <p class="mt-2 text-sm leading-relaxed text-white/70">Diinstal di infrastruktur puskesmas, dinas, atau posyandu. Tidak menggunakan cloud pihak ketiga.</p>
            </div>
            <div class="rounded-2xl border border-white/10 bg-white/5 p-6">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 text-white ring-1 ring-white/20"><?php echo sok_icon('brain', 'h-5 w-5'); ?></div>
                <h3 class="mt-4 text-base font-semibold text-white">Model AI lokal</h3>
                <p class="mt-2 text-sm leading-relaxed text-white/70">Model bahasa open-source berjalan di server instansi. Pilihan model dapat disesuaikan dengan kapasitas server.</p>
            </div>
            <div class="rounded-2xl border border-white/10 bg-white/5 p-6">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 text-white ring-1 ring-white/20"><?php echo sok_icon('shield-check', 'h-5 w-5'); ?></div>
                <h3 class="mt-4 text-base font-semibold text-white">Kontrol akses &amp; audit</h3>
                <p class="mt-2 text-sm leading-relaxed text-white/70">Autentikasi berbasis sesi dan peran (kader, admin, institusi). Riwayat aktivitas tercatat untuk audit internal.</p>
            </div>
        </div>
        <div class="mt-8 grid gap-6 lg:grid-cols-2">
            <div class="rounded-2xl border border-white/10 bg-white/5 p-6">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-white/10 text-white ring-1 ring-white/20"><?php echo sok_icon('server', 'h-4 w-4'); ?></span>
                    <h3 class="text-base font-semibold text-white">Deployment</h3>
                </div>
                <dl class="mt-4 space-y-2.5 text-sm">
                    <div class="flex items-start justify-between gap-4"><dt class="text-white/60">Metode</dt><dd class="text-right font-medium text-white">Direct hosting</dd></div>
                    <div class="flex items-start justify-between gap-4"><dt class="text-white/60">Stack</dt><dd class="text-right font-medium text-white">PHP 8 · MySQL/MariaDB · Linux</dd></div>
                    <div class="flex items-start justify-between gap-4"><dt class="text-white/60">Update</dt><dd class="text-right font-medium text-white">Upload file baru, tanpa downtime</dd></div>
                    <div class="flex items-start justify-between gap-4"><dt class="text-white/60">Instalasi</dt><dd class="text-right font-medium text-white">Didampingi tim</dd></div>
                </dl>
            </div>
            <div class="rounded-2xl border border-white/10 bg-white/5 p-6">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-white/10 text-white ring-1 ring-white/20"><?php echo sok_icon('settings', 'h-4 w-4'); ?></span>
                    <h3 class="text-base font-semibold text-white">Kebutuhan server</h3>
                </div>
                <dl class="mt-4 space-y-2.5 text-sm">
                    <div class="flex items-start justify-between gap-4"><dt class="text-white/60">Tanpa AI</dt><dd class="text-right font-medium text-white">2 core · 4 GB · 20 GB</dd></div>
                    <div class="flex items-start justify-between gap-4"><dt class="text-white/60">AI 3B</dt><dd class="text-right font-medium text-white">4 core · 8 GB · 30 GB</dd></div>
                    <div class="flex items-start justify-between gap-4"><dt class="text-white/60">AI 7B</dt><dd class="text-right font-medium text-white">8 core · 16 GB · 50 GB</dd></div>
                    <div class="flex items-start justify-between gap-4"><dt class="text-white/60">GPU</dt><dd class="text-right font-medium text-white">Opsional</dd></div>
                </dl>
            </div>
        </div>
        <p class="mt-8 text-center text-xs leading-relaxed text-white/50">Detail teknis di <a href="privacy.php" class="font-medium text-brand-300 hover:text-brand-200">Kebijakan Privasi</a>.</p>
    </div>
</section>

<section id="kalkulator" class="scroll-mt-20 border-t border-ink-200 bg-white py-20 sm:py-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="grid items-center gap-12 lg:grid-cols-2 lg:gap-16">
            <div>
                <p class="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-brand-600">
                    <?php echo sok_icon('heartbeat', 'h-3.5 w-3.5'); ?>
                    Kalkulator Publik
                </p>
                <h2 class="mt-3 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">Coba kalkulator gizi gratis, tanpa akun</h2>
                <p class="mt-4 text-base leading-relaxed text-ink-600">Hitung status gizi anak (BB/U, TB/U, BB/TB, IMT/U) dengan standar WHO. Semua perhitungan berjalan di browser Anda — tidak ada data yang disimpan di server.</p>

                <ul class="mt-6 space-y-3 text-sm text-ink-700">
                    <li class="flex items-start gap-2.5">
                        <?php echo sok_icon('check', 'h-4 w-4 shrink-0 text-brand-500'); ?>
                        <span>4 indikator WHO: BB/U, TB/U, BB/TB, IMT/U</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <?php echo sok_icon('check', 'h-4 w-4 shrink-0 text-brand-500'); ?>
                        <span>Berlaku untuk anak usia 0–60 bulan</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <?php echo sok_icon('check', 'h-4 w-4 shrink-0 text-brand-500'); ?>
                        <span>Tanpa login, tanpa menyimpan data pribadi</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <?php echo sok_icon('check', 'h-4 w-4 shrink-0 text-brand-500'); ?>
                        <span>Ringkasan hasil siap disalin untuk konsultasi</span>
                    </li>
                </ul>

                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="kalkulator.php" class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-500 px-6 py-3.5 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                        Buka kalkulator
                        <?php echo sok_icon('arrow-right', 'h-4 w-4'); ?>
                    </a>
                    <a href="bantuan.php#akses" class="inline-flex items-center justify-center gap-2 rounded-xl border border-ink-200 bg-white px-6 py-3.5 text-sm font-semibold text-ink-800 transition-colors hover:border-brand-200 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                        Minta akses kader
                    </a>
                </div>

                <p class="mt-6 inline-flex items-center gap-1.5 text-xs text-ink-500">
                    <?php echo sok_icon('lock', 'h-3.5 w-3.5'); ?>
                    Hasil bersifat informatif, bukan diagnosis. Keputusan klinis tetap pada tenaga kesehatan.
                </p>
            </div>

            <div class="relative">
                <div class="absolute -inset-4 rounded-3xl bg-brand-500/5 blur-2xl" aria-hidden="true"></div>
                <figure class="relative overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-lift">
                    <div aria-hidden="true">
                        <div class="flex items-center justify-between border-b border-ink-200 bg-ink-50 px-5 py-3">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-7 w-7 items-center justify-center rounded-md bg-brand-500 text-xs font-bold text-white">S</span>
                                <span class="text-sm font-bold text-ink-900">Kalkulator Status Gizi</span>
                            </div>
                            <span class="text-[10px] font-medium text-ink-500">WHO · 0–60 bulan</span>
                        </div>
                        <div class="p-5">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Berat Badan</p>
                                    <div class="mt-1 rounded-lg border border-ink-200 bg-white px-3 py-2 text-sm font-semibold text-ink-900">11,2 <span class="text-xs font-normal text-ink-500">kg</span></div>
                                </div>
                                <div>
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Tinggi Badan</p>
                                    <div class="mt-1 rounded-lg border border-ink-200 bg-white px-3 py-2 text-sm font-semibold text-ink-900">84,5 <span class="text-xs font-normal text-ink-500">cm</span></div>
                                </div>
                            </div>
                            <div class="mt-4 grid grid-cols-4 gap-2">
                                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-2 text-center">
                                    <p class="text-[9px] font-bold uppercase tracking-wider text-emerald-700">BB/U</p>
                                    <p class="mt-0.5 text-sm font-bold text-emerald-900">-0,45</p>
                                    <p class="text-[9px] font-medium text-emerald-700">Normal</p>
                                </div>
                                <div class="rounded-lg border border-orange-200 bg-orange-50 p-2 text-center">
                                    <p class="text-[9px] font-bold uppercase tracking-wider text-orange-700">TB/U</p>
                                    <p class="mt-0.5 text-sm font-bold text-orange-900">-2,14</p>
                                    <p class="text-[9px] font-medium text-orange-700">Stunting</p>
                                </div>
                                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-2 text-center">
                                    <p class="text-[9px] font-bold uppercase tracking-wider text-emerald-700">BB/TB</p>
                                    <p class="mt-0.5 text-sm font-bold text-emerald-900">0,21</p>
                                    <p class="text-[9px] font-medium text-emerald-700">Normal</p>
                                </div>
                                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-2 text-center">
                                    <p class="text-[9px] font-bold uppercase tracking-wider text-emerald-700">IMT/U</p>
                                    <p class="mt-0.5 text-sm font-bold text-emerald-900">-0,12</p>
                                    <p class="text-[9px] font-medium text-emerald-700">Normal</p>
                                </div>
                            </div>
                            <div class="mt-4 flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50/60 p-3">
                                <?php echo sok_icon('lock', 'h-4 w-4 shrink-0 text-emerald-600'); ?>
                                <p class="text-xs text-emerald-800">Data tidak disimpan di server — perhitungan berjalan lokal.</p>
                            </div>
                        </div>
                    </div>
                    <figcaption class="border-t border-ink-200 bg-ink-50 px-3 py-1.5 text-[10px] text-ink-500">
                        Ilustrasi kalkulator. Angka bersifat contoh.
                    </figcaption>
                </figure>
            </div>
        </div>
    </div>
</section>

<!-- Akses tier -->
<section id="akses" class="scroll-mt-20 border-t border-ink-200 bg-ink-50/60 py-20 sm:py-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand-600">Akses</p>
            <h2 class="mt-3 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">Gratis untuk publik. Akses kader dikelola.</h2>
            <p class="mt-4 text-base leading-relaxed text-ink-600">Akses kader diberikan melalui puskesmas atau dinas setempat.</p>
        </div>
        <div class="mt-14 grid gap-6 lg:grid-cols-3">
            <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Publik</p>
                <p class="mt-3 text-2xl font-bold tracking-tight text-ink-900">Gratis</p>
                <p class="mt-1 text-sm text-ink-500">Tanpa akun, tanpa batas waktu.</p>
                <ul class="mt-6 space-y-3 text-sm text-ink-700">
                    <?php foreach (['Kalkulator status gizi', 'Panduan indikator WHO'] as $it): ?>
                        <li class="flex items-start gap-2.5"><?php echo sok_icon('check', 'h-4 w-4 shrink-0 text-brand-500'); ?><?php echo $it; ?></li>
                    <?php endforeach; ?>
                </ul>
                <a href="kalkulator.php" class="mt-8 inline-flex w-full items-center justify-center rounded-xl border border-ink-200 bg-white px-4 py-2.5 text-sm font-semibold text-ink-800 transition-colors hover:border-brand-200 hover:text-brand-700">Buka kalkulator</a>
            </div>
            <div class="relative rounded-2xl border-2 border-brand-500 bg-white p-6 shadow-lift">
                <span class="absolute -top-3 left-6 inline-flex items-center gap-1 rounded-full bg-brand-500 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-white">Utama</span>
                <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Kader posyandu</p>
                <p class="mt-3 text-2xl font-bold tracking-tight text-ink-900">Undangan</p>
                <p class="mt-1 text-sm text-ink-500">Diberikan melalui puskesmas atau dinas.</p>
                <ul class="mt-6 space-y-3 text-sm text-ink-700">
                    <?php foreach (['Pengukuran otomatis via perangkat', 'Kalkulasi LMS WHO + rekomendasi AI lokal', 'Data anak lengkap & riwayat', 'Laporan bulanan (PDF)'] as $it): ?>
                        <li class="flex items-start gap-2.5"><?php echo sok_icon('check', 'h-4 w-4 shrink-0 text-brand-500'); ?><?php echo $it; ?></li>
                    <?php endforeach; ?>
                </ul>
                <a href="bantuan.php#akses" class="mt-8 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-brand-600">
                    Minta akses kader
                    <?php echo sok_icon('arrow-right', 'h-3.5 w-3.5'); ?>
                </a>
            </div>
            <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-soft">
                <p class="text-xs font-semibold uppercase tracking-wider text-ink-500">Institusi</p>
                <p class="mt-3 text-2xl font-bold tracking-tight text-ink-900">Hubungi kami</p>
                <p class="mt-1 text-sm text-ink-500">Puskesmas, dinas, atau mitra.</p>
                <ul class="mt-6 space-y-3 text-sm text-ink-700">
                    <?php foreach (['Multi-posyandu & multi-wilayah', 'Pengadaan perangkat & server on-premise', 'Pendampingan penerapan', 'Dukungan integrasi data'] as $it): ?>
                        <li class="flex items-start gap-2.5"><?php echo sok_icon('check', 'h-4 w-4 shrink-0 text-brand-500'); ?><?php echo $it; ?></li>
                    <?php endforeach; ?>
                </ul>
                <a href="bantuan.php#kontak" class="mt-8 inline-flex w-full items-center justify-center rounded-xl border border-ink-200 bg-white px-4 py-2.5 text-sm font-semibold text-ink-800 transition-colors hover:border-brand-200 hover:text-brand-700">Hubungi tim</a>
            </div>
        </div>
    </div>
</section>

<!-- FAQ -->
<section class="border-t border-ink-200 bg-white py-20 sm:py-28">
    <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
        <div class="text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand-600">Pertanyaan umum</p>
            <h2 class="mt-3 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">Yang sering ditanyakan</h2>
        </div>
        <div class="mt-10 divide-y divide-ink-200 rounded-2xl border border-ink-200 bg-white">
            <?php
            $faqs = [
                ['q' => 'Apakah saya perlu menyediakan perangkat sendiri?', 'a' => 'Perangkat dan server dapat disediakan melalui tim Sok!Anak, atau menggunakan infrastruktur yang sudah ada di instansi. Untuk pengajuan pengadaan, silakan hubungi tim melalui <a href="bantuan.php#kontak" class="font-medium text-brand-600 hover:text-brand-700">halaman kontak</a>.'],
                ['q' => 'Bagaimana akurasi hasil pengukuran?', 'a' => 'Perangkat perlu dikalibrasi secara berkala agar hasil ukur tetap konsisten. Panduan dan dukungan kalibrasi tersedia melalui <a href="bantuan.php" class="font-medium text-brand-600 hover:text-brand-700">pusat bantuan</a>.'],
                ['q' => 'Model AI apa yang dipakai?', 'a' => 'Model bahasa open-source yang berjalan lokal di server instansi. Pilihan model disesuaikan dengan kapasitas server dan kebutuhan instansi. Kalkulasi status gizi <strong>tidak</strong> memakai model generatif — ia menggunakan tabel LMS WHO resmi.'],
                ['q' => 'Berapa spesifikasi server minimum?', 'a' => 'Tanpa AI lokal: 2 core CPU, 4 GB RAM, 20 GB SSD. Dengan AI lokal (model 7B): 8 core CPU, 16 GB RAM, 50 GB SSD. Stack: Linux + web server (Apache/Nginx) + PHP 8 + MySQL/MariaDB.'],
                ['q' => 'Apakah butuh koneksi internet?', 'a' => 'Tidak untuk operasional inti. Pengukuran, kalkulasi LMS WHO, rekomendasi AI, dan penyimpanan data berjalan di server instansi tanpa internet.'],
                ['q' => 'Bagaimana backup data?', 'a' => 'Data tersimpan di database lokal server instansi. Prosedur backup mengikuti kebijakan instansi masing-masing; panduan backup dan restore tersedia melalui pusat bantuan.'],
                ['q' => 'Apakah data anak aman?', 'a' => 'Data tersimpan on-premise di server instansi, tidak keluar ke cloud pihak ketiga. Akses berbasis peran dan sesi: kader hanya melihat wilayahnya, admin dapat melihat seluruh wilayah, dan riwayat aktivitas tercatat. Detail di <a href="privacy.php" class="font-medium text-brand-600 hover:text-brand-700">Kebijakan Privasi</a>.'],
                ['q' => 'Siapa administrator wilayah?', 'a' => 'Administrator ditunjuk oleh puskesmas atau dinas kesehatan setempat. Perannya antara lain menyetujui akun kader, mengatur wilayah, dan meninjau riwayat aktivitas.'],
                ['q' => 'Apakah bisa digunakan untuk beberapa posyandu atau desa?', 'a' => 'Ya. Pilot saat ini mencakup 1 desa dengan 10 posyandu. Untuk skala multi-desa atau multi-wilayah, tersedia jalur institusi dengan dukungan penerapan dan pendampingan awal.'],
                ['q' => 'Apakah Sok!Anak berbayar?', 'a' => 'Kalkulator gizi gratis untuk publik. Akses kader diberikan melalui puskesmas atau dinas. Untuk pengadaan perangkat, server on-premise, dan kerja sama institusi, silakan hubungi tim.'],
            ];
            foreach ($faqs as $f): ?>
                <details class="group p-5">
                    <summary class="flex cursor-pointer items-center justify-between gap-4 text-sm font-semibold text-ink-900 transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                        <?php echo $f['q']; ?>
                        <span class="shrink-0 text-ink-400 transition-transform group-open:rotate-45 group-open:text-brand-500"><?php echo sok_icon('plus', 'h-4 w-4'); ?></span>
                    </summary>
                    <p class="mt-3 text-sm leading-relaxed text-ink-600"><?php echo $f['a']; ?></p>
                </details>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- CTA -->
<section class="border-t border-ink-200 bg-ink-900">
    <div class="mx-auto max-w-5xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
        <div class="grid items-center gap-8 lg:grid-cols-2">
            <div>
                <h2 class="text-2xl font-bold tracking-tight text-white sm:text-3xl">Siap membawa posyandu Anda ke sistem on-premise?</h2>
                <p class="mt-3 max-w-lg text-sm leading-relaxed text-white/70 sm:text-base">Diawali dari pilot di 1 desa dengan 10 posyandu. Ajukan akses, atau coba kalkulator gizi terlebih dahulu.</p>
            </div>
            <div class="flex flex-col gap-3 sm:flex-row lg:justify-end">
                <a href="bantuan.php#akses" class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-500 px-6 py-3 text-sm font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2 focus-visible:ring-offset-ink-900">
                    Minta akses kader
                    <?php echo sok_icon('arrow-right', 'h-4 w-4'); ?>
                </a>
                <a href="kalkulator.php" class="inline-flex items-center justify-center rounded-xl border border-white/25 px-6 py-3 text-sm font-semibold text-white transition-colors hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-white/50 focus-visible:ring-offset-2 focus-visible:ring-offset-ink-900">Coba kalkulator</a>
            </div>
        </div>
    </div>
</section>

<!-- Structured data (schema.org) untuk SEO -->
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "SoftwareApplication",
  "name": "Sok!Anak",
  "applicationCategory": "HealthApplication",
  "operatingSystem": "Linux (on-premise, PHP)",
  "description": "Sistem observasi kesehatan anak berbasis IoT dan AI on-premise: timbangan dan pengukur tinggi otomatis, kalkulasi status gizi dengan LMS WHO resmi, rekomendasi oleh model AI open-source lokal, dan data tersimpan di infrastruktur instansi.",
  "featureList": [
    "Timbangan dan pengukur tinggi otomatis",
    "Kalkulasi status gizi dengan LMS WHO resmi",
    "Rekomendasi oleh model AI open-source lokal",
    "Data on-premise di infrastruktur instansi",
    "Laporan bulanan PDF"
  ],
  "offers": [
    { "@type": "Offer", "name": "Publik", "price": "0", "priceCurrency": "IDR", "description": "Akses kalkulator status gizi tanpa akun." },
    { "@type": "Offer", "name": "Kader", "description": "Akses terbatas, diberikan melalui puskesmas atau dinas setempat." },
    { "@type": "Offer", "name": "Institusi", "description": "Kerja sama institusi termasuk pengadaan perangkat dan server on-premise." }
  ],
  "publisher": {
    "@type": "Organization",
    "name": "Sok!Anak",
    "url": "https://sokanak.id",
    "email": "sokanak@ricalnet.my.id"
  }
}
</script>

<?php include 'includes/footer.php'; ?>