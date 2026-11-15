# Infrastruktur AIoT Sok!Anak

![alt text](assets/img/sokanak_architecture.webp)

Sok!Anak merupakan platform kesehatan gizi anak berbasis data WHO yang ditujukan untuk posyandu, dengan fokus pada privasi dan keamanan data. Arsitektur dan infrastruktur — yang meliputi kecerdasan buatan (AI), Internet of Things (IoT), dan aplikasi web — dijalankan secara lokal serta dikelola mandiri untuk mendukung kedaulatan data, tanpa mengirimkan data ke pihak eksternal.

Aplikasi dan infrastruktur beroperasi sepenuhnya di lingkungan lokal. Untuk akses publik, tersedia dua opsi:

- **Cloudflare Tunnel** (rekomendasi untuk kemudahan) — origin tidak mengekspos port publik, HTTPS di-handle Cloudflare edge.
- **Headscale** (untuk yang memilih pengelolaan penuh secara mandiri) — VPN mesh self-hosted, HTTPS self-signed atau via reverse proxy.

## Persyaratan Hosting

> [!TIP]
> Gunakan server fisik (misalnya Raspberry Pi atau server bekas) untuk mencapai kedaulatan digital penuh. Apabila memilih layanan hosting, gunakan Cloud Hosting (VPS) yang berlokasi di Indonesia. Penggunaan platform shared hosting berbasis PHP konvensional **tidak disarankan**, karena sistem memerlukan akses langsung ke protokol MQTT serta layanan sistem lainnya.

### Spesifikasi Minimum

| Komponen | Tanpa AI | Dengan AI (7B) |
|----------|----------|-----------------|
| CPU | 2 core | 8 core |
| RAM | 4 GB | 16 GB |
| Storage | 20 GB | 50 GB |
| GPU | tidak perlu | opsional |

---

## Prasyarat Sistem

### 1. Instalasi Podman

```bash
curl -fLO https://git.ricalnet.my.id/rical/digital-independence/raw/branch/main/install-podman.sh
chmod +x install-podman.sh
./install-podman.sh
```

Verifikasi:

```bash
podman version
podman-compose version
```

### 2. Instalasi Dependensi Aplikasi Web

Jalankan perintah berikut untuk menginstal semua paket yang diperlukan (PHP 8.4, Nginx, MariaDB, ekstensi PHP):

```bash
sudo apt install -y nginx mariadb-server php8.4-fpm php8.4-mysql \
    php8.4-mbstring php8.4-zip php8.4-gd php8.4-curl \
    php8.4-imagick php8.4-gmp php8.4-intl php8.4-apcu \
    rsync curl
```

> [!NOTE]
> Origin **tidak menggunakan SSL self-signed**. HTTPS di-handle Cloudflare Tunnel atau Headscale. Konfigurasi Nginx di repositori hanya listen di loopback `127.0.0.1:8088`.

### 3. Pemeriksaan Konfigurasi Pra-Deployment

#### a. Konfigurasi Database (`config/database.php`)

Sesuaikan parameter berikut:

| Parameter | Keterangan |
|-----------|-------------|
| `host` | Alamat server database (umumnya `localhost`) |
| `database` | Nama database yang akan digunakan |
| `username` | Username database |
| `password` | Password database — **wajib diganti dari default** di production |
| `kecamatan_list` | Daftar kecamatan sesuai kebutuhan |
| `desa_list` | Daftar desa/kelurahan sesuai kebutuhan |

> [!WARNING]
> File `config/database.php` **dikecualikan dari deploy rsync** untuk mencegah overwrite kredensial production. Pada deploy pertama, deploy script akan menyalin file dari source. Pada deploy berikutnya, file production akan dipertahankan.

Kredensial juga dapat di-supply via environment variable untuk production:

| Env Variable | Fallback |
|--------------|----------|
| `SOKANAK_DB_HOST` | `localhost` |
| `SOKANAK_DB_USER` | `admin` |
| `SOKANAK_DB_PASS` | `changeme` (wajib diganti) |
| `SOKANAK_DB_NAME` | `posyandu_db` |

#### b. Sinkronisasi Konfigurasi Wilayah

Parameter `kecamatan_list` dan `desa_list` harus diselaraskan di semua file berikut:

- `config/database.php`
- `settings.php`
- `signup.php`
- `includes/footer.php` (JS `desaData`)

