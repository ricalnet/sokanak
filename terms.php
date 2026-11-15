<?php
/**
 * terms.php — Sok!Anak
 *
 * Halaman publik Syarat & Ketentuan. Berisi 10 section (penerimaan, akses,
 * penggunaan, larangan, disclaimer medis, data, batasan tanggung jawab,
 * perubahan, hukum, kontak), TOC (desktop sticky + mobile collapsible),
 * active-section highlight, dan back navigation.
 *
 * Dependensi:
 *  - includes/header.php / footer.php : layout publik.
 *  - sok_icon()                       : dari includes/svg_icons.php.
 *
 * Catatan implementasi:
 *  - TOC mobile memakai <details>; auto-close SETELAH scroll selesai
 *    (event `scrollend`, fallback setTimeout) agar tidak memicu layout
 *    shift mid-smooth-scroll.
 *  - Active TOC highlight via scroll listener + rAF throttle; memakai
 *    `aria-current="location"` pada link yang aktif.
 *  - Behavior via addEventListener (bukan inline onclick) untuk
 *    future-proof CSP strict tanpa 'unsafe-inline'.
 *  - Back button dideteksi via document.referrer same-origin (lebih
 *    reliable dari history.length untuk tab baru dengan about:blank).
 *  - <noscript> menyembunyikan back button saat JS disabled.
 *
 * Konten legal bersifat informatif, bukan nasihat hukum. Untuk kepatuhan
 * regulasi lokal, konsultasikan dengan penasihat hukum instansi.
 */

$page_title = "Syarat & Ketentuan";
$page_description = "Syarat & Ketentuan penggunaan Sok!Anak — hak, kewajiban, dan batasan penggunaan platform untuk kader, admin instansi, dan mitra.";
include 'includes/header.php';

// ============================================================
// Helper ikon
// ============================================================
if (!function_exists('sok_icon')) {
    function sok_icon(string $name, string $class = 'h-4 w-4'): string
    {
        $c = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');
        $icons = [
            'shield-check'  => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>',
            'book-open'     => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>',
            'user-check'    => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            'alert'         => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>',
            'lock'          => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>',
            'server'        => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"/></svg>',
            'check-circle'  => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            'arrow-left'    => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>',
            'chevron-down'  => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>',
            'list'          => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>',
        ];
        return $icons[$name] ?? '';
    }
}

$last_updated = '15 November 2026';

// Peta TOC: id section => label tampil. Urutan di sini = urutan section.
$toc = [
    'penerimaan'    => 'Penerimaan Ketentuan',
    'akses'         => 'Akses & Akun',
    'penggunaan'    => 'Penggunaan yang Diizinkan',
    'larangan'      => 'Yang Tidak Boleh Dilakukan',
    'medis'         => 'Bukan Pengganti Diagnosis Medis',
    'data'          => 'Data & Kepemilikan',
    'tanggungjawab' => 'Batasan Tanggung Jawab',
    'perubahan'     => 'Perubahan Ketentuan',
    'hukum'         => 'Hukum yang Berlaku',
    'kontak'        => 'Hubungi Kami',
];
?>

<!-- Hero -->
<section class="border-b border-ink-200 bg-ink-50">
    <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-3xl text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-brand-700 shadow-soft">
                <span class="inline-flex h-1.5 w-1.5 rounded-full bg-brand-500"></span>
                Legal
            </span>
            <h1 class="mt-6 text-3xl font-extrabold tracking-tight text-ink-900 sm:text-4xl lg:text-5xl">
                Syarat &amp; Ketentuan
            </h1>
            <p class="mx-auto mt-4 max-w-xl text-base leading-relaxed text-ink-600 sm:text-lg">
                Hak, kewajiban, dan batasan penggunaan platform Sok!Anak.
            </p>
            <p class="mt-6 inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-xs text-ink-500 ring-1 ring-ink-200">
                Terakhir diperbarui: <time datetime="2026-11-15"><?php echo $last_updated; ?></time>
            </p>
        </div>
    </div>
</section>

