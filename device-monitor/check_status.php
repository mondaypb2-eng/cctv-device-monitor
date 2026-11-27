<?php
require 'includes/config.php';
require_once 'includes/functions.php';

header('Content-Type: application/json');
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

if (!isset($_GET['ip'])) {
    echo json_encode(['success' => false, 'message' => 'ไม่มี IP ที่ระบุ']);
    exit;
}

$ip = $_GET['ip'];

// ตรวจสอบสถานะ
$status = checkDeviceStatus($ip);

// ดึงข้อมูลอุปกรณ์เพิ่มเติม
$device_type = 'Unknown';
try {
    $stmt = $conn->prepare("SELECT device_type FROM devices WHERE ip_address = :ip");
    $stmt->execute([':ip' => $ip]);
    $result = $stmt->fetch();
    if ($result) {
        $device_type = $result['device_type'];
    }
} catch (PDOException $e) {
    // ไม่ต้องทำอะไรหาก query ล้มเหลว
}

echo json_encode([
    'success' => true,
    'status' => $status,
    'ip' => $ip,
    'device_type' => $device_type,
    'timestamp' => date('Y-m-d H:i:s')
]);
?>