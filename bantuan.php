<?php
/**
 * bantuan.php — Sok!Anak
 *
 * Halaman publik Pusat Bantuan: hero, statistik, kategori, panduan
 * (PDF + video), kendala & solusi, FAQ native <details>, alur akses kader,
 * kontak, dan CTA.
 *
 * Dependensi:
 *  - includes/header.php : layout publik (top nav + <main>).
 *  - includes/footer.php : footer publik + global scripts.
 *  - sok_icon()          : dari includes/svg_icons.php (di-load header).
 *
 * Konvensi:
 *  - FAQ memakai <details>/<summary> native — accessible & tanpa JS.
 *  - Semua heading kartu fitur memakai <h3> agar konsisten untuk screen
 *    reader (bukan <p> yang di-style seperti heading).
 *  - CTA email menyertakan ?subject= agar tim support langsung tahu
 *    konteks tanpa harus membaca isi email.
 */

$page_title = "Pusat Bantuan";
include 'includes/header.php';

if (!function_exists('sok_icon')) {
    function sok_icon(string $name, string $class = 'h-4 w-4'): string
    {
        $c = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');
        $icons = [
            'life-ring'       => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/><path d="M4.93 4.93l4.24 4.24m5.66 5.66l4.24 4.24m0-14.14l-4.24 4.24m-5.66 5.66l-4.24 4.24"/></svg>',
            'book-open'       => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>',
            'help-circle'     => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            'book'            => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>',
            'tools'           => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>',
            'headset'         => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12a9 9 0 0118 0m-3 9a2 2 0 01-2 2h-1a2 2 0 01-2-2v-4a2 2 0 012-2h1a2 2 0 012 2m-9 6a2 2 0 01-2-2v-4a2 2 0 012-2h1a2 2 0 012 2v4a2 2 0 01-2 2h-1z"/></svg>',
            'star'            => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/></svg>',
            'file-pdf'        => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 9h1.5m-1.5 3h3m-3 3h3"/></svg>',
            'play'            => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            'child'           => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>',
            'scale'           => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/></svg>',
            'chart-line'      => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/></svg>',
            'brain'           => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c.251.023.501.05.75.082M9.75 3.104L7.5 5.25m2.25-2.146l2.25 2.146m-6 12.75h13.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            'key'             => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>',
            'user-plus'       => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>',
            'sync'            => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>',
            'print'           => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>',
            'envelope'        => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>',
            'wifi'            => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/></svg>',
            'briefcase'       => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>',
            'chevron-down'    => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>',
            'clock'           => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            'hands-helping'   => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M7 11.5V14m0-2.5v-6a1.5 1.5 0 113 0m-3 6a1.5 1.5 0 00-3 0v2a7.5 7.5 0 0015 0v-5a1.5 1.5 0 00-3 0m-6-3V11m0-5.5v-1a1.5 1.5 0 013 0v1m0 0V11m0-5.5a1.5 1.5 0 013 0v3m0 0V11"/></svg>',
            'folder-open'     => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M5 19a2 2 0 01-2-2V7a2 2 0 012-2h4l2 2h4a2 2 0 012 2v1M5 19h14a2 2 0 002-2v-5a2 2 0 00-2-2H9a2 2 0 00-2 2v5a2 2 0 01-2 2z"/></svg>',
            'check-circle'    => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            'shield-check'    => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>',
            'download'        => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>',
            'arrow-right'     => '<svg class="' . $c . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>',
        ];
        return $icons[$name] ?? '';
    }
}
?>

<!-- Hero -->
<section class="border-b border-ink-200 bg-ink-50">
    <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8 lg:py-24">
        <div class="mx-auto max-w-3xl text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-brand-700 shadow-soft">
                <span class="inline-flex h-1.5 w-1.5 rounded-full bg-brand-500"></span>
                Pusat Bantuan
            </span>
            <h1 class="mt-6 text-3xl font-extrabold tracking-tight text-ink-900 sm:text-4xl lg:text-5xl">
                Ada yang bisa <span class="text-brand-500">kami bantu?</span>
            </h1>
            <p class="mx-auto mt-4 max-w-xl text-base leading-relaxed text-ink-600 sm:text-lg">
                Panduan, solusi kendala, dan cara menggunakan Sok!Anak. Tim support kami tersedia Senin–Jumat, 09.00-18.00 WIB.
            </p>
            <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                <a href="#panduan" class="inline-flex items-center gap-2 rounded-xl bg-brand-500 px-5 py-3 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                    <?php echo sok_icon('book-open', 'h-4 w-4'); ?>
                    Panduan penggunaan
                </a>
                <a href="#faq" class="inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-5 py-3 text-sm font-semibold text-ink-800 transition-colors hover:border-brand-200 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    <?php echo sok_icon('help-circle', 'h-4 w-4'); ?>
                    FAQ
                </a>
            </div>
        </div>
    </div>
