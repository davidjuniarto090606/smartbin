# SMARTBIN REST API

Base URL mengikuti lokasi instalasi, contoh:
- `http://localhost/smart_bin`
- `http://127.0.0.1:8099`

Semua respons memakai JSON UTF-8. Endpoint POST menerima body `application/json`.

---

## 1. Autentikasi

### 1.1 API Key (ESP32 / integrasi)
Kirim header:
```
X-API-Key: sb_dev_7f3c9a1e5b2d4068
```
API Key aktif dapat dilihat/diganti di **Pengaturan → Koneksi ESP32**. Nilai disimpan di `system_settings.api_key`.

Alternatif yang didukung: `Authorization: Bearer <key>`, query `?api_key=`, atau field POST `api_key`. Header tetap direkomendasikan.

### 1.2 Sesi Admin
Endpoint baca (`dashboard.php`, `containers.php`) dapat diakses dengan cookie session admin. Endpoint `status.php` dan `demo.php` **wajib** session admin.

### 1.3 CSRF
Aksi `POST /api/demo.php` dari browser wajib menyertakan:
- Header `X-CSRF-Token: <token>`, atau
- Field JSON `csrf_token: <token>`

Token tersedia di halaman (`window.SMARTBIN.csrfToken` / `<meta name="csrf-token">`).

### 1.4 Status kode umum
| Kode | Arti |
|------|------|
| 200 | Berhasil |
| 400 | JSON tidak valid |
| 401 | API Key/sesi tidak valid |
| 405 | Metode salah |
| 419 | CSRF tidak valid |
| 422 | Validasi data gagal |
| 500 | Kesalahan server |

Format error:
```json
{
  "success": false,
  "message": "Penjelasan kesalahan."
}
```

---

## 2. Endpoint Ingest (ESP32)

### 2.1 `POST /api/waste.php`
Menyimpan satu hasil klasifikasi. Material menentukan kontainer secara otomatis dan **wajib cocok**:

| Material | container_id |
|----------|--------------|
| PCB, Tembaga, Kuningan, Aluminium | `1` |
| Daun, Kertas, Plastik | `2` |

**Header**: `X-API-Key`

**Body**:
```json
{
  "material": "PCB",
  "container_id": 1,
  "weight": 0.5,
  "confidence": 95.5,
  "device_id": "SMARTBIN-ESP32-01",
  "firmware_version": "1.0.0",
  "wifi_rssi": -62
}
```

| Field | Wajib | Keterangan |
|-------|-------|------------|
| `material` | Ya* | Nama material. *Bisa diganti `category_id`. |
| `category_id` | Alternatif | ID kategori (1–7). |
| `weight` / `weight_kg` | Ya | Angka kg, `0`–`1000`, tidak boleh negatif. |
| `confidence` | Tidak | 0–100, default `0`. |
| `container_id` | Tidak | Jika dikirim harus sama dengan kontainer material. |
| `device_id` | Tidak | Default dari Settings. |
| `firmware_version`, `wifi_rssi` | Tidak | Dicatat pada heartbeat otomatis. |

**Sukses 200**:
```json
{
  "success": true,
  "message": "Data sampah berhasil disimpan.",
  "demo_mode_disabled": false,
  "data": {
    "id": 1,
    "material": "PCB",
    "category_id": 1,
    "container_id": 1,
    "container_code": "BIN-01",
    "weight_kg": 0.5,
    "confidence": 95.5,
    "status": "stored",
    "source": "device",
    "device_id": "SMARTBIN-ESP32-01",
    "recorded_at": "2026-12-13 22:37:11",
    "container_status": {
      "current_weight_kg": 0.5,
      "capacity_kg": 10,
      "fill_percentage": 5,
      "is_full": false
    }
  }
}
```

Efek samping:
- Menambah `current_weight_kg` kontainer (source `device`).
- Memperbarui heartbeat perangkat.
- Mematikan mode DEMO jika sedang aktif (`demo_mode_disabled: true`).

**Error contoh**:
```json
{"success":false,"message":"Material PCB harus masuk ke kontainer 1 (Kontainer Bernilai Jual). Data ditolak.","expected_container_id":1}
```
```json
{"success":false,"message":"Material \"Baterai\" tidak dikenali atau tidak aktif.","allowed_materials":["Aluminium","Kuningan","PCB","Tembaga","Daun","Kertas","Plastik"]}
```

