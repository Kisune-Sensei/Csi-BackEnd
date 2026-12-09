<?php
// ==========================================================
// วิธีรัน: เปิด Command Prompt ในโฟลเดอร์โปรเจ็ค แล้วสั่ง
//   php mqtt_subscriber.php
// ต้องปล่อยหน้าต่างนี้ค้างไว้ตลอดเวลาที่ต้องการเก็บข้อมูล CSI
// ==========================================================

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/vendor/autoload.php';

use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\ConnectionSettings;

$pdo = get_db();

$insertCsi = $pdo->prepare("
    INSERT INTO csi_data (rx_id, tx_mac, rssi, channel, seq, rx_seq, csi_raw, device_timestamp)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
");

$updateLastSeen = $pdo->prepare("
    UPDATE devices SET last_seen = NOW() WHERE device_id = ?
");

$settings = new ConnectionSettings();
if (MQTT_USER !== '') {
    $settings = $settings->setUsername(MQTT_USER)->setPassword(MQTT_PASS);
}

try {
    $mqtt = new MqttClient(MQTT_HOST, MQTT_PORT, MQTT_CLIENT_ID_PREFIX . 'subscriber');
    $mqtt->connect($settings, true);
} catch (Throwable $e) {
    die("[ERROR] เชื่อมต่อ MQTT Broker ไม่สำเร็จ ตรวจสอบว่า Mosquitto รันอยู่ที่ "
        . MQTT_HOST . ":" . MQTT_PORT . " (" . $e->getMessage() . ")\n");
}

echo "[OK] เชื่อมต่อ MQTT Broker สำเร็จ กำลัง subscribe topic csi/# ...\n";

$mqtt->subscribe('csi/#', function (string $topic, string $msg) use ($insertCsi, $updateLastSeen) {
    // topic รูปแบบ: csi/rx1, csi/rx2, ...
    $parts = explode('/', $topic);
    $rxId = $parts[1] ?? 'unknown';

    $data = json_decode($msg, true);
    if ($data === null) {
        echo "[WARN] payload ไม่ใช่ JSON ที่ถูกต้อง จาก topic {$topic}\n";
        return;
    }

    try {
        $insertCsi->execute([
            $rxId,
            $data['tx_mac'] ?? null,
            $data['rssi'] ?? null,
            $data['channel'] ?? null,
            $data['seq'] ?? null,
            $data['rx_seq'] ?? null,
            isset($data['csi']) ? json_encode($data['csi']) : null,
            $data['timestamp'] ?? null,
        ]);
        $updateLastSeen->execute([$rxId]);
        echo "[DATA] {$rxId} <- rssi=" . ($data['rssi'] ?? '-') . " tx_mac=" . ($data['tx_mac'] ?? '-') . " seq=" . ($data['seq'] ?? '-') . "\n";
    } catch (Throwable $e) {
        echo "[DB ERROR] " . $e->getMessage() . "\n";
    }
}, 0);

$mqtt->subscribe('device/+/status', function (string $topic, string $msg) use ($pdo) {
    $parts = explode('/', $topic);
    $devId = $parts[1] ?? '';
    $data = json_decode($msg, true);
    if ($devId === '' || !is_array($data)) {
        echo "[WARN] status ไม่ถูกต้องจาก {$topic}\n";
        return;
    }
    try {
        // Last Will ตอนบอร์ดหลุด: {"online":false}
        if (($data['online'] ?? true) === false) {
            $pdo->prepare("UPDATE devices SET online = 0 WHERE device_id = ?")->execute([$devId]);
            echo "[STATUS] {$devId} OFFLINE\n";
            return;
        }
        $mac = $data['mac'] ?? '';
        if (!preg_match('/^([0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}$/', $mac)) {
            echo "[WARN] status ไม่ถูกต้องจาก {$topic}\n";
            return;
        }
        $ssid = isset($data['ssid']) && $data['ssid'] !== '' ? substr((string)$data['ssid'], 0, 64) : null;
        $ip = (isset($data['ip']) && filter_var($data['ip'], FILTER_VALIDATE_IP)) ? $data['ip'] : null;
        $pdo->prepare("UPDATE devices SET mac_address = ?, online = 1, active_ssid = ?, ip_address = ?, last_seen = NOW() WHERE device_id = ?")
            ->execute([strtoupper($mac), $ssid, $ip, $devId]);
        echo "[STATUS] {$devId} ONLINE mac={$mac} wifi=" . ($ssid ?? '-') . " ip=" . ($ip ?? '-') . "\n";
    } catch (Throwable $e) {
        echo "[DB ERROR] " . $e->getMessage() . "\n";
    }
}, 0);

// log จากบอร์ด: เหตุการณ์ (boot, wifi_disc, mqtt_down ...) และ heartbeat (diag) ทุก 60 วินาที
$insertLog = $pdo->prepare("
    INSERT INTO device_logs (device_id, ev, code, uptime_s, detail) VALUES (?, ?, ?, ?, ?)
");
$mqtt->subscribe('device/+/log', function (string $topic, string $msg) use ($insertLog) {
    $parts = explode('/', $topic);
    $devId = $parts[1] ?? '';
    $data = json_decode($msg, true);
    if ($devId === '' || !is_array($data) || !isset($data['ev'])) {
        return;
    }
    try {
        $insertLog->execute([
            $devId,
            substr((string)$data['ev'], 0, 16),
            (int)($data['code'] ?? 0),
            isset($data['up']) ? (int)$data['up'] : null,
            $msg,
        ]);
        if ($data['ev'] !== 'diag') {
            echo "[LOG] {$devId} {$data['ev']} code=" . ($data['code'] ?? 0) . "\n";
        }
    } catch (Throwable $e) {
        echo "[DB ERROR] " . $e->getMessage() . "\n";
    }
}, 1);

// ลบ log เก่าเกิน 14 วัน กันตารางโตไม่จำกัด (ทำตอนเริ่มรัน)
try {
    $pdo->exec("DELETE FROM device_logs WHERE created_at < NOW() - INTERVAL 14 DAY");
} catch (Throwable $e) {
    echo "[WARN] ล้าง log เก่าไม่สำเร็จ (ยังไม่ได้รัน sql/migrate_add_logs.sql?): " . $e->getMessage() . "\n";
}

$mqtt->loop(true);   // วนรอรับข้อความตลอดเวลา
$mqtt->disconnect();
