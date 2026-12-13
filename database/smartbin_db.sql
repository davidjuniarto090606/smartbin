-- =====================================================================
-- SMARTBIN IoT - Database Schema & Seed
-- Sistem Pengelolaan Limbah Berbasis IoT
-- MySQL 8+
--
-- Import melalui phpMyAdmin atau terminal:
--   mysql -u root < database/smartbin_db.sql
-- =====================================================================

CREATE DATABASE IF NOT EXISTS smartbin_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE smartbin_db;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS waste_records;
DROP TABLE IF EXISTS container_status;
DROP TABLE IF EXISTS device_status;
DROP TABLE IF EXISTS waste_categories;
DROP TABLE IF EXISTS containers;
DROP TABLE IF EXISTS system_settings;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- 1. users
-- =====================================================================
CREATE TABLE users (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username        VARCHAR(50)  NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    full_name       VARCHAR(100) NOT NULL,
    email           VARCHAR(150) DEFAULT NULL,
    role            ENUM('admin', 'operator') NOT NULL DEFAULT 'admin',
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at   DATETIME DEFAULT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Password demo: admin123  (WAJIB diganti setelah login pertama)
INSERT INTO users (username, password_hash, full_name, email, role) VALUES
('admin', '$2y$10$RnbL0EcUA4gr/fx0bitEwOZlGub2.wtUZNlp665jrek1OQXll1qbW', 'Administrator SmartBin', 'admin@smartbin.local', 'admin');

-- =====================================================================
-- 2. containers (tepat DUA kontainer, tidak boleh lebih)
-- =====================================================================
CREATE TABLE containers (
    id              TINYINT UNSIGNED PRIMARY KEY,
    code            VARCHAR(20)  NOT NULL UNIQUE,
    name            VARCHAR(100) NOT NULL,
    description     VARCHAR(255) DEFAULT NULL,
    category_type   ENUM('valuable', 'non_valuable') NOT NULL,
    capacity_kg     DECIMAL(8,2) NOT NULL DEFAULT 10.00,
    color           VARCHAR(20)  NOT NULL DEFAULT '#166534',
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_containers_id CHECK (id IN (1, 2)),
    CONSTRAINT chk_containers_capacity CHECK (capacity_kg > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO containers
(id, code, name, description, category_type, capacity_kg, color) VALUES
(1, 'BIN-01', 'Kontainer Bernilai Jual',
 'Menampung material bernilai ekonomi: PCB, tembaga, kuningan, dan aluminium.',
 'valuable', 10.00, '#166534'),
(2, 'BIN-02', 'Kontainer Non-Nilai Jual',
 'Menampung sampah tanpa nilai jual: daun, kertas, dan plastik.',
 'non_valuable', 10.00, '#b45309');

-- =====================================================================
-- 3. waste_categories
-- =====================================================================
CREATE TABLE waste_categories (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    material_name   VARCHAR(50) NOT NULL UNIQUE,
    container_id    TINYINT UNSIGNED NOT NULL,
    category_type   ENUM('valuable', 'non_valuable') NOT NULL,
    unit_price      DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Estimasi harga per kg (Rp)',
    description     VARCHAR(255) DEFAULT NULL,
    ai_label        VARCHAR(50) DEFAULT NULL COMMENT 'Label yang dipakai model Computer Vision',
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_category_container FOREIGN KEY (container_id)
        REFERENCES containers(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_category_price CHECK (unit_price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO waste_categories
(material_name, container_id, category_type, unit_price, description, ai_label) VALUES
('PCB',       1, 'valuable',     45000.00, 'Papan sirkuit cetak elektronik', 'pcb'),
('Tembaga',   1, 'valuable',     90000.00, 'Kabel dan komponen berbahan tembaga', 'copper'),
('Kuningan',  1, 'valuable',     60000.00, 'Komponen kuningan / brass', 'brass'),
('Aluminium', 1, 'valuable',     25000.00, 'Material aluminium bekas', 'aluminium'),
('Daun',      2, 'non_valuable',     0.00, 'Sampah organik daun', 'leaf'),
('Kertas',    2, 'non_valuable',     0.00, 'Kertas dan kardus bekas', 'paper'),
('Plastik',   2, 'non_valuable',     0.00, 'Plastik dan kemasan bekas', 'plastic');

-- =====================================================================
-- 4. container_status
--    Satu baris per kontainer per sumber data (device / demo).
--    Data DEMO selalu terpisah dari data perangkat asli.
-- =====================================================================
CREATE TABLE container_status (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    container_id        TINYINT UNSIGNED NOT NULL,
    source              ENUM('device', 'demo') NOT NULL DEFAULT 'device',
    current_weight_kg   DECIMAL(10,3) NOT NULL DEFAULT 0.000,
    capacity_kg         DECIMAL(8,2) NOT NULL DEFAULT 10.00,
    fill_percentage     DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    is_full             TINYINT(1) NOT NULL DEFAULT 0,
    last_updated        DATETIME DEFAULT NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_status_container FOREIGN KEY (container_id)
        REFERENCES containers(id) ON UPDATE CASCADE ON DELETE CASCADE,
    UNIQUE KEY uq_status_container_source (container_id, source),
    CONSTRAINT chk_status_weight CHECK (current_weight_kg >= 0),
    CONSTRAINT chk_status_capacity CHECK (capacity_kg > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO container_status
(container_id, source, current_weight_kg, capacity_kg, fill_percentage, is_full, last_updated) VALUES
(1, 'device', 0.000, 10.00, 0.00, 0, NULL),
(2, 'device', 0.000, 10.00, 0.00, 0, NULL),
(1, 'demo',   0.000, 10.00, 0.00, 0, NULL),
(2, 'demo',   0.000, 10.00, 0.00, 0, NULL);

-- =====================================================================
-- 5. device_status
-- =====================================================================
CREATE TABLE device_status (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_id           VARCHAR(64) NOT NULL UNIQUE,
    device_name         VARCHAR(100) NOT NULL DEFAULT 'SmartBin ESP32',
    ip_address          VARCHAR(45) DEFAULT NULL,
    firmware_version    VARCHAR(30) DEFAULT NULL,
    wifi_rssi           INT DEFAULT NULL,
    is_online           TINYINT(1) NOT NULL DEFAULT 0,
    last_seen           DATETIME DEFAULT NULL,
    last_ping           DATETIME DEFAULT NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO device_status
(device_id, device_name, ip_address, firmware_version, is_online, last_seen) VALUES
('SMARTBIN-ESP32-01', 'SmartBin ESP32 Utama', NULL, NULL, 0, NULL);

-- =====================================================================
-- 6. waste_records
--    source: device (perangkat asli), demo (simulasi), manual (admin)
-- =====================================================================
CREATE TABLE waste_records (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id     INT UNSIGNED DEFAULT NULL,
    container_id    TINYINT UNSIGNED NOT NULL,
    material_name   VARCHAR(50) NOT NULL,
    weight_kg       DECIMAL(10,3) NOT NULL,
    confidence      DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    status          ENUM('stored', 'pending', 'failed') NOT NULL DEFAULT 'stored',
    source          ENUM('device', 'demo', 'manual') NOT NULL DEFAULT 'device',
    device_id       VARCHAR(64) DEFAULT NULL,
    recorded_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_record_category FOREIGN KEY (category_id)
        REFERENCES waste_categories(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_record_container FOREIGN KEY (container_id)
        REFERENCES containers(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_record_weight CHECK (weight_kg >= 0),
    CONSTRAINT chk_record_confidence CHECK (confidence >= 0 AND confidence <= 100),
    KEY idx_record_recorded_at (recorded_at),
    KEY idx_record_container (container_id),
    KEY idx_record_category (category_id),
    KEY idx_record_source (source)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 7. system_settings
-- =====================================================================
CREATE TABLE system_settings (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key     VARCHAR(100) NOT NULL UNIQUE,
    setting_value   TEXT DEFAULT NULL,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO system_settings (setting_key, setting_value) VALUES
('app_name',            'SMARTBIN IoT'),
('app_tagline',         'Sistem Pengelolaan Limbah Berbasis IoT'),
('organization',        'PBL Teknik Informatika'),
('footer_text',         'SMARTBIN IoT © 2026 | PBL Teknik Informatika'),
('api_key',             'sb_dev_7f3c9a1e5b2d4068'),
('demo_mode',           '0'),
('full_threshold',      '90'),
('offline_timeout',     '120'),
('device_id',           'SMARTBIN-ESP32-01'),
('device_name',         'SmartBin ESP32 Utama'),
('esp32_server_url',    'http://192.168.1.10/smart_bin'),
('last_demo_generated', NULL);

-- =====================================================================
-- Selesai.
-- Login default: admin / admin123
-- Ganti password dan API Key sebelum digunakan di lingkungan nyata.
-- =====================================================================
