<?php
/**
 * includes/header.php — Sok!Anak
 *
 * Membuka layout aplikasi, memuat meta/SEO, dan menyediakan helper bersama.
 *
 * Varian layout yang dipilih via sok_is_app_layout():
 *  - App layout    : sidebar + topbar + breadcrumb (halaman setelah login).
 *  - Public layout : top nav responsif, menu mobile, user dropdown.
 *
 * Dependensi kritis:
 *  - includes/svg_icons.php WAJIB di-require_once di sini (sebelum semua
 *    pemakaian sok_icon()) sebagai single source of truth 77 ikon.
 *  - Content page yang mendefinisikan sok_icon() lokal harus
 *    require_once 'includes/svg_icons.php' di top file agar guard
 *    function_exists di halaman tersebut ter-skip dan header tetap
 *    mendapat registry lengkap.
 *
 * Helper publik yang diekspor ke halaman & footer:
 *  - sok_is_app_layout() : true jika halaman saat ini termasuk app layout
 *                          dan user sudah login. Single source of truth.
 *  - sok_icon()          : dari svg_icons.php.
 *  - $sok_nav_class(), $sok_nav_aria(), $sok_sidebar_class(), dst.
 *
 * Catatan markup: elemen wrapper yang dibuka di sini
 * (<div class="flex min-h-screen">, <main>, dst.) ditutup oleh footer.php
 * sesuai varian. Jaga komentar penutup (# /.flex, # /.flex-1) tetap sinkron.
 */

// ===== Session bootstrap (hanya jika belum aktif) =====
if (session_status() === PHP_SESSION_NONE) {
    $sok_isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');

    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $sok_isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, '/; samesite=Lax', '', $sok_isHttps, true);
    }
    session_start();
}

// Icon registry — wajib sebelum semua pemakaian sok_icon().
require_once __DIR__ . '/svg_icons.php';

// ===== Default meta & SEO =====
$default_title = 'Sistem Observasi Kesehatan Anak On-Premise';
$default_desc  = 'Sok!Anak: timbangan & pengukur tinggi otomatis, kalkulasi status gizi dengan LMS WHO resmi, rekomendasi oleh model AI open-source lokal, dan data tersimpan on-premise di infrastruktur instansi.';

$meta_title     = isset($page_title) && $page_title !== '' ? $page_title . ' — Sok!Anak' : 'Sok!Anak — ' . $default_title;
$meta_desc      = isset($page_description) && $page_description !== '' ? $page_description : $default_desc;
$meta_robots    = !empty($noindex) ? 'noindex, nofollow' : 'index, follow, max-image-preview:large';

// ===== Deteksi scheme (proxy-aware) =====
$sok_scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    ? 'https'
    : 'http';

