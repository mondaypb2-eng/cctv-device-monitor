<?php
session_start();  // เริ่มต้น session
require_once 'includes/config.php';
header('Content-Type: application/json');

// ฟังก์ชันบันทึก log
function write_log($action, $details, $user_id = null) {
    global $conn;
    try {
        // ดึงชื่อผู้ใช้จาก user_id
        if ($user_id) {
            $stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = :user_id");
            $stmt->execute([':user_id' => $user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            $user_name = $user ? $user['first_name'] . ' ' . $user['last_name'] : 'ไม่ทราบชื่อผู้ใช้';
        } else {
            $user_name = 'ไม่ทราบชื่อผู้ใช้';
        }

        // บันทึก log
        $stmt = $conn->prepare("INSERT INTO logs (action, details, user_id, user_name) VALUES (:action, :details, :user_id, :user_name)");
        $stmt->execute([':action' => $action, ':details' => $details, ':user_id' => $user_id, ':user_name' => $user_name]);
    } catch (PDOException $e) {
        error_log("Failed to log action: " . $e->getMessage());
    }
}

// เช็ค IP ที่ส่งมา
if (!isset($_POST['ip'])) {
    echo json_encode(['success' => false, 'message' => 'ไม่ได้รับ IP Address']);
    exit;
}

$ip = $_POST['ip'];

try {
    $stmt = $conn->prepare("SELECT cam_user, cam_pass, device_name, device_type FROM devices WHERE ip_address = :ip AND device_type = 'Camera'");
    $stmt->execute([':ip' => $ip]);
    $camera = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$camera) {
        echo json_encode(['success' => false, 'message' => 'ไม่พบกล้องหรืออุปกรณ์ไม่ใช่ Camera']);
        exit;
    }

    // ใช้ base64_encode เพื่อให้ส่ง password ปลอดภัย (กัน ! หรือ @ แตก)
    $username = base64_encode($camera['cam_user']);
    $password = base64_encode($camera['cam_pass']);
    $ip_safe  = escapeshellarg($ip); // ไม่ต้อง base64 เพราะเป็น IP

    $script_path = __DIR__ . '/scripts/reboot_camera.py';
    $cmd = "python " . escapeshellarg($script_path) . " $ip_safe $username $password";

    $output = shell_exec($cmd);

    // ดึง user_id จาก session
    $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
    if (strpos($output, "OK") !== false) {
        // บันทึก log เมื่อรีบูตสำเร็จ
        $log_message = "รีบูตกล้อง IP {$ip} (" . $camera['device_name'] . ")";
        write_log('รีบูตกล้อง', $log_message, $user_id);

        echo json_encode([
            'success' => true,
            'message' => "✅ รีบูตกล้อง IP {$ip} เรียบร้อยแล้ว"
        ]);
    } else {
        // บันทึก log เมื่อรีบูตล้มเหลว
        $log_message = "ล้มเหลวในการรีบูตกล้อง IP {$ip}";
        write_log('รีบูตกล้อง', $log_message, $user_id);

        echo json_encode([
            'success' => false,
            'message' => "❌ ล้มเหลว: " . trim($output)
        ]);
    }

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดฐานข้อมูล: ' . $e->getMessage()]);
}
?>
