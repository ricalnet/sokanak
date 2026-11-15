<?php
/**
 * about.php — Sok!Anak
 *
 * Halaman publik "Tentang Kami": hero, misi, transformasi posyandu digital,
 * profil tim, pilar teknologi & nilai, dan CTA.
 *
 * Dependensi:
 *  - includes/svg_icons.php : sok_icon() (77 ikon terpusat).
 *  - includes/header.php / footer.php : layout publik.
 *  - Aset gambar            : assets/img/team/*.webp, assets/img/section/about.webp
 *
 * Catatan implementasi:
 *  - Semua output dinamis di-escape dengan htmlspecialchars().
 *  - Gambar memakai loading="lazy" dengan dua pola fallback:
 *    (a) Avatar tim: icon layer di belakang + img di depan (img di-hide
 *        saat error, icon layer yang terlihat).
 *    (b) Gambar biasa: swap ke data-fallback (src alternatif), atau
 *        hide jika fallback juga gagal.
 *  - Alt avatar tim dikosongkan (""), karena nama sudah tersedia di <h3>
 *    di bawah avatar → menghindari announce ganda di screen reader.
 *  - Tidak ada inline onclick/onerror (CSP-friendly).
 */

require_once __DIR__ . '/includes/svg_icons.php';

$page_title = "Tentang Kami";
include 'includes/header.php';

// ============================================================
// Data tim
// ============================================================
$team = [
    [
        'name'   => 'Risnanda Pascal',
        'role'   => 'System Architect & Developer',
        'bio'    => 'Arsitek dan pengembang utama sistem Sok!Anak.',
        'avatar' => 'assets/img/team/rical.webp',
        'links'  => [
            ['href' => 'https://me.ricalnet.my.id', 'label' => 'Website', 'icon' => 'link'],
            ['href' => 'https://www.linkedin.com/in/risnandacandraabdurrozaq/', 'label' => 'LinkedIn', 'icon' => 'linkedin'],
        ],
    ],
    [
        'name'   => 'Denny Darlis',
        'role'   => 'Advisor',
        'bio'    => 'Arahan strategis di bidang IoT dan elektronika.',
        'avatar' => 'assets/img/team/dyd.webp',
        'links'  => [
            ['href' => 'https://scholar.google.com/citations?user=vh5vR6EAAAAJ&hl=en', 'label' => 'Google Scholar', 'icon' => 'graduation-cap'],
            ['href' => 'https://www.linkedin.com/in/denny-darlis-422634108/', 'label' => 'LinkedIn', 'icon' => 'linkedin'],
        ],
    ],
    [
        'name'   => 'Yona Putri Azzahra',
        'role'   => 'Hardware Engineer',
        'bio'    => 'Merancang perangkat IoT dan sensor alat ukur.',
        'avatar' => 'assets/img/team/yona.webp',
        'links'  => [],
    ],
    [
        'name'   => 'Divia Nuralika Namira',
        'role'   => 'Community Development',
        'bio'    => 'Mendorong adopsi teknologi di posyandu.',
        'avatar' => 'assets/img/team/divia.webp',
        'links'  => [],
    ],
];
?>