<!-- Content: TOC + artikel -->
<section class="bg-white py-16 sm:py-20">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">

        <!-- TOC mobile: <details> collapsible -->
        <details class="group mb-8 rounded-xl border border-ink-200 bg-white lg:hidden">
            <summary class="flex cursor-pointer items-center justify-between gap-4 rounded-t-xl px-4 py-3 text-sm font-semibold text-ink-900 transition-colors hover:bg-ink-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                <span class="flex items-center gap-2">
                    <?php echo sok_icon('list', 'h-4 w-4 text-ink-500'); ?>
                    Daftar Isi
                    <span class="ml-1 rounded-full bg-ink-100 px-2 py-0.5 text-[11px] font-medium text-ink-600"><?php echo count($toc); ?> bagian</span>
                </span>
                <span class="shrink-0 text-ink-400 transition-transform group-open:rotate-180">
                    <?php echo sok_icon('chevron-down', 'h-4 w-4'); ?>
                </span>
            </summary>
            <nav class="border-t border-ink-100 px-4 py-3" aria-label="Daftar isi (mobile)">
                <ul class="space-y-1 text-sm">
                    <?php $i = 1; foreach ($toc as $id => $label): ?>
                        <li>
                            <a href="#<?php echo $id; ?>" data-toc-close data-toc-link class="group flex items-start gap-2 rounded-md px-2 py-1 text-ink-600 transition-colors hover:bg-ink-50 hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded bg-ink-100 text-[10px] font-semibold text-ink-500 group-hover:bg-brand-50 group-hover:text-brand-600"><?php echo $i; ?></span>
                                <span><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></span>
                            </a>
                        </li>
                    <?php $i++; endforeach; ?>
                </ul>
            </nav>
        </details>

        <div class="grid gap-10 lg:grid-cols-[240px_1fr] lg:gap-16">

            <!-- TOC desktop (sticky) -->
            <aside class="hidden lg:block">
                <nav class="sticky top-24" aria-label="Daftar isi">
                    <p class="mb-3 text-xs font-semibold uppercase tracking-wider text-ink-500">Daftar Isi</p>
                    <ul class="space-y-1.5 text-sm">
                        <?php $i = 1; foreach ($toc as $id => $label): ?>
                            <li>
                                <a href="#<?php echo $id; ?>" data-toc-link class="group flex items-start gap-2 rounded-md px-2 py-1 text-ink-600 transition-colors hover:bg-ink-50 hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                    <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded bg-ink-100 text-[10px] font-semibold text-ink-500 group-hover:bg-brand-50 group-hover:text-brand-600"><?php echo $i; ?></span>
                                    <span><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></span>
                                </a>
                            </li>
                        <?php $i++; endforeach; ?>
                    </ul>
                    <div class="mt-6 rounded-xl border border-ink-200 bg-ink-50 p-3">
                        <p class="text-xs leading-relaxed text-ink-600">
                            Butuh klarifikasi? <a href="mailto:sokanak@ricalnet.my.id?subject=Pertanyaan%20Syarat%20Ketentuan%20Sok!Anak" class="font-semibold text-brand-600 hover:text-brand-700">Hubungi kami</a>.
                        </p>
                    </div>
                </nav>
            </aside>

            <!-- Artikel ketentuan -->
            <article class="mx-auto w-full max-w-3xl space-y-12 text-sm leading-relaxed text-ink-700 sm:text-base">

                <section id="penerimaan" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">1. Penerimaan Ketentuan</h2>
                    <p class="mt-4">
                        Dengan mengakses atau menggunakan Sok!Anak ("Platform"), Anda menyetujui Syarat &amp; Ketentuan ini. Jika Anda tidak setuju, mohon tidak menggunakan Platform.
                    </p>
                    <p class="mt-4">
                        Platform ini disediakan untuk instansi kesehatan (puskesmas, dinas, posyandu) dan kader yang ditunjuk. Akses tidak diberikan secara self-service — akses kader diberikan melalui puskesmas atau dinas setempat.
                    </p>
                </section>

                <section id="akses" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">2. Akses &amp; Akun</h2>
                    <p class="mt-4">Terkait akun Anda:</p>
                    <ul class="mt-4 space-y-2">
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Anda bertanggung jawab menjaga kerahasiaan username dan password.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Jangan bagikan akun ke orang lain. Setiap kader memiliki akun pribadi.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Laporkan segera jika Anda mencurigai akun diakses tanpa izin.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Admin instansi berhak menonaktifkan akun yang melanggar ketentuan.</span>
                        </li>
                    </ul>
                </section>

                <section id="penggunaan" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">3. Penggunaan yang Diizinkan</h2>
                    <p class="mt-4">Platform ini dirancang untuk:</p>
                    <ul class="mt-4 space-y-2">
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Mencatat identitas anak dan riwayat pengukuran antropometri di posyandu.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Menghitung status gizi berdasarkan standar WHO (LMS).</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Menghasilkan laporan bulanan untuk puskesmas atau dinas.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Menghasilkan rekomendasi AI untuk intervensi gizi (jika fitur AI aktif).</span>
                        </li>
                    </ul>
                </section>

                <section id="larangan" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">4. Yang Tidak Boleh Dilakukan</h2>
                    <p class="mt-4">Anda tidak boleh:</p>
                    <div class="mt-4 space-y-3">
                        <div class="rounded-lg border border-red-200 bg-red-50 p-3">
                            <p class="text-sm font-semibold text-red-900">Menyalahgunakan akses</p>
                            <p class="mt-1 text-xs text-red-800">Mengakses data anak di luar wilayah kerja, atau menggunakan akun orang lain.</p>
                        </div>
                        <div class="rounded-lg border border-red-200 bg-red-50 p-3">
                            <p class="text-sm font-semibold text-red-900">Memalsukan data</p>
                            <p class="mt-1 text-xs text-red-800">Menginput pengukuran atau identitas yang tidak akurat untuk keperluan tertentu.</p>
                        </div>
                        <div class="rounded-lg border border-red-200 bg-red-50 p-3">
                            <p class="text-sm font-semibold text-red-900">Menjual atau membagikan data</p>
                            <p class="mt-1 text-xs text-red-800">Menjual, menyewakan, atau membagikan data anak ke pihak yang tidak berwenang.</p>
                        </div>
                        <div class="rounded-lg border border-red-200 bg-red-50 p-3">
                            <p class="text-sm font-semibold text-red-900">Merusak sistem</p>
                            <p class="mt-1 text-xs text-red-800">Mencoba mengakses, memodifikasi, atau merusak bagian sistem yang bukan hak Anda.</p>
                        </div>
                        <div class="rounded-lg border border-red-200 bg-red-50 p-3">
                            <p class="text-sm font-semibold text-red-900">Menggunakan untuk tujuan komersial</p>
                            <p class="mt-1 text-xs text-red-800">Menggunakan Platform atau datanya untuk iklan, produk komersial, atau tujuan di luar kesehatan anak.</p>
                        </div>
                    </div>
                </section>

                <section id="medis" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">5. Bukan Pengganti Diagnosis Medis</h2>
                    <div class="mt-4 rounded-xl border-l-4 border-amber-500 bg-amber-50 p-4">
                        <p class="text-sm font-semibold text-amber-900">Penting</p>
                        <p class="mt-1 text-sm text-amber-800">
                            Sok!Anak membantu pemantauan tumbuh kembang, <strong>tetapi bukan pengganti diagnosis atau konsultasi medis</strong>. Keputusan klinis (diagnosis stunting, intervensi gizi, rujukan) tetap pada dokter atau tenaga kesehatan yang berwenang.
                        </p>
                    </div>
                    <p class="mt-4">
                        Status gizi (Z-score) dihitung berdasarkan tabel WHO dan bersifat informatif. Rekomendasi AI bersifat saran, bukan instruksi. Selalu verifikasi dengan tenaga kesehatan sebelum mengambil tindakan medis.
                    </p>
                </section>

                <section id="data" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">6. Data &amp; Kepemilikan</h2>
                    <p class="mt-4">
                        Data yang Anda input adalah milik instansi Anda (puskesmas, dinas, atau posyandu). Sok!Anak tidak mengklaim kepemilikan atas data Anda.
                    </p>
                    <ul class="mt-4 space-y-2">
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Data disimpan di server instansi Anda (on-premise).</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Backup dan retensi data menjadi tanggung jawab instansi.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Detail tentang data dan privasi diatur dalam <a href="privacy.php" class="font-semibold text-brand-600 hover:text-brand-700">Kebijakan Privasi</a>.</span>
                        </li>
                    </ul>
                </section>

                <section id="tanggungjawab" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">7. Batasan Tanggung Jawab</h2>
                    <p class="mt-4">
                        Sok!Anak menyediakan perangkat lunak untuk memantau tumbuh kembang anak. Kami berusaha menjaga kualitas, keamanan, dan ketersediaan sistem, namun <strong>tidak menjamin</strong>:
                    </p>
                    <ul class="mt-4 space-y-2">
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Sistem bebas dari kesalahan (bug) atau gangguan.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Hasil Z-score atau rekomendasi AI 100% akurat di setiap kasus.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Ketersediaan 100% (downtime bisa terjadi untuk maintenance atau force majeure).</span>
                        </li>
                    </ul>
                    <p class="mt-4">
                        Keputusan medis dan tindak lanjut klinis tetap menjadi tanggung jawab tenaga kesehatan dan instansi. Operasional server (backup, update OS, akses fisik) menjadi tanggung jawab instansi.
                    </p>
                </section>

                <section id="perubahan" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">8. Perubahan Ketentuan</h2>
                    <p class="mt-4">
                        Kami dapat memperbarui Syarat &amp; Ketentuan ini. Perubahan signifikan akan diumumkan melalui email ke admin instansi atau banner di aplikasi. Tanggal "terakhir diperbarui" di bagian atas menunjukkan versi terbaru.
                    </p>
                    <p class="mt-4">
                        Penggunaan Platform setelah perubahan berarti Anda menyetujui ketentuan yang diperbarui.
                    </p>
                </section>

                <section id="hukum" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">9. Hukum yang Berlaku</h2>
                    <p class="mt-4">
                        Syarat &amp; Ketentuan ini diatur oleh hukum yang berlaku di Republik Indonesia. Setiap sengketa akan diupayakan diselesaikan secara musyawarah terlebih dahulu sebelum menempuh jalur hukum.
                    </p>
                </section>

                <section id="kontak" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">10. Hubungi Kami</h2>
                    <p class="mt-4">
                        Untuk pertanyaan tentang Syarat &amp; Ketentuan ini:
                    </p>
                    <div class="mt-4 rounded-xl border border-ink-200 bg-ink-50 p-4">
                        <p class="text-sm text-ink-600">Email</p>
                        <a href="mailto:sokanak@ricalnet.my.id?subject=Pertanyaan%20Syarat%20Ketentuan%20Sok!Anak" class="mt-0.5 block break-all text-sm font-semibold text-brand-600 hover:text-brand-700">sokanak@ricalnet.my.id</a>
                        <p class="mt-3 text-sm text-ink-600">Alamat</p>
                        <p class="mt-0.5 text-sm font-semibold text-ink-900">Desa Sukarame, Kec. Pacet, Bandung, Indonesia</p>
                        <p class="mt-3 text-sm text-ink-600">Jam operasional</p>
                        <p class="mt-0.5 text-sm font-semibold text-ink-900">Senin–Jumat, 09.00-18.00 WIB</p>
                    </div>
                </section>

                <!-- Disclaimer legal -->
                <section class="rounded-xl border border-ink-200 bg-ink-50 p-4 text-xs leading-relaxed text-ink-600">
                    <p>
                        Dokumen ini bersifat informatif. Untuk kepatuhan hukum di wilayah Anda, konsultasikan dengan penasihat hukum instansi. Sok!Anak menyediakan tools untuk kepatuhan, tetapi tanggung jawab akhir ada pada instansi.
                    </p>
                </section>

                <!-- Navigasi kembali -->
                <div class="flex flex-col gap-3 border-t border-ink-200 pt-8 sm:flex-row sm:items-center sm:justify-between">
                    <button type="button" id="sokBackBtn" class="js-only inline-flex items-center gap-2 rounded-md px-2 -mx-2 py-1 -my-1 text-sm font-semibold text-ink-600 transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                        <?php echo sok_icon('arrow-left', 'h-4 w-4'); ?>
                        Kembali
                    </button>
                    <a href="index.php" class="inline-flex items-center gap-1.5 rounded-md px-2 -mx-2 py-1 -my-1 text-sm text-ink-500 transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                        Ke beranda
                    </a>
                </div>
            </article>
        </div>
    </div>
