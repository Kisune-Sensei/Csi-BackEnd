<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/vendor/autoload.php';   // ต้องรัน `composer install` ก่อน

use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\ConnectionSettings;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$deviceId  = trim($_POST['device_id'] ?? '');
$wifiSsid  = trim($_POST['wifi_ssid'] ?? '');
$wifiPass  = trim($_POST['wifi_pass'] ?? '');
$interval  = ($_POST['interval_ms'] ?? '') !== '' ? (int)$_POST['interval_ms'] : null;
$txPower   = ($_POST['tx_power'] ?? '') !== '' ? (int)$_POST['tx_power'] : null;
$targetMac = trim($_POST['target_mac'] ?? '') ?: null;
$mqttHost  = trim($_POST['mqtt_host'] ?? '');

// ที่อยู่ MQTT broker (ใช้กับ RX): รับ IP/ชื่อโฮสต์ หรือ mqtt://host:port
$mqttUri = null;
if ($mqttHost !== '') {
    if (!preg_match('~^(mqtts?://)?[A-Za-z0-9.\-]+(:\d{1,5})?$~', $mqttHost)) {
        header('Location: index.php?status=err');
        exit;
    }
    if (strpos($mqttHost, '://') === false) $mqttHost = 'mqtt://' . $mqttHost;
    if (!preg_match('~:\d+$~', $mqttHost)) $mqttHost .= ':1883';
    $mqttUri = $mqttHost;
}

// WiFi เว้นว่างได้ (ไม่เปลี่ยน WiFi) แต่ต้องมีอย่างน้อยหนึ่งค่าที่จะส่ง
$hasOther = $interval !== null || $txPower !== null || $targetMac !== null || $mqttUri !== null;
if ($deviceId === '' || ($wifiSsid === '' && !$hasOther)) {
    header('Location: index.php?status=err');
    exit;
}

$pdo = get_db();

// หาว่าอุปกรณ์นี้เป็น TX หรือ RX
$stmt = $pdo->prepare("SELECT device_type FROM devices WHERE device_id = ?");
$stmt->execute([$deviceId]);
$device = $stmt->fetch();

if (!$device) {
    header('Location: index.php?status=err');
    exit;
}

// สร้าง payload ตามประเภทอุปกรณ์
$payload = [];
if ($wifiSsid !== '') {
    $payload['wifi_ssid'] = $wifiSsid;
    $payload['wifi_pass'] = $wifiPass;
}
if ($device['device_type'] === 'TX') {
    if ($interval !== null) $payload['interval_ms'] = $interval;
    if ($txPower !== null)  $payload['tx_power']    = $txPower;
} else {
    if ($targetMac !== null) $payload['target_mac'] = $targetMac;
    if ($mqttUri !== null)   $payload['mqtt_uri']   = $mqttUri;
}
$payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE);
$topic = "device/{$deviceId}/config/set";

// --- Publish ไปยัง MQTT (php-mqtt/client รองรับ PHP 8) ---
try {
    $settings = new ConnectionSettings();
    if (MQTT_USER !== '') {
        $settings = $settings->setUsername(MQTT_USER)->setPassword(MQTT_PASS);
    }

    $mqtt = new MqttClient(MQTT_HOST, MQTT_PORT, MQTT_CLIENT_ID_PREFIX . uniqid());
    $mqtt->connect($settings, true);
    $mqtt->publish($topic, $payloadJson, 1);   // QoS 1
    $mqtt->disconnect();
} catch (Throwable $e) {
    error_log('MQTT publish failed: ' . $e->getMessage());
    header('Location: index.php?status=err');
    exit;
}

// --- บันทึกลง MySQL ---
// ค่าที่ไม่ได้ส่งมา (NULL) จะคงค่าเดิมในฐานข้อมูลไว้
$isTx = $device['device_type'] === 'TX';
$pdo->prepare("
    INSERT INTO device_config (device_id, wifi_ssid, wifi_pass, interval_ms, tx_power, target_mac, mqtt_uri)
    VALUES (?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        wifi_ssid = COALESCE(VALUES(wifi_ssid), wifi_ssid), wifi_pass = COALESCE(VALUES(wifi_pass), wifi_pass),
        interval_ms = COALESCE(VALUES(interval_ms), interval_ms), tx_power = COALESCE(VALUES(tx_power), tx_power),
        target_mac = COALESCE(VALUES(target_mac), target_mac), mqtt_uri = COALESCE(VALUES(mqtt_uri), mqtt_uri)
")->execute([
    $deviceId,
    $wifiSsid !== '' ? $wifiSsid : null, $wifiSsid !== '' ? $wifiPass : null,
    $isTx ? $interval : null, $isTx ? $txPower : null,
    $isTx ? null : $targetMac, $isTx ? null : $mqttUri,
]);

$pdo->prepare("INSERT INTO config_log (device_id, topic, payload) VALUES (?, ?, ?)")
    ->execute([$deviceId, $topic, $payloadJson]);

header('Location: index.php?status=ok');
exit;