#### c. Konfigurasi Database Awal (`docs/db/start_db.sql`)

Pastikan baris terakhir file ini (konfigurasi user database) disesuaikan dengan kredensial database yang digunakan.

#### d. Konfigurasi Direktori IoT

**File:** `iot/get_latest_height.php` dan `iot/get_latest_weight.php`

Sesuaikan perintah berikut:

```php
$command = 'mosquitto_sub -h [IP_ADDRESS] -t "iot/nama_sensor" -u [USERNAME] -P [PASSWORD] -C 1 -W 3 2>&1';
```

Ganti nilai dalam tanda kurung siku `[ ]` dengan nilai yang sesuai.

---

## Setup Database

1. Buka terminal MySQL:
   ```bash
   sudo mysql -u root -p
   ```

2. Salin seluruh isi file `docs/db/start_db.sql` dan tempelkan di terminal MySQL, lalu tekan Enter.

3. Verifikasi:
   ```bash
   sudo mysql -u root -p -e "SHOW DATABASES; USE posyandu_db; SHOW TABLES;"
   ```

---

## Konfigurasi Nginx

1. Copy konfigurasi dari repo ke nginx:

   ```bash
   sudo cp docs/nginx-default /etc/nginx/sites-available/sokanak.conf
   sudo ln -sf /etc/nginx/sites-available/sokanak.conf /etc/nginx/sites-enabled/sokanak.conf
   sudo rm -f /etc/nginx/sites-enabled/default
   ```

2. Uji konfigurasi:

   ```bash
   sudo nginx -t
   ```

3. Reload (bukan restart — graceful):

   ```bash
   sudo systemctl reload nginx
   ```

### Poin Penting Konfigurasi Nginx

- **Listen `127.0.0.1:8088`** — origin hanya di loopback, tidak expose publik.
- **`default_type text/html`** — cegah MIME `application/octet-stream` untuk route yang belum match.
- **`location @extensionless`** dengan `rewrite ... last` — route `/anak` → `/anak.php` via PHP handler (bukan serve static).
- **Static asset caching 30 hari** + `immutable`.
- **Block PHP di `/uploads/`** — defense in depth untuk mencegah upload shell.
- **Rate limit 30 r/s burst 20** — per IP, hanya untuk PHP.
- **Allow private network range** — kompatibel dengan Cloudflare Tunnel (localhost, Docker bridge, VM terpisah).

---

## Deployment Aplikasi

```bash
chmod +x deploy.sh
./deploy.sh
```

### Yang dilakukan `deploy.sh`

1. Validasi source (`index.php`, `assets/`, `config/`, `includes/`).
2. Cek PHP-FPM socket (`/run/php/php8.4-fpm.sock`).
3. Cek `php.ini` (`expose_php`, `upload_max_filesize`, `post_max_size`, `memory_limit`) + warn actionable.
4. Cek `mime.types` di `nginx.conf`.
5. Backup rotation (keep 5 recent) di `/var/backups/sokanak/`.
6. Backup folder production saat ini.
7. `rsync -a --delete` — preserve `uploads/` dan `config/database.php`.
8. Set permission (`www-data:www-data`, dirs 755, files 644).
9. Reload PHP-FPM + Nginx (graceful).
10. Smoke test (`/`, `/login`, `/bantuan`, static asset) + verifikasi `Content-Type: text/html`.

### Setup Sudo NOPASSWD (untuk automation)

```bash
echo "$USER ALL=(ALL) NOPASSWD: ALL" | sudo tee /etc/sudoers.d/sokanak-deploy
sudo chmod 0440 /etc/sudoers.d/sokanak-deploy
```

### Post-Deploy Manual (sekali setup)

```bash
# Fix php.ini (Sok!Anak butuh upload >= 2MB, buffer 4M)
sudo sed -i 's/^expose_php = On/expose_php = Off/' /etc/php/8.4/fpm/php.ini
sudo sed -i 's/^upload_max_filesize = .*/upload_max_filesize = 4M/' /etc/php/8.4/fpm/php.ini
sudo sed -i 's/^post_max_size = .*/post_max_size = 10M/' /etc/php/8.4/fpm/php.ini
sudo sed -i 's/^memory_limit = .*/memory_limit = 256M/' /etc/php/8.4/fpm/php.ini
sudo systemctl restart php8.4-fpm

# Hapus phpinfo.php dari webroot (jika ada)
sudo rm -f /var/www/sokanak/phpinfo.php

# Setup log rotation
sudo tee /etc/logrotate.d/sokanak > /dev/null <<'EOF'
/var/log/nginx/sokanak_access.log /var/log/nginx/sokanak_error.log {
    daily
    rotate 14
    missingok
    notifempty
    compress
    delaycompress
    sharedscripts
    postrotate
        [ -f /run/nginx.pid ] && kill -USR1 $(cat /run/nginx.pid) 2>/dev/null || true
    endscript
}
EOF
```

