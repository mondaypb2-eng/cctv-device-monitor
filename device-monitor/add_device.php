<?php
session_start();
require 'includes/config.php';
require_once 'includes/functions.php';

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// ---------- ฟอร์มกรอกเอง ----------
$error = null;
$formData = [
    'device_name' => '',
    'ip_address' => '',
    'device_type' => '',
    'location' => '',
    'latitude' => '',
    'longitude' => '',
    'device_images' => '',
    'cam_user' => '',
    'cam_pass' => ''
];

// ---------- ฟอร์ม import CSV ----------
$importError = null;
$importSuccess = null;
$previewTable = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_csv'])) {
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $importError = "อัปโหลดไฟล์ไม่สำเร็จ";
    } else {
        $file = $_FILES['csv_file']['tmp_name'];
        $ext = strtolower(pathinfo($_FILES['csv_file']['name'], PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            $importError = "ไฟล์ต้องเป็น .csv เท่านั้น";
        } else {
            $rows = [];
            if (($handle = fopen($file, "r")) !== false) {
                while (($data = fgetcsv($handle))) {
                    if (count($rows) === 0 && isset($data[0])) {
                        $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', $data[0]);
                    }
                    $rows[] = $data;
                }
                fclose($handle);
            }
            if (count($rows) < 2) {
                $importError = "ไม่พบข้อมูลในไฟล์ หรือรูปแบบไม่ถูกต้อง";
            } else {
                $fields = ['device_name', 'ip_address', 'device_type', 'location', 'latitude', 'longitude', 'cam_user', 'cam_pass'];
                $fieldsLabel = ['ชื่ออุปกรณ์', 'IP Address', 'ประเภท', 'สถานที่', 'Latitude', 'Longitude', 'User', 'Pass'];
                $previewTable = '<table border="1" style="width:100%;margin-top:10px;text-align:center;"><tr>';
                foreach ($fieldsLabel as $f)
                    $previewTable .= "<th>$f</th>";
                $previewTable .= "</tr>";

                $importData = [];
                foreach ($rows as $k => $row) {
                    if ($k == 0) continue;
                    if (empty(array_filter($row))) continue;
                    $previewTable .= "<tr>";
                    foreach ($fields as $idx => $f) {
                        $val = htmlspecialchars($row[$idx] ?? '');
                        $previewTable .= "<td>$val</td>";
                    }
                    $previewTable .= "</tr>";
                    $importData[] = [
                        'device_name' => trim($row[0] ?? ''),
                        'ip_address' => trim($row[1] ?? ''),
                        'device_type' => trim($row[2] ?? ''),
                        'location' => trim($row[3] ?? ''),
                        'latitude' => trim($row[4] ?? ''),
                        'longitude' => trim($row[5] ?? ''),
                        'cam_user' => trim($row[6] ?? ''),
                        'cam_pass' => trim($row[7] ?? ''),
                    ];
                }
                $previewTable .= "</table>";

                $allowed_types = ['Camera', 'Printer', 'Router', 'Switch', 'Server', 'Computer'];
                $added = 0; $dup = 0; $fail = 0; $skipped = 0; $skipList = [];

                foreach ($importData as $row) {
                    $type = ucfirst(strtolower(trim($row['device_type'])));
                    if (!in_array($type, $allowed_types)) {
                        $skipped++;
                        $skipList[] = $row['device_type'];
                        continue;
                    }
                    if (!$row['device_name'] || !$row['ip_address'] || !$type || !$row['latitude'] || !$row['longitude']) continue;

                    $stmt = $conn->prepare("SELECT COUNT(*) FROM devices WHERE ip_address = :ip");
                    $stmt->execute([':ip' => $row['ip_address']]);
                    if ($stmt->fetchColumn() > 0) {
                        $dup++;
                        continue;
                    }

                    $status = checkDeviceStatus($row['ip_address']);
                    $sql = "INSERT INTO devices (device_name, ip_address, device_type, location, latitude, longitude, device_images, status, cam_user, cam_pass)
                            VALUES (:device_name, :ip_address, :device_type, :location, :latitude, :longitude, '', :status, :cam_user, :cam_pass)";
                    $st = $conn->prepare($sql);
                    try {
                        $st->execute([
                            ':device_name' => $row['device_name'],
                            ':ip_address' => $row['ip_address'],
                            ':device_type' => $type,
                            ':location' => $row['location'],
                            ':latitude' => $row['latitude'],
                            ':longitude' => $row['longitude'],
                            ':status' => $status,
                            ':cam_user' => $type === 'Camera' ? $row['cam_user'] : null,
                            ':cam_pass' => $type === 'Camera' ? $row['cam_pass'] : null
                        ]);
                        write_log('import อุปกรณ์', "ชื่อ: {$row['device_name']} / ประเภท: {$type}"); // <-- log
                        $added++;
                    } catch (PDOException $e) {
                        $fail++;
                    }
                }
                if ($added > 0) {
                    include('gen_mediamtx.php');
                }
                $msgSkip = $skipped > 0 ? " | ข้ามประเภทไม่ถูกต้อง $skipped รายการ (" . implode(', ', array_unique($skipList)) . ")" : "";
                $importSuccess = "เพิ่มข้อมูลใหม่ $added รายการ | ข้าม(ซ้ำ) $dup | ผิดพลาด $fail$msgSkip";
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['import_csv'])) {
    // ฟอร์มแบบเดิม (กรอกเองทีละชิ้น)
    $formData = [
        'device_name' => trim($_POST['device_name']),
        'ip_address' => trim($_POST['ip_address']),
        'device_type' => $_POST['device_type'],
        'location' => trim($_POST['location']),
        'latitude' => trim($_POST['latitude']),
        'longitude' => trim($_POST['longitude']),
        'device_images' => '',
        'cam_user' => isset($_POST['cam_user']) ? trim($_POST['cam_user']) : '',
        'cam_pass' => isset($_POST['cam_pass']) ? trim($_POST['cam_pass']) : ''
    ];

    // อัพโหลดไฟล์ภาพ
    if (isset($_FILES['device_image']) && $_FILES['device_image']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = 'assets/images/devices/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $fileInfo = pathinfo($_FILES['device_image']['name']);
        $extension = strtolower($fileInfo['extension']);
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif'];
        if (in_array($extension, $allowedExtensions)) {
            $newFilename = uniqid() . '.' . $extension;
            $destination = $uploadDir . $newFilename;
            if (move_uploaded_file($_FILES['device_image']['tmp_name'], $destination)) {
                $formData['device_images'] = $destination;
            } else {
                $error = "ไม่สามารถอัพโหลดไฟล์ภาพได้";
            }
        } else {
            $error = "รองรับเฉพาะไฟล์ภาพ JPG, PNG, GIF เท่านั้น";
        }
    }

    // Validate
    if (empty($formData['device_name'])) {
        $error = "กรุณากรอกชื่ออุปกรณ์";
    } elseif (empty($formData['ip_address']) || !filter_var($formData['ip_address'], FILTER_VALIDATE_IP)) {
        $error = "กรุณากรอก IP Address ที่ถูกต้อง";
    } elseif (empty($formData['latitude']) || empty($formData['longitude'])) {
        $error = "กรุณาระบุตำแหน่งบนแผนที่";
    } elseif (!is_numeric($formData['latitude']) || !is_numeric($formData['longitude'])) {
        $error = "กรุณากรอกพิกัดเป็นตัวเลข";
    } elseif ($formData['latitude'] < -90 || $formData['latitude'] > 90) {
        $error = "ละติจูดต้องอยู่ระหว่าง -90 ถึง 90";
    } elseif ($formData['longitude'] < -180 || $formData['longitude'] > 180) {
        $error = "ลองจิจูดต้องอยู่ระหว่าง -180 ถึง 180";
    } elseif ($formData['device_type'] === 'Camera' && (empty($formData['cam_user']) || empty($formData['cam_pass']))) {
        $error = "กรุณากรอก Username/Password ของกล้อง";
    }

    if (!$error) {
        try {
            // ตรวจสอบสถานะ IP ก่อนบันทึก
            $status = checkDeviceStatus($formData['ip_address']);

            // บันทึกข้อมูลลงฐานข้อมูล
            $sql = "INSERT INTO devices (device_name, ip_address, device_type, location, latitude, longitude, device_images, status, cam_user, cam_pass)
                    VALUES (:device_name, :ip_address, :device_type, :location, :latitude, :longitude, :device_images, :status, :cam_user, :cam_pass)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([
                ':device_name' => $formData['device_name'],
                ':ip_address' => $formData['ip_address'],
                ':device_type' => $formData['device_type'],
                ':location' => $formData['location'],
                ':latitude' => $formData['latitude'],
                ':longitude' => $formData['longitude'],
                ':device_images' => $formData['device_images'],
                ':status' => $status,
                ':cam_user' => $formData['device_type'] === 'Camera' ? $formData['cam_user'] : null,
                ':cam_pass' => $formData['device_type'] === 'Camera' ? $formData['cam_pass'] : null
            ]);

            // ✅ บันทึก log
            write_log(
                'เพิ่มอุปกรณ์',
                "ชื่อ: {$formData['device_name']} / IP: {$formData['ip_address']} / ประเภท: {$formData['device_type']}"
            );

            // สร้างไฟล์ config สำหรับกล้อง (ถ้ามี)
            include('gen_mediamtx.php');

            // Redirect พร้อมข้อความสำเร็จ
            $statusMessage = $status === 'Online' ? 'ออนไลน์' : 'ออฟไลน์';
            header("Location: all_page.php?success=เพิ่มอุปกรณ์ใหม่เรียบร้อยแล้ว (สถานะ: $statusMessage)");
            exit();

        } catch (PDOException $e) {
            if ($e->getCode() == 23000 && strpos($e->getMessage(), '1062') !== false) {
                $error = "IP Address นี้มีอยู่ในระบบแล้ว กรุณาตรวจสอบ";
            } else {
                $error = "เกิดข้อผิดพลาด: " . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เพิ่มอุปกรณ์ใหม่ | ระบบจัดการอุปกรณ์เครือข่าย</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/add_device.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.7.1/dist/leaflet.css" />
    <style>
        #map-container { height: 300px; margin-top: 15px; border-radius: 8px; }
        .tab-menu { display: flex; gap: 4px; margin-bottom: 15px;}
        .tab-btn { background: #f2f2f2; border: none; border-radius: 6px 6px 0 0; padding: 8px 28px; cursor: pointer; font-size: 1rem;}
        .tab-btn.active { background: #2d72ff; color: #fff; }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        .preview-table { margin-top: 18px; }
        .import-template-info {margin-bottom: 20px;}
        .import-template-info ol {margin-left: 22px;}
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>
        <div class="main-content">
            <header class="page-header">
                <h1><i class="fas fa-plus-circle"></i> เพิ่มอุปกรณ์ใหม่</h1>
            </header>

            <div class="card">
                <div class="tab-menu">
                    <button type="button" class="tab-btn active" data-tab="manual-tab">เพิ่มทีละรายการ</button>
                    <button type="button" class="tab-btn" data-tab="import-tab">นำเข้า CSV</button>
                </div>
                <!-- Manual -->
                <div class="tab-content active" id="manual-tab">
                    <?php if ($error): ?>
                        <div class="alert alert-error">
                            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>
                    <form method="POST" enctype="multipart/form-data" class="device-form" autocomplete="off">
                        <div class="form-group">
                            <label for="device_name"><i class="fas fa-tag"></i> ชื่ออุปกรณ์ <span class="required">*</span></label>
                            <input type="text" id="device_name" name="device_name"
                                value="<?= htmlspecialchars($formData['device_name']) ?>"
                                placeholder="เช่น HP LaserJet Pro M404" required>
                        </div>
                        <div class="form-group">
                            <label for="ip_address"><i class="fas fa-network-wired"></i> IP Address <span class="required">*</span></label>
                            <input type="text" id="ip_address" name="ip_address"
                                value="<?= htmlspecialchars($formData['ip_address']) ?>"
                                placeholder="IP Address ของอุปกรณ์" required>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="device_type"><i class="fas fa-layer-group"></i> ประเภทอุปกรณ์ <span class="required">*</span></label>
                                <select id="device_type" name="device_type" required>
                                    <option value="" disabled <?= empty($formData['device_type']) ? 'selected' : '' ?>>เลือกประเภทของอุปกรณ์</option>
                                    <option value="Camera" <?= $formData['device_type'] === 'Camera' ? 'selected' : '' ?>>กล้อง</option>
                                    <option value="Printer" <?= $formData['device_type'] === 'Printer' ? 'selected' : '' ?>>เครื่องพิมพ์</option>
                                    <option value="Router" <?= $formData['device_type'] === 'Router' ? 'selected' : '' ?>>เราเตอร์</option>
                                    <option value="Switch" <?= $formData['device_type'] === 'Switch' ? 'selected' : '' ?>>สวิตช์</option>
                                    <option value="Server" <?= $formData['device_type'] === 'Server' ? 'selected' : '' ?>>เซิร์ฟเวอร์</option>
                                    <option value="Computer" <?= $formData['device_type'] === 'Computer' ? 'selected' : '' ?>>คอมพิวเตอร์</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="location"><i class="fas fa-map-marker-alt"></i> สถานที่</label>
                                <input type="text" id="location" name="location"
                                    value="<?= htmlspecialchars($formData['location']) ?>"
                                    placeholder="เช่น ห้องประชุมใหญ่">
                            </div>
                        </div>
                        <!-- กล้อง: ช่อง user/pass -->
                        <div class="form-group camera-fields">
                            <label for="cam_user"><i class="fas fa-user"></i> Username (กล้อง IP) <span class="required">*</span></label>
                            <input type="text" id="cam_user" name="cam_user"
                                value="<?= htmlspecialchars($formData['cam_user']) ?>" autocomplete="off">
                        </div>
                        <div class="form-group camera-fields">
                            <label for="cam_pass"><i class="fas fa-lock"></i> Password (กล้อง IP) <span class="required">*</span></label>
                            <div style="position:relative;display:flex;align-items:center;">
                                <input type="password" id="cam_pass" name="cam_pass"
                                    value="<?= htmlspecialchars($formData['cam_pass']) ?>" autocomplete="off"
                                    style="padding-right:38px;">
                                <button type="button" id="toggle-pass-btn" taball_page="-1"
                                    style="position:absolute;right:8px;background:none;border:none;outline:none;cursor:pointer;">
                                    <i id="toggle-pass-icon" class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>
                        <!-- /กล้อง -->
                        <div class="form-group">
                            <label><i class="fas fa-map"></i> ตำแหน่งบนแผนที่ <span class="required">*</span></label>
                            <div id="map-container"></div>
                            <p class="map-hint">คลิกบนแผนที่เพื่อปักหมุดตำแหน่ง หรือกรอกพิกัดแล้วกดอัพเดท</p>
                            <div class="coordinates">
                                <input type="number" id="latitude" name="latitude" step="0.0000001"
                                    value="<?= htmlspecialchars($formData['latitude']) ?>"
                                    placeholder="ละติจูด (-90 ถึง 90)" min="-90" max="90" required>
                                <input type="number" id="longitude" name="longitude" step="0.0000001"
                                    value="<?= htmlspecialchars($formData['longitude']) ?>"
                                    placeholder="ลองจิจูด (-180 ถึง 180)" min="-180" max="180" required>
                                <button type="button" id="update-map-btn" class="btn btn-secondary">
                                    <i class="fas fa-sync-alt"></i> อัพเดทแผนที่
                                </button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="device_image"><i class="fas fa-image"></i> รูปภาพอุปกรณ์</label>
                            <div class="file-upload">
                                <input type="file" id="device_image" name="device_image" accept="image/*">
                                <label for="device_image" class="upload-label">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                    <span>เลือกไฟล์ภาพ</span>
                                </label>
                                <div class="file-info" id="file-info">ยังไม่ได้เลือกไฟล์</div>
                            </div>
                            <small class="file-hint">รองรับไฟล์ JPG, PNG, GIF ขนาดไม่เกิน 2MB</small>
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> บันทึกข้อมูล</button>
                            <a href="all_page.php" class="btn btn-cancel"><i class="fas fa-times"></i> ยกเลิก</a>
                        </div>
                    </form>
                </div>
                <!-- Import -->
                <div class="tab-content" id="import-tab">
                    <!-- ===== ปุ่มดาวน์โหลด Excel + คำอธิบาย ===== -->
                    <div class="import-template-info">
                        <a href="assets/template/dataEX.xlsx" class="btn btn-secondary" download>
                            <i class="fas fa-file-excel"></i> ดาวน์โหลดไฟล์ตัวอย่าง Excel (.xlsx)
                        </a>
                        <div style="margin-top:7px; font-size: 0.96em; color: #385;">
                            <b>วิธีใช้งาน:</b>
                            <ol>
                                <li>ดาวน์โหลดไฟล์ตัวอย่าง Excel แล้วเปิดด้วย Microsoft Excel หรือ Google Sheets</li>
                                <li>กรอกข้อมูลในแต่ละแถว <span style="color:#d33;">โดยเลือกประเภทอุปกรณ์จาก dropdown</span> เพื่อป้องกันข้อมูลผิดพลาด</li>
                                <li>เมื่อกรอกข้อมูลเสร็จ ให้ <b>Save as .csv</b> (หรือ Export as CSV) เพื่อเตรียมนำเข้า</li>
                                <li>เลือกไฟล์ .csv ที่บันทึกไว้ แล้วกดปุ่ม <b>นำเข้าข้อมูล</b> ด้านล่าง</li>
                            </ol>
                            <div style="color:#a00; font-size:0.95em;">** หมายเหตุ: ห้ามเปลี่ยนชื่อหัวคอลัมน์ (แถวแรก) และประเภทอุปกรณ์ต้องเลือกจาก dropdown เท่านั้น</div>
                        </div>
                    </div>
                    <!-- ===== /ปุ่มดาวน์โหลด + คำอธิบาย ===== -->
                    <?php if ($importError): ?>
                        <div class="alert alert-error"><?= htmlspecialchars($importError) ?></div>
                    <?php elseif ($importSuccess): ?>
                        <div class="alert alert-success"><?= htmlspecialchars($importSuccess) ?></div>
                    <?php endif; ?>
                    <form method="POST" enctype="multipart/form-data" class="import-form">
                        <div class="form-group">
                            <label for="csv_file"><i class="fas fa-file-csv"></i> ไฟล์ CSV <span class="required">*</span></label>
                            <input type="file" id="csv_file" name="csv_file" accept=".csv" required>
                        </div>
                        <div class="form-actions">
                            <button type="submit" name="import_csv" class="btn btn-primary">
                                <i class="fas fa-upload"></i> นำเข้าข้อมูล
                            </button>
                        </div>
                    </form>
                    <?php if ($previewTable) echo '<div class="preview-table">' . $previewTable . '</div>'; ?>
                </div>
            </div>
        </div>
    </div>
    <script src="https://unpkg.com/leaflet@1.7.1/dist/leaflet.js"></script>
    <script>
        // Tab switcher
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
                document.getElementById(this.dataset.tab).classList.add('active');
            });
        });
        // Show/hide Camera fields
        function toggleCameraFields() {
            var type = document.getElementById('device_type').value;
            var fields = document.querySelectorAll('.camera-fields');
            fields.forEach(field => field.style.display = (type === 'Camera') ? 'block' : 'none');
        }
        document.getElementById('device_type').addEventListener('change', toggleCameraFields);
        window.addEventListener('DOMContentLoaded', toggleCameraFields);

        // Leaflet Map
        const map = L.map('map-container').setView([13.105045, 99.947491], 15);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);
        let marker = null;
        function updateMarker(lat, lng) {
            if (marker) {
                marker.setLatLng([lat, lng]);
            } else {
                marker = L.marker([lat, lng], { draggable: true }).addTo(map);
                marker.on('dragend', function () {
                    const position = marker.getLatLng();
                    document.getElementById('latitude').value = position.lat.toFixed(6);
                    document.getElementById('longitude').value = position.lng.toFixed(6);
                });
            }
        }
        map.on('click', function (e) {
            const { lat, lng } = e.latlng;
            document.getElementById('latitude').value = lat.toFixed(6);
            document.getElementById('longitude').value = lng.toFixed(6);
            updateMarker(lat, lng);
        });
        document.getElementById('update-map-btn').addEventListener('click', function () {
            const lat = parseFloat(document.getElementById('latitude').value);
            const lng = parseFloat(document.getElementById('longitude').value);
            if (isNaN(lat) || isNaN(lng)) { alert("กรุณากรอกพิกัดให้ถูกต้อง"); return; }
            if (lat < -90 || lat > 90) { alert("ละติจูดต้องอยู่ระหว่าง -90 ถึง 90"); return; }
            if (lng < -180 || lng > 180) { alert("ลองจิจูดต้องอยู่ระหว่าง -180 ถึง 180"); return; }
            updateMarker(lat, lng); map.setView([lat, lng], 15);
        });
        // โหลด marker เริ่มต้นถ้ามี
        const initialLat = parseFloat(document.getElementById('latitude').value);
        const initialLng = parseFloat(document.getElementById('longitude').value);
        if (!isNaN(initialLat) && !isNaN(initialLng)) {
            updateMarker(initialLat, initialLng);
            map.setView([initialLat, initialLng], 15);
        }
        // แสดงชื่อไฟล์
        document.getElementById('device_image').addEventListener('change', function (e) {
            const fileInfo = document.getElementById('file-info');
            fileInfo.textContent = this.files.length > 0 ? this.files[0].name : 'ยังไม่ได้เลือกไฟล์';
        });
        // Show/hide password button
        document.addEventListener('DOMContentLoaded', function () {
            const passInput = document.getElementById('cam_pass');
            const toggleBtn = document.getElementById('toggle-pass-btn');
            const icon = document.getElementById('toggle-pass-icon');
            if (toggleBtn && passInput && icon) {
                toggleBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    if (passInput.type === "password") {
                        passInput.type = "text";
                        icon.classList.remove('fa-eye');
                        icon.classList.add('fa-eye-slash');
                    } else {
                        passInput.type = "password";
                        icon.classList.remove('fa-eye-slash');
                        icon.classList.add('fa-eye');
                    }
                });
            }
        });
    </script>
</body>
</html>
