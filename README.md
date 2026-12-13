# SMARTBIN IoT

Website monitoring tempat sampah pintar berbasis **PHP 8 + MySQL** dengan integrasi **ESP32**. Sistem memakai **tepat dua kontainer**:

| Kontainer | Tipe | Material |
|-----------|------|----------|
| **Kontainer 1** (`BIN-01`) | Bernilai jual (`valuable`) | PCB, Tembaga, Kuningan, Aluminium |
| **Kontainer 2** (`BIN-02`) | Non-nilai jual (`non_valuable`) | Daun, Kertas, Plastik |

Fitur utama: dashboard real-time, monitoring kapasitas, riwayat klasifikasi, laporan & ekspor CSV, pengaturan perangkat, mode DEMO terpisah dari data perangkat, serta REST API ber-API-Key untuk ESP32.

---

## 1. Teknologi

- **Backend**: PHP 8.1+ (PDO, session, prepared statement)
- **Database**: MySQL 8 / MariaDB 10.4+
- **Frontend**: HTML5, CSS3, Bootstrap 5, Bootstrap Icons, Chart.js (aset lokal, tanpa CDN)
- **Firmware**: PlatformIO + Arduino framework, ESP32 DevKit V1
- **Sensor**: 2x HX711 + load cell, 2x HC-SR04, 1x servo sortir

Tidak wajib Composer/Node. Semua aset frontend sudah tersedia di `assets/vendor/`.

---

## 2. Struktur Proyek

```
smart_bin/
├── api/                     REST API (JSON)
│   ├── dashboard.php        ringkasan dashboard
│   ├── status.php           status sistem + koneksi perangkat
│   ├── containers.php       data 2 kontainer + material
│   ├── waste.php            ingest klasifikasi dari ESP32
│   ├── container-status.php ingest berat kontainer dari ESP32
│   ├── device-status.php    heartbeat ESP32
│   └── demo.php             enable/disable/generate/reset data DEMO
├── assets/
│   ├── css/style.css
│   ├── js/ (app.js, dashboard.js, monitoring.js, reports.js)
│   ├── img/logo.svg
│   └── vendor/ (bootstrap, bootstrap-icons, chart.js)
├── config/
│   ├── config.php           loader .env + konstanta
│   └── database.php         koneksi PDO
├── database/
│   └── smartbin_db.sql      skema + seed data
├── docs/
│   ├── API.md               dokumentasi REST API
│   └── HARDWARE.md          wiring, kalibrasi, perakitan
├── includes/
│   ├── bootstrap.php        bootstrap halaman web
│   ├── api_bootstrap.php    bootstrap endpoint API
│   ├── functions.php        helper, auth, CSRF, settings
│   ├── analytics.php        query data (filter source)
│   ├── header.php
│   └── footer.php
├── src/main.cpp             firmware ESP32
├── platformio.ini
├── dashboard.php
├── monitoring.php
├── classifications.php
├── history.php
├── reports.php
├── settings.php
├── login.php
├── logout.php
├── index.php
├── .env / .env.example
└── .htaccess
```

---

## 3. Instalasi Cepat (Laragon/Windows)

### 3.1 Prasyarat
- PHP 8.1+ dengan ekstensi `pdo_mysql`, `mbstring`, `fileinfo`
- MySQL 8 / MariaDB
- (Opsional untuk firmware) PlatformIO CLI / VS Code + extension PlatformIO

### 3.2 Siapkan database
```powershell
# dari root proyek, sesuaikan path mysql.exe
& "C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe" -u root --default-character-set=utf8mb4 `
  -e "source C:/laragon/www/smart_bin/database/smartbin_db.sql"
```
Atau lewat phpMyAdmin: buat database `smartbin_db`, lalu import `database/smartbin_db.sql` (encoding UTF-8).

> Hindari `Get-Content ... | mysql` di PowerShell 5.1 karena dapat merusak karakter UTF-8 (mis. `©`). Gunakan `source` seperti di atas.

### 3.3 Konfigurasi `.env`
```powershell
Copy-Item .env.example .env
```
Sesuaikan minimal:
```env
APP_ENV=local
APP_DEBUG=true
APP_TIMEZONE=Asia/Jakarta
APP_URL=
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=smartbin_db
DB_USER=root
DB_PASS=
```
> `APP_URL` boleh dikosongkan jika aplikasi dijalankan di root domain/folder. Isi bila memakai sub-path/port, mis. `http://localhost:8099`.

