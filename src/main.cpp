#include <Arduino.h>
#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <HX711.h>
#include <ESP32Servo.h>

// ============================================================
//  KONFIGURASI UTAMA - SESUAIKAN SEBELUM UPLOAD
// ============================================================
#define WIFI_SSID        "GANTI_NAMA_WIFI"
#define WIFI_PASSWORD    "GANTI_PASSWORD_WIFI"

// Contoh: http://192.168.1.10/smart_bin (tanpa garis miring di akhir)
// Jika memakai PHP built-in server: http://192.168.1.10:8099
#define SERVER_BASE_URL  "http://192.168.1.10/smart_bin"

// Samakan dengan system_settings.api_key di halaman Settings website.
#define API_KEY          "sb_dev_7f3c9a1e5b2d4068"
#define DEVICE_ID        "SMARTBIN-ESP32-01"
#define DEVICE_NAME      "SmartBin ESP32 Utama"
#define FIRMWARE_VERSION "1.0.0"

// ---- Pin HX711 (Load Cell) ----
#define HX711_DT_BIN1    32
#define HX711_SCK_BIN1   33
#define HX711_DT_BIN2    25
#define HX711_SCK_BIN2   26

// Faktor kalibrasi (raw HX711 per kg). Ukur dengan beban diketahui.
#define HX711_FACTOR_BIN1 (-7050.0f)
#define HX711_FACTOR_BIN2 (-7050.0f)

// ---- Pin HC-SR04 (Ultrasonic) ----
#define TRIG_BIN1        27
#define ECHO_BIN1        34
#define TRIG_BIN2        14
#define ECHO_BIN2        35

// Jarak sensor ke dasar kontainer (cm) untuk estimasi level.
#define EMPTY_DISTANCE_CM_BIN1 60.0f
#define EMPTY_DISTANCE_CM_BIN2 60.0f

// ---- Pin Servo ----
#define SERVO_PIN        13
#define SERVO_CENTER_DEG 90
#define SERVO_BIN1_DEG   40
#define SERVO_BIN2_DEG   140

// ---- Lain-lain ----
#define STATUS_LED_PIN   2
#define CAPACITY_KG_BIN1 10.0f
#define CAPACITY_KG_BIN2 10.0f

#define HEARTBEAT_INTERVAL_MS   15000UL
#define CONTAINER_SEND_INTERVAL 30000UL
#define ITEM_DETECT_TIMEOUT_MS  12000UL
#define MIN_ITEM_WEIGHT_KG      0.010f
#define AUTO_TARE_ON_BOOT       true

// ============================================================

HX711 scale1;
HX711 scale2;
Servo sorter;

float filteredKg[3] = {0.0f, 0.0f, 0.0f};
unsigned long lastHeartbeat = 0;
unsigned long lastContainerSend = 0;
unsigned long lastWifiAttempt = 0;
String serialBuffer;

int materialToContainer(const String &material) {
    String m = material;
    m.trim();
    m.toLowerCase();

    if (m == "pcb" || m == "tembaga" || m == "kuningan" || m == "aluminium") {
        return 1;
    }
    if (m == "daun" || m == "kertas" || m == "plastik") {
        return 2;
    }
    return -1;
}

HX711 &scaleFor(int bin) {
    return bin == 1 ? scale1 : scale2;
}

float factorFor(int bin) {
    return bin == 1 ? HX711_FACTOR_BIN1 : HX711_FACTOR_BIN2;
}

float capacityFor(int bin) {
    return bin == 1 ? CAPACITY_KG_BIN1 : CAPACITY_KG_BIN2;
}

float readWeightKg(int bin, byte samples = 5) {
    HX711 &scale = scaleFor(bin);
    if (!scale.is_ready()) {
        return filteredKg[bin];
    }

    float kg = scale.get_units(samples);
    if (isnan(kg) || isinf(kg)) {
        return filteredKg[bin];
    }
    if (kg < 0.0f && kg > -0.05f) {
        kg = 0.0f;
    }

    filteredKg[bin] = (filteredKg[bin] * 0.65f) + (kg * 0.35f);
    if (filteredKg[bin] < 0.0f) {
        filteredKg[bin] = 0.0f;
    }
    return filteredKg[bin];
}

