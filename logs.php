<?php
require_once __DIR__ . '/config.php';
$pdo = get_db();

// ชื่ออ่านง่ายของเหตุการณ์ และรหัสสาเหตุ
$EV = [
    'boot' => 'บอร์ดบูต', 'wifi_disc' => 'WiFi หลุด', 'wifi_ip' => 'ได้ IP', 'mqtt_up' => 'MQTT ต่อได้',
    'mqtt_down' => 'MQTT หลุด', 'mqtt_tcp' => 'MQTT ต่อไม่ได้ (เครือข่าย)', 'mqtt_refuse' => 'broker ปฏิเสธ', 'diag' => 'heartbeat',
];
$WIFI = [
    1 => 'ไม่ระบุสาเหตุ', 2 => 'auth หมดอายุ', 3 => 'AP สั่งตัด (auth leave)', 4 => 'assoc หมดอายุ', 6 => 'ยังไม่ได้ auth',
    7 => 'ยังไม่ได้ assoc', 8 => 'AP ตัดการเชื่อมต่อ', 14 => 'MIC ล้มเหลว', 15 => '4-way handshake หมดเวลา',
    16 => 'group key update หมดเวลา', 200 => 'beacon หมดเวลา (สัญญาณหาย/AP ไกล)', 201 => 'ไม่พบ AP', 202 => 'auth ล้มเหลว (รหัสผิด?)',
    203 => 'assoc ล้มเหลว', 204 => 'handshake หมดเวลา', 205 => 'เชื่อมต่อล้มเหลว', 206 => 'AP รีเซ็ต TSF', 207 => 'roaming',
];
$RESET = [
    1 => 'เสียบไฟใหม่', 2 => 'ปุ่ม reset', 3 => 'สั่งรีสตาร์ท (ซอฟต์แวร์)', 4 => 'โปรแกรมพัง (panic)',
    5 => 'watchdog (ขัดจังหวะ)', 6 => 'watchdog (task ค้าง)', 7 => 'watchdog อื่นๆ', 9 => 'ไฟตก (brownout)',
];
$ERRNO = [104 => 'ถูกตัดการเชื่อมต่อ', 113 => 'ไม่พบเส้นทางไป broker (คนละวง/โดนกั้น)', 116 => 'หมดเวลา', 118 => 'ไม่พบเส้นทางไป broker',
          119 => 'เครือข่ายล่ม', 128 => 'ไม่มีเครือข่าย'];
$REFUSE = [1 => 'โปรโตคอลไม่รองรับ', 2 => 'client id ไม่ถูกต้อง', 3 => 'broker ไม่พร้อม', 4 => 'user/password ผิด', 5 => 'ไม่ได้รับอนุญาต'];

function explain(string $ev, int $code): string {
    global $WIFI, $RESET, $ERRNO, $REFUSE;
    switch ($ev) {
        case 'boot': return $GLOBALS['RESET'][$code] ?? "รหัส $code";
        case 'wifi_disc': return ($WIFI[$code] ?? 'ไม่ทราบ') . " (reason $code)";
        case 'mqtt_tcp': return ($ERRNO[$code] ?? 'ไม่ทราบ') . " (errno $code)";
        case 'mqtt_refuse': return ($REFUSE[$code] ?? 'ไม่ทราบ') . " (code $code)";
        default: return '';
    }
}

$dev = $_GET['device'] ?? '';
$onlyEvents = isset($_GET['events']);   // ซ่อน heartbeat

$ids = $pdo->query("SELECT device_id FROM devices ORDER BY device_type, device_id")->fetchAll(PDO::FETCH_COLUMN);

