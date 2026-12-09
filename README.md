# CSI Project Backend (XAMPP + Mosquitto)

## 1. ติดตั้ง Mosquitto (MQTT Broker) — XAMPP ไม่มีในตัว
- ดาวน์โหลดจาก https://mosquitto.org/download/ (มี installer สำหรับ Windows)
- หลังติดตั้ง ให้รัน Mosquitto เป็น service หรือรันด้วยมือ:
  ```
  mosquitto -v
  ```
- ทดสอบว่า broker ทำงาน: `mosquitto_sub -h localhost -t test` แล้วอีกหน้าต่าง `mosquitto_pub -h localhost -t test -m "hello"`

## 2. วางไฟล์โปรเจ็คนี้ใน XAMPP
คัดลอกโฟลเดอร์ทั้งหมด (backend/) ไปไว้ที่:
```
C:\xampp\htdocs\csi-project\
```

## 3. สร้างฐานข้อมูล
- เปิด phpMyAdmin ที่ http://localhost/phpmyadmin
- Import ไฟล์ `sql/schema.sql` (สร้างฐานข้อมูล csi_project + ตารางทั้งหมด + ลงทะเบียนอุปกรณ์ 6 ตัวให้อัตโนมัติ)

## 4. ติดตั้ง PHP MQTT library ผ่าน Composer
ถ้ายังไม่มี Composer ติดตั้งจาก https://getcomposer.org/ ก่อน แล้วรันในโฟลเดอร์โปรเจ็ค:
```
composer install
```
คำสั่งนี้จะติดตั้ง `bluerhinos/phpmqtt` ตามที่ระบุใน composer.json

## 5. ตรวจสอบค่าตั้งค่าใน config.php
แก้ `MQTT_HOST` ให้ตรงกับเครื่องที่รัน Mosquitto (ถ้าเป็นเครื่องเดียวกับ XAMPP ใช้ `127.0.0.1` ได้เลย)

## 6. เปิดใช้งาน
- **หน้าเว็บ Dashboard**: เปิด http://localhost/csi-project/index.php
  → เลือกอุปกรณ์ → กดตั้งค่า → กรอกฟอร์ม → กด Publish (จะส่งคำสั่งผ่าน MQTT ทันที ไม่ต้องรู้ IP บอร์ด)

- **ตัวรับข้อมูล CSI** (ต้องรันแยก ค้างไว้ตลอด ไม่ผ่าน Apache):
  เปิด Command Prompt ไปที่โฟลเดอร์โปรเจ็ค แล้วรัน:
  ```
  php mqtt_subscriber.php
  ```
  สคริปต์นี้จะ subscribe topic `csi/#` และเขียนข้อมูลลงตาราง `csi_data` อัตโนมัติทุกครั้งที่ RX ส่งข้อมูลเข้ามา

## Topic scheme ที่ใช้ในระบบ (ต้องตรงกับฝั่ง firmware ESP32)

| ทิศทาง | Topic | ใครส่ง | ใครรับ |
|---|---|---|---|
| Config → บอร์ด | `device/<id>/config/set` | Backend (publish_config.php) | ESP32 (subscribe) |
| CSI data → Backend | `csi/<rx_id>` | ESP32 RX (publish) | Backend (mqtt_subscriber.php) |

`<id>` คือ device_id เช่น tx1, tx2, rx1, rx2, rx3, rx4 (ต้อง flash ชื่อนี้ลงในแต่ละบอร์ดตอนโปรแกรม เพื่อให้บอร์ด subscribe topic ของตัวเองถูกต้อง)

## โครงสร้างไฟล์
```
csi-project/
├── config.php              # DB + MQTT connection settings
├── composer.json           # dependency: bluerhinos/phpmqtt
├── index.php                # เว็บ dashboard
├── publish_config.php       # รับฟอร์ม -> publish MQTT -> บันทึก MySQL
├── mqtt_subscriber.php      # CLI daemon รับ CSI data -> MySQL
└── sql/
    └── schema.sql            # โครงสร้างฐานข้อมูล
```
