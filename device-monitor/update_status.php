<?php
require 'includes/config.php';
require_once 'includes/functions.php';

header('Content-Type: application/json');

// ---------- ฟังก์ชันแจ้งเตือนผ่าน Telegram -------------
function sendTelegramAlert($message) {
    $token = "8077624473:AAEY3b7HD8iYHnffmK9qTYwjKsNFJ2Hqd5w";
    $chat_id = "-1002652719617";

    $url = "https://api.telegram.org/bot$token/sendMessage";
    $data = [
        'chat_id' => $chat_id,
        'text'    => $message
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_exec($ch);
    curl_close($ch);
}

// ---------- เช็ค Method ----------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// ตรวจสอบข้อมูลที่ส่งมา
$input = json_decode(file_get_contents('php://input'), true);
$ip = $input['ip'] ?? $_POST['ip'] ?? null;
$status = $input['status'] ?? $_POST['status'] ?? null;

if (!$ip || !$status) {
    echo json_encode(['success' => false, 'message' => 'Missing parameters']);
    exit;
}

try {
    // ตรวจสอบก่อนว่าอุปกรณ์มีอยู่จริง
    $stmt = $conn->prepare("SELECT device_name, ip_address, status FROM devices WHERE ip_address = :ip");
    $stmt->execute([':ip' => $ip]);
    $device = $stmt->fetch();

    if (!$device) {
        echo json_encode(['success' => false, 'message' => 'Device not found']);
        exit;
    }

    $old_status = strtolower($device['status']);
    $new_status = strtolower($status);

    // อัพเดทสถานะ
    $updateStmt = $conn->prepare("UPDATE devices SET status = :status, last_checked = NOW() WHERE ip_address = :ip");
    $updateStmt->execute([':status' => ucfirst($new_status), ':ip' => $ip]);

    // ---------- ส่งแจ้งเตือนถ้ามีการเปลี่ยนแปลงสถานะ --------
    if ($old_status !== $new_status) {
        $now = date('Y-m-d H:i:s');
        if ($new_status === 'offline') {
            $msg = "⚠ แจ้งเตือน: อุปกรณ์ {$device['device_name']} ({$device['ip_address']}) Offline! เวลา $now";
            sendTelegramAlert($msg);
        } elseif ($new_status === 'online') {
            $msg = "✅ แจ้งเตือน: อุปกรณ์ {$device['device_name']} ({$device['ip_address']}) กลับมา Online แล้ว $now";
            sendTelegramAlert($msg);
        }
        // สามารถเพิ่มสถานะอื่นได้ เช่น Unknown
    }

    echo json_encode([
        'success' => true,
        'message' => 'อัพเดทสถานะเรียบร้อยแล้ว',
        'ip' => $ip,
        'status' => ucfirst($new_status),
        'status_class' => $new_status === 'online' ? 'status-online' : 'status-offline'
    ]);

} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