<!-- Hero -->
<section class="bg-ink-50">
    <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8 lg:py-24">
        <div class="grid items-center gap-10 lg:grid-cols-2 lg:gap-16">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-brand-700 shadow-soft">
                    <?php echo sok_icon('flag', 'h-3.5 w-3.5'); ?>
                    Tentang Kami
                </span>
                <h1 class="mt-6 text-3xl font-extrabold leading-tight tracking-tight text-ink-900 sm:text-4xl lg:text-5xl">
                    Membangun masa depan cerah
                    <br><span class="text-brand-500">anak Indonesia</span>
                </h1>
                <p class="mt-6 max-w-xl text-base leading-relaxed text-ink-600 sm:text-lg">
                    Sok!Anak adalah platform digital yang memadukan kecerdasan buatan dan Internet of Things untuk memantau tumbuh kembang anak di posyandu secara akurat dan terintegrasi.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="#mission" class="inline-flex items-center gap-2 rounded-xl bg-brand-500 px-5 py-3 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                        <?php echo sok_icon('rocket', 'h-4 w-4'); ?>
                        Misi Kami
                    </a>
                    <a href="#team" class="inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-5 py-3 text-sm font-semibold text-ink-800 transition-colors hover:border-brand-200 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                        <?php echo sok_icon('users', 'h-4 w-4'); ?>
                        Tim Kami
                    </a>
                </div>
            </div>

            <div class="rounded-2xl border border-ink-200 bg-white p-8 shadow-soft">
                <div class="flex h-16 w-16 items-center justify-center rounded-2xl bg-brand-50 text-brand-500">
                    <?php echo sok_icon('child', 'h-8 w-8'); ?>
                </div>
                <p class="mt-6 text-lg font-semibold text-ink-900">#AnakSehatIndonesia</p>
                <p class="mt-2 text-sm leading-relaxed text-ink-600">
                    Gerakan bersama untuk generasi emas Indonesia bebas stunting.
                </p>
                <div class="mt-8 grid grid-cols-3 gap-3 border-t border-ink-100 pt-6">
                    <div>
                        <p class="text-2xl font-bold text-ink-900">1</p>
                        <p class="mt-0.5 text-xs text-ink-500">Desa pilot</p>
                    </div>
                    <div>
                        <p class="text-2xl font-bold text-ink-900">10</p>
                        <p class="mt-0.5 text-xs text-ink-500">Posyandu</p>
                    </div>
                    <div>
                        <p class="text-2xl font-bold text-ink-900">100%</p>
                        <p class="mt-0.5 text-xs text-ink-500">On-premise</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Misi -->
<section id="mission" class="scroll-mt-20 border-t border-ink-200 bg-white py-16 sm:py-20">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-brand-50 px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-brand-700">
                <?php echo sok_icon('rocket', 'h-3.5 w-3.5'); ?>
                Misi Kami
            </span>
            <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                Mengapa <span class="text-brand-500">Sok!Anak</span> hadir?
            </h2>
            <p class="mt-3 text-base leading-relaxed text-ink-600">
                Kami percaya setiap anak berhak mendapatkan pemantauan tumbuh kembang yang optimal.
            </p>
        </div>

        <div class="mt-12 grid gap-6 md:grid-cols-3">
            <div class="rounded-2xl border border-ink-200 bg-white p-6 transition-colors hover:border-brand-200">
                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                    <?php echo sok_icon('heart', 'h-6 w-6'); ?>
                </div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Deteksi Dini Stunting</h3>
                <p class="mt-2 text-sm leading-relaxed text-ink-600">
                    Mengidentifikasi risiko stunting dan malnutrisi sejak dini melalui pengukuran akurat berbasis standar WHO.
                </p>
            </div>

            <div class="rounded-2xl border border-ink-200 bg-white p-6 transition-colors hover:border-brand-200">
                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-ink-100 text-ink-700">
                    <?php echo sok_icon('microchip', 'h-6 w-6'); ?>
                </div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Teknologi Tepat Guna</h3>
                <p class="mt-2 text-sm leading-relaxed text-ink-600">
                    Menghadirkan solusi IoT yang mudah digunakan oleh kader posyandu dengan antarmuka yang intuitif dan sederhana.
                </p>
            </div>

            <div class="rounded-2xl border border-ink-200 bg-white p-6 transition-colors hover:border-brand-200">
                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                    <?php echo sok_icon('brain', 'h-6 w-6'); ?>
                </div>
                <h3 class="mt-4 text-base font-semibold text-ink-900">Rekomendasi Cerdas</h3>
                <p class="mt-2 text-sm leading-relaxed text-ink-600">
                    Memberikan saran berbasis AI untuk intervensi gizi yang tepat, didukung oleh data penelitian terkini.
                </p>
            </div>
        </div>
    </div>
</section>

