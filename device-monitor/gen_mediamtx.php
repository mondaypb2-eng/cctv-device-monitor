<?php
// gen_mediamtx.php
require_once 'includes/config.php';

// ดึงเฉพาะกล้อง
$stmt = $conn->query("SELECT * FROM devices WHERE device_type = 'Camera'");
$cameras = $stmt->fetchAll(PDO::FETCH_ASSOC);

$yaml = "paths:\n";
foreach ($cameras as $cam) {
    // ชื่อ stream สร้างจาก IP ของกล้อง
    $stream_name = 'camera' . str_replace('.', '_', $cam['ip_address']);
    // RTSP URL
    $rtsp = "rtsp://{$cam['cam_user']}:{$cam['cam_pass']}@{$cam['ip_address']}:554/Streaming/Channels/101";
    $yaml .= "  {$stream_name}:\n";
    $yaml .= "    source: {$rtsp}\n";
    $yaml .= "    sourceOnDemand: yes\n";
}

// เปลี่ยนเป็น path ที่ mediamtx ใช้งานจริง!
file_put_contents('C:\xampp\htdocs\PJ001\Mediamtx\mediamtx.yml', $yaml);
// (ถ้าใช้งานจริงควรสำรองไฟล์เก่าก่อนทับ หรือจัดการ permission)
?>