### 3.4 Jalankan
- **Laragon**: letakkan folder di `C:\laragon\www\smart_bin`, akses `http://smart_bin.test/`.
- **PHP built-in server**:
```powershell
php -S 127.0.0.1:8099 -t C:\laragon\www\smart_bin
```
Buka `http://127.0.0.1:8099`.

### 3.5 Login awal
- Username: `admin`
- Password: `admin123`

**Segera ganti password** di menu **Pengaturan → Keamanan**.

---

## 4. Mode DEMO vs Data Perangkat

- Data perangkat selalu memakai `source = 'device'`.
- Data simulasi memakai `source = 'demo'` dan **tidak pernah dicampur**.
- Saat DEMO aktif, dashboard & monitoring menampilkan banner simulasi.
- Begitu ESP32 mengirim data (`/api/waste.php` atau `/api/container-status.php`), mode DEMO otomatis dimatikan.
- Tombol DEMO tersedia di dashboard/monitoring: **Generate**, **Matikan**, **Hapus data demo**.

> Sistem **tidak** menampilkan perangkat sebagai "online" sebelum ada heartbeat dari ESP32. Status offline dihitung dari `offline_timeout` (default 120 detik).

---

## 5. Konfigurasi ESP32

1. Buka `src/main.cpp`, sesuaikan blok **KONFIGURASI UTAMA**:
   - `WIFI_SSID`, `WIFI_PASSWORD`
   - `SERVER_BASE_URL` (contoh `http://192.168.1.10/smart_bin` atau `http://192.168.1.10:8099`)
   - `API_KEY` (samakan dengan **Pengaturan → Koneksi ESP32**)
   - `DEVICE_ID`, `DEVICE_NAME`
   - Faktor kalibrasi `HX711_FACTOR_BIN1/2`
2. Upload:
```powershell
& "$env:USERPROFILE\.platformio\penv\Scripts\platformio.exe" run -t upload
& "$env:USERPROFILE\.platformio\penv\Scripts\platformio.exe" device monitor
```
3. Perintah Serial yang tersedia (115200 baud):
```
CLASSIFY:PCB:95.5          Sortir + ukur + kirim (butuh sensor)
SIM:Plastik:0.25:90        Kirim data simulasi tanpa sensor
SEND                        Kirim heartbeat + status kontainer
STATUS                      Tampilkan berat & level
TARE                        Tare ulang (kontainer harus kosong)
```

Detail wiring, kalibrasi, dan asumsi mekanik: **`docs/HARDWARE.md`**.

---

## 6. REST API Singkat

Semua endpoint ingest memerlukan header `X-API-Key`. Endpoint baca (`dashboard.php`, `containers.php`) menerima **session admin** atau `X-API-Key`.

| Method | Endpoint | Fungsi |
|--------|----------|--------|
| POST | `/api/waste.php` | Simpan hasil klasifikasi + berat |
| POST | `/api/container-status.php` | Update berat kedua kontainer |
| POST | `/api/device-status.php` | Heartbeat/status ESP32 |
| GET | `/api/dashboard.php` | Data dashboard |
| GET | `/api/containers.php` | Data kontainer + material |
| GET | `/api/status.php` | Status ringkas sistem |
| POST | `/api/demo.php` | Aksi DEMO (butuh session + CSRF) |

Contoh:
```powershell
$h = @{ 'X-API-Key' = 'sb_dev_7f3c9a1e5b2d4068' }
Invoke-RestMethod -Uri "http://127.0.0.1:8099/api/waste.php" -Method Post -Headers $h `
  -ContentType 'application/json' `
  -Body '{"material":"PCB","container_id":1,"weight":0.5,"confidence":95.5}'
```
Dokumentasi lengkap: **`docs/API.md`**.

---

## 7. Logika Dua Kontainer

API `waste.php` memvalidasi material terhadap kontainer:
- `PCB`, `Tembaga`, `Kuningan`, `Aluminium` → **wajib** kontainer **1**
- `Daun`, `Kertas`, `Plastik` → **wajib** kontainer **2**

