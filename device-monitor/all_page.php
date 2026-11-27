<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/functions.php';

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// ฟังก์ชันแจ้งเตือนผ่าน Telegram
function sendTelegramAlert($message)
{
    $token = "8077624473:AAEY3b7HD8iYHnffmK9qTYwjKsNFJ2Hqd5w"; // ใส่ Token ของบอทคุณ
    $chat_id = "-1002652719617"; // ใส่ chat_id ของกลุ่ม

    $url = "https://api.telegram.org/bot$token/sendMessage";
    $data = [
        'chat_id' => $chat_id,
        'text' => $message
    ];

    // ส่งข้อมูลผ่าน cURL
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $result = curl_exec($ch);
    curl_close($ch);
}

// ตรวจสอบการลบอุปกรณ์
if (isset($_GET['delete'])) {
    $ip = $_GET['delete'];
    try {
        // ดึงข้อมูลก่อนลบ (ชื่อและภาพ)
        $stmt = $conn->prepare("SELECT device_name, device_images FROM devices WHERE ip_address = :ip");
        $stmt->execute([':ip' => $ip]);
        $device = $stmt->fetch();

        // ลบไฟล์ภาพถ้ามี
        if ($device && !empty($device['device_images'])) {
            @unlink($device['device_images']);
        }

        // ลบจากฐานข้อมูล
        $stmt = $conn->prepare("DELETE FROM devices WHERE ip_address = :ip");
        $stmt->execute([':ip' => $ip]);

        // บันทึก log
        $name = $device['device_name'] ?? 'ไม่ทราบชื่ออุปกรณ์';
        write_log('ลบอุปกรณ์', "ลบอุปกรณ์ $name (IP: $ip)");

        $success = "ลบอุปกรณ์เรียบร้อยแล้ว";
    } catch (PDOException $e) {
        $error = "ไม่สามารถลบอุปกรณ์ได้: " . $e->getMessage();
    }
}

// ดึงข้อมูลอุปกรณ์ทั้งหมดและตรวจสอบสถานะ
$devices = getAllDevices();
$statusCount = ['Online' => 0, 'Offline' => 0, 'Unknown' => 0];

foreach ($devices as &$device) {
    $current_status = checkDeviceStatus($device['ip_address']);
    $statusCount[$current_status]++;

    // อัพเดทสถานะในฐานข้อมูลหากมีการเปลี่ยนแปลง
    if ($device['status'] !== $current_status) {
        try {
            $stmt = $conn->prepare("UPDATE devices SET status = :status WHERE ip_address = :ip");
            $stmt->execute([':status' => $current_status, ':ip' => $device['ip_address']]);
            $device['status'] = $current_status;

            // ***** จุดแจ้งเตือนเฉพาะตอน Offline *****
            if ($current_status === 'Offline') {
                $msg = "⚠ แจ้งเตือน: อุปกรณ์ *{$device['device_name']}* ({$device['ip_address']}) **Offline** เวลา " . date('Y-m-d H:i:s');
                sendTelegramAlert($msg);
            }
            // (ถ้าต้องการแจ้งเตือนกรณี Online ให้เพิ่มด้านล่าง)
            if ($current_status === 'Online') {
                $msg = "✅ แจ้งเตือน: อุปกรณ์ {$device['device_name']} ({$device['ip_address']}) กลับมา Online แล้ว" . date('Y-m-d H:i:s');
                sendTelegramAlert($msg);
            }
        } catch (PDOException $e) {
            error_log("Failed to update status for IP {$device['ip_address']}: " . $e->getMessage());
        }
    }
}
unset($device);
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ระบบจัดการอุปกรณ์เครือข่าย</title>
    <link rel="stylesheet" href="assets/css/all_page.css">
    <link rel="stylesheet" href="assets/css/sidebar.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>