---

## Cloudflare Tunnel (Akses Publik)

### 1. Instalasi `cloudflared`

```bash
curl -L https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-amd64.deb -o cloudflared.deb
sudo dpkg -i cloudflared.deb
```

### 2. Authenticate

```bash
cloudflared tunnel login
```

### 3. Buat Tunnel

```bash
cloudflared tunnel create sokanak
```

### 4. Konfigurasi `~/.cloudflared/config.yml`

```yaml
tunnel: <TUNNEL_ID>
credentials-file: /home/<user>/.cloudflared/<TUNNEL_ID>.json

ingress:
  - hostname: sokanak.id
    service: http://127.0.0.1:8088
  - hostname: www.sokanak.id
    service: http://127.0.0.1:8088
  - service: http_status:404
```

### 5. Route DNS

```bash
cloudflared tunnel route dns sokanak <TUNNEL_ID>
cloudflared tunnel route dns www.sokanak <TUNNEL_ID>
```

### 6. Systemd Service

```bash
sudo cloudflared service install
sudo systemctl enable --now cloudflared
sudo systemctl status cloudflared
```

### 7. Verifikasi

```bash
curl -I https://sokanak.id/
# Harus 200 atau 302 (redirect login)
```

---

## Deployment Layanan AI Self-Hosted (Open WebUI)

Sok!Anak menyediakan layanan konsultasi AI yang berjalan secara lokal menggunakan Open WebUI. Layanan ini memastikan seluruh data konsultasi tetap berada di server.

### 1. Clone Repositori `digital-independence`

```bash
git clone https://git.ricalnet.my.id/rical/digital-independence ~/digital-independence
cd ~/digital-independence
chmod +x install-podman.sh
./install-podman.sh
```

### 2. Konfigurasi Environment

```bash
dipen env open-webui
```

Sesuaikan parameter yang diperlukan.

### 3. Jalankan Layanan

```bash
dipen up open-webui
sleep 30
dipen logs open-webui
```

### 4. Verifikasi

```bash
curl -I http://127.0.0.1:3000/
```

Akses via browser: `http://127.0.0.1:3000` (loopback-only). Untuk akses jarak jauh, tambahkan subdomain di Cloudflare Tunnel `config.yml`:

```yaml
ingress:
  - hostname: sokanak.id
    service: http://127.0.0.1:8088
  - hostname: ai.sokanak.id
    service: http://127.0.0.1:3000
  - service: http_status:404
```

---

## Sinkronisasi Perangkat IoT

