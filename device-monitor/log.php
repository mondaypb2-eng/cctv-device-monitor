<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['userlevel'] !== 'a') {
    header("Location: map_device.php");
    exit;
}

// ดึง log
$stmt = $conn->prepare("SELECT logs.*, users.first_name, users.last_name 
                        FROM logs 
                        LEFT JOIN users ON logs.user_id = users.user_id 
                        ORDER BY log_time DESC");
$stmt->execute();
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>บันทึกกิจกรรม</title>
    <link rel="stylesheet" href="assets/css/sidebar.css">
    <link rel="stylesheet" href="assets/css/all_page.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .log-table {
            width: 100%;
            border-collapse: collapse;
        }
        .log-table th, .log-table td {
            padding: 12px;
            border-bottom: 1px solid #dee2e6;
            text-align: left;
        }
        .log-table th {
            background-color: var(--primary);
            color: white;
        }
        .log-table tbody tr:hover {
            background-color: var(--gray-light);
        }
        .main-content h2 {
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <?php include 'includes/sidebar.php'; ?>

        <div class="main-content">
            <header>
        <!-- ปุ่ม Hamburger เมนู -->
        <button class="sidebar-toggle-btn" onclick="toggleSidebar()" style="margin-right:14px;display:none;">
            <i class="fas fa-bars"></i>
        </button>
                <h1><i class="fas fa-clipboard-list"></i> บันทึกกิจกรรม</h1>
            </header>

            <div class="card">
                <div class="card-body">
                    <table class="log-table">
                        <thead>
                            <tr>
                                <th>วันเวลา</th>
                                <th>รายชื่อผู้เข้าระบบ</th>
                                <th>การกระทำ</th>
                                <th>รายละเอียด</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td><?= htmlspecialchars($log['log_time']) ?></td>
                                    <td><?= htmlspecialchars($log['first_name'] . ' ' . $log['last_name']) ?></td>
                                    <td><?= htmlspecialchars($log['action']) ?></td>
                                    <td><?= htmlspecialchars($log['details']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($logs)): ?>
                                <tr><td colspan="5">ไม่มีข้อมูลกิจกรรม</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Mobile menu toggle
        document.getElementById('mobileMenuBtn')?.addEventListener('click', function () {
            document.querySelector('.sidebar').classList.toggle('active');
            this.querySelector('i').classList.toggle('fa-bars');
            this.querySelector('i').classList.toggle('fa-times');
        });
    </script>
    <script>
    function toggleSidebar() {
        document.querySelector('.sidebar').classList.toggle('open');
    }
    </script>
</body>
</html>