</section>

<!-- Sembunyikan back button saat JS disabled (fallback: link "Ke beranda"). -->
<noscript><style>.js-only{display:none!important}</style></noscript>

<script>
(function () {
    'use strict';

    // Back navigation: pakai document.referrer same-origin (lebih reliable
    // dari history.length untuk tab baru dengan about:blank).
    window.sokLegalGoBack = function () {
        var canGoBack = false;
        try {
            if (document.referrer) {
                var ref = new URL(document.referrer);
                canGoBack = (ref.origin === window.location.origin);
            }
        } catch (e) { /* referrer malformed → fallback */ }

        if (canGoBack && window.history.length > 1) {
            window.history.back();
        } else {
            window.location.href = 'index.php';
        }
    };

    var backBtn = document.getElementById('sokBackBtn');
    if (backBtn) {
        backBtn.addEventListener('click', window.sokLegalGoBack);
    }

    // TOC mobile: auto-close SETELAH scroll selesai agar tidak memicu
    // layout shift mid-smooth-scroll. Event `scrollend` (Chrome 114+,
    // Firefox 109+, Safari 17.4+); fallback setTimeout(800ms).
    document.querySelectorAll('[data-toc-close]').forEach(function (link) {
        link.addEventListener('click', function () {
            var details = this.closest('details');
            if (!details || !details.hasAttribute('open')) return;

            var closed = false;
            var close = function () {
                if (closed) return;
                closed = true;
                details.removeAttribute('open');
                window.removeEventListener('scrollend', close);
            };

            window.addEventListener('scrollend', close, { once: true });
            setTimeout(close, 800);
        });
    });

    // Active TOC highlight via scroll + rAF throttle. Threshold 120px agar
    // highlight berganti saat judul section mendekati top viewport.
    var sections = Array.prototype.slice.call(document.querySelectorAll('article section[id]'));
    var tocLinks = document.querySelectorAll('[data-toc-link]');
    if (!sections.length || !tocLinks.length) return;

    var BASE = 'group flex items-start gap-2 rounded-md px-2 py-1 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2';
    var DEFAULT_CLS = BASE + ' text-ink-600 hover:bg-ink-50 hover:text-brand-600';
    var ACTIVE_CLS  = BASE + ' bg-brand-50 text-brand-700 font-semibold';
    var THRESHOLD = 120;

    function updateActive() {
        var activeId = sections[0].id;
        for (var i = 0; i < sections.length; i++) {
            if (sections[i].getBoundingClientRect().top <= THRESHOLD) {
                activeId = sections[i].id;
            } else {
                break;
            }
        }
        tocLinks.forEach(function (l) {
            var isActive = l.getAttribute('href') === '#' + activeId;
            if (isActive) {
                l.className = ACTIVE_CLS;
                l.setAttribute('aria-current', 'location');
            } else {
                l.className = DEFAULT_CLS;
                l.removeAttribute('aria-current');
            }
        });
    }

    var ticking = false;
    window.addEventListener('scroll', function () {
        if (!ticking) {
            window.requestAnimationFrame(function () {
                updateActive();
                ticking = false;
            });
            ticking = true;
        }
    }, { passive: true });

    updateActive();
})();
</script>

<?php include 'includes/footer.php'; ?>