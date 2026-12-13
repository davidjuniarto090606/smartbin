# SMARTBIN — Panduan Hardware & Firmware ESP32

Dokumen ini melengkapi `src/main.cpp`. Semua pin dapat diubah pada blok **KONFIGURASI UTAMA**.

---

## 1. Daftar Komponen

| Komponen | Jumlah | Fungsi |
|----------|--------|--------|
| ESP32 DevKit V1 | 1 | Kontroler utama + Wi-Fi |
| HX711 | 2 | Penguat load cell (Kontainer 1 & 2) |
| Load cell (5 kg disarankan) | 2 | Berat kontainer |
| HC-SR04 | 2 | Level/tinggi isi kontainer |
| Servo SG90/MG996R | 1 | Mekanisme sortir |
| LED + resistor 220Ω | 1 | Indikator status |
| Catu daya 5V (min. 2A) | 1 | Servo + sensor |
| Kabel, PCB, timah | - | Perakitan |

> **Penting**: servo dan sensor 5V sebaiknya memakai catu daya terpisah dari 3.3V ESP32, tetapi **GND harus disatukan**.

---

## 2. Pemetaan Pin (default firmware)

| Fungsi | GPIO | Catatan |
|--------|------|---------|
| HX711 #1 DT | 32 | Input |
| HX711 #1 SCK | 33 | Output |
| HX711 #2 DT | 25 | Input |
| HX711 #2 SCK | 26 | Output |
| HC-SR04 #1 TRIG | 27 | Output |
| HC-SR04 #1 ECHO | 34 | Input-only, gunakan pembagi tegangan |
| HC-SR04 #2 TRIG | 14 | Output |
| HC-SR04 #2 ECHO | 35 | Input-only, gunakan pembagi tegangan |
| Servo signal | 13 | Output PWM |
| LED status | 2 | Output (LED bawaan board) |

Hindari GPIO 6–11 (flash), 0/12/15 (strapping), dan 34–39 sebagai output.

### 2.1 Wiring HX711 → Load Cell

| HX711 | Load Cell | Warna umum |
|-------|-----------|------------|
| E+ | Excitation + | Merah |
| E- | Excitation - | Hitam |
| A+ | Signal + | Putih |
| A- | Signal - | Hijau |

- HX711 `VCC` → 3.3V (modul umum) atau 5V bila modul mendukung; **DT/SCK tetap 3.3V**.
- HX711 `GND` → GND.
- Pasang load cell di bawah platform kontainer (satu load cell per kontainer, atau 4 load cell paralel per kontainer bila memakai junction).

### 2.2 HC-SR04
- `VCC` → 5V, `GND` → GND, `TRIG` → GPIO output.
- `ECHO` menghasilkan 5V. Untuk ESP32 gunakan **pembagi tegangan** (mis. 1kΩ + 2kΩ) agar aman di 3.3V.

### 2.3 Servo
- `VCC` → 5V eksternal, `GND` → GND bersama, `SIGNAL` → GPIO 13.
- Posisi default: `90°` netral, `40°` ke Kontainer 1, `140°` ke Kontainer 2. Sesuaikan dengan mekanik.

---

## 3. Kalibrasi HX711

1. Pasang load cell pada platform kontainer **tanpa beban**.
2. Upload firmware, buka Serial Monitor 115200.
3. Kirim perintah `TARE` saat kontainer kosong.
4. Letakkan beban diketahui, mis. **1 kg**, lalu baca nilai mentah. Alternatif: gunakan sketch kalibrasi HX711 standar.
5. Hitung faktor:
   ```
   faktor = nilai_raw / berat_kg
   ```
   Contoh: raw `-7050` untuk 1 kg → `HX711_FACTOR_BIN1 = -7050.0f`.
6. Isi `HX711_FACTOR_BIN1` dan `HX711_FACTOR_BIN2` di `src/main.cpp`, upload ulang.
7. Verifikasi dengan perintah `STATUS`; berat harus mendekati beban aktual.

Catatan:
- Faktor bisa negatif tergantung orientasi load cell.
- Tare otomatis saat boot (`AUTO_TARE_ON_BOOT`) mengasumsikan kontainer kosong. Jika kontainer sudah berisi saat reboot, status berat akan mulai dari nol; lakukan `TARE` hanya saat kosong.
- Untuk akurasi lebih baik, gunakan load cell 4-wire dengan modul HX711 terkalibrasi dan hindari getaran.

---

## 4. Kalibrasi Ultrasonic (level)