<!-- Posyandu Digital -->
<section class="border-t border-ink-200 bg-ink-50 py-16 sm:py-20">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="grid items-center gap-10 lg:grid-cols-2 lg:gap-16">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-brand-700">
                    <?php echo sok_icon('photo', 'h-3.5 w-3.5'); ?>
                    Posyandu Digital
                </span>
                <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                    Mengubah tradisional menjadi <span class="text-brand-500">digital</span>
                </h2>
                <p class="mt-3 text-base leading-relaxed text-ink-600">
                    Sok!Anak membawa transformasi digital ke posyandu dengan menghadirkan sistem pengukuran otomatis, pencatatan data real-time, dan analisis berbasis AI. Kini kader posyandu dapat memantau pertumbuhan anak dengan lebih akurat, cepat, dan menyeluruh.
                </p>

                <ul class="mt-6 space-y-3">
                    <li class="flex items-start gap-3">
                        <span class="mt-0.5 shrink-0 text-brand-500"><?php echo sok_icon('check-circle', 'h-5 w-5'); ?></span>
                        <span class="text-sm leading-relaxed text-ink-700">Pengukuran berat &amp; tinggi otomatis dengan sensor presisi</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="mt-0.5 shrink-0 text-brand-500"><?php echo sok_icon('check-circle', 'h-5 w-5'); ?></span>
                        <span class="text-sm leading-relaxed text-ink-700">Data tersimpan aman di server lokal tanpa cloud pihak ketiga</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="mt-0.5 shrink-0 text-brand-500"><?php echo sok_icon('check-circle', 'h-5 w-5'); ?></span>
                        <span class="text-sm leading-relaxed text-ink-700">Akses real-time melalui desktop maupun perangkat mobile</span>
                    </li>
                </ul>

                <div class="mt-8">
                    <a href="bantuan.php#panduan" class="inline-flex items-center gap-2 rounded-xl bg-brand-500 px-5 py-3 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">
                        <?php echo sok_icon('book-open', 'h-4 w-4'); ?>
                        Pelajari selengkapnya
                    </a>
                </div>
            </div>

            <div class="relative">
                <div class="overflow-hidden rounded-2xl border border-ink-200 bg-white">
                    <!-- Gambar biasa: fallback ke data-fallback jika src gagal. -->
                    <img src="assets/img/posyandu-digital.jpg"
                         alt="Posyandu digital — transformasi digital posyandu"
                         loading="lazy"
                         data-fallback="assets/img/section/about.webp"
                         class="posyandu-img h-64 w-full object-cover sm:h-72 md:h-80">
                </div>
                <div class="absolute -bottom-4 -right-4 rounded-xl border border-ink-200 bg-white px-4 py-2.5 shadow-soft">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                        <span class="text-xs font-medium text-ink-700">Pilot: Desa Sukarame</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Tim -->
