<?php
/**
 * includes/helpers.php — Sok!Anak
 *
 * Kumpulan helper function yang dipakai lintas file. Single source of
 * truth untuk logic yang tidak boleh diduplikasi di content pages.
 *
 * Isi:
 *  - sok_sync_anak_from_latest_pengukuran() : sync cache kolom di tabel
 *    `anak` dari baris pengukuran terbaru. Dipanggil setelah INSERT /
 *    UPDATE / DELETE pengukuran.
 *  - sok_build_url()                        : build URL + query string
 *    untuk link pagination dengan mempertahankan filter aktif ($_GET).
 *
 * Prinsip file ini:
 *  - Tidak start session, tidak require database, tidak die/exit.
 *    Caller bertanggung jawab penuh atas bootstrap.
 *  - Tidak ada side effect saat include — hanya definisi fungsi.
 *  - Semua fungsi dibungkus guard function_exists() agar idempotent dan
 *    aman di-require_once berkali-kali.
 *  - Butuh ekstensi `mysqli` (built-in PHP 8).
 *
 * Pemakaian (content pages):
 *   require_once __DIR__ . '/includes/helpers.php';
 */

// ============================================================
// Sync cache tabel `anak` dari pengukuran terbaru
// ============================================================
/**
 * Refresh kolom cache pada tabel `anak` dari baris pengukuran terbaru.
 *
 * Konteks: kolom berat_badan, panjang_badan, lingkar_kepala,
 * lingkar_lengan, dan foto_pengukuran di tabel `anak` adalah cache
 * dari tabel `pengukuran` (dipakai untuk performa query list/dashboard).
 * Setiap operasi yang mengubah isi pengukuran WAJIB memanggil fungsi
 * ini agar cache tidak stale.
 *
 * Perilaku:
 *  - Jika masih ada pengukuran → update cache dari baris terbaru
 *    (ORDER BY tanggal_pengukuran DESC, created_at DESC LIMIT 1).
 *  - Jika tidak ada pengukuran → NULL-kan semua kolom cache.
 *  - Fail-safe: error di-log via error_log() lalu return; tidak throw.
 *    Alasan: fungsi ini dipanggil SETELAH operasi utama sukses.
 *    Kegagalan sync tidak boleh membatalkan redirect / commit operasi
 *    utama; sync dapat di-retry manual jika perlu.
 *
 * @param mysqli $conn    Koneksi DB aktif
 * @param int    $anak_id ID anak yang cache-nya di-sync
 * @return void
 */
if (!function_exists('sok_sync_anak_from_latest_pengukuran')) {
    function sok_sync_anak_from_latest_pengukuran(mysqli $conn, int $anak_id): void
    {
        // Ambil pengukuran terbaru untuk anak ini.
        $stmt_latest = $conn->prepare(
            "SELECT berat_badan, panjang_badan, lingkar_kepala, lingkar_lengan, foto_pengukuran
             FROM pengukuran
             WHERE anak_id = ?
             ORDER BY tanggal_pengukuran DESC, created_at DESC
             LIMIT 1"
        );
        if (!$stmt_latest) {
            error_log("[SokAnak] sync anak: prepare failed: " . $conn->error);
            return;
        }

        $stmt_latest->bind_param("i", $anak_id);
        if (!$stmt_latest->execute()) {
            error_log("[SokAnak] sync anak: select latest failed: " . $stmt_latest->error);
            $stmt_latest->close();
            return;
        }
        $latest = $stmt_latest->get_result()->fetch_assoc();
        $stmt_latest->close();

        if ($latest) {
            // Ada pengukuran — update cache dari pengukuran terbaru.
            $upd = $conn->prepare(
                "UPDATE anak SET berat_badan = ?, panjang_badan = ?, lingkar_kepala = ?,
                                 lingkar_lengan = ?, foto_pengukuran = ?
                 WHERE id = ?"
            );
            if ($upd) {
                // bind_param tidak menerima PHP null untuk tipe string —
                // konversi eksplisit: (float) → string, atau null.
                $bb = $latest['berat_badan']    !== null ? (string) $latest['berat_badan']    : null;
                $pb = $latest['panjang_badan']  !== null ? (string) $latest['panjang_badan']  : null;
                $lk = $latest['lingkar_kepala'] !== null ? (string) $latest['lingkar_kepala'] : null;
                $ll = $latest['lingkar_lengan'] !== null ? (string) $latest['lingkar_lengan'] : null;
                $ft = $latest['foto_pengukuran'] ?? null;

                $upd->bind_param("sssssi", $bb, $pb, $lk, $ll, $ft, $anak_id);
                if (!$upd->execute()) {
                    error_log("[SokAnak] sync anak: update with latest failed: " . $upd->error);
                }
                $upd->close();
            }
        } else {
            // Tidak ada pengukuran — null-kan cache
            // (mis. semua pengukuran anak sudah dihapus).
            $upd = $conn->prepare(
                "UPDATE anak SET berat_badan = NULL, panjang_badan = NULL,
                                 lingkar_kepala = NULL, lingkar_lengan = NULL,
                                 foto_pengukuran = NULL
                 WHERE id = ?"
            );
            if ($upd) {
                $upd->bind_param("i", $anak_id);
                if (!$upd->execute()) {
                    error_log("[SokAnak] sync anak: null-out failed: " . $upd->error);
                }
                $upd->close();
            }
        }
    }
}

// ============================================================
// Build URL pagination
// ============================================================
/**
 * Gabungkan $_GET dengan override $new_params menjadi URL ber-query.
 *
 * $new_params menang jika key-nya sama dengan $_GET. Dipakai untuk link
 * pagination agar filter aktif (q, jk, dsb) tetap terbawa saat berpindah
 * halaman. Contoh: sok_build_url('anak.php', ['page' => 2]) menghasilkan
 * "anak.php?q=budi&jk=L&page=2" bila filter q dan jk sedang aktif.
 *
 * $base_page dibuat eksplisit (bukan dari $_SERVER) agar:
 *  - fungsi dapat di-unit-test tanpa request context;
 *  - call site mudah di-grep;
 *  - fungsi bisa dipakai untuk membangun URL ke halaman lain.
 *
 * @param string $base_page  Nama file tujuan (mis. 'anak.php')
 * @param array  $new_params Parameter yang di-override / ditambahkan
 * @return string URL dengan query string (selalu ada '?' meski kosong)
 */
if (!function_exists('sok_build_url')) {
    function sok_build_url(string $base_page, array $new_params = []): string
    {
        $params = array_merge($_GET, $new_params);
        return $base_page . '?' . http_build_query($params);
    }
}