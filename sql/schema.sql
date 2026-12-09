-- ==========================================================
-- CSI Human Detection Project - Database Schema
-- Import ไฟล์นี้ผ่าน phpMyAdmin (http://localhost/phpmyadmin)
-- ==========================================================

CREATE DATABASE IF NOT EXISTS csi_project CHARACTER SET utf8mb4;
USE csi_project;

-- ตารางเก็บรายชื่ออุปกรณ์ทั้งหมด (TX 2 ตัว, RX 4 ตัว)
CREATE TABLE IF NOT EXISTS devices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id VARCHAR(50) UNIQUE NOT NULL,      -- เช่น tx1, tx2, rx1, rx2, rx3, rx4
    device_type ENUM('TX', 'RX') NOT NULL,
    mac_address VARCHAR(17) DEFAULT NULL,        -- MAC ของบอร์ดตัวเอง
    label VARCHAR(100) DEFAULT NULL,             -- ชื่อเรียก เช่น "TX1 โต๊ะทำงาน"
    last_seen TIMESTAMP NULL DEFAULT NULL,
    online TINYINT(1) NOT NULL DEFAULT 0,        -- 1 = บอร์ดเชื่อมต่อ MQTT อยู่ (จาก status/Last Will)
    active_ssid VARCHAR(64) DEFAULT NULL,        -- WiFi ที่บอร์ดต่ออยู่จริงตอนนี้
    ip_address VARCHAR(45) DEFAULT NULL,         -- IP ที่บอร์ดได้จริง
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ตารางเก็บค่า config ล่าสุดของแต่ละอุปกรณ์
CREATE TABLE IF NOT EXISTS device_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id VARCHAR(50) NOT NULL,
    wifi_ssid VARCHAR(64) DEFAULT NULL,
    wifi_pass VARCHAR(64) DEFAULT NULL,
    interval_ms INT DEFAULT NULL,                -- ใช้กับ TX เท่านั้น
    tx_power INT DEFAULT NULL,                   -- ใช้กับ TX เท่านั้น (หน่วย 0.25dBm step)
    mqtt_uri VARCHAR(129) DEFAULT NULL,           -- MQTT broker ที่สั่งให้ RX ใช้ล่าสุด
    target_mac VARCHAR(17) DEFAULT NULL,          -- ใช้กับ RX เท่านั้น (MAC ของ TX ที่จะผูก)
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_device (device_id),
    FOREIGN KEY (device_id) REFERENCES devices(device_id) ON DELETE CASCADE
);

-- ตารางเก็บ log คำสั่งที่ publish ออกไปทุกครั้ง (ไว้ตรวจสอบย้อนหลัง)
CREATE TABLE IF NOT EXISTS config_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id VARCHAR(50) NOT NULL,
    topic VARCHAR(150) NOT NULL,
    payload TEXT NOT NULL,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ตารางเก็บข้อมูล CSI ที่รับมาจาก RX ผ่าน MQTT
CREATE TABLE IF NOT EXISTS csi_data (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    rx_id VARCHAR(50) NOT NULL,                  -- rx1, rx2, rx3, rx4
    tx_mac VARCHAR(17) DEFAULT NULL,              -- MAC ของ TX ที่ RX จับสัญญาณมา
    rssi INT DEFAULT NULL,
    channel INT DEFAULT NULL,
    seq BIGINT DEFAULT NULL,                      -- เลขลำดับแพ็กเก็ตจาก TX ใช้จับคู่ข้าม RX (รีเซ็ตเมื่อ TX รีสตาร์ท)
    rx_seq INT DEFAULT NULL,                      -- sequence number ของเฟรม 802.11 (วนที่ 4096) ใช้สำรองเมื่อไม่มี seq
    csi_raw LONGTEXT,                            -- เก็บเป็น JSON array ของค่า CSI ดิบ
    device_timestamp BIGINT DEFAULT NULL,         -- timestamp จากบอร์ด (esp_timer_get_time)
    received_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),   -- ละเอียดระดับมิลลิวินาที
    INDEX idx_rx_time (rx_id, received_at),
    INDEX idx_tx_seq (tx_mac, seq)
);

-- ข้อมูลเริ่มต้น: ลงทะเบียนอุปกรณ์ทั้ง 6 ตัวตามผังห้อง
INSERT INTO devices (device_id, device_type, label) VALUES
    ('tx1', 'TX', 'ESP32 TX1 - โต๊ะทำงานบน'),
    ('tx2', 'TX', 'ESP32 TX2 - โต๊ะทำงานล่าง'),
    ('rx1', 'RX', 'ESP32 RX1 - มุมล่างซ้าย'),
    ('rx2', 'RX', 'ESP32 RX2 - มุมล่างขวา (ประตู)'),
    ('rx3', 'RX', 'ESP32 RX3 - มุมบนซ้าย'),
    ('rx4', 'RX', 'ESP32 RX4 - มุมบนขวา (ตู้เก็บของ)')
ON DUPLICATE KEY UPDATE label = VALUES(label);

-- log เหตุการณ์และ heartbeat ที่บอร์ดรายงานผ่าน MQTT (ดูที่ logs.php)
CREATE TABLE IF NOT EXISTS device_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    device_id VARCHAR(50) NOT NULL,
    ev VARCHAR(16) NOT NULL,              -- boot, wifi_disc, wifi_ip, mqtt_up, mqtt_down, mqtt_tcp, mqtt_refuse, diag
    code INT NOT NULL DEFAULT 0,          -- รหัสเพิ่มเติม (reason ของ WiFi / สาเหตุรีบูต / errno)
    uptime_s INT UNSIGNED DEFAULT NULL,   -- เวลาที่บอร์ดทำงานต่อเนื่องมาแล้ว ณ ตอนเกิดเหตุการณ์
    detail TEXT DEFAULT NULL,             -- payload เต็ม (diag มี heap, rssi, จำนวนหลุด, จำนวนที่ทิ้ง)
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_dev_time (device_id, created_at)
);