> [!TIP]
> Panduan teknis: [Deploy MQTT Broker dengan Podman — Eclipse Mosquitto](https://docs.ricalnet.my.id/posts/deploy-mqtt-broker-dengan-podman-panduan-teknis-eclipse-mosquitto/)

### 1. Konfigurasi Koneksi Server

Sesuaikan baris berikut:

| File | Baris yang disesuaikan |
|------|------------------------|
| `iot/get_latest_height.php` | `$command = 'mosquitto_sub...'` |
| `iot/get_latest_weight.php` | `$command = 'mosquitto_sub...'` |

Contoh:

```php
$command = 'mosquitto_sub -h 192.168.0.50 -t "iot/sensor_tinggi" -u mqtt_user -P rahasia123 -C 1 -W 3 2>&1';
```

### 2. Flash Firmware Sensor

#### a. Sesuaikan Konfigurasi Firmware

- Sensor Berat (Load Cell HX711): `sensors/hx711/src/main.cpp`
- Sensor Tinggi (Ultrasonik): `sensors/ultrasonic/src/main.cpp`

Parameter yang perlu disesuaikan: SSID WiFi, password WiFi, IP MQTT broker, username, password, dan topic MQTT.

#### b. Deploy Firmware

```bash
python3 -m venv venv
source venv/bin/activate
pip install platformio
python3 deploy.py
```

`deploy.py` akan mengompilasi dan meng-upload firmware ke mikrokontroler yang terhubung.

---

## Konfigurasi `php.ini` (Production)

Ringkasan parameter yang direkomendasikan (`/etc/php/8.4/fpm/php.ini`):

| Parameter | Nilai | Alasan |
|-----------|-------|--------|
| `expose_php` | `Off` | Sembunyikan versi PHP |
| `upload_max_filesize` | `4M` | Sok!Anak limit 2MB, buffer 2x |
| `post_max_size` | `10M` | multipart overhead |
| `memory_limit` | `256M` | cegah OOM killer |
| `max_execution_time` | `60` | cukup untuk semua query |
| `opcache.enable` | `1` | performa |
| `opcache.validate_timestamps` | `0` | performa production (wajib reload FPM setelah deploy) |

---

## Verifikasi Setelah Deployment

| Komponen | Metode Verifikasi |
|----------|-------------------|
| Web Server | `curl -I http://127.0.0.1:8088/` → 200/302 + `Content-Type: text/html` |
| Extensionless routing | `curl -I http://127.0.0.1:8088/anak` → 200/302 + `Content-Type: text/html` |
| Static asset | `curl -I http://127.0.0.1:8088/assets/img/logo.webp` → 200 + `Cache-Control: public, immutable` |
| Database | Login ke aplikasi, periksa data muncul |
| MQTT | `dipen logs mqtt` — pastikan broker menerima publish dari sensor |
| AI Self-Hosted | `curl -I http://127.0.0.1:3000/` → 200 |
| Cloudflare Tunnel | `curl -I https://sokanak.id/` → 200/302 (dari internet) |
| SSL (Cloudflare) | Ikon kunci di browser untuk domain HTTPS |

**Smoke test otomatis** sudah termasuk di `deploy.sh` (Step 10: `/`, `/login`, `/bantuan`, static asset + verifikasi `Content-Type`).

---

## Sumber Daya Tambahan

| Sumber Daya | Deskripsi | Lokasi / Tautan |
|-------------|-----------|-----------------|
| Source Code Sensor (Firmware) | Kode sumber perangkat keras IoT | `sensors/` |
| MQTT Broker (Docker) | Panduan MQTT broker self-hosted | `iot/mqtt/README.md` |
| Open WebUI (AI Self-Hosted) | Konfigurasi AI | `~/digital-independence/open-webui/.env` |
| Pendaftaran Pengguna | `true` = buka, `false` = tutup | `signup.php` (`$signup_disabled`) |
| Deploy Script | Automation deploy | `deploy.sh` |
| Nginx Config | Konfigurasi production | `docs/nginx-default` |
| Changelog PHP | Refactor 17 file (v5.6 → v9.1.2) | Komentar header tiap file |

---

## Troubleshooting

| Gejala | Kemungkinan | Solusi |
|--------|-------------|--------|
| `502 Bad Gateway` | PHP-FPM socket tidak ada | `sudo systemctl status php8.4-fpm` |
| `Content-Type: application/octet-stream` di halaman PHP | Nginx `try_files` salah config | Pastikan `location @extensionless` dengan `rewrite ... last` |
| Icon hilang di sidebar | `svg_icons.php` tidak load | Pastikan `require_once 'includes/svg_icons.php'` di top file |
| Foto upload ditolak | `upload_max_filesize < 2M` | Naikkan ke `4M` di `php.ini` + restart FPM |
| Foto tidak tampil | File hilang / path traversal reject | Cek `safe_upload_exists()` + folder `uploads/` permission |
| Print laporan tanpa data | Filter kosong / DB tidak ada | Cek filter form, cek DB `pengukuran` table |
| Cloudflare Tunnel 502 | Origin down / nginx down | `sudo systemctl status nginx` + `cloudflared` |
| Rate limit 503 | Terlalu banyak request | Increase `burst` di `sokanak.conf` atau turunkan di client |
| `nginx -t` fail | Syntax error config | Cek `/var/log/nginx/error.log` |
| Login loop | Cookie `Secure` di HTTP | Pastikan PHP detects HTTP (bukan HTTPS) untuk session cookie |

---

**Sok!Anak** — Sistem Observasi Kesehatan Anak berbasis IoT + AI, on-premise, data sovereignty untuk Indonesia.