</section>

<!-- Statistik (fakta terverifikasi) -->
<section class="border-b border-ink-200 bg-white">
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <dl class="grid grid-cols-2 gap-4 md:grid-cols-4">
            <div class="rounded-2xl border border-ink-200 bg-white p-4 text-center">
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-ink-500">Desa pilot</dt>
                <dd class="mt-1 text-2xl font-bold text-ink-900">1</dd>
            </div>
            <div class="rounded-2xl border border-ink-200 bg-white p-4 text-center">
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-ink-500">Posyandu aktif</dt>
                <dd class="mt-1 text-2xl font-bold text-ink-900">10</dd>
            </div>
            <div class="rounded-2xl border border-ink-200 bg-white p-4 text-center">
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-ink-500">Hari layanan</dt>
                <dd class="mt-1 text-base font-bold text-ink-900 sm:text-lg">Senin–Jumat</dd>
            </div>
            <div class="rounded-2xl border border-ink-200 bg-white p-4 text-center">
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-ink-500">Jam operasional</dt>
                <dd class="mt-1 text-base font-bold text-ink-900 sm:text-lg">09.00-18.00</dd>
            </div>
        </dl>
    </div>
</section>

<!-- Kategori bantuan -->
<section class="bg-white py-16 sm:py-20">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-ink-200 bg-ink-50 px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-ink-700">
                <?php echo sok_icon('folder-open', 'h-3.5 w-3.5'); ?>
                Kategori bantuan
            </span>
            <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                Pilih topik yang <span class="text-brand-500">Anda butuhkan</span>
            </h2>
            <p class="mt-3 text-base leading-relaxed text-ink-600">
                Panduan dan solusi dikelompokkan berdasarkan topik untuk memudahkan Anda.
            </p>
        </div>

        <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
            <a href="#panduan" class="group rounded-2xl border border-ink-200 bg-white p-6 transition-all hover:border-brand-200 hover:shadow-lift focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                    <?php echo sok_icon('book', 'h-6 w-6'); ?>
                </div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Panduan Penggunaan</h3>
                <p class="mt-1 text-sm leading-relaxed text-ink-600">Langkah-langkah menggunakan Sok!Anak.</p>
            </a>
            <a href="#kendala" class="group rounded-2xl border border-ink-200 bg-white p-6 transition-all hover:border-brand-200 hover:shadow-lift focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-ink-100 text-ink-700">
                    <?php echo sok_icon('tools', 'h-6 w-6'); ?>
                </div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Kendala &amp; Solusi</h3>
                <p class="mt-1 text-sm leading-relaxed text-ink-600">Atasi masalah umum aplikasi.</p>
            </a>
            <a href="#faq" class="group rounded-2xl border border-ink-200 bg-white p-6 transition-all hover:border-brand-200 hover:shadow-lift focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-ink-100 text-ink-700">
                    <?php echo sok_icon('help-circle', 'h-6 w-6'); ?>
                </div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Tanya Jawab</h3>
                <p class="mt-1 text-sm leading-relaxed text-ink-600">Pertanyaan yang sering diajukan.</p>
            </a>
            <a href="#akses" class="group rounded-2xl border border-ink-200 bg-white p-6 transition-all hover:border-brand-200 hover:shadow-lift focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                    <?php echo sok_icon('headset', 'h-6 w-6'); ?>
                </div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Akses &amp; Kontak</h3>
                <p class="mt-1 text-sm leading-relaxed text-ink-600">Cara mendapatkan akun kader.</p>
            </a>
        </div>
    </div>
</section>

