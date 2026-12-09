-- รันครั้งเดียวใน phpMyAdmin แท็บ SQL (รันซ้ำได้ ไม่ error)
USE csi_project;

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