float readDistanceCm(int bin) {
    int trig = bin == 1 ? TRIG_BIN1 : TRIG_BIN2;
    int echo = bin == 1 ? ECHO_BIN1 : ECHO_BIN2;

    digitalWrite(trig, LOW);
    delayMicroseconds(3);
    digitalWrite(trig, HIGH);
    delayMicroseconds(10);
    digitalWrite(trig, LOW);

    unsigned long duration = pulseIn(echo, HIGH, 30000UL);
    if (duration == 0) {
        return -1.0f;
    }
    return (duration * 0.0343f) / 2.0f;
}

float readDistanceMedian(int bin) {
    float samples[3];
    int valid = 0;
    for (int i = 0; i < 3; i++) {
        float d = readDistanceCm(bin);
        if (d > 0) {
            samples[valid++] = d;
        }
        delay(30);
    }
    if (valid == 0) {
        return -1.0f;
    }
    if (valid == 1) {
        return samples[0];
    }
    if (valid == 2) {
        return (samples[0] + samples[1]) / 2.0f;
    }

    float a = samples[0], b = samples[1], c = samples[2];
    if ((a > b && a < c) || (a < b && a > c)) return a;
    if ((b > a && b < c) || (b < a && b > c)) return b;
    return c;
}

int levelPercent(int bin) {
    float emptyDistance = bin == 1 ? EMPTY_DISTANCE_CM_BIN1 : EMPTY_DISTANCE_CM_BIN2;
    float distance = readDistanceMedian(bin);
    if (distance < 0 || emptyDistance <= 0) {
        return 0;
    }
    float percent = ((emptyDistance - distance) / emptyDistance) * 100.0f;
    if (percent < 0) percent = 0;
    if (percent > 100) percent = 100;
    return (int)round(percent);
}

void sortTo(int bin) {
    int angle = bin == 1 ? SERVO_BIN1_DEG : SERVO_BIN2_DEG;
    sorter.write(angle);
    delay(1200);
    sorter.write(SERVO_CENTER_DEG);
    delay(600);
}

bool postJson(const String &path, const JsonDocument &doc) {
    if (WiFi.status() != WL_CONNECTED) {
        Serial.println("[HTTP] WiFi tidak terhubung, kirim dibatalkan.");
        return false;
    }

    String url = String(SERVER_BASE_URL) + path;
    String body;
    serializeJson(doc, body);

    WiFiClient client;
    HTTPClient http;
    http.setConnectTimeout(5000);
    http.setTimeout(8000);

    if (!http.begin(client, url)) {
        Serial.println("[HTTP] Gagal membuka koneksi ke " + url);
        return false;
    }

    http.addHeader("Content-Type", "application/json");
    http.addHeader("X-API-Key", API_KEY);

    int code = http.POST(body);
    String response = http.getString();
    http.end();

    Serial.printf("[HTTP] POST %s -> %d\n", path.c_str(), code);
    if (response.length() > 0) {
        Serial.println("[HTTP] " + response);
    }
    return code >= 200 && code < 300;
}

bool sendHeartbeat() {
    JsonDocument doc;
    doc["device_id"] = DEVICE_ID;
    doc["device_name"] = DEVICE_NAME;
    doc["is_online"] = true;
    doc["firmware_version"] = FIRMWARE_VERSION;
    doc["wifi_rssi"] = WiFi.RSSI();
    doc["ip_address"] = WiFi.localIP().toString();
    return postJson("/api/device-status.php", doc);
}

bool sendContainerStatus() {
    JsonDocument doc;
    JsonArray containers = doc["containers"].to<JsonArray>();

    for (int bin = 1; bin <= 2; bin++) {
        float kg = readWeightKg(bin);
        JsonObject item = containers.add<JsonObject>();
        item["container_id"] = bin;
        item["weight_kg"] = roundf(kg * 1000.0f) / 1000.0f;
        item["capacity_kg"] = capacityFor(bin);
        item["level_percent"] = levelPercent(bin);
    }

    doc["device_id"] = DEVICE_ID;
    doc["firmware_version"] = FIRMWARE_VERSION;
    doc["wifi_rssi"] = WiFi.RSSI();

    return postJson("/api/container-status.php", doc);
}