<!-- Panduan + fitur utama -->
<section id="panduan" class="scroll-mt-20 border-t border-ink-200 bg-ink-50 py-16 sm:py-20">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="grid items-center gap-10 lg:grid-cols-2">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-brand-700">
                    <?php echo sok_icon('book-open', 'h-3.5 w-3.5'); ?>
                    Panduan
                </span>
                <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                    Panduan penggunaan <span class="text-brand-500">Sok!Anak</span>
                </h2>
                <p class="mt-3 text-base leading-relaxed text-ink-600">
                    Unduh panduan lengkap atau tonton video tutorial yang telah kami siapkan.
                </p>

                <div class="mt-6 space-y-3">
                    <div class="flex items-center gap-4 rounded-xl border border-ink-200 bg-white p-4 transition-colors hover:border-brand-200">
                        <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
                            <?php echo sok_icon('file-pdf', 'h-6 w-6'); ?>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-ink-900">Panduan Lengkap (PDF)</p>
                            <p class="text-xs text-ink-500">Dokumen panduan penggunaan lengkap</p>
                        </div>
                        <a href="https://cloud.ricalnet.my.id/s/RtnTkgRkZX74eFK" target="_blank" rel="noopener noreferrer"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-brand-500 px-3 py-2 text-xs font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                            <?php echo sok_icon('download', 'h-3.5 w-3.5'); ?>
                            Unduh
                        </a>
                    </div>

                    <div class="flex items-center gap-4 rounded-xl border border-ink-200 bg-white p-4 transition-colors hover:border-brand-200">
                        <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-ink-100 text-ink-700">
                            <?php echo sok_icon('play', 'h-6 w-6'); ?>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-ink-900">Video Tutorial</p>
                            <p class="text-xs text-ink-500">Tonton tutorial di YouTube</p>
                        </div>
                        <a href="https://youtube.com/@aiotsokanak" target="_blank" rel="noopener noreferrer"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-ink-200 bg-white px-3 py-2 text-xs font-semibold text-ink-800 transition-colors hover:border-brand-200 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                            <?php echo sok_icon('play', 'h-3.5 w-3.5'); ?>
                            Tonton
                        </a>
                    </div>
                </div>
            </div>

            <div>
                <span class="inline-flex items-center gap-2 rounded-full border border-ink-200 bg-white px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-ink-700">
                    <?php echo sok_icon('star', 'h-3.5 w-3.5'); ?>
                    Fitur utama
                </span>
                <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                    Fitur yang sering digunakan
                </h2>
                <p class="mt-3 text-base leading-relaxed text-ink-600">
                    Fitur-fitur utama Sok!Anak yang paling sering digunakan oleh petugas posyandu dan kader kesehatan.
                </p>

                <div class="mt-6 grid grid-cols-2 gap-3">
                    <div class="rounded-xl border border-ink-200 bg-white p-4 transition-colors hover:border-brand-200">
                        <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
                            <?php echo sok_icon('child', 'h-5 w-5'); ?>
                        </div>
                        <h3 class="mt-3 text-sm font-semibold text-ink-900">Data Anak</h3>
                        <p class="text-xs text-ink-500">Pendaftaran &amp; kelola</p>
                    </div>
                    <div class="rounded-xl border border-ink-200 bg-white p-4 transition-colors hover:border-brand-200">
                        <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
                            <?php echo sok_icon('scale', 'h-5 w-5'); ?>
                        </div>
                        <h3 class="mt-3 text-sm font-semibold text-ink-900">Pengukuran</h3>
                        <p class="text-xs text-ink-500">Otomatis &amp; akurat</p>
                    </div>
                    <div class="rounded-xl border border-ink-200 bg-white p-4 transition-colors hover:border-brand-200">
                        <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-ink-100 text-ink-700">
                            <?php echo sok_icon('chart-line', 'h-5 w-5'); ?>
                        </div>
                        <h3 class="mt-3 text-sm font-semibold text-ink-900">Monitoring</h3>
                        <p class="text-xs text-ink-500">Grafik pertumbuhan</p>
                    </div>
                    <div class="rounded-xl border border-ink-200 bg-white p-4 transition-colors hover:border-brand-200">
                        <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
                            <?php echo sok_icon('brain', 'h-5 w-5'); ?>
                        </div>
                        <h3 class="mt-3 text-sm font-semibold text-ink-900">AI Assistant</h3>
                        <p class="text-xs text-ink-500">Rekomendasi cerdas</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Kendala & solusi -->