$where = []; $args = [];
if ($dev !== '' && in_array($dev, $ids, true)) { $where[] = 'device_id = ?'; $args[] = $dev; }
if ($onlyEvents) { $where[] = "ev <> 'diag'"; }
$sql = "SELECT * FROM device_logs" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY id DESC LIMIT 300";
$st = $pdo->prepare($sql); $st->execute($args);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// สรุปต่ออุปกรณ์ใน 24 ชั่วโมงที่ผ่านมา
$sum = $pdo->query("
    SELECT device_id,
      SUM(ev='wifi_disc') wifi_disc, SUM(ev='mqtt_down') mqtt_down, SUM(ev='boot') boots
    FROM device_logs WHERE created_at > NOW() - INTERVAL 1 DAY GROUP BY device_id
")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="th"><head><meta charset="utf-8"><title>Log อุปกรณ์</title>
<style>
body{font-family:sans-serif;margin:20px}
table{border-collapse:collapse;margin-bottom:20px}
th,td{border:1px solid #ccc;padding:6px 10px;font-size:14px}
th{background:#f0f0f0}
.bad{color:#b00020;font-weight:bold}
.muted{color:#777}
a{margin-right:10px}
</style></head><body>
<h1>Log อุปกรณ์ (บอร์ดรายงานผ่าน MQTT)</h1>
<p><a href="index.php">← กลับหน้าตั้งค่า</a>
<a href="logs.php">ทั้งหมด</a>
<?php foreach ($ids as $i): ?><a href="logs.php?device=<?= urlencode($i) ?>"><?= htmlspecialchars($i) ?></a><?php endforeach; ?>
| <a href="logs.php?<?= http_build_query(array_filter(['device' => $dev, 'events' => $onlyEvents ? null : 1])) ?>"><?= $onlyEvents ? 'แสดง heartbeat' : 'ซ่อน heartbeat' ?></a></p>

<h3>สรุป 24 ชั่วโมงล่าสุด</h3>
<table><tr><th>Device</th><th>บูต</th><th>WiFi หลุด</th><th>MQTT หลุด</th></tr>
<?php foreach ($ids as $i): $s = $sum[$i] ?? ['wifi_disc'=>0,'mqtt_down'=>0,'boots'=>0]; ?>
<tr><td><?= htmlspecialchars($i) ?></td><td><?= (int)$s['boots'] ?></td>
<td class="<?= $s['wifi_disc'] ? 'bad' : '' ?>"><?= (int)$s['wifi_disc'] ?></td>
<td class="<?= $s['mqtt_down'] ? 'bad' : '' ?>"><?= (int)$s['mqtt_down'] ?></td></tr>
<?php endforeach; ?></table>

<h3>รายการล่าสุด (300 รายการ)</h3>
<table><tr><th>เวลา</th><th>Device</th><th>เหตุการณ์</th><th>สาเหตุ / รายละเอียด</th><th>uptime</th></tr>
<?php foreach ($rows as $r):
    $ev = $r['ev']; $d = json_decode($r['detail'] ?? '', true) ?: [];
    if ($ev === 'diag') {
        $txt = sprintf('heap %d (ต่ำสุด %d) | RSSI %d | WiFi หลุดสะสม %d | MQTT หลุดสะสม %d | ทิ้งสะสม %d',
            $d['heap'] ?? 0, $d['minheap'] ?? 0, $d['rssi'] ?? 0, $d['wd'] ?? 0, $d['md'] ?? 0, $d['drop'] ?? 0);
    } else { $txt = explain($ev, (int)$r['code']); }
    $bad = in_array($ev, ['wifi_disc','mqtt_down','mqtt_tcp','mqtt_refuse'], true);
?>
<tr><td><?= $r['created_at'] ?></td><td><?= htmlspecialchars($r['device_id']) ?></td>
<td class="<?= $bad ? 'bad' : ($ev === 'diag' ? 'muted' : '') ?>"><?= htmlspecialchars($EV[$ev] ?? $ev) ?></td>
<td class="<?= $ev === 'diag' ? 'muted' : '' ?>"><?= htmlspecialchars($txt) ?></td>
<td><?= $r['uptime_s'] !== null ? gmdate('H:i:s', (int)$r['uptime_s']) : '-' ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="5">ยังไม่มี log (ต้อง flash เฟิร์มแวร์ใหม่ และรัน subscriber)</td></tr><?php endif; ?>
</table>
<script>setTimeout(function(){location.reload();}, 15000);</script>
</body></html>