bool sendWaste(const String &material, float weightKg, float confidence) {
    int bin = materialToContainer(material);
    if (bin < 0) {
        Serial.println("[SORTIR] Material tidak dikenal: " + material);
        return false;
    }
    if (weightKg <= 0.0f) {
        Serial.println("[SORTIR] Berat tidak valid, data tidak dikirim.");
        return false;
    }

    JsonDocument doc;
    doc["material"] = material;
    doc["container_id"] = bin;
    doc["weight"] = roundf(weightKg * 1000.0f) / 1000.0f;
    doc["confidence"] = confidence;
    doc["device_id"] = DEVICE_ID;
    doc["firmware_version"] = FIRMWARE_VERSION;
    doc["wifi_rssi"] = WiFi.RSSI();

    return postJson("/api/waste.php", doc);
}

float waitForAddedWeight(int bin, float beforeKg) {
    unsigned long start = millis();
    unsigned long lastChange = start;
    float peak = beforeKg;

    while (millis() - start < ITEM_DETECT_TIMEOUT_MS) {
        float current = readWeightKg(bin);
        if (current - peak > 0.005f) {
            peak = current;
            lastChange = millis();
        }
        if ((peak - beforeKg) >= MIN_ITEM_WEIGHT_KG && (millis() - lastChange) >= 1200UL) {
            break;
        }
        delay(200);
        yield();
    }

    return peak;
}

bool processClassification(const String &material, float confidence) {
    int bin = materialToContainer(material);
    if (bin < 0) {
        Serial.println("[SORTIR] Ditolak, material tidak terdaftar: " + material);
        Serial.println("[SORTIR] Material valid: PCB, Tembaga, Kuningan, Aluminium (K1); Daun, Kertas, Plastik (K2)");
        return false;
    }

    Serial.printf("[SORTIR] %s -> Kontainer %d\n", material.c_str(), bin);

    float before = readWeightKg(bin);
    sortTo(bin);
    float after = waitForAddedWeight(bin, before);
    float delta = after - before;

    Serial.printf("[SORTIR] Berat awal %.3f kg, akhir %.3f kg, selisih %.3f kg\n", before, after, delta);

    if (delta < MIN_ITEM_WEIGHT_KG) {
        Serial.println("[SORTIR] Berat tidak terdeteksi, data tidak dikirim ke server.");
        return false;
    }

    bool ok = sendWaste(material, delta, confidence);
    if (ok) {
        lastContainerSend = 0;
    }
    return ok;
}

void printStatus() {
    Serial.println("===== STATUS SMARTBIN =====");
    Serial.printf("WiFi      : %s (%d dBm)\n", WiFi.status() == WL_CONNECTED ? WiFi.localIP().toString().c_str() : "OFFLINE", WiFi.RSSI());
    for (int bin = 1; bin <= 2; bin++) {
        Serial.printf("Kontainer %d: %.3f kg / %.1f kg | jarak %.1f cm | level %d%%\n",
                      bin,
                      readWeightKg(bin),
                      capacityFor(bin),
                      readDistanceMedian(bin),
                      levelPercent(bin));
    }
    Serial.println("===========================");
}