<section id="kendala" class="scroll-mt-20 border-t border-ink-200 bg-white py-16 sm:py-20">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-ink-200 bg-ink-50 px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-ink-700">
                <?php echo sok_icon('tools', 'h-3.5 w-3.5'); ?>
                Solusi
            </span>
            <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                Kendala &amp; <span class="text-brand-500">solusi</span>
            </h2>
            <p class="mt-3 text-base leading-relaxed text-ink-600">
                Solusi untuk masalah umum yang mungkin Anda hadapi saat menggunakan Sok!Anak.
            </p>
        </div>

        <div class="mt-10 grid gap-6 md:grid-cols-2">
            <article id="lupa-password" class="scroll-mt-20 rounded-2xl border border-ink-200 bg-white p-6 transition-colors hover:border-brand-200">
                <div class="flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                        <?php echo sok_icon('key', 'h-6 w-6'); ?>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-base font-semibold text-ink-900">Lupa password</h3>
                        <p class="mt-1 text-sm leading-relaxed text-ink-600">
                            Jika Anda lupa password akun Sok!Anak, tim support kami siap membantu reset password Anda.
                        </p>
                        <div class="mt-4 rounded-xl border border-ink-200 bg-ink-50 p-3">
                            <div class="flex items-center gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white text-brand-600 border border-ink-200">
                                    <?php echo sok_icon('envelope', 'h-4 w-4'); ?>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-medium text-ink-500">Email support</p>
                                    <a href="mailto:sokanak@ricalnet.my.id" class="block break-all text-sm font-semibold text-ink-900 hover:text-brand-600">sokanak@ricalnet.my.id</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </article>

            <article class="rounded-2xl border border-ink-200 bg-white p-6 transition-colors hover:border-brand-200">
                <div class="flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-ink-100 text-ink-700">
                        <?php echo sok_icon('user-plus', 'h-6 w-6'); ?>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-base font-semibold text-ink-900">Masalah pendaftaran akun</h3>
                        <p class="mt-1 text-sm leading-relaxed text-ink-600">
                            Kendala saat mendaftar atau verifikasi akun? Hubungi koordinator posyandu atau tim IT support.
                        </p>
                        <div class="mt-4 grid grid-cols-2 gap-2">
                            <div class="rounded-lg border border-ink-200 bg-ink-50 p-3 text-center">
                                <div class="mx-auto flex h-8 w-8 items-center justify-center rounded-md bg-white text-ink-700 border border-ink-200">
                                    <?php echo sok_icon('briefcase', 'h-4 w-4'); ?>
                                </div>
                                <p class="mt-2 text-xs font-medium text-ink-900">Koordinator wilayah</p>
                            </div>
                            <div class="rounded-lg border border-ink-200 bg-ink-50 p-3 text-center">
                                <div class="mx-auto flex h-8 w-8 items-center justify-center rounded-md bg-white text-ink-700 border border-ink-200">
                                    <?php echo sok_icon('headset', 'h-4 w-4'); ?>
                                </div>
                                <p class="mt-2 text-xs font-medium text-ink-900">IT support</p>
                            </div>
                        </div>
                    </div>
                </div>
            </article>

            <article class="rounded-2xl border border-ink-200 bg-white p-6 transition-colors hover:border-brand-200">
                <div class="flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-ink-100 text-ink-700">
                        <?php echo sok_icon('sync', 'h-6 w-6'); ?>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-base font-semibold text-ink-900">Sinkronisasi data gagal</h3>
                        <p class="mt-1 text-sm leading-relaxed text-ink-600">
                            Pastikan koneksi internet stabil dan coba refresh halaman. Jika masih gagal, hubungi tim support.
                        </p>
                        <div class="mt-4 rounded-xl border border-ink-200 bg-ink-50 p-3">
                            <div class="flex items-center gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white text-ink-700 border border-ink-200">
                                    <?php echo sok_icon('wifi', 'h-4 w-4'); ?>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-medium text-ink-500">Cek koneksi</p>
                                    <p class="text-sm font-semibold text-ink-900">Pastikan jaringan stabil</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </article>

            <article class="rounded-2xl border border-ink-200 bg-white p-6 transition-colors hover:border-brand-200">
                <div class="flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-ink-100 text-ink-700">
                        <?php echo sok_icon('print', 'h-6 w-6'); ?>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-base font-semibold text-ink-900">Cetak laporan error</h3>
                        <p class="mt-1 text-sm leading-relaxed text-ink-600">
                            Pastikan printer terhubung dengan benar. Gunakan fitur export PDF sebagai alternatif.
                        </p>
                        <div class="mt-4 rounded-xl border border-ink-200 bg-ink-50 p-3">
                            <div class="flex items-center gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white text-ink-700 border border-ink-200">
                                    <?php echo sok_icon('file-pdf', 'h-4 w-4'); ?>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-medium text-ink-500">Export PDF</p>
                                    <p class="text-sm font-semibold text-ink-900">Alternatif cetak laporan</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </article>
        </div>
    </div>
