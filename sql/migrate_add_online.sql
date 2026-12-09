-- ใช้กับฐานข้อมูล csi_project ที่สร้างไว้แล้ว (ไม่ลบข้อมูลเดิม) รันครั้งเดียวใน phpMyAdmin แท็บ SQL
USE csi_project;

ALTER TABLE devices
    ADD COLUMN online TINYINT(1) NOT NULL DEFAULT 0 AFTER last_seen,
    ADD COLUMN active_ssid VARCHAR(64) DEFAULT NULL AFTER online;

ALTER TABLE device_config
    ADD COLUMN mqtt_uri VARCHAR(129) DEFAULT NULL AFTER tx_power;