---

### 2.2 `POST /api/container-status.php`
Memperbarui berat/kapasitas kontainer. Mendukung bentuk array atau objek tunggal.

**Header**: `X-API-Key`

**Body array**:
```json
{
  "containers": [
    { "container_id": 1, "weight_kg": 2.4 },
    { "container_id": 2, "weight_kg": 1.15 }
  ],
  "device_id": "SMARTBIN-ESP32-01"
}
```

**Body objek**:
```json
{ "container_id": 1, "weight_kg": 2.4, "capacity_kg": 10 }
```

| Field | Wajib | Keterangan |
|-------|-------|------------|
| `container_id` | Ya | Hanya `1` atau `2`. |
| `weight_kg` / `weight` | Ya | 0–1000 kg. |
| `capacity_kg` | Tidak | Default dari tabel `containers`; harus > 0. |
| `device_id`, `firmware_version`, `wifi_rssi` | Tidak | Untuk heartbeat. |

Field tambahan seperti `level_percent` (dari HC-SR04) diterima dan diabaikan; persentase isi dihitung dari berat.

**Sukses 200**:
```json
{
  "success": true,
  "message": "Status kontainer berhasil diperbarui.",
  "source": "device",
  "data": [ { "id": 1, "code": "BIN-01", "current_weight_kg": 2.4, "fill_percentage": 24, "is_full": false, "...": "..." } ],
  "updated_at": "2026-12-13 22:37:12"
}
```

Aturan:
- `container_id` selain 1/2 → 422.
- Duplikat `container_id` → 422.
- Berat negatif / kapasitas tidak valid → 422.
- Mode DEMO otomatis nonaktif.

---

### 2.3 `POST /api/device-status.php`
Heartbeat/perangkat online. Kirim setiap 15–30 detik.

**Header**: `X-API-Key`

**Body**:
```json
{
  "device_id": "SMARTBIN-ESP32-01",
  "device_name": "SmartBin ESP32 Utama",
  "is_online": true,
  "firmware_version": "1.0.0",
  "wifi_rssi": -62,
  "ip_address": "192.168.1.50"
}
```

| Field | Wajib | Keterangan |
|-------|-------|------------|
| `device_id` | Tidak | Pola `[A-Za-z0-9._-]{1,64}`. Default Settings. |
| `device_name` | Tidak | Maks. 100 karakter. |
| `is_online` | Tidak | Boolean, default `true`. `false` menandai offline. |
| `firmware_version` | Tidak | Maks. 30 karakter. |
| `wifi_rssi` | Tidak | Integer -150..0. |
| `ip_address` | Tidak | Jika kosong memakai IP request. |

**Sukses 200**:
```json
{
  "success": true,
  "message": "Status perangkat diterima.",
  "device": {
    "device_id": "SMARTBIN-ESP32-01",
    "device_name": "SmartBin ESP32 Utama",
    "is_online": 1,
    "last_seen": "2026-12-13 22:37:12",
    "last_seen_ago": "0 detik lalu",
    "firmware_version": "1.0.0",
    "ip_address": "127.0.0.1",
    "wifi_rssi": -60
  },
  "server_time": "2026-12-13 22:37:12"
}
```

Status dianggap offline bila `is_online = 0` atau `last_seen` lebih lama dari `offline_timeout` (default 120 detik).

---

## 3. Endpoint Baca

### 3.1 `GET /api/dashboard.php`
Query: `?source=device|demo` (opsional). Tanpa `source`:
- session admin → mengikuti mode aktif (demo/device)
- API Key tanpa session → `device`

**Auth**: session admin atau `X-API-Key`.

**Respons**: objek `dashboard_payload()`:
```json
{
  "success": true,
  "source": "device",
  "demo_mode": false,
  "server_time": "2026-12-13 22:36:59",
  "last_update": null,
  "summary": {
    "total_records": 0,
    "total_weight_kg": 0,
    "valuable_weight_kg": 0,
    "non_valuable_weight_kg": 0,
    "valuable_records": 0,
    "non_valuable_records": 0,
    "avg_confidence": 0,
    "estimated_value": 0,
    "today_records": 0,
    "today_weight_kg": 0
  },
  "containers": [ { "id": 1, "code": "BIN-01", "name": "Kontainer Bernilai Jual", "...": "..." } ],
  "daily": [],
  "materials": [],
  "recent": [],
  "device": { "...": "..." }
}
```
Field aktual mengikuti `dashboard_payload()` di `includes/analytics.php`.