</section>

<!-- FAQ — native <details> (accessible, tanpa JS) -->
<section id="faq" class="scroll-mt-20 border-t border-ink-200 bg-ink-50 py-16 sm:py-20">
    <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
        <div class="text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-ink-200 bg-white px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-ink-700">
                <?php echo sok_icon('help-circle', 'h-3.5 w-3.5'); ?>
                FAQ
            </span>
            <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                Pertanyaan yang <span class="text-brand-500">sering diajukan</span>
            </h2>
            <p class="mt-3 text-base leading-relaxed text-ink-600">
                Temukan jawaban cepat untuk pertanyaan umum tentang Sok!Anak.
            </p>
        </div>

        <div class="mt-10 divide-y divide-ink-200 rounded-2xl border border-ink-200 bg-white">
            <details class="group px-5 py-4">
                <summary class="flex cursor-pointer items-center justify-between gap-4 rounded-md text-sm font-semibold text-ink-900 transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    <span>Apa itu Sok!Anak?</span>
                    <span class="shrink-0 text-ink-400 transition-transform group-open:rotate-180"><?php echo sok_icon('chevron-down', 'h-4 w-4'); ?></span>
                </summary>
                <p class="mt-3 text-sm leading-relaxed text-ink-600">
                    Sok!Anak adalah sistem observasi kesehatan dan gizi anak berbasis digital yang menggabungkan teknologi Internet of Things (IoT) dan Kecerdasan Buatan (AI) untuk memantau tumbuh kembang anak di posyandu secara akurat dan terintegrasi.
                </p>
            </details>

            <details class="group px-5 py-4">
                <summary class="flex cursor-pointer items-center justify-between gap-4 rounded-md text-sm font-semibold text-ink-900 transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    <span>Siapa yang bisa menggunakan Sok!Anak?</span>
                    <span class="shrink-0 text-ink-400 transition-transform group-open:rotate-180"><?php echo sok_icon('chevron-down', 'h-4 w-4'); ?></span>
                </summary>
                <p class="mt-3 text-sm leading-relaxed text-ink-600">
                    Sok!Anak dapat digunakan oleh petugas posyandu, ahli gizi, kader kesehatan, bidan desa, dan orang tua yang terdaftar. Sistem ini dirancang dengan antarmuka yang intuitif sehingga mudah digunakan oleh semua kalangan.
                </p>
            </details>

            <details class="group px-5 py-4">
                <summary class="flex cursor-pointer items-center justify-between gap-4 rounded-md text-sm font-semibold text-ink-900 transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    <span>Apakah data anak aman disimpan?</span>
                    <span class="shrink-0 text-ink-400 transition-transform group-open:rotate-180"><?php echo sok_icon('chevron-down', 'h-4 w-4'); ?></span>
                </summary>
                <p class="mt-3 text-sm leading-relaxed text-ink-600">
                    Ya. Semua data disimpan di server on-premise lokal di infrastruktur instansi. Tidak ada data yang dikirim ke cloud pihak ketiga, sehingga privasi dan keamanan data anak dan posyandu terjaga.
                </p>
            </details>

            <details class="group px-5 py-4">
                <summary class="flex cursor-pointer items-center justify-between gap-4 rounded-md text-sm font-semibold text-ink-900 transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    <span>Bagaimana cara melakukan pengukuran dengan Sok!Anak?</span>
                    <span class="shrink-0 text-ink-400 transition-transform group-open:rotate-180"><?php echo sok_icon('chevron-down', 'h-4 w-4'); ?></span>
                </summary>
                <p class="mt-3 text-sm leading-relaxed text-ink-600">
                    Letakkan anak di alat ukur, lalu klik tombol Sinkron. Sensor IoT akan otomatis mencatat berat dan tinggi badan secara akurat — cepat, praktis, dan mengurangi kesalahan pencatatan manual.
                </p>
            </details>

            <details class="group px-5 py-4">
                <summary class="flex cursor-pointer items-center justify-between gap-4 rounded-md text-sm font-semibold text-ink-900 transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    <span>Bagaimana cara mendapatkan bantuan jika mengalami kendala?</span>
                    <span class="shrink-0 text-ink-400 transition-transform group-open:rotate-180"><?php echo sok_icon('chevron-down', 'h-4 w-4'); ?></span>
                </summary>
                <p class="mt-3 text-sm leading-relaxed text-ink-600">
                    Anda dapat menghubungi tim support melalui email di sokanak@ricalnet.my.id atau melalui koordinator posyandu wilayah Anda. Tim support tersedia Senin–Jumat, 09.00-18.00 WIB, dengan waktu respon ≤ 1 hari kerja.
                </p>
            </details>

            <details class="group px-5 py-4">
                <summary class="flex cursor-pointer items-center justify-between gap-4 rounded-md text-sm font-semibold text-ink-900 transition-colors hover:text-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    <span>Apakah Sok!Anak bisa digunakan tanpa internet?</span>
                    <span class="shrink-0 text-ink-400 transition-transform group-open:rotate-180"><?php echo sok_icon('chevron-down', 'h-4 w-4'); ?></span>
                </summary>
                <p class="mt-3 text-sm leading-relaxed text-ink-600">
                    Ya. Sok!Anak dirancang dengan arsitektur on-premise yang memungkinkan operasi tanpa koneksi internet. Semua data disimpan secara lokal di server posyandu, sehingga tetap dapat digunakan di daerah dengan akses internet terbatas.
                </p>
            </details>
        </div>
    </div>
