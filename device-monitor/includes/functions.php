<?php
require_once 'config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ---------------------- LOG FUNCTION ---------------------- */
if (!function_exists('write_log')) {
    function write_log($action, $details) {
        global $conn;

        if (!isset($_SESSION['user_id'])) return;
        $user_id = $_SESSION['user_id'];

        try {
            $stmt = $conn->prepare("INSERT INTO logs (user_id, action, details, log_time)
                                    VALUES (:user_id, :action, :details, NOW())");
            $stmt->execute([
                ':user_id' => $user_id,
                ':action'  => $action,
                ':details' => $details,
            ]);
        } catch (PDOException $e) {
            error_log("Log error: " . $e->getMessage());
        }
    }
}

/**
 * ส่งข้อความไป Telegram
 */
function sendTelegram($message) {
    $token   = "8077624473:AAEY3b7HD8iYHnffmK9qTYwjKsNFJ2Hqd5w";
    $chat_id = "-1002652719617";
    $text    = urlencode($message);
    $url     = "https://api.telegram.org/bot{$token}/sendMessage?chat_id={$chat_id}&text={$text}";
    @file_get_contents($url);
}

/* ---------------------- REBOOT CAMERA ---------------------- */
/**
 * สั่งรีบูตกล้องผ่าน HTTP API (Basic Auth)
 *
 * @param string $ip IP ของกล้อง
 * @return array ['success'=>bool, 'message'=>string]
 */
function rebootCamera(string $ip): array {
    global $conn;
    // ดึง credential ของกล้องจากฐานข้อมูล
    try {
        $stmt = $conn->prepare("SELECT cam_user, cam_pass, device_name FROM devices WHERE ip_address = :ip");
        $stmt->execute([':ip' => $ip]);
        $dev = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$dev) {
            return ['success' => false, 'message' => "ไม่พบอุปกรณ์ IP {$ip}"];
        }
        $user = $dev['cam_user'];
        $pass = $dev['cam_pass'];
        $name = $dev['device_name'];
    } catch (PDOException $e) {
        return ['success' => false, 'message' => "DB error: " . $e->getMessage()];
    }

    // เรียก API รีบูต (ตัวอย่างใช้ /reboot.cgi ปรับให้ตรงกับกล้องจริง)
    $url = "http://{$ip}/reboot.cgi";
    $ch  = curl_init($url);
    curl_setopt($ch, CURLOPT_USERPWD, "{$user}:{$pass}");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($res === false) {
        write_log('รีบูตอุปกรณ์', "รีบูต {$name} ({$ip}) ล้มเหลว: {$err}");
        return ['success' => false, 'message' => "Curl error: {$err}"];
    }

    write_log('รีบูตอุปกรณ์', "รีบูต {$name} ({$ip}) สำเร็จ");
    return ['success' => true, 'message' => 'สั่งรีบูตถูกส่งเรียบร้อยแล้ว'];
}

/* ---------------------- STATUS CHECK ---------------------- */
function checkDeviceStatus($ip) {
    if (!filter_var($ip, FILTER_VALIDATE_IP)) return 'Offline';
    if (!checkPing($ip)) return 'Offline';

    $deviceType = getDeviceTypeFromIP($ip);
    switch ($deviceType) {
        case 'Printer': return checkPrinterPorts($ip) ? 'Online' : 'Offline';
        case 'Camera':  return checkCameraPorts($ip)  ? 'Online' : 'Offline';
        case 'Router':
        case 'Switch': return checkNetworkPorts($ip) ? 'Online' : 'Offline';
        default:        return 'Online';
    }
}

function checkPing($ip, $timeout = 1) {
    $os = strtoupper(PHP_OS);
    $cmd = str_starts_with($os, 'WIN')
        ? "ping -n 2 -w " . ($timeout * 1000) . " " . escapeshellarg($ip)
        : "ping -c 2 -W " . $timeout . " " . escapeshellarg($ip);

    exec($cmd, $output, $exitCode);
    $output = implode("\n", $output);
    return strpos($output, 'Reply from') !== false || strpos($output, 'bytes from') !== false;
}

function checkPort($ip, $port, $timeout = 1) {
    $socket = @fsockopen($ip, $port, $errno, $errstr, $timeout);
    if ($socket) {
        fclose($socket);
        return true;
    }
    return false;
}

function checkPrinterPorts($ip) {
    foreach ([9100, 515, 631] as $port) {
        if (checkPort($ip, $port)) return true;
    }
    return false;
}

function checkCameraPorts($ip) {
    foreach ([80, 8080, 554] as $port) {
        if (checkPort($ip, $port)) return true;
    }
    return false;
}

function checkNetworkPorts($ip) {
    foreach ([22, 23, 161] as $port) {
        if (checkPort($ip, $port)) return true;
    }
    return false;
}

/* ---------------------- UTILITIES ---------------------- */
function getDeviceTypeFromIP($ip) {
    global $conn;
    try {
        $stmt = $conn->prepare("SELECT device_type FROM devices WHERE ip_address = :ip");
        $stmt->execute([':ip' => $ip]);
        $result = $stmt->fetch();
        return $result ? $result['device_type'] : 'Unknown';
    } catch (PDOException $e) {
        return 'Unknown';
    }
}

function getAllDevices() {
    global $conn;
    return $conn->query("SELECT * FROM devices ORDER BY device_name")->fetchAll();
}

function getStatusIconClass($status) {
    $icons = [
        'Online'  => 'fas fa-check-circle',
        'Offline' => 'fas fa-times-circle',
    ];
    return $icons[$status] ?? 'fas fa-question-circle';
}

function getDeviceTypeIcon($type) {
    $icons = [
        'Printer'  => 'fas fa-print',
        'Camera'   => 'fas fa-video',
        'Router'   => 'fas fa-wifi',
        'Switch'   => 'fas fa-network-wired',
        'Server'   => 'fas fa-server',
        'Computer' => 'fas fa-desktop',
    ];
    return $icons[$type] ?? 'fas fa-question-circle';
}

function getTrafficFromSNMP($ip, $community = 'public') {
    if (!function_exists('snmpget')) {
        return ['in' => 0, 'out' => 0];
    }

    $in_oid  = "1.3.6.1.2.1.2.2.1.10.1";
    $out_oid = "1.3.6.1.2.1.2.2.1.16.1";

    $in  = @snmpget($ip, $community, $in_oid);
    $out = @snmpget($ip, $community, $out_oid);

    $in_bytes  = 0;
    $out_bytes = 0;

    if (preg_match('/Counter32: (\d+)/', $in, $m)) {
        $in_bytes = (int)$m[1];
    }
    if (preg_match('/Counter32: (\d+)/', $out, $m)) {
        $out_bytes = (int)$m[1];
    }

    return ['in' => $in_bytes, 'out' => $out_bytes];
}

function formatBytes($bytes) {
    if ($bytes > 1073741824) return round($bytes / 1073741824, 2) . ' GB';
    if ($bytes > 1048576)    return round($bytes / 1048576, 2) . ' MB';
    if ($bytes > 1024)       return round($bytes / 1024, 2) . ' KB';
    return $bytes . ' B';
}
?>