Jika material tidak dikenal, kontainer tidak sesuai, berat negatif, atau confidence di luar 0–100, API mengembalikan **HTTP 422** dan data tidak disimpan. Data yang valid memperbarui berat kontainer (`container_status`, source `device`).

---

## 8. Keamanan

- Password admin di-hash bcrypt (`password_hash`).
- CSRF token pada semua form dan aksi demo/settings.
- API memakai API Key (`X-API-Key`); API Key dapat diganti di Settings.
- Login dibatasi 6 percobaan / 10 menit per sesi.
- Session idle timeout 2 jam, cookie `HttpOnly` + `SameSite=Lax`.
- Prepared statement PDO untuk semua query.
- Security header (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `X-XSS-Protection`).
- `.env` dan `storage/` tidak boleh di-commit.

**Untuk produksi**: set `APP_DEBUG=false`, gunakan HTTPS, ganti password & API Key default, batasi akses database, dan arahkan document root ke folder proyek (bukan membuka `storage/`/`.env`).

---

## 9. Pengujian yang Sudah Dilakukan

- Import SQL & verifikasi 7 tabel, user admin, seed kontainer/material/settings.
- Login valid/invalid, proteksi halaman tanpa session, CSRF pada aksi demo.
- Ingest PCB → K1 dan Plastik → K2 berhasil.
- Penolakan material tidak dikenal, kontainer salah, berat negatif, container_id tidak valid (422).
- Penolakan API Key salah (401) dan akses GET dengan API Key valid (200).
- Heartbeat perangkat + status online + RSSI.
- DEMO generate 136 record, mode demo aktif, dashboard/monitoring/classifications/history/reports/settings render 200.
- Ekspor CSV riwayat (200, `text/csv`).
- Mode DEMO otomatis nonaktif setelah data perangkat masuk.
- Firmware ESP32 berhasil dikompilasi (`SUCCESS`, RAM 14.1%, Flash 61.1%).

Checklist uji manual setelah instalasi:
1. Login, ganti password.
2. Generate DEMO → cek dashboard, monitoring, laporan, riwayat.
3. Kirim `POST /api/waste.php` dengan API Key → banner DEMO hilang, data masuk.
4. Nyalakan ESP32 → status perangkat online, berat kontainer ter-update.
5. Uji `CLASSIFY:` dan pastikan servo mengarah ke kontainer yang benar.

---

## 10. Troubleshooting

| Masalah | Solusi |
|---------|--------|
| `Unknown database 'smartbin_db'` | Import ulang `database/smartbin_db.sql`. |
| Halaman blank / error 500 | Set `APP_DEBUG=true`, cek `storage/php-error.log`. |
| Login selalu gagal | Pastikan seed user admin ter-import; reset password via SQL jika perlu. |
| API 401 | `X-API-Key` tidak dikirim/salah; samakan dengan Settings. |
| API 422 kontainer | Material harus sesuai kontainer 1/2. |
| Data DEMO bercampur | Jangan mengubah `source`; gunakan tombol Demo di UI. |
| ESP32 gagal konek | Cek `SERVER_BASE_URL` memakai IP LAN (bukan `localhost`), port, firewall, dan Wi-Fi 2.4 GHz. |
| Berat tidak stabil | Kalibrasi HX711, pastikan load cell terpasang benar, hindari getaran. |

---

## 11. Asumsi & Batasan

- Sumber hasil klasifikasi AI belum menjadi bagian repo ini; firmware menerima hasil melalui Serial (`CLASSIFY:<material>:<confidence>`) dari modul kamera/AI atau PC, lalu menyortir dan mengirim data.
- Persentase isi kontainer dihitung dari **berat** (load cell). HC-SR04 dipakai untuk pemantauan level lokal (dikirim sebagai `level_percent` informatif) dan dapat menjadi alarm penuh tambahan.
- Posisi servo (`40°`, `90°`, `140°`) adalah asumsi mekanik; sesuaikan dengan desain fisik.
- Tare HX711 dilakukan saat boot dengan asumsi kontainer kosong; gunakan perintah `TARE` saat kondisi kosong.
- Satu perangkat ESP32 melayani dua kontainer. Untuk multi-perangkat, perlu penyesuaian `device_id` dan topologi.