</section>

<!-- Akses kader -->
<section id="akses" class="scroll-mt-20 border-t border-ink-200 bg-white py-16 sm:py-20">
    <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-emerald-700">
                <?php echo sok_icon('user-plus', 'h-3.5 w-3.5'); ?>
                Akses
            </span>
            <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                Cara mendapatkan <span class="text-brand-500">akses kader</span>
            </h2>
            <p class="mt-3 text-base leading-relaxed text-ink-600">
                Akses kader diberikan melalui puskesmas atau dinas setempat untuk menjaga keamanan data kesehatan anak.
            </p>
        </div>

        <div class="mt-10 grid gap-4 sm:grid-cols-3">
            <div class="rounded-2xl border border-ink-200 bg-white p-5">
                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-500 text-sm font-bold text-white">1</div>
                <h3 class="mt-3 text-sm font-semibold text-ink-900">Hubungi koordinator</h3>
                <p class="mt-1 text-sm leading-relaxed text-ink-600">Hubungi koordinator posyandu atau puskesmas wilayah Anda.</p>
            </div>
            <div class="rounded-2xl border border-ink-200 bg-white p-5">
                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-500 text-sm font-bold text-white">2</div>
                <h3 class="mt-3 text-sm font-semibold text-ink-900">Verifikasi data</h3>
                <p class="mt-1 text-sm leading-relaxed text-ink-600">Tim akan memverifikasi identitas dan wilayah kerja Anda.</p>
            </div>
            <div class="rounded-2xl border border-ink-200 bg-white p-5">
                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-500 text-sm font-bold text-white">3</div>
                <h3 class="mt-3 text-sm font-semibold text-ink-900">Akun aktif</h3>
                <p class="mt-1 text-sm leading-relaxed text-ink-600">Akun aktif. Anda akan diminta ganti password saat login pertama.</p>
            </div>
        </div>

        <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
            <a href="mailto:sokanak@ricalnet.my.id?subject=Permintaan%20Akses%20Kader%20Sok!Anak" class="inline-flex items-center gap-2 rounded-xl bg-brand-500 px-5 py-3 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                <?php echo sok_icon('envelope', 'h-4 w-4'); ?>
                Minta akses via email
            </a>
            <a href="login.php" class="inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-5 py-3 text-sm font-semibold text-ink-800 transition-colors hover:border-brand-200 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                Sudah punya akun?
                <?php echo sok_icon('arrow-right', 'h-4 w-4'); ?>
            </a>
        </div>
    </div>