---

### 3.2 `GET /api/containers.php`
Query: `?source=device|demo`. **Auth**: session atau API Key.

**Respons**:
```json
{
  "success": true,
  "source": "device",
  "demo_mode": false,
  "containers": [
    {
      "id": 1,
      "code": "BIN-01",
      "name": "Kontainer Bernilai Jual",
      "category_type": "valuable",
      "current_weight_kg": 2.4,
      "capacity_kg": 10,
      "fill_percentage": 24,
      "is_full": false,
      "status_label": "Belum penuh",
      "materials": [
        { "id": 1, "material": "PCB", "weight_kg": 0.5, "records": 1, "unit_price": 45000 }
      ]
    }
  ],
  "summary": { "...": "..." },
  "device": { "...": "..." },
  "last_update": "2026-12-13 22:37:12",
  "server_time": "2026-12-13 22:37:12"
}
```

---

### 3.3 `GET /api/status.php`
**Auth**: session admin saja. Untuk badge navbar.

```json
{
  "success": true,
  "demo_mode": false,
  "source": "device",
  "device": { "is_online": false, "...": "..." },
  "last_update": null,
  "server_time": "2026-12-13 22:37:12"
}
```

---

## 4. Demo

### 4.1 `POST /api/demo.php`
**Auth**: session admin + CSRF.

**Body**:
```json
{ "action": "generate" }
```

| Action | Efek |
|--------|------|
| `enable` | Aktifkan mode DEMO (tanpa mengubah data). |
| `disable` | Matikan mode DEMO. |
| `generate` | Hapus data demo lama, buat 110–145 record acak (7–14 hari), sinkronkan berat demo, aktifkan DEMO. |
| `reset` | Hapus seluruh data demo, nolkan status demo, matikan DEMO. |

**Sukses generate**:
```json
{
  "success": true,
  "demo_mode": true,
  "message": "Data DEMO berhasil dibuat (136 catatan). Dashboard kini menampilkan mode simulasi.",
  "generated_at": "2026-12-13 22:37:24",
  "summary": { "total_records": 136, "total_weight_kg": 35.826, "...": "..." }
}
```

Semua data demo memakai `source = 'demo'` dan tidak memengaruhi data perangkat.

---

## 5. Contoh PowerShell

```powershell
$base = 'http://127.0.0.1:8099'
$key  = 'sb_dev_7f3c9a1e5b2d4068'
$h    = @{ 'X-API-Key' = $key }

# Kirim klasifikasi
Invoke-RestMethod "$base/api/waste.php" -Method Post -Headers $h -ContentType 'application/json' `
  -Body '{"material":"Tembaga","container_id":1,"weight":0.3,"confidence":91.2}'

# Update kedua kontainer
Invoke-RestMethod "$base/api/container-status.php" -Method Post -Headers $h -ContentType 'application/json' `
  -Body '{"containers":[{"container_id":1,"weight_kg":2.4},{"container_id":2,"weight_kg":1.15}]}'

# Heartbeat
Invoke-RestMethod "$base/api/device-status.php" -Method Post -Headers $h -ContentType 'application/json' `
  -Body '{"device_id":"SMARTBIN-ESP32-01","is_online":true,"firmware_version":"1.0.0","wifi_rssi":-60}'

# Baca dashboard
Invoke-RestMethod "$base/api/dashboard.php?source=device" -Headers $h
```

---

## 6. Catatan Integrasi

- Gunakan IP LAN server (bukan `localhost`) dari ESP32.
- Pastikan `SERVER_BASE_URL` tanpa trailing slash dan sertakan sub-path/port bila ada.
- Kirim `Content-Type: application/json`.
- Interval heartbeat yang disarankan: 15 detik; status kontainer: 30 detik.
- Jangan mengirim berat negatif atau material di luar daftar; API akan menolak.
- Untuk produksi gunakan HTTPS dan ganti API Key default.