// Hanya percaya X-Forwarded-Proto jika request datang dari proxy privat/reserved.
if ($sok_scheme === 'http') {
    $sok_remote = $_SERVER['REMOTE_ADDR'] ?? '';
    $sok_is_trusted_proxy = false;
    if ($sok_remote !== '' && filter_var($sok_remote, FILTER_VALIDATE_IP)) {
        $sok_is_trusted_proxy = !filter_var(
            $sok_remote,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }
    if ($sok_is_trusted_proxy && (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
        $sok_scheme = 'https';
    }
}

$sok_host = $_SERVER['HTTP_HOST'] ?? 'localhost';

// ===== Canonical =====
if (isset($page_canonical) && $page_canonical !== '') {
    $meta_canonical = $page_canonical;
} else {
    $sok_path = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    if ($sok_path !== '/' && substr($sok_path, -1) === '/') { $sok_path = rtrim($sok_path, '/'); }
    $meta_canonical = $sok_scheme . '://' . $sok_host . $sok_path;
}

// OG image — URL absolut.
$sok_og_image_url = $sok_scheme . '://' . $sok_host . '/assets/img/og-cover.webp';

// ===== Deteksi halaman aktif =====
$sok_current_page = basename($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? 'index.php');
if ($sok_current_page === '') $sok_current_page = 'index.php';
$sok_is_home = ($sok_current_page === 'index.php');

// ===== Anchor helper publik =====
$sok_href_sistem     = $sok_is_home ? '#sistem'      : 'index.php#sistem';
$sok_href_cara_kerja = $sok_is_home ? '#cara-kerja'  : 'index.php#cara-kerja';
$sok_href_onpremise  = $sok_is_home ? '#on-premise'  : 'index.php#on-premise';
$sok_href_kalkulator = $sok_is_home ? '#kalkulator'  : 'index.php#kalkulator';

// ===== Nav class helper publik =====
$sok_nav_class = function (string $page, string $variant = 'desktop') use ($sok_current_page): string {
    $is_active = ($sok_current_page === $page);
    if ($variant === 'mobile') {
        $base = 'block rounded-lg px-3 py-2 text-sm transition-colors';
        return $is_active
            ? $base . ' bg-brand-50 text-brand-700 font-semibold'
            : $base . ' font-medium text-ink-700 hover:bg-brand-50 hover:text-brand-700';
    }
    $base = 'relative rounded-t-md px-3 py-2 text-sm font-medium border-b-2 transition-colors';
    return $is_active
        ? $base . ' text-brand-700 border-brand-500'
        : $base . ' text-ink-600 border-transparent hover:text-brand-700';
};
$sok_nav_aria = function (string $page) use ($sok_current_page): string {
    return $sok_current_page === $page ? ' aria-current="page"' : '';
};

// ===== Helper layout — single source of truth =====
// Menentukan varian layout (app vs public) berdasarkan sesi + halaman aktif.
// Dikonsumsi oleh header (markup), footer (varian footer), dan sidebar.
if (!function_exists('sok_is_app_layout')) {
    function sok_is_app_layout(): bool {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        static $app_pages = null;
        if ($app_pages === null) {
            $app_pages = [
                'dashboard.php',
                'anak.php',
                'anak-form.php',
                'input-pengukuran.php',
                'edit-pengukuran.php',
                'riwayat-pengukuran.php',
                'laporan-bulanan.php',
                'settings.php',
            ];
        }
        $current = basename($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? 'index.php');
        if ($current === '') $current = 'index.php';
        return in_array($current, $app_pages, true);
    }
}

$logged_in = isset($_SESSION['user_id']);
$sok_use_sidebar = sok_is_app_layout();

// ===== Breadcrumb label map =====
$sok_page_label_map = [
    'dashboard.php'          => 'Dashboard',
    'anak.php'               => 'Data Anak',
    'anak-form.php'          => 'Data Anak',
    'riwayat-pengukuran.php' => 'Data Anak',
    'input-pengukuran.php'   => 'Pengukuran',
    'edit-pengukuran.php'    => 'Pengukuran',
    'laporan-bulanan.php'    => 'Laporan',
    'settings.php'           => 'Pengaturan',
    'bantuan.php'            => 'Bantuan',
];
$sok_page_label = $sok_page_label_map[$sok_current_page] ?? 'Dashboard';

// ===== Sidebar helpers =====
$sok_sidebar_is_active = function (array $pages) use ($sok_current_page): bool {
    return in_array($sok_current_page, $pages, true);
};
$sok_sidebar_class = function (bool $is_active): string {
    $base = 'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2';
    return $is_active
        ? $base . ' bg-brand-50 text-brand-700'
        : $base . ' text-ink-700 hover:bg-ink-100 hover:text-brand-700';
};

// sok_icon() tersedia dari svg_icons.php (lihat require_once di atas).
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0f172a">
    <meta name="color-scheme" content="light">

    <title><?php echo htmlspecialchars($meta_title, ENT_QUOTES, 'UTF-8'); ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($meta_desc, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="robots" content="<?php echo htmlspecialchars($meta_robots, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="canonical" href="<?php echo htmlspecialchars($meta_canonical, ENT_QUOTES, 'UTF-8'); ?>">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Sok!Anak">
    <meta property="og:title" content="<?php echo htmlspecialchars($meta_title, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($meta_desc, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:url" content="<?php echo htmlspecialchars($meta_canonical, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:image" content="<?php echo htmlspecialchars($sok_og_image_url, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Sok!Anak — Sistem Observasi Kesehatan Anak On-Premise">
    <meta property="og:locale" content="id_ID">
    <meta name="twitter:card" content="summary_large_image">

    <link rel="icon" type="image/webp" href="assets/img/logo.webp">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <?php /* Catatan produksi: ganti CDN Tailwind dengan build CSS sebelum rilis publik. */ ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'] },
                    colors: {
                        brand: { 50:'#fef2f2',100:'#fee2e2',200:'#fecaca',300:'#fca5a5',500:'#e2001a',600:'#c90017',700:'#a80013',900:'#7f000e' },
                        ink: { 50:'#f8fafc',100:'#f1f5f9',200:'#e2e8f0',300:'#cbd5e1',400:'#94a3b8',500:'#64748b',600:'#475569',700:'#334155',800:'#1e293b',900:'#0f172a' }
                    },
                    boxShadow: {
                        'soft': '0 1px 2px 0 rgb(15 23 42 / 0.04), 0 1px 3px 0 rgb(15 23 42 / 0.06)',
                        'lift': '0 12px 32px -16px rgb(15 23 42 / 0.20)'
                    }
                }
            }
        }
    </script>

    <style>
        html {
            scroll-behavior: smooth;
            -webkit-text-size-adjust: 100%;
            scroll-padding-top: 5rem;
        }
        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            *, *::before, *::after { animation-duration: 0.001ms !important; transition-duration: 0.001ms !important; }
        }
        .skip-link {
            position: absolute; left: -9999px; top: 0;
            background: #e2001a; color: #fff; padding: .625rem 1rem;
            border-radius: 0 0 .5rem 0; z-index: 60;
            font-size: .875rem; font-weight: 600; transition: left .15s ease;
        }
        .skip-link:focus { left: 0; outline: 2px solid #fff; outline-offset: 2px; }
        summary::-webkit-details-marker { display: none; }
        summary { list-style: none; }
        a:focus-visible, button:focus-visible, summary:focus-visible {
            outline: 2px solid #c90017; outline-offset: 2px;
        }
        .hero-pattern {
            background-image: radial-gradient(#0f172a 1px, transparent 1px);
            background-size: 22px 22px;
        }

        #userMenuBtn[aria-expanded="true"] svg[data-chevron] {
            transform: rotate(180deg);
        }

        header.sok-header-scrolled {
            box-shadow: 0 1px 2px 0 rgb(15 23 42 / 0.04), 0 1px 3px 0 rgb(15 23 42 / 0.06);
        }

        @media print {
            #sok-sidebar, #sok-sidebar-overlay, #sok-topbar { display: none !important; }
            .sok-app-main-wrap { padding-left: 0 !important; }
        }
    </style>
</head>

<body class="font-sans bg-white text-ink-900 antialiased">

    <a href="#main" class="skip-link">Lewati ke konten utama</a>

    <?php if ($sok_use_sidebar): ?>

    <!-- ============================================================ -->
    <!-- APP LAYOUT: SIDEBAR + TOPBAR                                  -->
    <!-- ============================================================ -->
    <div class="flex min-h-screen">

        <aside id="sok-sidebar"
               class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-ink-200 bg-white transition-transform duration-300 ease-out lg:sticky lg:top-0 lg:h-screen lg:translate-x-0 lg:transition-none"
               aria-label="Navigasi aplikasi">

            <div class="flex h-14 shrink-0 items-center border-b border-ink-200 px-4">
                <a href="dashboard.php" class="flex items-center gap-2.5" aria-label="Beranda Sok!Anak">
                    <picture>
                        <source srcset="assets/img/logo.webp" type="image/webp">
                        <img src="assets/img/logo.png" alt="" width="28" height="28"
                            class="h-7 w-7 rounded-md object-contain" fetchpriority="high">
                    </picture>
                    <span class="text-[15px] font-bold tracking-tight text-ink-900">
                        Sok<span class="text-brand-500">!</span>Anak
                    </span>
                </a>
            </div>

            <nav class="flex-1 overflow-y-auto p-3" aria-label="Navigasi utama">
                <p class="px-3 pb-2 pt-1 text-[11px] font-semibold uppercase tracking-wider text-ink-400">Operasional</p>
                <ul class="space-y-1">
                    <li>
                        <a href="dashboard.php"
                           class="<?php echo $sok_sidebar_class($sok_sidebar_is_active(['dashboard.php'])); ?>"
                           <?php echo $sok_sidebar_is_active(['dashboard.php']) ? 'aria-current="page"' : ''; ?>>
                            <?php echo sok_icon('home', 'h-4 w-4 shrink-0'); ?>
                            Dashboard
                        </a>
                    </li>
                    <li>
                        <a href="anak.php"
                           class="<?php echo $sok_sidebar_class($sok_sidebar_is_active(['anak.php', 'anak-form.php', 'riwayat-pengukuran.php'])); ?>"
                           <?php echo $sok_sidebar_is_active(['anak.php', 'anak-form.php', 'riwayat-pengukuran.php']) ? 'aria-current="page"' : ''; ?>>
                            <?php echo sok_icon('users', 'h-4 w-4 shrink-0'); ?>
                            Data Anak
                        </a>
                    </li>
                    <li>
                        <a href="input-pengukuran.php"
                           class="<?php echo $sok_sidebar_class($sok_sidebar_is_active(['input-pengukuran.php', 'edit-pengukuran.php'])); ?>"
                           <?php echo $sok_sidebar_is_active(['input-pengukuran.php', 'edit-pengukuran.php']) ? 'aria-current="page"' : ''; ?>>
                            <?php echo sok_icon('scale', 'h-4 w-4 shrink-0'); ?>
                            Pengukuran
                        </a>
                    </li>
                    <li>
                        <a href="laporan-bulanan.php"
                           class="<?php echo $sok_sidebar_class($sok_sidebar_is_active(['laporan-bulanan.php'])); ?>"
                           <?php echo $sok_sidebar_is_active(['laporan-bulanan.php']) ? 'aria-current="page"' : ''; ?>>
                            <?php echo sok_icon('file-text', 'h-4 w-4 shrink-0'); ?>
                            Laporan
                        </a>
                    </li>
                </ul>

                <div class="my-4 h-px bg-ink-100"></div>

                <p class="px-3 pb-2 pt-1 text-[11px] font-semibold uppercase tracking-wider text-ink-400">Lainnya</p>
                <ul class="space-y-1">
                    <li>
                        <a href="settings.php"
                           class="<?php echo $sok_sidebar_class($sok_sidebar_is_active(['settings.php'])); ?>"
                           <?php echo $sok_sidebar_is_active(['settings.php']) ? 'aria-current="page"' : ''; ?>>
                            <?php echo sok_icon('settings', 'h-4 w-4 shrink-0'); ?>
                            Pengaturan
                        </a>
                    </li>
                    <li>
                        <a href="change-password.php"
                           class="<?php echo $sok_sidebar_class(false); ?>">
                            <?php echo sok_icon('key', 'h-4 w-4 shrink-0'); ?>
                            Ganti Password
                        </a>
                    </li>
                    <li>
                        <a href="bantuan.php"
                           class="<?php echo $sok_sidebar_class(false); ?>">
                            <?php echo sok_icon('help-circle', 'h-4 w-4 shrink-0'); ?>
                            Bantuan
                        </a>
                    </li>
                </ul>
            </nav>

            <div class="shrink-0 border-t border-ink-200 p-3">
                <div class="flex items-center gap-2.5 rounded-lg bg-ink-50 p-2">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-500 text-xs font-semibold text-white ring-2 ring-brand-100">
                        <?php echo htmlspecialchars(strtoupper(substr($_SESSION['nama_lengkap'] ?? 'U', 0, 1)), ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-ink-900"><?php echo htmlspecialchars($_SESSION['nama_lengkap'] ?? 'User', ENT_QUOTES, 'UTF-8'); ?></p>
                        <p class="truncate text-xs capitalize text-ink-500">
                            <?php echo htmlspecialchars($_SESSION['role'] ?? 'kader', ENT_QUOTES, 'UTF-8'); ?> ·
                            <?php echo htmlspecialchars($_SESSION['desa'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                    </div>
                </div>
                <a href="logout.php" class="mt-2 flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-brand-600 transition-colors hover:bg-brand-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    <?php echo sok_icon('logout', 'h-4 w-4 shrink-0'); ?>
                    Keluar
                </a>
            </div>
        </aside>

        <div id="sok-sidebar-overlay"
             class="fixed inset-0 z-30 hidden bg-ink-900/50 backdrop-blur-sm lg:hidden"
             aria-hidden="true"></div>

        <div class="flex min-w-0 flex-1 flex-col sok-app-main-wrap">

            <header id="sok-topbar"
                    class="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-3 border-b border-ink-200 bg-white/95 px-4 backdrop-blur sm:px-6 transition-shadow duration-200">

                <button type="button" id="sidebarToggle"
                        class="lg:hidden inline-flex items-center justify-center rounded-lg p-2 text-ink-700 transition-colors hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                        aria-controls="sok-sidebar" aria-expanded="false" aria-label="Buka menu sidebar">
                    <?php echo sok_icon('menu', 'h-5 w-5'); ?>
                </button>

                <nav class="flex min-w-0 items-center gap-1.5 text-sm" aria-label="Breadcrumb">
                    <a href="dashboard.php" class="text-ink-500 transition-colors hover:text-brand-600">Dashboard</a>
                    <?php if ($sok_current_page !== 'dashboard.php'): ?>
                        <span class="text-ink-300" aria-hidden="true">/</span>
                        <span class="truncate font-medium text-ink-900"><?php echo htmlspecialchars($sok_page_label, ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                </nav>
            </header>

            <main id="main" tabindex="-1" class="flex-1">

    <?php else: ?>

    <!-- ============================================================ -->
    <!-- PUBLIC LAYOUT: TOP NAV                                        -->
    <!-- ============================================================ -->
    <header id="sok-header" class="sticky top-0 z-50 border-b border-ink-200 bg-white/95 backdrop-blur supports-[backdrop-filter]:bg-white/80 transition-shadow duration-200">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="flex h-16 items-center justify-between gap-6">

                <div class="flex items-center gap-3 shrink-0">
                    <a href="<?php echo $logged_in ? 'dashboard.php' : 'index.php'; ?>"
                        class="flex items-center gap-2.5" aria-label="Beranda Sok!Anak">
                        <picture>
                            <source srcset="assets/img/logo.webp" type="image/webp">
                            <img src="assets/img/logo.png" alt="" width="28" height="28"
                                class="h-7 w-7 rounded-md object-contain" fetchpriority="high">
                        </picture>
                        <span class="text-[15px] font-bold tracking-tight text-ink-900">
                            Sok<span class="text-brand-500">!</span>Anak
                        </span>
                    </a>
                </div>

                <nav class="hidden md:flex items-center gap-1 text-sm font-medium" aria-label="Navigasi utama">
                    <?php if ($logged_in): ?>
                        <a href="dashboard.php" class="<?php echo $sok_nav_class('dashboard.php'); ?>"<?php echo $sok_nav_aria('dashboard.php'); ?>>Dashboard</a>
                        <a href="anak.php" class="<?php echo $sok_nav_class('anak.php'); ?>"<?php echo $sok_nav_aria('anak.php'); ?>>Data Anak</a>
                        <a href="input-pengukuran.php" class="<?php echo $sok_nav_class('input-pengukuran.php'); ?>"<?php echo $sok_nav_aria('input-pengukuran.php'); ?>>Pengukuran</a>
                        <a href="laporan-bulanan.php" class="<?php echo $sok_nav_class('laporan-bulanan.php'); ?>"<?php echo $sok_nav_aria('laporan-bulanan.php'); ?>>Laporan</a>
                    <?php else: ?>
                        <a href="<?php echo $sok_href_sistem; ?>" class="relative rounded-t-md px-3 py-2 text-sm font-medium border-b-2 border-transparent text-ink-600 transition-colors hover:text-brand-700">Sistem</a>
                        <a href="<?php echo $sok_href_cara_kerja; ?>" class="relative rounded-t-md px-3 py-2 text-sm font-medium border-b-2 border-transparent text-ink-600 transition-colors hover:text-brand-700">Cara Kerja</a>
                        <a href="<?php echo $sok_href_onpremise; ?>" class="relative rounded-t-md px-3 py-2 text-sm font-medium border-b-2 border-transparent text-ink-600 transition-colors hover:text-brand-700">On-premise</a>
                        <a href="<?php echo $sok_href_kalkulator; ?>" class="relative rounded-t-md px-3 py-2 text-sm font-medium border-b-2 border-transparent text-ink-600 transition-colors hover:text-brand-700">Kalkulator</a>
                    <?php endif; ?>
                </nav>

                <div class="hidden md:flex items-center gap-2">
                    <?php if ($logged_in): ?>
                        <div class="relative">
                            <button type="button" id="userMenuBtn"
                                class="group flex items-center gap-2 rounded-full border border-ink-200 bg-white py-1 pl-1 pr-2.5 text-sm transition-colors hover:border-ink-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                aria-haspopup="true" aria-expanded="false" aria-label="Menu pengguna">
                                <span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-500 text-xs font-semibold text-white ring-2 ring-brand-100 transition-all group-hover:ring-brand-200">
                                    <?php echo htmlspecialchars(strtoupper(substr($_SESSION['nama_lengkap'] ?? 'U', 0, 1)), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <span class="max-w-[10rem] truncate text-ink-700"><?php echo htmlspecialchars($_SESSION['nama_lengkap'] ?? 'User', ENT_QUOTES, 'UTF-8'); ?></span>
                                <svg data-chevron class="h-3.5 w-3.5 shrink-0 text-ink-400 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div id="userMenu" aria-labelledby="userMenuBtn" class="hidden absolute right-0 top-full mt-2 w-56 rounded-xl border border-ink-200 bg-white p-1.5 shadow-lift">
                                <div class="px-3 py-2">
                                    <p class="text-sm font-semibold text-ink-900"><?php echo htmlspecialchars($_SESSION['nama_lengkap'] ?? 'User', ENT_QUOTES, 'UTF-8'); ?></p>
                                    <p class="text-xs capitalize text-ink-500">
                                        <?php echo htmlspecialchars($_SESSION['role'] ?? 'kader', ENT_QUOTES, 'UTF-8'); ?> ·
                                        <?php echo htmlspecialchars($_SESSION['desa'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                </div>
                                <div class="my-1 h-px bg-ink-100"></div>
                                <a href="settings.php" class="block rounded-lg px-3 py-2 text-sm text-ink-700 hover:bg-brand-50 hover:text-brand-700">Pengaturan</a>
                                <a href="change-password.php" class="block rounded-lg px-3 py-2 text-sm text-ink-700 hover:bg-brand-50 hover:text-brand-700">Ganti Password</a>
                                <a href="logout.php" class="block rounded-lg px-3 py-2 text-sm text-brand-600 hover:bg-brand-50">Keluar</a>
                            </div>
                        </div>
                    <?php else: ?>
                        <a href="bantuan.php" class="<?php echo $sok_nav_class('bantuan.php'); ?>"<?php echo $sok_nav_aria('bantuan.php'); ?>>Bantuan</a>
                        <a href="login.php" class="rounded-lg px-3.5 py-2 text-sm font-medium text-ink-700 transition-colors hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Masuk</a>
                        <a href="bantuan.php#kontak" class="inline-flex items-center gap-1.5 rounded-lg bg-brand-500 px-3.5 py-2 text-sm font-semibold text-white shadow-soft transition-all hover:bg-brand-600 hover:shadow-lift active:translate-y-px focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                            Minta akses
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </a>
                    <?php endif; ?>
                </div>

                <button type="button" id="navToggle"
                    class="md:hidden inline-flex items-center justify-center rounded-lg p-2 text-ink-700 transition-colors hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                    aria-controls="mobileMenu" aria-expanded="false" aria-label="Buka menu navigasi">
                    <svg id="navIconOpen" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                    <svg id="navIconClose" class="hidden h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        <div id="mobileMenu" class="hidden md:hidden border-t border-ink-200 bg-white">
            <nav class="mx-auto max-w-7xl px-4 py-3 sm:px-6" aria-label="Navigasi mobile">
                <?php if ($logged_in): ?>
                    <div class="mb-3 flex items-center gap-3 rounded-xl bg-ink-50 p-3">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-500 text-sm font-semibold text-white ring-2 ring-brand-100">
                            <?php echo htmlspecialchars(strtoupper(substr($_SESSION['nama_lengkap'] ?? 'U', 0, 1)), ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-ink-900"><?php echo htmlspecialchars($_SESSION['nama_lengkap'] ?? 'User', ENT_QUOTES, 'UTF-8'); ?></p>
                            <p class="truncate text-xs text-ink-500"><?php echo htmlspecialchars($_SESSION['desa'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                    </div>
                    <a href="dashboard.php" class="<?php echo $sok_nav_class('dashboard.php', 'mobile'); ?>"<?php echo $sok_nav_aria('dashboard.php'); ?>>Dashboard</a>
                    <a href="anak.php" class="<?php echo $sok_nav_class('anak.php', 'mobile'); ?>"<?php echo $sok_nav_aria('anak.php'); ?>>Data Anak</a>
                    <a href="input-pengukuran.php" class="<?php echo $sok_nav_class('input-pengukuran.php', 'mobile'); ?>"<?php echo $sok_nav_aria('input-pengukuran.php'); ?>>Pengukuran</a>
                    <a href="laporan-bulanan.php" class="<?php echo $sok_nav_class('laporan-bulanan.php', 'mobile'); ?>"<?php echo $sok_nav_aria('laporan-bulanan.php'); ?>>Laporan</a>
                    <div class="my-2 h-px bg-ink-100"></div>
                    <a href="settings.php" class="<?php echo $sok_nav_class('settings.php', 'mobile'); ?>"<?php echo $sok_nav_aria('settings.php'); ?>>Pengaturan</a>
                    <a href="change-password.php" class="block rounded-lg px-3 py-2 text-sm font-medium text-ink-700 hover:bg-brand-50 hover:text-brand-700">Ganti Password</a>
                    <a href="logout.php" class="block rounded-lg px-3 py-2 text-sm font-medium text-brand-600 hover:bg-brand-50">Keluar</a>
                <?php else: ?>
                    <a href="<?php echo $sok_href_sistem; ?>" class="block rounded-lg px-3 py-2 text-sm font-medium text-ink-700 hover:bg-brand-50 hover:text-brand-700">Sistem</a>
                    <a href="<?php echo $sok_href_cara_kerja; ?>" class="block rounded-lg px-3 py-2 text-sm font-medium text-ink-700 hover:bg-brand-50 hover:text-brand-700">Cara Kerja</a>
                    <a href="<?php echo $sok_href_onpremise; ?>" class="block rounded-lg px-3 py-2 text-sm font-medium text-ink-700 hover:bg-brand-50 hover:text-brand-700">On-premise</a>
                    <a href="<?php echo $sok_href_kalkulator; ?>" class="block rounded-lg px-3 py-2 text-sm font-medium text-ink-700 hover:bg-brand-50 hover:text-brand-700">Kalkulator</a>
                    <a href="bantuan.php" class="<?php echo $sok_nav_class('bantuan.php', 'mobile'); ?>"<?php echo $sok_nav_aria('bantuan.php'); ?>>Bantuan</a>
                    <div class="mt-2 grid grid-cols-2 gap-2 border-t border-ink-100 pt-3">
                        <a href="login.php" class="rounded-lg border border-ink-200 px-3 py-2 text-center text-sm font-medium text-ink-700 hover:bg-ink-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Masuk</a>
                        <a href="bantuan.php#kontak" class="rounded-lg bg-brand-500 px-3 py-2 text-center text-sm font-semibold text-white hover:bg-brand-600 active:translate-y-px focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Minta akses</a>
                    </div>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main id="main" tabindex="-1">

    <?php endif; ?>