</section>

<!-- Kontak -->
<section id="kontak" class="scroll-mt-20 border-t border-ink-200 bg-ink-50 py-16 sm:py-20">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-ink-200 bg-white px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-ink-700">
                <?php echo sok_icon('headset', 'h-3.5 w-3.5'); ?>
                Hubungi kami
            </span>
            <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                Kami siap <span class="text-brand-500">membantu Anda</span>
            </h2>
            <p class="mt-3 text-base leading-relaxed text-ink-600">
                Tim support tersedia Senin–Jumat, 09.00-18.00 WIB untuk menjawab pertanyaan dan membantu kendala Anda.
            </p>
        </div>

        <div class="mt-10 grid gap-6 md:grid-cols-3">
            <div class="rounded-2xl border border-ink-200 bg-white p-6 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                    <?php echo sok_icon('envelope', 'h-6 w-6'); ?>
                </div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Email support</h3>
                <p class="mt-1 text-sm text-ink-600">Kirim pertanyaan via email</p>
                <a href="mailto:sokanak@ricalnet.my.id" class="mt-3 inline-block break-all text-sm font-semibold text-brand-600 hover:text-brand-700">sokanak@ricalnet.my.id</a>
            </div>

            <div class="rounded-2xl border border-ink-200 bg-white p-6 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-ink-100 text-ink-700">
                    <?php echo sok_icon('clock', 'h-6 w-6'); ?>
                </div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Jam operasional</h3>
                <p class="mt-1 text-sm text-ink-600">Kapan kami tersedia</p>
                <p class="mt-3 text-sm font-semibold text-ink-900">Senin–Jumat</p>
                <p class="text-sm text-ink-500">09.00-18.00 WIB</p>
            </div>

            <div class="rounded-2xl border border-ink-200 bg-white p-6 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-ink-100 text-ink-700">
                    <?php echo sok_icon('life-ring', 'h-6 w-6'); ?>
                </div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Waktu respon</h3>
                <p class="mt-1 text-sm text-ink-600">Komitmen kami</p>
                <p class="mt-3 text-sm font-semibold text-ink-900">≤ 1 hari kerja</p>
                <p class="text-sm text-ink-500">Untuk email support</p>
            </div>
        </div>
    </div>
</section>

<!-- CTA -->
<section class="border-t border-ink-200 bg-ink-900">
    <div class="mx-auto max-w-5xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
        <div class="grid items-center gap-8 lg:grid-cols-2">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/5 px-3.5 py-1.5 text-xs font-medium text-white/70">
                    <?php echo sok_icon('hands-helping', 'h-3.5 w-3.5'); ?>
                    Masih butuh bantuan?
                </span>
                <h2 class="mt-4 text-2xl font-bold tracking-tight text-white sm:text-3xl">
                    Jangan ragu untuk menghubungi kami.
                </h2>
                <p class="mt-3 max-w-lg text-sm leading-relaxed text-white/70 sm:text-base">
                    Tim support Sok!Anak siap membantu Anda. Kirim email atau baca FAQ untuk solusi cepat.
                </p>
            </div>
            <div class="flex flex-col gap-3 sm:flex-row lg:justify-end">
                <a href="mailto:sokanak@ricalnet.my.id?subject=Bantuan%20Sok!Anak" class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-500 px-6 py-3 text-sm font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2 focus-visible:ring-offset-ink-900">
                    <?php echo sok_icon('envelope', 'h-4 w-4'); ?>
                    Kirim email
                </a>
                <a href="#faq" class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/25 px-6 py-3 text-sm font-semibold text-white transition-colors hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-white/50 focus-visible:ring-offset-2 focus-visible:ring-offset-ink-900">
                    <?php echo sok_icon('help-circle', 'h-4 w-4'); ?>
                    Baca FAQ
                </a>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>