<body>
    <div class="dashboard">
        <?php include 'includes/sidebar.php'; ?>

        <div class="main-content">
            <header>
                <h1><i class="fas fa-tachometer-alt"></i> ระบบจัดการอุปกรณ์เครือข่าย</h1>
            </header>

            <!-- Alert Messages -->
            <?php if (isset($success)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
                </div>
            <?php endif; ?>
            <?php if (isset($error)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card total">
                    <div class="stat-icon"><i class="fas fa-server"></i></div>
                    <div class="stat-info">
                        <h3>อุปกรณ์ทั้งหมด</h3>
                        <p><?= count($devices) ?></p>
                    </div>
                </div>
                <div class="stat-card online">
                    <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                    <div class="stat-info">
                        <h3>ออนไลน์</h3>
                        <p><?= $statusCount['Online'] ?></p>
                    </div>
                </div>
                <div class="stat-card offline">
                    <div class="stat-icon"><i class="fas fa-times-circle"></i></div>
                    <div class="stat-info">
                        <h3>ออฟไลน์</h3>
                        <p><?= $statusCount['Offline'] ?></p>
                    </div>
                </div>
            </div>

            <!-- Device Table -->
            <div class="card">
                <div class="card-header">
                    <div class="card-header-left">
                        <h2><i class="fas fa-list"></i> รายการอุปกรณ์ทั้งหมด</h2>
                        <div class="search-bar">
                            <input type="text" id="search-ip" placeholder="ค้นหา IP Address..." class="input-search">
                            <i class="fas fa-search search-icon"></i>
                        </div>
                    </div>
                    <a href="add_device.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> เพิ่มอุปกรณ์
                    </a>
                </div>

                <div class="card-body">
                    <div class="table-responsive">
                        <table class="device-table">
                            <thead>
                                <tr>
                                    <th>รูปภาพ</th>
                                    <th>ชื่ออุปกรณ์</th>
                                    <th>IP Address</th>
                                    <th>ประเภท</th>
                                    <th>Traffic (In / Out)</th>
                                    <th>สถานที่</th>
                                    <th>สถานะ</th>
                                    <th>จัดการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($devices as $device): ?>
                                    <?php $traffic = getTrafficFromSNMP($device['ip_address']); ?>
                                    <tr data-ip="<?= htmlspecialchars($device['ip_address']) ?>">
                                        <td>
                                            <?php if (!empty($device['device_images'])): ?>
                                                <img src="<?= htmlspecialchars($device['device_images']) ?>"
                                                    alt="<?= htmlspecialchars($device['device_name']) ?>"
                                                    class="device-thumbnail">
                                            <?php else: ?>
                                                <div class="no-image"><i class="fas fa-image"></i></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($device['device_name']) ?></td>
                                        <td><?= htmlspecialchars($device['ip_address']) ?></td>
                                        <td>
                                            <span class="device-type">
                                                <i class="<?= getDeviceTypeIcon($device['device_type']) ?>"></i>
                                                <?= htmlspecialchars($device['device_type']) ?>
                                            </span>
                                        </td>

                                        <!-- ✅ คอลัมน์ Traffic -->
                                        <td>
    <span class="badge-traffic"
          id="traffic-<?= str_replace('.', '-', $device['ip_address']) ?>">
        <?= formatBytes($traffic['in']) ?> / <?= formatBytes($traffic['out']) ?>
    </span>
</td>

                                        <td><?= htmlspecialchars($device['location']) ?></td>

                                        <td>
                                            <span class="status-badge <?= strtolower($device['status']) ?>">
                                                <i class="status-icon <?= getStatusIconClass($device['status']) ?>"></i>
                                                <?= $device['status'] ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <button
    onclick="checkStatusNow('<?= htmlspecialchars($device['ip_address']) ?>', this)"
    class="btn btn-sm btn-check">
    <i class="fas fa-sync-alt"></i> ตรวจสอบ
</button>
                                                <a href="edit_device.php?ip=<?= urlencode($device['ip_address']) ?>"
                                                    class="btn btn-sm btn-edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="all_page.php?delete=<?= urlencode($device['ip_address']) ?>"
                                                    class="btn btn-sm btn-delete"
                                                    onclick="return confirm('คุณแน่ใจที่จะลบอุปกรณ์นี้?')">
                                                    <i class="fas fa-trash-alt"></i>
                                                </a>
                                                        <!-- ✅ ปุ่มรีบูต -->
                                                <?php if (strtolower($device['device_type']) === 'camera'): ?>
                                                    <button
                                                        onclick="rebootCamera('<?= htmlspecialchars($device['ip_address']) ?>', this)"
                                                        class="btn btn-sm btn-reboot"
                                                        title="รีบูตกล้อง IP Camera">
                                                        <i class="fas fa-power-off"></i> รีบูต
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function formatBytes(bytes) {
    bytes = parseInt(bytes, 10) || 0;
    if (bytes < 1024) return bytes + ' B';
    let kb = bytes / 1024;
    if (kb < 1024) return kb.toFixed(2) + ' KB';
    return (kb / 1024).toFixed(2) + ' MB';
}

function updateTraffic(ip) {
    fetch(`get_traffic.php?ip=${encodeURIComponent(ip)}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const el = document.getElementById('traffic-' + ip.replace(/\./g, '-'));
                if (el) {
                    el.textContent = `${formatBytes(data.in)} / ${formatBytes(data.out)}`;
                }
            }
        })
        .catch(err => console.error(`Error fetching traffic for ${ip}`, err));
}

setInterval(() => {
    const ips = Array.from(document.querySelectorAll('tr[data-ip]'))
        .map(row => row.getAttribute('data-ip'));
    ips.forEach(ip => updateTraffic(ip));
}, 5000);
        // ฟังก์ชันตรวจสอบสถานะแบบ real-time
        // --- ปุ่มตรวจสอบสถานะ (พร้อมอัปเดต traffic) ---
async function checkStatusNow(ip, button) {
    const row = document.querySelector(`tr[data-ip="${ip}"]`);
    const statusElement = row.querySelector('.status-badge');
    const trafficElement = row.querySelector('.badge-traffic');
    const originalHTML = statusElement.innerHTML;
    statusElement.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังตรวจสอบ...';
    button.disabled = true;
    try {
        const checkResponse = await fetch(`check_status.php?ip=${encodeURIComponent(ip)}`);
        const checkData = await checkResponse.json();
        if (!checkData.success) throw new Error(checkData.message || 'ตรวจสอบสถานะไม่สำเร็จ');
        const updateResponse = await fetch('update_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ip: ip, status: checkData.status })
        });
        const updateData = await updateResponse.json();
        if (!updateData.success) throw new Error(updateData.message || 'อัปเดตสถานะไม่สำเร็จ');
        statusElement.className = `status-badge ${checkData.status.toLowerCase()}`;
        statusElement.innerHTML = `<i class="${getStatusIconClass(checkData.status)}"></i> ${checkData.status}`;
        // --- ดึง traffic สด ---
        const trafficResponse = await fetch(`get_traffic.php?ip=${encodeURIComponent(ip)}`);
        const trafficData = await trafficResponse.json();
        if (trafficElement && trafficData && typeof trafficData.in !== 'undefined') {
            trafficElement.textContent = `${formatBytes(trafficData.in)} / ${formatBytes(trafficData.out)}`;
        }
        let toastType = checkData.status.toLowerCase() === 'online' ? 'success' : 'error';
        showToast(`สถานะ ${ip} เป็น ${checkData.status} แล้ว`, toastType);
    } catch (error) {
        statusElement.innerHTML = originalHTML;
        showToast(error.message, 'error');
    } finally {
        button.disabled = false;
    }
}

        document.addEventListener('DOMContentLoaded', function () {
            const preview = document.getElementById('image-preview-popup');

            document.querySelectorAll('.device-thumbnail').forEach(img => {
                img.addEventListener('mouseenter', () => {
                    preview.src = img.src;
                    preview.style.display = 'block';
                });

                img.addEventListener('mousemove', (e) => {
                    preview.style.top = (e.clientY + 20) + 'px';
                    preview.style.left = (e.clientX + 20) + 'px';
                });

                img.addEventListener('mouseleave', () => {
                    preview.style.display = 'none';
                });
            });
        });

        // ฟังก์ชันแสดง Toast notification
        function showToast(message, type = 'info') {
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            toast.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'}"></i>
                <span>${message}</span>
            `;
            document.body.appendChild(toast);

            setTimeout(() => {
                toast.classList.add('fade-out');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // ฟังก์ชันช่วยเหลือสำหรับไอคอนสถานะ
        function getStatusIconClass(status) {
            const icons = {
                'Online': 'fas fa-check-circle',
                'Offline': 'fas fa-times-circle',
                'Unknown': 'fas fa-question-circle'
            };
            return icons[status] || 'fas fa-exclamation-circle';
        }

        const preview = document.getElementById('image-preview-popup');

        document.querySelectorAll('.device-thumbnail').forEach(img => {
            img.addEventListener('mouseenter', (e) => {
                preview.src = img.src;
                preview.style.display = 'block';
            });

            img.addEventListener('mousemove', (e) => {
                preview.style.top = (e.clientY + 20) + 'px';
                preview.style.left = (e.clientX + 20) + 'px';
            });

            img.addEventListener('mouseleave', () => {
                preview.style.display = 'none';
            });
        });

        document.getElementById('search-ip').addEventListener('input', function () {
            const filter = this.value.toLowerCase();
            const rows = document.querySelectorAll('.device-table tbody tr');

            rows.forEach(row => {
                const ipCell = row.querySelector('td:nth-child(3)');
                const ip = ipCell ? ipCell.textContent.toLowerCase() : '';
                row.style.display = ip.includes(filter) ? '' : 'none';
            });
        });
        function updateTraffic(ip) {
            fetch(`get_traffic.php?ip=${encodeURIComponent(ip)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const el = document.getElementById('traffic-' + ip);
                        if (el) {
                            el.textContent = `${data.in} / ${data.out}`;
                        }
                    }
                })
                .catch(err => console.error(`Error fetching traffic for ${ip}`, err));
        }
        function updateTraffic(ip) {
    fetch(`get_traffic.php?ip=${encodeURIComponent(ip)}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const el = document.getElementById('traffic-' + ip);
                if (el) {
                    el.textContent = `${data.in} / ${data.out}`;
                }
            }
        })
        .catch(err => console.error(`Error fetching traffic for ${ip}`, err));
}

        // เรียกซ้ำทุก 5 วินาที
        setInterval(() => {
            const ips = Array.from(document.querySelectorAll('tr[data-ip]'))
                .map(row => row.getAttribute('data-ip'));
            ips.forEach(ip => updateTraffic(ip));
        }, 5000);

        
        // อัพเดทสถานะทุก 1 นาที
        setInterval(() => {
            location.reload();
        }, 60000);

        // ซ่อน alert อัตโนมัติหลัง 3 วินาที
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 3000);
        
        function rebootCamera(ip, btn) {
            btn.disabled = true;
            const originalHTML = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> รีบูต...';

            fetch('reboot_device.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ip=${encodeURIComponent(ip)}`
            })
            .then(res => res.json())
            .then(data => {
                showToast(data.message, data.success ? 'success' : 'error');
            })
            .catch(err => {
                showToast("เกิดข้อผิดพลาด: " + err.message, 'error');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = originalHTML;
            });
        }
    </script>
    <img id="image-preview-popup" class="image-preview-popup" alt="Preview">
</body>
</html>