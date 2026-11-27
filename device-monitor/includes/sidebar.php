<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ระบบจัดการอุปกรณ์เครือข่าย</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/sidebar.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #3f37c9;
            --success: #4cc9f0;
            --danger: #f72585;
            --warning: #f8961e;
            --info: #4895ef;
            --light: #f8f9fa;
            --dark: #212529;
            --white: #ffffff;
            --gray: #6c757d;
            --gray-light: #e9ecef;
            --sidebar-bg: #2b2d42;
            --sidebar-text: #adb5bd;
            --sidebar-active: #4361ee;
        }

        .user-info {
            color: #fff;
            padding: 15px;
            font-size: 14px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            background: #1c1e2f;
        }
    </style>
</head>

<body>
    <div class="sidebar">
        <a href="all_page.php" class="logo" style="display: flex; align-items: center; gap: 12px;">
            <img src="assets/images/NT_Logo.png" alt="NT Logo" style="height: 38px; width: auto; border-radius: 6px;">
            <span style="font-weight: bold; font-size: 1.2em;">ศูนย์บริการ NT</span>
        </a>

        <div class="user-info">
            👤 <?= $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?><br>
            🔐 <?= $_SESSION['userlevel'] === 'a' ? 'ผู้ดูแลระบบ' : 'ผู้ใช้งานทั่วไป'; ?>
        </div>
        <nav>
            <?php if ($_SESSION['userlevel'] === 'a'): ?>
                <a href="all_page.php" class="<?= basename($_SERVER['PHP_SELF']) === 'all_page.php' ? 'active' : '' ?>">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>หน้าหลัก</span>
                </a>
                <a href="add_device.php" class="<?= basename($_SERVER['PHP_SELF']) === 'add_device.php' ? 'active' : '' ?>">
                    <i class="fas fa-plus-circle"></i>
                    <span>เพิ่มอุปกรณ์</span>
                </a>
                <a href="log.php" class="<?= basename($_SERVER['PHP_SELF']) === 'log.php' ? 'active' : '' ?>">
                    <i class="fas fa-clipboard-list"></i>
                    <span>บันทึกกิจกรรม</span>
                </a>
            <?php endif; ?>
            <a href="map_device.php" class="<?= basename($_SERVER['PHP_SELF']) === 'map_device.php' ? 'active' : '' ?>">
                <i class="fa-solid fa-map"></i>
                <span>แผนที่</span>
            </a>
            <a href="index.php" onclick="return confirm('คุณต้องการออกจากระบบหรือไม่?')">
                <i class="fas fa-sign-out-alt"></i>
                <span>ออกจากระบบ</span>
            </a>
        </nav>
    </div>

    <!-- สำหรับ Mobile Menu -->
    <div class="mobile-menu-btn" id="mobileMenuBtn">
        <i class="fas fa-bars"></i>
    </div>

    <script>
        // Toggle mobile menu
        document.getElementById('mobileMenuBtn').addEventListener('click', function () {
            document.querySelector('.sidebar').classList.toggle('active');
            this.querySelector('i').classList.toggle('fa-bars');
            this.querySelector('i').classList.toggle('fa-times');
        });

        // ปิดเมนูเมื่อคลิกที่เมนูในโหมดมือถือ
        document.querySelectorAll('.sidebar nav a').forEach(link => {
            link.addEventListener('click', function () {
                if (window.innerWidth <= 992) {
                    document.querySelector('.sidebar').classList.remove('active');
                    document.getElementById('mobileMenuBtn').querySelector('i').classList.remove('fa-times');
                    document.getElementById('mobileMenuBtn').querySelector('i').classList.add('fa-bars');
                }
            });
        });
    </script>
</body>

</html>