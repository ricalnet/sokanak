<?php
/**
 * includes/footer.php — Sok!Anak
 *
 * Menutup layout yang dibuka oleh includes/header.php dan memuat
 * global scripts (sidebar drawer, mobile menu, user dropdown, scroll shadow).
 *
 * Tiga varian footer yang dipilih otomatis:
 *  1. App layout    — footer minimal di dalam main wrapper (halaman login-required).
 *  2. Auth layout   — footer minimal via $minimal_footer (halaman login/register).
 *  3. Public layout — footer lengkap 4 kolom (halaman publik).
 *
 * Dependensi:
 *  - sok_is_app_layout() dari header.php — single source of truth untuk
 *    menentukan varian layout. Guard function_exists mencegah fatal error
 *    jika footer di-include secara standalone.
 *  - Markup pembuka (wrapper, sidebar, <main>) sepenuhnya milik header.php.
 *    Footer hanya menutup elemen yang relevan sesuai varian.
 *
 * Catatan: komentar penutup wrapper (# /.flex-1, # /.flex) wajib sinkron
 * dengan struktur di header.php.
 */

// Varian layout — fallback false agar aman jika helper tidak tersedia.
$sok_use_sidebar_footer = function_exists('sok_is_app_layout') && sok_is_app_layout();
?>
    <?php if ($sok_use_sidebar_footer): ?>

            </main>

            <!-- Footer minimal (app layout) -->
            <footer class="border-t border-ink-200 bg-white py-3" role="contentinfo">
                <div class="mx-auto max-w-7xl px-4 sm:px-6">
                    <div class="flex flex-col items-center justify-between gap-2 text-xs text-ink-500 sm:flex-row">
                        <p>
                            &copy; <time datetime="<?php echo date('Y'); ?>"><?php echo date('Y'); ?></time> Sok!Anak. Hak cipta dilindungi.
                        </p>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <a href="privacy.php" class="transition-colors hover:text-brand-600">Privasi</a>
                            <span class="h-3 w-px bg-ink-200" aria-hidden="true"></span>
                            <a href="terms.php" class="transition-colors hover:text-brand-600">Ketentuan</a>
                            <span class="h-3 w-px bg-ink-200" aria-hidden="true"></span>
                            <a href="bantuan.php" class="transition-colors hover:text-brand-600">Bantuan</a>
                        </div>
                    </div>
                </div>
            </footer>
        </div><!-- /.flex-1.sok-app-main-wrap -->
    </div><!-- /.flex.min-h-screen -->

    <?php else: ?>

    </main>

    <?php if (!empty($minimal_footer)): ?>

    <!-- ===== Footer minimal (auth layout) ===== -->
    <footer class="border-t border-ink-200 bg-ink-50/40" role="contentinfo">
        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
            <div class="flex flex-col items-center justify-between gap-3 text-xs text-ink-500 sm:flex-row">
                <p>
                    &copy; <time datetime="<?php echo date('Y'); ?>"><?php echo date('Y'); ?></time> Sok!Anak. Hak cipta dilindungi.
                </p>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <a href="privacy.php" class="transition-colors hover:text-brand-600">Privasi</a>
                    <span class="h-3 w-px bg-ink-200" aria-hidden="true"></span>
                    <a href="terms.php" class="transition-colors hover:text-brand-600">Ketentuan</a>
                    <span class="h-3 w-px bg-ink-200" aria-hidden="true"></span>
                    <a href="bantuan.php" class="transition-colors hover:text-brand-600">Bantuan</a>
                    <span class="h-3 w-px bg-ink-200" aria-hidden="true"></span>
                    <a href="index.php" class="transition-colors hover:text-brand-600">Beranda</a>
                </div>
            </div>
        </div>
    </footer>

    <?php else: ?>

    <!-- ===== Footer lengkap (public layout) ===== -->
    <footer class="border-t border-ink-200 bg-ink-50/40" role="contentinfo">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">

            <div class="grid gap-10 md:grid-cols-2 md:gap-12 lg:grid-cols-4">

                <!-- Kolom 1: Brand + deskripsi -->
                <div>
                    <a href="index.php" class="flex items-center gap-2.5" aria-label="Beranda Sok!Anak">
                        <picture>
                            <source srcset="assets/img/logo.webp" type="image/webp">
                            <img src="assets/img/logo.png" alt="" width="32" height="32"
                                class="h-8 w-8 rounded-md object-contain" loading="lazy">
                        </picture>
                        <span class="text-base font-bold tracking-tight text-ink-900">
                            Sok<span class="text-brand-500">!</span>Anak
                        </span>
                    </a>
                    <p class="mt-4 max-w-xs text-sm leading-relaxed text-ink-600">
                        Sistem observasi kesehatan anak berbasis IoT &amp; AI on-premise: timbangan otomatis, LMS WHO, rekomendasi AI lokal.
                    </p>

                    <span class="mt-4 inline-flex items-center gap-1.5 rounded-full border border-ink-200 bg-white px-2.5 py-1 text-xs font-medium text-ink-600">
                        <span class="inline-flex h-1.5 w-1.5 rounded-full bg-brand-500"></span>
                        Pilot: 1 desa · 10 posyandu
                    </span>

                    <p class="mt-4 text-xs leading-relaxed text-ink-400">
                        Didukung oleh <span class="font-medium text-ink-600">Innovillage</span> dan <span class="font-medium text-ink-600">Telkom University</span>.
                    </p>
                </div>

                <!-- Kolom 2: Produk -->
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-ink-400">Produk</h3>
                    <ul class="mt-4 space-y-2.5 text-sm">
                        <li><a href="index.php#sistem" class="text-ink-600 transition-colors hover:text-brand-600">Sistem</a></li>
                        <li><a href="index.php#cara-kerja" class="text-ink-600 transition-colors hover:text-brand-600">Cara Kerja</a></li>
                        <li><a href="index.php#on-premise" class="text-ink-600 transition-colors hover:text-brand-600">On-premise</a></li>
                        <li><a href="index.php#kalkulator" class="text-ink-600 transition-colors hover:text-brand-600">Kalkulator Gizi</a></li>
                    </ul>
                </div>

                <!-- Kolom 3: Bantuan -->
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-ink-400">Bantuan</h3>
                    <ul class="mt-4 space-y-2.5 text-sm">
                        <li><a href="bantuan.php" class="text-ink-600 transition-colors hover:text-brand-600">Pusat Bantuan</a></li>
                        <li><a href="about.php" class="text-ink-600 transition-colors hover:text-brand-600">Tentang Kami</a></li>
                        <li><a href="privacy.php" class="text-ink-600 transition-colors hover:text-brand-600">Kebijakan Privasi</a></li>
                        <li><a href="terms.php" class="text-ink-600 transition-colors hover:text-brand-600">Syarat &amp; Ketentuan</a></li>
                    </ul>
                </div>

                <!-- Kolom 4: Kontak -->
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-ink-400">Kontak</h3>
                    <ul class="mt-4 space-y-2.5 text-sm text-ink-600">
                        <li class="leading-relaxed">Desa Sukarame,<br>Bandung, Indonesia</li>
                        <li>
                            <a href="mailto:sokanak@ricalnet.my.id" class="font-medium text-brand-600 transition-colors hover:text-brand-700">
                                sokanak@ricalnet.my.id
                            </a>
                        </li>
                        <li>Senin–Jumat, 09.00-18.00 WIB</li>
                    </ul>
                </div>

            </div>

            <!-- Bottom bar -->
            <div class="mt-12 flex flex-col gap-4 border-t border-ink-200 pt-6 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs text-ink-500">
                    &copy; <time datetime="<?php echo date('Y'); ?>"><?php echo date('Y'); ?></time> Sok!Anak. Hak cipta dilindungi.
                </p>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-xs text-ink-500">
                    <a href="privacy.php" class="transition-colors hover:text-brand-600">Privasi</a>
                    <span class="h-3 w-px bg-ink-200" aria-hidden="true"></span>
                    <a href="terms.php" class="transition-colors hover:text-brand-600">Ketentuan</a>
                    <span class="h-3 w-px bg-ink-200" aria-hidden="true"></span>
                    <a href="bantuan.php" class="transition-colors hover:text-brand-600">Bantuan</a>
                    <span class="h-3 w-px bg-ink-200" aria-hidden="true"></span>
                    <a href="#main"
                       class="inline-flex items-center gap-1 rounded-md -mx-1 px-1 py-1 font-medium text-ink-500 transition-colors hover:bg-white hover:text-brand-600">
                        Kembali ke atas
                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/>
                        </svg>
                    </a>
                </div>
            </div>
        </div>
    </footer>

    <?php endif; ?>

    <?php endif; ?>

    <!-- ===== Global scripts: sidebar drawer, mobile menu, user dropdown, scroll shadow ===== -->
    <script>
        (function () {
            'use strict';

            /* ===== Sidebar drawer (app layout) ===== */
            var sidebar = document.getElementById('sok-sidebar');
            var overlay = document.getElementById('sok-sidebar-overlay');
            var sidebarToggle = document.getElementById('sidebarToggle');

            if (sidebar && sidebarToggle && overlay) {
                var openSidebar = function () {
                    sidebar.classList.remove('-translate-x-full');
                    overlay.classList.remove('hidden');
                    document.body.style.overflow = 'hidden';
                    sidebarToggle.setAttribute('aria-expanded', 'true');
                    sidebarToggle.setAttribute('aria-label', 'Tutup menu sidebar');
                    var firstLink = sidebar.querySelector('nav a');
                    if (firstLink) setTimeout(function () { firstLink.focus(); }, 100);
                    document.addEventListener('keydown', sidebarKeydown);
                };
                var closeSidebar = function (returnFocus) {
                    sidebar.classList.add('-translate-x-full');
                    overlay.classList.add('hidden');
                    document.body.style.overflow = '';
                    sidebarToggle.setAttribute('aria-expanded', 'false');
                    sidebarToggle.setAttribute('aria-label', 'Buka menu sidebar');
                    document.removeEventListener('keydown', sidebarKeydown);
                    if (returnFocus) sidebarToggle.focus();
                };
                var sidebarKeydown = function (e) {
                    if (e.key === 'Escape') { closeSidebar(true); return; }
                    if (e.key !== 'Tab') return;
                    var f = sidebar.querySelectorAll('a[href], button:not([disabled])');
                    if (!f.length) return;
                    var first = f[0], last = f[f.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault(); last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault(); first.focus();
                    }
                };

                sidebarToggle.addEventListener('click', function () {
                    var isOpen = !sidebar.classList.contains('-translate-x-full');
                    if (isOpen) closeSidebar(true); else openSidebar();
                });
                overlay.addEventListener('click', function () { closeSidebar(true); });
                sidebar.querySelectorAll('nav a').forEach(function (a) {
                    a.addEventListener('click', function () { closeSidebar(false); });
                });

                /* Tutup drawer otomatis saat breakpoint berubah ke desktop
                   (≥1024px) agar body scroll-lock tidak tertinggal. */
                var mql = window.matchMedia('(min-width: 1024px)');
                var handleBreakpoint = function (e) {
                    if (e.matches) {
                        if (!sidebar.classList.contains('-translate-x-full')) {
                            closeSidebar(false);
                        }
                    }
                };
                if (mql.addEventListener) {
                    mql.addEventListener('change', handleBreakpoint);
                } else if (mql.addListener) {
                    mql.addListener(handleBreakpoint); // Safari <14 fallback
                }
            }

            /* ===== Public mobile menu ===== */
            var navBtn = document.getElementById('navToggle');
            var navMenu = document.getElementById('mobileMenu');
            var iconOpen = document.getElementById('navIconOpen');
            var iconClose = document.getElementById('navIconClose');

            function openMobileMenu() {
                if (!navMenu || !navBtn) return;
                navMenu.classList.remove('hidden');
                navBtn.setAttribute('aria-expanded', 'true');
                navBtn.setAttribute('aria-label', 'Tutup menu navigasi');
                if (iconOpen) iconOpen.classList.add('hidden');
                if (iconClose) iconClose.classList.remove('hidden');
                var first = navMenu.querySelector('a, button');
                if (first) first.focus();
            }
            function closeMobileMenu(returnFocus) {
                if (!navMenu || !navBtn) return;
                navMenu.classList.add('hidden');
                navBtn.setAttribute('aria-expanded', 'false');
                navBtn.setAttribute('aria-label', 'Buka menu navigasi');
                if (iconOpen) iconOpen.classList.remove('hidden');
                if (iconClose) iconClose.classList.add('hidden');
                if (returnFocus) navBtn.focus();
            }

            if (navBtn && navMenu) {
                navBtn.addEventListener('click', function () {
                    var isOpen = !navMenu.classList.contains('hidden');
                    if (isOpen) closeMobileMenu(false); else openMobileMenu();
                });
                navMenu.querySelectorAll('a').forEach(function (a) {
                    a.addEventListener('click', function () { closeMobileMenu(false); });
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && !navMenu.classList.contains('hidden')) {
                        closeMobileMenu(true);
                    }
                });
            }

            /* ===== User dropdown (public, logged-in) ===== */
            var userBtn = document.getElementById('userMenuBtn');
            var userMenu = document.getElementById('userMenu');
            if (userBtn && userMenu) {
                userBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    var isOpen = !userMenu.classList.contains('hidden');
                    if (isOpen) {
                        userMenu.classList.add('hidden');
                        userBtn.setAttribute('aria-expanded', 'false');
                    } else {
                        userMenu.classList.remove('hidden');
                        userBtn.setAttribute('aria-expanded', 'true');
                    }
                });
                document.addEventListener('click', function (e) {
                    if (!userMenu.contains(e.target) && !userBtn.contains(e.target)) {
                        userMenu.classList.add('hidden');
                        userBtn.setAttribute('aria-expanded', 'false');
                    }
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') {
                        userMenu.classList.add('hidden');
                        userBtn.setAttribute('aria-expanded', 'false');
                    }
                });
            }

            /* ===== Scroll shadow: #sok-header (public) & #sok-topbar (app) ===== */
            var stickyEls = [
                document.getElementById('sok-header'),
                document.getElementById('sok-topbar')
            ].filter(Boolean);

            if (stickyEls.length) {
                var threshold = 8;
                var ticking = false;

                var updateShadow = function () {
                    var y = window.scrollY;
                    stickyEls.forEach(function (el) {
                        if (y > threshold) el.classList.add('sok-header-scrolled');
                        else el.classList.remove('sok-header-scrolled');
                    });
                    ticking = false;
                };

                window.addEventListener('scroll', function () {
                    if (!ticking) {
                        window.requestAnimationFrame(updateShadow);
                        ticking = true;
                    }
                }, { passive: true });

                updateShadow();
            }
        })();
    </script>
</body>

</html>