<section id="team" class="scroll-mt-20 border-t border-ink-200 bg-white py-16 sm:py-20">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-brand-50 px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-brand-700">
                <?php echo sok_icon('users', 'h-3.5 w-3.5'); ?>
                Tim Kami
            </span>
            <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                Para ahli di balik <span class="text-brand-500">Sok!Anak</span>
            </h2>
            <p class="mt-3 text-base leading-relaxed text-ink-600">
                Kombinasi keahlian di bidang teknologi dan pemberdayaan masyarakat.
            </p>
        </div>

        <div class="mt-12 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
            <?php foreach ($team as $member): ?>
                <article class="flex h-full flex-col rounded-2xl border border-ink-200 bg-white p-6 text-center transition-colors hover:border-brand-200">

                    <!-- Avatar dengan icon fallback: icon layer di belakang,
                         img di depan. Saat img error di-hide, icon terlihat. -->
                    <div class="relative mx-auto h-20 w-20">
                        <div class="absolute inset-0 flex items-center justify-center rounded-full border-4 border-white bg-brand-50 text-brand-400" aria-hidden="true">
                            <?php echo sok_icon('child', 'h-8 w-8'); ?>
                        </div>
                        <!-- alt="" karena nama sudah ada di <h3> di bawah. -->
                        <img src="<?php echo htmlspecialchars($member['avatar'], ENT_QUOTES, 'UTF-8'); ?>"
                             alt=""
                             loading="lazy"
                             class="team-avatar-img relative h-20 w-20 rounded-full border-4 border-white object-cover shadow-soft">
                    </div>

                    <h3 class="mt-4 text-base font-semibold text-ink-900"><?php echo htmlspecialchars($member['name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                    <span class="mt-2 inline-block self-center rounded-full bg-brand-50 px-3 py-0.5 text-[11px] font-semibold text-brand-700">
                        <?php echo htmlspecialchars($member['role'], ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <p class="mt-3 flex-1 text-xs leading-relaxed text-ink-600"><?php echo htmlspecialchars($member['bio'], ENT_QUOTES, 'UTF-8'); ?></p>

                    <?php if (!empty($member['links'])): ?>
                        <div class="mt-4 flex justify-center gap-2">
                            <?php foreach ($member['links'] as $link): ?>
                                <a href="<?php echo htmlspecialchars($link['href'], ENT_QUOTES, 'UTF-8'); ?>"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   aria-label="<?php echo htmlspecialchars($member['name'] . ', ' . $link['label'], ENT_QUOTES, 'UTF-8'); ?>"
                                   class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-ink-100 text-ink-600 transition-colors hover:bg-brand-500 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                    <?php echo sok_icon($link['icon'], 'h-4 w-4'); ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Teknologi & Nilai -->
<section class="border-t border-ink-200 bg-ink-50 py-16 sm:py-20">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="grid gap-10 lg:grid-cols-2 lg:gap-16">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-brand-700">
                    <?php echo sok_icon('microchip', 'h-3.5 w-3.5'); ?>
                    Teknologi
                </span>
                <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                    Inovasi teknologi untuk <span class="text-brand-500">kesehatan anak</span>
                </h2>
                <p class="mt-3 text-base leading-relaxed text-ink-600">
                    Sok!Anak menggabungkan tiga pilar teknologi utama untuk memberikan solusi yang komprehensif bagi posyandu.
                </p>

                <div class="mt-6 space-y-3">
                    <div class="flex items-start gap-4 rounded-xl border border-ink-200 bg-white p-4 transition-colors hover:border-brand-200">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
                            <?php echo sok_icon('wifi', 'h-5 w-5'); ?>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-semibold text-ink-900">IoT Sensor</h3>
                            <p class="mt-0.5 text-sm leading-relaxed text-ink-600">Sensor presisi untuk pengukuran berat dan tinggi badan secara otomatis.</p>
                        </div>
                    </div>

                    <div class="flex items-start gap-4 rounded-xl border border-ink-200 bg-white p-4 transition-colors hover:border-brand-200">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-ink-100 text-ink-700">
                            <?php echo sok_icon('brain', 'h-5 w-5'); ?>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-semibold text-ink-900">AI &amp; Machine Learning</h3>
                            <p class="mt-0.5 text-sm leading-relaxed text-ink-600">Analisis data untuk rekomendasi intervensi gizi yang tepat sasaran.</p>
                        </div>
                    </div>

                    <div class="flex items-start gap-4 rounded-xl border border-ink-200 bg-white p-4 transition-colors hover:border-brand-200">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                            <?php echo sok_icon('shield-check', 'h-5 w-5'); ?>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-semibold text-ink-900">Keamanan Data</h3>
                            <p class="mt-0.5 text-sm leading-relaxed text-ink-600">Server on-premise di infrastruktur instansi untuk privasi maksimal.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div>
                <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-brand-700">
                    <?php echo sok_icon('star', 'h-3.5 w-3.5'); ?>
                    Nilai Kami
                </span>
                <h2 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl">
                    Prinsip yang <span class="text-brand-500">kami pegang</span>
                </h2>
                <p class="mt-3 text-base leading-relaxed text-ink-600">
                    Setiap keputusan dan inovasi yang kami hadirkan selalu berlandaskan pada nilai-nilai berikut.
                </p>

                <div class="mt-6 space-y-3">
                    <div class="rounded-xl border-l-4 border-brand-500 bg-white p-4">
                        <div class="flex items-start gap-3">
                            <span class="shrink-0 text-brand-500"><?php echo sok_icon('heart', 'h-5 w-5'); ?></span>
                            <div>
                                <h3 class="text-sm font-semibold text-ink-900">Berpihak pada anak</h3>
                                <p class="mt-0.5 text-sm leading-relaxed text-ink-600">Setiap fitur dirancang untuk memberikan manfaat maksimal bagi tumbuh kembang anak.</p>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border-l-4 border-brand-500 bg-white p-4">
                        <div class="flex items-start gap-3">
                            <span class="shrink-0 text-brand-500"><?php echo sok_icon('lightbulb', 'h-5 w-5'); ?></span>
                            <div>
                                <h3 class="text-sm font-semibold text-ink-900">Inovasi berkelanjutan</h3>
                                <p class="mt-0.5 text-sm leading-relaxed text-ink-600">Terus mengembangkan solusi terbaik dengan teknologi terkini.</p>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border-l-4 border-brand-500 bg-white p-4">
                        <div class="flex items-start gap-3">
                            <span class="shrink-0 text-brand-500"><?php echo sok_icon('users', 'h-5 w-5'); ?></span>
                            <div>
                                <h3 class="text-sm font-semibold text-ink-900">Kolaborasi &amp; pemberdayaan</h3>
                                <p class="mt-0.5 text-sm leading-relaxed text-ink-600">Bersama kader posyandu, ahli gizi, dan masyarakat untuk hasil terbaik.</p>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border-l-4 border-brand-500 bg-white p-4">
                        <div class="flex items-start gap-3">
                            <span class="shrink-0 text-brand-500"><?php echo sok_icon('lock', 'h-5 w-5'); ?></span>
                            <div>
                                <h3 class="text-sm font-semibold text-ink-900">Keamanan &amp; privasi</h3>
                                <p class="mt-0.5 text-sm leading-relaxed text-ink-600">Menjaga kerahasiaan data anak dan posyandu dengan standar keamanan tertinggi.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- CTA -->
<section class="border-t border-ink-200 bg-ink-900">
    <div class="mx-auto max-w-5xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
        <div class="text-center">
            <span class="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/5 px-3.5 py-1.5 text-xs font-medium text-white/70">
                <?php echo sok_icon('hands-helping', 'h-3.5 w-3.5'); ?>
                Siap membantu
            </span>
            <h2 class="mt-4 text-2xl font-bold tracking-tight text-white sm:text-3xl md:text-4xl">
                Bergabunglah dalam gerakan <span class="text-brand-300">#AnakSehatIndonesia</span>
            </h2>
            <p class="mx-auto mt-4 max-w-2xl text-base leading-relaxed text-white/80">
                Mari bersama wujudkan generasi emas Indonesia bebas stunting dengan teknologi tepat guna di setiap posyandu.
            </p>
            <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
                <a href="bantuan.php#akses" class="inline-flex items-center gap-2 rounded-xl bg-brand-500 px-6 py-3 text-sm font-semibold text-white transition-colors hover:bg-brand-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2 focus-visible:ring-offset-ink-900">
                    <?php echo sok_icon('user-plus', 'h-4 w-4'); ?>
                    Minta akses kader
                </a>
                <a href="bantuan.php#panduan" class="inline-flex items-center gap-2 rounded-xl border border-white/25 px-6 py-3 text-sm font-semibold text-white transition-colors hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-white/50 focus-visible:ring-offset-2 focus-visible:ring-offset-ink-900">
                    <?php echo sok_icon('book-open', 'h-4 w-4'); ?>
                    Baca panduan
                </a>
            </div>
            <p class="mt-6 inline-flex items-center gap-1.5 text-xs text-white/60">
                <?php echo sok_icon('clock', 'h-3.5 w-3.5'); ?>
                Tim support Senin–Jumat, 09.00-18.00 WIB
            </p>
        </div>
    </div>
</section>

<script>
(function () {
    'use strict';

    // Avatar tim: hide img saat error → icon layer di belakang terlihat.
    // Juga handle edge case img sudah selesai load sebelum listener
    // dipasang (complete + naturalWidth = 0 = gagal load).
    document.querySelectorAll('.team-avatar-img').forEach(function (img) {
        img.addEventListener('error', function () {
            this.style.display = 'none';
        });
        if (img.complete && img.naturalWidth === 0) {
            img.style.display = 'none';
        }
    });

    // Gambar biasa dengan data-fallback: swap src ke fallback jika error;
    // jika fallback juga gagal, hide gambar.
    document.querySelectorAll('img[data-fallback]').forEach(function (img) {
        img.addEventListener('error', function () {
            var fallback = this.getAttribute('data-fallback');
            if (fallback && this.src.indexOf(fallback) === -1) {
                this.src = fallback;
            } else {
                this.style.display = 'none';
            }
        });
    });
})();
</script>

<?php include 'includes/footer.php'; ?>