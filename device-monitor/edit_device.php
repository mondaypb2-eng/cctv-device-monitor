<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

$error = null;

// ตรวจสอบ IP ที่รับมา
if (!isset($_GET['ip']) || !filter_var($_GET['ip'], FILTER_VALIDATE_IP)) {
    die("IP Address ไม่ถูกต้อง");
}
$ip = $_GET['ip'];

// ดึงข้อมูลอุปกรณ์เดิมก่อนแก้ไข (สำหรับ compare)
$stmt = $conn->prepare("SELECT * FROM devices WHERE ip_address = :ip");
$stmt->execute([':ip' => $ip]);
$device = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$device) {
    die("ไม่พบข้อมูลอุปกรณ์ที่ระบุ");
}

// เตรียมข้อมูลเริ่มต้น
$formData = $device;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData['device_name'] = trim($_POST['device_name']);
    $formData['location'] = trim($_POST['location']);
    $formData['latitude'] = trim($_POST['latitude']);
    $formData['longitude'] = trim($_POST['longitude']);

    // เพิ่มสำหรับกล้อง
    if ($formData['device_type'] === 'Camera') {
        $formData['cam_user'] = isset($_POST['cam_user']) ? trim($_POST['cam_user']) : '';
        $formData['cam_pass'] = isset($_POST['cam_pass']) ? trim($_POST['cam_pass']) : '';
        if (empty($formData['cam_user']) || empty($formData['cam_pass'])) {
            $error = "กรุณากรอก Username/Password ของกล้อง";
        }
    }

    // ตรวจสอบความถูกต้อง
    if (empty($formData['device_name'])) {
        $error = "กรุณากรอกชื่ออุปกรณ์";
    } elseif (!is_numeric($formData['latitude']) || !is_numeric($formData['longitude'])) {
        $error = "กรุณากรอกพิกัดเป็นตัวเลข";
    } elseif ($formData['latitude'] < -90 || $formData['latitude'] > 90) {
        $error = "ละติจูดต้องอยู่ระหว่าง -90 ถึง 90";
    } elseif ($formData['longitude'] < -180 || $formData['longitude'] > 180) {
        $error = "ลองจิจูดต้องอยู่ระหว่าง -180 ถึง 180";
    }

    // หากมีการอัปโหลดภาพใหม่
    if (!$error && isset($_FILES['device_image']) && $_FILES['device_image']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = 'assets/images/devices/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $fileInfo = pathinfo($_FILES['device_image']['name']);
        $extension = strtolower($fileInfo['extension']);
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        if (in_array($extension, $allowed)) {
            $newFilename = uniqid() . '.' . $extension;
            $destination = $uploadDir . $newFilename;
            if (move_uploaded_file($_FILES['device_image']['tmp_name'], $destination)) {
                $formData['device_images'] = $destination;
            } else {
                $error = "ไม่สามารถอัปโหลดรูปภาพได้";
            }
        } else {
            $error = "รองรับเฉพาะไฟล์ JPG, PNG, GIF เท่านั้น";
        }
    }

    // ถ้าไม่มีข้อผิดพลาด ทำการอัปเดต
    if (!$error) {
        try {
            $stmt = $conn->prepare("UPDATE devices SET 
                device_name = :device_name,
                location = :location,
                latitude = :latitude,
                longitude = :longitude,
                device_images = :device_images,
                cam_user = :cam_user,
                cam_pass = :cam_pass
                WHERE ip_address = :ip");

            $stmt->execute([
                ':device_name' => $formData['device_name'],
                ':location' => $formData['location'],
                ':latitude' => $formData['latitude'],
                ':longitude' => $formData['longitude'],
                ':device_images' => $formData['device_images'],
                ':cam_user' => $formData['device_type'] === 'Camera' ? $formData['cam_user'] : null,
                ':cam_pass' => $formData['device_type'] === 'Camera' ? $formData['cam_pass'] : null,
                ':ip' => $ip
            ]);

            include('gen_mediamtx.php');

            // ==== เปรียบเทียบก่อนหลังและเขียน log ====
            if (isset($_SESSION['user_id'])) {
                $changed = [];
                $fieldsToCheck = [
                    'device_name' => 'ชื่ออุปกรณ์',
                    'location' => 'สถานที่',
                    'latitude' => 'ละติจูด',
                    'longitude' => 'ลองจิจูด',
                    'device_images' => 'รูปภาพ',
                    'cam_user' => 'Username',
                    'cam_pass' => 'Password',
                ];
                foreach ($fieldsToCheck as $key => $label) {
                    $old = $device[$key] ?? '';
                    $new = $formData[$key] ?? '';
                    // เช็คเปลี่ยนแปลง
                    if (trim($old) != trim($new)) {
                        if ($key === 'cam_pass') {
                            $old = str_repeat('*', strlen($old));
                            $new = str_repeat('*', strlen($new));
                        }
                        if ($key === 'device_images') {
                            $old = basename($old);
                            $new = basename($new);
                        }
                        $changed[] = "$label: '$old' → '$new'";
                    }
                }
                $detail = "IP: $ip | " . ($changed ? "เปลี่ยนแปลง: " . implode(', ', $changed) : "ไม่มีการเปลี่ยนแปลงข้อมูล");
                write_log('แก้ไขอุปกรณ์', $detail);
            }

            header("Location: all_page.php?success=แก้ไขข้อมูลอุปกรณ์เรียบร้อยแล้ว");
            exit();
        } catch (PDOException $e) {
            $error = "เกิดข้อผิดพลาด: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แก้ไขอุปกรณ์ | ระบบจัดการอุปกรณ์</title>
    <link rel="stylesheet" href="assets/css/add_device.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.7.1/dist/leaflet.css" />
    <script src="https://kit.fontawesome.com/a076d05399.js" crossorigin="anonymous"></script>
    <style>
        #map-container {
            height: 300px;
            margin-top: 15px;
            border-radius: 8px;
        }

        .map-hint {
            font-size: 0.8rem;
            color: #666;
            margin-top: 5px;
        }

        .coordinates {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }

        .coordinates input {
            flex: 1;
        }
    </style>
</head>

<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>

        <div class="main-content">
            <header class="page-header">
                <h1><i class="fas fa-edit"></i> แก้ไขอุปกรณ์</h1>
            </header>

            <?php if ($error): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-info-circle"></i> รายละเอียดอุปกรณ์</h2>
                </div>
                <form method="POST" enctype="multipart/form-data" class="device-form">
                    <div class="form-group">
                        <label for="device_name">ชื่ออุปกรณ์ *</label>
                        <input type="text" id="device_name" name="device_name"
                            value="<?= htmlspecialchars($formData['device_name']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="ip_address">IP Address (ไม่สามารถแก้ไขได้)</label>
                        <input type="text" id="ip_address" name="ip_address"
                            value="<?= htmlspecialchars($formData['ip_address']) ?>" readonly>
                    </div>

                    <div class="form-group">
                        <label for="device_type">ประเภทอุปกรณ์ (ไม่สามารถแก้ไขได้)</label>
                        <input type="text" value="<?= htmlspecialchars($formData['device_type']) ?>" readonly>
                        <input type="hidden" name="device_type"
                            value="<?= htmlspecialchars($formData['device_type']) ?>">
                    </div>

                    <?php if ($formData['device_type'] === 'Camera'): ?>
                        <div class="form-group camera-fields">
                            <label for="cam_user"><i class="fas fa-user"></i> Username (กล้อง IP)</label>
                            <input type="text" id="cam_user" name="cam_user"
                                value="<?= htmlspecialchars($formData['cam_user']) ?>" autocomplete="off">
                        </div>
                        <div class="form-group camera-fields">
                            <label for="cam_pass">
                                <i class="fas fa-lock"></i> Password (กล้อง IP)
                                <span class="required">*</span>
                            </label>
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

                    <?php endif; ?>

                    <div class="form-group">
                        <label for="location">สถานที่</label>
                        <input type="text" id="location" name="location"
                            value="<?= htmlspecialchars($formData['location']) ?>">
                    </div>

                    <div class="form-group">
                        <label>
                            <i class="fas fa-map"></i> ตำแหน่งบนแผนที่ <span class="required">*</span>
                        </label>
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
                        <label for="device_image">อัปโหลดรูปใหม่ (ถ้าต้องการ)</label>
                        <input type="file" name="device_image" id="device_image" accept="image/*">
                        <?php if (!empty($formData['device_images'])): ?>
                            <p><img src="<?= htmlspecialchars($formData['device_images']) ?>" alt="ภาพอุปกรณ์" width="100">
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">บันทึกการเปลี่ยนแปลง</button>
                        <a href="all_page.php" class="btn btn-cancel">ยกเลิก</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Leaflet -->
    <script src="https://unpkg.com/leaflet@1.7.1/dist/leaflet.js"></script>
    <script>
        const map = L.map('map-container').setView([<?= floatval($formData['latitude']) ?>, <?= floatval($formData['longitude']) ?>], 15);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(map);

        let marker = L.marker([<?= floatval($formData['latitude']) ?>, <?= floatval($formData['longitude']) ?>], { draggable: true }).addTo(map);
        marker.on('dragend', function () {
            const pos = marker.getLatLng();
            document.getElementById('latitude').value = pos.lat.toFixed(6);
            document.getElementById('longitude').value = pos.lng.toFixed(6);
        });

        // เพิ่มฟังก์ชันคลิกเพื่อปักหมุดใหม่
        map.on('click', function (e) {
            const { lat, lng } = e.latlng;
            document.getElementById('latitude').value = lat.toFixed(6);
            document.getElementById('longitude').value = lng.toFixed(6);
            marker.setLatLng([lat, lng]);
        });

        document.getElementById('update-map-btn').addEventListener('click', function () {
            const lat = parseFloat(document.getElementById('latitude').value);
            const lng = parseFloat(document.getElementById('longitude').value);
            if (!isNaN(lat) && !isNaN(lng)) {
                marker.setLatLng([lat, lng]);
                map.setView([lat, lng], 15);
            }
        });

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