-- ใช้กับฐานข้อมูล csi_project ที่สร้างไว้แล้ว (ไม่ลบข้อมูลเดิม) รันครั้งเดียวใน phpMyAdmin แท็บ SQL
USE csi_project;

ALTER TABLE csi_data
    ADD COLUMN seq BIGINT DEFAULT NULL AFTER channel,
    ADD COLUMN rx_seq INT DEFAULT NULL AFTER seq,
    MODIFY received_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    ADD INDEX idx_tx_seq (tx_mac, seq);