void handleCommand(String line) {
    line.trim();
    if (line.length() == 0) {
        return;
    }

    String upper = line;
    upper.toUpperCase();

    if (upper.startsWith("CLASSIFY:")) {
        String rest = line.substring(9);
        int sep = rest.indexOf(':');
        String material = sep >= 0 ? rest.substring(0, sep) : rest;
        float confidence = sep >= 0 ? rest.substring(sep + 1).toFloat() : 0.0f;
        material.trim();
        processClassification(material, confidence);
        return;
    }

    if (upper.startsWith("SIM:")) {
        String rest = line.substring(4);
        int sep1 = rest.indexOf(':');
        int sep2 = sep1 >= 0 ? rest.indexOf(':', sep1 + 1) : -1;
        if (sep1 < 0) {
            Serial.println("[SIM] Format: SIM:<material>:<berat_kg>:<confidence>");
            return;
        }
        String material = rest.substring(0, sep1);
        String weightPart = sep2 >= 0 ? rest.substring(sep1 + 1, sep2) : rest.substring(sep1 + 1);
        float confidence = sep2 >= 0 ? rest.substring(sep2 + 1).toFloat() : 0.0f;
        material.trim();
        float weight = weightPart.toFloat();
        sendWaste(material, weight, confidence);
        return;
    }

    if (upper == "SEND") {
        sendHeartbeat();
        sendContainerStatus();
        printStatus();
        return;
    }

    if (upper == "STATUS") {
        printStatus();
        return;
    }

    if (upper == "TARE") {
        Serial.println("[TARE] Pastikan kedua kontainer kosong...");
        scale1.set_scale(HX711_FACTOR_BIN1);
        scale2.set_scale(HX711_FACTOR_BIN2);
        scale1.tare(10);
        scale2.tare(10);
        filteredKg[1] = 0.0f;
        filteredKg[2] = 0.0f;
        Serial.println("[TARE] Selesai.");
        return;
    }

    Serial.println("[CMD] Tidak dikenal. Gunakan CLASSIFY:PCB:95, SIM:Plastik:0.25:90, SEND, STATUS, atau TARE.");
}

void readSerialCommands() {
    while (Serial.available() > 0) {
        char c = (char)Serial.read();
        if (c == '\n') {
            String line = serialBuffer;
            serialBuffer = "";
            handleCommand(line);
        } else if (c != '\r' && serialBuffer.length() < 200) {
            serialBuffer += c;
        }
    }
}

void connectWifi() {
    if (WiFi.status() == WL_CONNECTED) {
        return;
    }
    if (millis() - lastWifiAttempt < 5000UL) {
        return;
    }
    lastWifiAttempt = millis();
    Serial.println("[WiFi] Menghubungkan ke " + String(WIFI_SSID) + "...");
    WiFi.disconnect();
    WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
}

void setup() {
    Serial.begin(115200);
    delay(300);
    Serial.println();
    Serial.println("SmartBin ESP32 Firmware v" FIRMWARE_VERSION);

    pinMode(STATUS_LED_PIN, OUTPUT);
    digitalWrite(STATUS_LED_PIN, LOW);

    pinMode(TRIG_BIN1, OUTPUT);
    pinMode(ECHO_BIN1, INPUT);
    pinMode(TRIG_BIN2, OUTPUT);
    pinMode(ECHO_BIN2, INPUT);
    digitalWrite(TRIG_BIN1, LOW);
    digitalWrite(TRIG_BIN2, LOW);

    sorter.attach(SERVO_PIN);
    sorter.write(SERVO_CENTER_DEG);

    scale1.begin(HX711_DT_BIN1, HX711_SCK_BIN1);
    scale2.begin(HX711_DT_BIN2, HX711_SCK_BIN2);
    scale1.set_scale(HX711_FACTOR_BIN1);
    scale2.set_scale(HX711_FACTOR_BIN2);

    if (AUTO_TARE_ON_BOOT) {
        Serial.println("[HX711] Tare awal (kontainer harus kosong saat pertama dipasang)...");
        if (scale1.is_ready()) scale1.tare(10);
        if (scale2.is_ready()) scale2.tare(10);
    }

    WiFi.mode(WIFI_STA);
    WiFi.setSleep(false);
    WiFi.setAutoReconnect(true);
    WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

    Serial.println("[CMD] Perintah: CLASSIFY:<material>:<confidence> | SIM:<material>:<kg>:<confidence> | SEND | STATUS | TARE");
}

void loop() {
    readSerialCommands();

    if (WiFi.status() != WL_CONNECTED) {
        connectWifi();
        digitalWrite(STATUS_LED_PIN, (millis() / 500) % 2);
        delay(20);
        return;
    }

    digitalWrite(STATUS_LED_PIN, HIGH);

    unsigned long now = millis();
    if (now - lastHeartbeat >= HEARTBEAT_INTERVAL_MS || lastHeartbeat == 0) {
        lastHeartbeat = now;
        sendHeartbeat();
    }

    if (now - lastContainerSend >= CONTAINER_SEND_INTERVAL || lastContainerSend == 0) {
        lastContainerSend = now;
        sendContainerStatus();
    }

    delay(20);
}
