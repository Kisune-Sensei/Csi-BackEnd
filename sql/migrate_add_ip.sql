-- รันครั้งเดียวใน phpMyAdmin แท็บ SQL (รันซ้ำได้ ไม่ error)
USE csi_project;
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ip_address VARCHAR(45) DEFAULT NULL AFTER active_ssid;
