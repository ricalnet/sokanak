<?php
/**
 * privacy.php — Sok!Anak
 *
 * Halaman publik Kebijakan Privasi. Berisi 10 section (ringkasan, data,
 * tujuan, penyimpanan, berbagi, hak, retensi, perlindungan anak,
 * perubahan, kontak), TOC (desktop sticky + mobile collapsible),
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
 * UU PDP atau regulasi lokal, konsultasikan dengan penasihat hukum
 * instansi.
 */

$page_title = "Kebijakan Privasi";
$page_description = "Kebijakan Privasi Sok!Anak — bagaimana data anak, kader, dan instansi dikumpulkan, disimpan, dan dilindungi di infrastruktur on-premise instansi.";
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
            'lock'          => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>',
            'server'        => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"/></svg>',
            'eye'           => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>',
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
    'ringkasan'   => 'Ringkasan Singkat',
    'data'        => 'Data yang Dikumpulkan',
    'tujuan'      => 'Tujuan Penggunaan Data',
    'penyimpanan' => 'Penyimpanan & Keamanan',
    'berbagi'     => 'Berbagi Data',
    'hak'         => 'Hak Anda',
    'retensi'     => 'Retensi Data',
    'anak'        => 'Perlindungan Anak',
    'perubahan'   => 'Perubahan Kebijakan',
    'kontak'      => 'Hubungi Kami',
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
                Kebijakan Privasi
            </h1>
            <p class="mx-auto mt-4 max-w-xl text-base leading-relaxed text-ink-600 sm:text-lg">
                Bagaimana Sok!Anak mengumpulkan, menyimpan, dan melindungi data anak, kader, dan instansi.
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
                            Ada pertanyaan tentang privasi? <a href="mailto:sokanak@ricalnet.my.id?subject=Pertanyaan%20Privasi%20Sok!Anak" class="font-semibold text-brand-600 hover:text-brand-700">Hubungi kami</a>.
                        </p>
                    </div>
                </nav>
            </aside>

            <!-- Artikel kebijakan -->
            <article class="mx-auto w-full max-w-3xl space-y-12 text-sm leading-relaxed text-ink-700 sm:text-base">

                <section id="ringkasan" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">1. Ringkasan Singkat</h2>
                    <div class="mt-4 rounded-xl border-l-4 border-brand-500 bg-brand-50/50 p-4">
                        <p class="text-ink-800">
                            <strong>Singkatnya:</strong> Sok!Anak berjalan di server instansi Anda (puskesmas, dinas, atau posyandu). Kami tidak menyimpan data anak di cloud pihak ketiga. Data hanya berpindah dari perangkat pengukuran ke server lokal instansi Anda.
                        </p>
                    </div>
                    <p class="mt-4">
                        Dokumen ini menjelaskan secara rinci data apa yang dikumpulkan, untuk apa, bagaimana disimpan, dan hak-hak Anda sebagai subjek data atau perwakilan instansi.
                    </p>
                </section>

                <section id="data" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">2. Data yang Dikumpulkan</h2>
                    <p class="mt-4">Sok!Anak menyimpan tiga kategori data:</p>

                    <div class="mt-6 space-y-4">
                        <div class="rounded-xl border border-ink-200 bg-white p-4">
                            <div class="flex items-start gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
                                    <?php echo sok_icon('book-open', 'h-5 w-5'); ?>
                                </div>
                                <div>
                                    <h3 class="text-sm font-semibold text-ink-900">Data anak</h3>
                                    <p class="mt-1 text-sm text-ink-600">Nama, NIK, nomor KK, tanggal lahir, jenis kelamin, nama &amp; NIK orang tua/wali, nomor HP, alamat (RW/desa/kecamatan), foto pengukuran, dan riwayat pengukuran antropometri (berat, tinggi, lingkar kepala, lingkar lengan).</p>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-xl border border-ink-200 bg-white p-4">
                            <div class="flex items-start gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-ink-100 text-ink-700">
                                    <?php echo sok_icon('eye', 'h-5 w-5'); ?>
                                </div>
                                <div>
                                    <h3 class="text-sm font-semibold text-ink-900">Data kader / pengguna</h3>
                                    <p class="mt-1 text-sm text-ink-600">Username, password (hash, tidak bisa dibaca), nama lengkap, desa &amp; kecamatan kerja, peran (kader/admin), waktu login terakhir, dan riwayat aktivitas (audit log).</p>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-xl border border-ink-200 bg-white p-4">
                            <div class="flex items-start gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                                    <?php echo sok_icon('server', 'h-5 w-5'); ?>
                                </div>
                                <div>
                                    <h3 class="text-sm font-semibold text-ink-900">Data teknis</h3>
                                    <p class="mt-1 text-sm text-ink-600">Alamat IP, user agent browser, dan timestamp saat login/aktivitas. Digunakan untuk keamanan dan audit.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section id="tujuan" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">3. Tujuan Penggunaan Data</h2>
                    <p class="mt-4">Data digunakan hanya untuk:</p>
                    <ul class="mt-4 space-y-2">
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Memantau tumbuh kembang anak (kalkulasi Z-score berdasarkan standar WHO).</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Membuat laporan bulanan untuk puskesmas atau dinas setempat.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Menghasilkan rekomendasi AI untuk intervensi gizi (jika fitur AI aktif).</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Menjaga keamanan akun (rate limit login, audit trail).</span>
                        </li>
                    </ul>
                    <p class="mt-4">Data tidak digunakan untuk iklan, profiling komersial, atau dijual ke pihak lain.</p>
                </section>

                <section id="penyimpanan" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">4. Penyimpanan &amp; Keamanan</h2>
                    <p class="mt-4">
                        Sok!Anak berjalan <strong>on-premise</strong>. Artinya:
                    </p>
                    <ul class="mt-4 space-y-2">
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Data tersimpan di server instansi Anda (puskesmas, dinas, atau posyandu), bukan di cloud pihak ketiga.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Tidak ada transfer data ke luar infrastruktur instansi tanpa persetujuan eksplisit.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span>Backup data mengikuti kebijakan instansi masing-masing.</span>
                        </li>
                    </ul>

                    <div class="mt-6 rounded-xl border-l-4 border-brand-500 bg-brand-50/50 p-4">
                        <p class="text-sm text-ink-800">
                            <strong>Catatan:</strong> Sok!Anak tidak menjamin keamanan absolut (tidak ada sistem yang bisa). Kami menyediakan tools dan konfigurasi aman (prepared statements, CSRF, rate limit, password hashing, akses berbasis peran, audit log). Keamanan operasional (backup, akses fisik server, update OS) menjadi tanggung jawab instansi.
                        </p>
                    </div>
                </section>

                <section id="berbagi" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">5. Berbagi Data</h2>
                    <p class="mt-4">Kami tidak menjual atau menyewakan data. Data hanya dapat diakses oleh:</p>
                    <ul class="mt-4 space-y-2">
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span><strong>Kader</strong> — hanya untuk desa/wilayah kerjanya.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span><strong>Admin instansi</strong> — untuk seluruh wilayah instansinya.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 inline-flex h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500"></span>
                            <span><strong>Tenaga kesehatan</strong> — saat melakukan tindak lanjut (rujukan, konsultasi).</span>
                        </li>
                    </ul>
                    <p class="mt-4">Berbagi data ke pihak eksternal (di luar instansi) hanya dilakukan dengan persetujuan eksplisit instansi Anda, atau jika diwajibkan oleh hukum yang berlaku.</p>
                </section>

                <section id="hak" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">6. Hak Anda</h2>
                    <p class="mt-4">Sebagai orang tua/wali atau perwakilan instansi, Anda berhak:</p>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div class="rounded-lg border border-ink-200 bg-white p-3">
                            <p class="text-sm font-semibold text-ink-900">Akses data</p>
                            <p class="mt-1 text-xs text-ink-600">Meminta salinan data anak Anda yang tersimpan.</p>
                        </div>
                        <div class="rounded-lg border border-ink-200 bg-white p-3">
                            <p class="text-sm font-semibold text-ink-900">Koreksi</p>
                            <p class="mt-1 text-xs text-ink-600">Memperbaiki data yang tidak akurat (nama, tanggal lahir, alamat).</p>
                        </div>
                        <div class="rounded-lg border border-ink-200 bg-white p-3">
                            <p class="text-sm font-semibold text-ink-900">Hapus</p>
                            <p class="mt-1 text-xs text-ink-600">Meminta penghapusan data sesuai kebijakan instansi.</p>
                        </div>
                        <div class="rounded-lg border border-ink-200 bg-white p-3">
                            <p class="text-sm font-semibold text-ink-900">Keberatan</p>
                            <p class="mt-1 text-xs text-ink-600">Mengajukan keberatan atas penggunaan data tertentu.</p>
                        </div>
                    </div>
                    <p class="mt-4">
                        Permintaan dapat diajukan ke admin instansi Anda (koordinator posyandu atau puskesmas). Jika tidak terpenuhi, hubungi kami melalui <a href="mailto:sokanak@ricalnet.my.id?subject=Permintaan%20Hak%20Privasi%20Sok!Anak" class="font-semibold text-brand-600 hover:text-brand-700">email</a>.
                    </p>
                </section>

                <section id="retensi" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">7. Retensi Data</h2>
                    <p class="mt-4">
                        Data anak dan pengukuran disimpan selama anak masih aktif terpantau di posyandu, atau sesuai kebijakan instansi. Data kader disimpan selama akun aktif, dan setelahnya (dalam status nonaktif) untuk keperluan audit.
                    </p>
                    <p class="mt-4">
                        Log aktivitas dan IP address disimpan maksimal 90 hari, kecuali diperlukan lebih lama untuk investigasi keamanan.
                    </p>
                </section>

                <section id="anak" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">8. Perlindungan Anak</h2>
                    <p class="mt-4">
                        Data yang diproses Sok!Anak adalah data anak di bawah usia 5 tahun (0–60 bulan). Data ini diproses untuk kepentingan kesehatan anak (deteksi dini stunting dan malnutrisi) dan hanya dapat diakses oleh petugas posyandu, tenaga kesehatan, dan orang tua/wali yang berwenang.
                    </p>
                    <p class="mt-4">
                        Orang tua/wali berhak mengakses, mengoreksi, atau meminta penghapusan data anak mereka kapan saja melalui koordinator posyandu atau admin instansi.
                    </p>
                </section>

                <section id="perubahan" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">9. Perubahan Kebijakan</h2>
                    <p class="mt-4">
                        Kebijakan ini dapat diperbarui. Perubahan signifikan akan diumumkan melalui email ke admin instansi atau banner di aplikasi. Tanggal "terakhir diperbarui" di bagian atas menunjukkan versi terbaru.
                    </p>
                </section>

                <section id="kontak" class="scroll-mt-20">
                    <h2 class="text-xl font-bold tracking-tight text-ink-900 sm:text-2xl">10. Hubungi Kami</h2>
                    <p class="mt-4">
                        Untuk pertanyaan, keberatan, atau permintaan terkait privasi, hubungi:
                    </p>
                    <div class="mt-4 rounded-xl border border-ink-200 bg-ink-50 p-4">
                        <p class="text-sm text-ink-600">Email</p>
                        <a href="mailto:sokanak@ricalnet.my.id?subject=Pertanyaan%20Privasi%20Sok!Anak" class="mt-0.5 block break-all text-sm font-semibold text-brand-600 hover:text-brand-700">sokanak@ricalnet.my.id</a>
                        <p class="mt-3 text-sm text-ink-600">Alamat</p>
                        <p class="mt-0.5 text-sm font-semibold text-ink-900">Desa Sukarame, Kec. Pacet, Bandung, Indonesia</p>
                        <p class="mt-3 text-sm text-ink-600">Jam operasional</p>
                        <p class="mt-0.5 text-sm font-semibold text-ink-900">Senin–Jumat, 09.00-18.00 WIB</p>
                    </div>
                </section>

                <!-- Disclaimer legal -->
                <section class="rounded-xl border border-ink-200 bg-ink-50 p-4 text-xs leading-relaxed text-ink-600">
                    <p>
                        Dokumen ini bersifat informatif. Untuk kepatuhan terhadap UU Perlindungan Data Pribadi (UU PDP) atau regulasi lokal lainnya, konsultasikan dengan penasihat hukum instansi Anda. Sok!Anak menyediakan tools untuk kepatuhan, tetapi tanggung jawab akhir sebagai pengendali data ada pada instansi.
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