- `EMPTY_DISTANCE_CM_BIN1/2` = jarak sensor ke dasar kontainer dalam cm saat kosong.
- Level dihitung: `((empty - distance) / empty) * 100`, dibatasi 0–100%.
- Nilai `level_percent` dikirim sebagai informasi tambahan pada `/api/container-status.php`.
- Persentase isi yang ditampilkan website dihitung dari **berat** (`current_weight_kg / capacity_kg`), bukan ultrasonic. Ultrasonic berguna untuk verifikasi/alarm lokal.

---

## 5. Alur Kerja Firmware

1. **Boot**: inisialisasi sensor, servo netral, koneksi Wi-Fi, tare awal.
2. **Heartbeat** setiap 15 detik → `/api/device-status.php`.
3. **Status kontainer** setiap 30 detik → `/api/container-status.php` (berat + level).
4. **Klasifikasi** (perintah Serial dari modul AI/PC):
   ```
   CLASSIFY:PCB:95.5
   ```
   - Material dipetakan ke Kontainer 1/2.
   - Servo bergerak ke kontainer tujuan lalu kembali netral.
   - Firmware membaca berat sebelum & sesudah, menunggu hingga 12 detik sampai ada kenaikan ≥ 0.01 kg dan stabil.
   - Selisih berat dikirim ke `/api/waste.php` beserta confidence.
5. **Simulasi tanpa sensor**:
   ```
   SIM:Plastik:0.25:90
   ```
   Mengirim data berat langsung ke server.
6. **Perintah lain**:
   - `SEND` — kirim heartbeat + status sekarang.
   - `STATUS` — tampilkan berat, jarak, level.
   - `TARE` — tare ulang (kontainer harus kosong).

Jika berat tidak terdeteksi (mis. load cell belum terpasang), data **tidak** dikirim agar tidak membuat record palsu. Servo tetap bergerak.

---

## 6. Build & Upload

```powershell
& "$env:USERPROFILE\.platformio\penv\Scripts\platformio.exe" run
& "$env:USERPROFILE\.platformio\penv\Scripts\platformio.exe" run -t upload
& "$env:USERPROFILE\.platformio\penv\Scripts\platformio.exe" device monitor
```

`platformio.ini` sudah memuat dependensi:
- `bogde/HX711`
- `bblanchon/ArduinoJson`
- `madhephaestus/ESP32Servo`

Hasil build terakhir: **SUCCESS**, RAM ±14%, Flash ±61%.

### Konfigurasi wajib sebelum upload
```cpp
#define WIFI_SSID        "GANTI_NAMA_WIFI"
#define WIFI_PASSWORD    "GANTI_PASSWORD_WIFI"
#define SERVER_BASE_URL  "http://192.168.1.10/smart_bin"
#define API_KEY          "sb_dev_7f3c9a1e5b2d4068"
#define DEVICE_ID        "SMARTBIN-ESP32-01"
```

- Gunakan IP LAN server, bukan `localhost`.
- Jika server memakai port, tulis lengkap: `http://192.168.1.10:8099`.
- Samakan `API_KEY` dengan **Pengaturan → Koneksi ESP32**.
- ESP32 hanya mendukung Wi-Fi **2.4 GHz**.

---

## 7. Indikator LED

| Kondisi | LED |
|---------|-----|
| Wi-Fi terputus | Berkedip ±1 Hz |
| Wi-Fi terhubung | Menyala |

---

## 8. Asumsi Mekanik

- Servo menggerakkan flap/gerbang yang mengarahkan barang ke salah satu dari dua kontainer.
- Posisi `40°`/`140°` adalah placeholder; sesuaikan setelah perakitan.
- Satu ESP32 melayani dua kontainer. Untuk kebutuhan multi-titik, tambahkan `DEVICE_ID` unik per unit dan sesuaikan alur data.
- Hasil klasifikasi AI berasal dari modul/PC terpisah melalui Serial. Format dapat diubah di `handleCommand()` bila sumber klasifikasi berbeda (mis. MQTT atau HTTP).

---

## 9. Troubleshooting Hardware

| Gejala | Kemungkinan penyebab | Solusi |
|--------|----------------------|--------|
| Berat selalu 0 | HX711 tidak siap / wiring salah | Cek DT/SCK, VCC, GND; tekan `STATUS` |
| Berat negatif besar | Faktor/arah load cell salah | Ubah tanda faktor, kalibrasi ulang |
| Berat melayang | Daya tidak stabil / getaran | Catu daya cukup, filter, jauhkan dari motor |
| Servo bergetar/reset ESP32 | Servo mengambil daya dari 3.3V | Pakai 5V eksternal + GND bersama |
| Ultrasonic selalu -1 | Echo tidak terbaca | Cek pembagi tegangan, jarak objek, kabel |
| ESP32 gagal POST | URL/IP/firewall | Pastikan satu jaringan, port terbuka, `SERVER_BASE_URL` benar |
| API 401 | API Key beda | Samakan dengan Settings |
