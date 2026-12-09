<?php
require_once __DIR__ . '/config.php';
$pdo = get_db();

// ดึงรายการอุปกรณ์ทั้งหมดพร้อม config ล่าสุด
$devices = $pdo->query("
    SELECT d.device_id, d.device_type, d.label, d.last_seen, d.mac_address, d.online, d.active_ssid, d.ip_address,
           c.wifi_ssid, c.interval_ms, c.tx_power, c.target_mac, c.mqtt_uri, c.updated_at
    FROM devices d
    LEFT JOIN device_config c ON c.device_id = d.device_id
    ORDER BY d.device_type, d.device_id
")->fetchAll();

$flash = $_GET['status'] ?? null;
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<title>CSI Project - Device Config Dashboard</title>
<style>
    body { font-family: Tahoma, sans-serif; background:#f4f4f4; margin:0; padding:24px; }
    h1 { font-size: 20px; }
    .flash { padding:10px 14px; border-radius:6px; margin-bottom:16px; }
    .flash.ok { background:#e0f5e9; color:#1a7a3c; border:1px solid #b5e5c8; }
    .flash.err { background:#fde8e8; color:#a3242a; border:1px solid #f5b8ba; }
    table { width:100%; border-collapse: collapse; background:#fff; box-shadow:0 1px 3px rgba(0,0,0,.1); }
    th, td { padding:10px 12px; text-align:left; border-bottom:1px solid #eee; font-size:14px; }
    th { background:#333; color:#fff; }
    tr:hover { background:#fafafa; }
    .badge { padding:2px 8px; border-radius:10px; font-size:12px; color:#fff; }
    .badge.tx { background:#d4537e; }
    .badge.rx { background:#0f6e56; }
    .dot { display:inline-block; width:10px; height:10px; border-radius:50%; margin-right:6px; }
    .dot.on { background:#1a9e4a; } .dot.off { background:#b0b0b0; }
    .btn { padding:5px 12px; background:#185fa5; color:#fff; border:none; border-radius:4px; cursor:pointer; text-decoration:none; font-size:13px; }
    .modal { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,.4); align-items:center; justify-content:center; }
    .modal.open { display:flex; }
    .modal-box { background:#fff; padding:24px; border-radius:8px; width:340px; }
    .modal-box label { display:block; margin-top:10px; font-size:13px; color:#555; }
    .modal-box input { width:100%; padding:6px 8px; box-sizing:border-box; margin-top:2px; }
    .modal-box .actions { margin-top:16px; display:flex; gap:8px; justify-content:flex-end; }
</style>
</head>
<body>

<h1>CSI Project - ตั้งค่าอุปกรณ์ผ่าน MQTT (ไม่ต้องรู้ IP บอร์ด)</h1>
<p><a href="logs.php">ดู Log อุปกรณ์ (สาเหตุที่หลุด/รีบูต)</a></p>

<?php if ($flash === 'ok'): ?>
    <div class="flash ok">ส่งคำสั่งไปยัง MQTT เรียบร้อยแล้ว บอร์ดจะรับค่าใหม่ทันทีที่ subscribe topic</div>
<?php elseif ($flash === 'err'): ?>
    <div class="flash err">เกิดข้อผิดพลาดในการเชื่อมต่อ MQTT Broker - ตรวจสอบว่า Mosquitto รันอยู่หรือไม่</div>
<?php endif; ?>

<table>
<tr>
    <th>Device</th><th>สถานะ</th><th>ประเภท</th><th>MAC ของบอร์ด</th><th>WiFi ที่ใช้อยู่</th><th>IP บอร์ด</th><th>WiFi ที่สั่งล่าสุด</th>
    <th>Interval (ms)</th><th>TX Power</th><th>Target MAC (RX)</th><th>MQTT Broker (RX)</th>
    <th>อัพเดทล่าสุด</th><th></th>
</tr>
<?php foreach ($devices as $d): ?>
<tr>
    <td><?= htmlspecialchars($d['label'] ?: $d['device_id']) ?></td>
    <td><span class="dot <?= $d['online'] ? 'on' : 'off' ?>"></span><?= $d['online'] ? 'ออนไลน์' : 'ออฟไลน์' ?></td>
    <td><span class="badge <?= strtolower($d['device_type']) ?>"><?= $d['device_type'] ?></span></td>
    <td><code><?= htmlspecialchars($d['mac_address'] ?? 'รอบอร์ดออนไลน์') ?></code></td>
    <td><?= $d['online'] ? htmlspecialchars($d['active_ssid'] ?? '-') : '-' ?></td>
    <td><code><?= $d['online'] ? htmlspecialchars($d['ip_address'] ?? '-') : '-' ?></code></td>
    <td><?= htmlspecialchars($d['wifi_ssid'] ?? '-') ?></td>
    <td><?= $d['device_type'] === 'TX' ? htmlspecialchars($d['interval_ms'] ?? '-') : '-' ?></td>
    <td><?= $d['device_type'] === 'TX' ? htmlspecialchars($d['tx_power'] ?? '-') : '-' ?></td>
    <td><?= $d['device_type'] === 'RX' ? htmlspecialchars($d['target_mac'] ?? '-') : '-' ?></td>
    <td><?= $d['device_type'] === 'RX' ? htmlspecialchars($d['mqtt_uri'] ?? '-') : '-' ?></td>
    <td><?= htmlspecialchars($d['updated_at'] ?? 'ยังไม่เคยตั้งค่า') ?></td>
    <td><button class="btn" onclick="openModal('<?= $d['device_id'] ?>', '<?= $d['device_type'] ?>')">ตั้งค่า</button></td>
</tr>
<?php endforeach; ?>
</table>

<!-- Modal ฟอร์มตั้งค่า -->
<div class="modal" id="configModal">
  <div class="modal-box">
    <h3 id="modalTitle">ตั้งค่าอุปกรณ์</h3>
    <form method="POST" action="publish_config.php">
      <input type="hidden" name="device_id" id="f_device_id">

      <label>WiFi SSID</label>
      <input type="text" name="wifi_ssid" placeholder="เว้นว่าง = ไม่เปลี่ยน WiFi">

      <label>WiFi Password</label>
      <input type="text" name="wifi_pass">

      <div id="txFields">
        <label>Interval (ms) - ความถี่ในการส่ง</label>
        <input type="number" name="interval_ms" placeholder="เช่น 100">

        <label>TX Power (0.25 dBm step, 8-84)</label>
        <input type="number" name="tx_power" placeholder="เช่น 78">
      </div>

      <div id="rxFields">
        <label>Target TX MAC Address</label>
        <input type="text" name="target_mac" placeholder="AA:BB:CC:DD:EE:FF">

        <label>MQTT Broker IP (เว้นว่าง = ไม่เปลี่ยน)</label>
        <input type="text" name="mqtt_host" placeholder="เช่น 192.168.1.10">
        <small style="color:#a3242a">บอร์ดจะรีสตาร์ท ถ้าต่อ broker ใหม่ไม่ได้ใน 40 วินาที จะกลับไปใช้ค่าเดิมเอง</small>
      </div>

      <div class="actions">
        <button type="button" class="btn" style="background:#888" onclick="closeModal()">ยกเลิก</button>
        <button type="submit" class="btn">Publish ผ่าน MQTT</button>
      </div>
    </form>
  </div>
</div>

<script>
function openModal(deviceId, type) {
    document.getElementById('f_device_id').value = deviceId;
    document.getElementById('modalTitle').textContent = 'ตั้งค่า ' + deviceId.toUpperCase();
    document.getElementById('txFields').style.display = (type === 'TX') ? 'block' : 'none';
    document.getElementById('rxFields').style.display = (type === 'RX') ? 'block' : 'none';
    document.getElementById('configModal').classList.add('open');
}
// รีเฟรชหน้าทุก 10 วินาทีเพื่ออัพเดทสถานะ (ไม่รีเฟรชตอนเปิดฟอร์มอยู่)
setInterval(function () {
    if (!document.getElementById('configModal').classList.contains('open')) location.reload();
}, 10000);
function closeModal() {
    document.getElementById('configModal').classList.remove('open');
}
</script>
</body>
</html>
