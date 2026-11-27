<?php
session_start();
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
// หรือ require_once __DIR__ . '/includes/logger.php';


// เปลี่ยนการตรวจสอบ session เป็นแบบนี้
if (isset($_SESSION['user_id'])) {
    // ตรวจสอบว่า request มาจากการคลิกหรือพิมพ์ URL โดยตรง
    if (!isset($_SERVER['HTTP_REFERER']) && empty($_SERVER['HTTP_REFERER'])) {
        // ถ้าเข้ามาโดยตรงให้ redirect ไปยังหน้าที่เหมาะสม
        $redirect = ($_SESSION['userlevel'] === 'a') ? 'all_page.php' : 'map_device.php';
        header("Location: $redirect");
        exit;
    }
    // ถ้าเข้ามาจากการคลิก link อื่น ไม่ต้อง redirect
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = trim($_POST['user_id']);
    $password = trim($_POST['password']);

    if (empty($user_id) || empty($password)) {
        $error = 'กรุณากรอกชื่อผู้ใช้งานและรหัสผ่าน';
    } else {
        $stmt = $conn->prepare("SELECT * FROM users WHERE user_id = :user_id");
        $stmt->execute(['user_id' => $user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // ตรวจสอบรหัสผ่านแบบ plain text
            if ($password === $user['password']) {  // <-- ส่วนที่แก้ไข
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['first_name'] = $user['first_name'];
                $_SESSION['last_name'] = $user['last_name'];
                $_SESSION['userlevel'] = $user['userlevel'];

                if ($user['userlevel'] === 'a') {
                    write_log('เข้าสู่ระบบ', 'ดูรายการอุปกรณ์ทั้งหมด');
                    header("Location: all_page.php");
                } else {
                    // ถ้าคุณมี log สำหรับ user ทั่วไป เช่น
                    write_log('เข้าสู่ระบบ', 'เข้าดูแผนที่อุปกรณ์');
                    header("Location: map_device.php");
                }
                exit;

            } else {
                $error = 'ชื่อผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง';
            }
        } else {
            $error = 'ชื่อผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เข้าสู่ระบบ | ระบบตรวจสอบอุปกรณ์</title>
    <link rel="stylesheet" href="assets/css/index.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>

<body>
    <div class="login-wrapper">
        <div class="login-container">
            <div class="login-header">
                <img src="assets/images/NT_logo.png" alt="Logo" class="logo">
                <h1>ระบบตรวจสอบอุปกรณ์</h1>
                <p>กรุณาเข้าสู่ระบบเพื่อใช้งาน</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert error">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <form method="post" action="" class="login-form" autocomplete="off">
                <div class="input-group">
                    <label for="user_id">
                        <i class="fas fa-user"></i>
                    </label>
                    <input type="text" id="user_id" name="user_id" placeholder="รหัสผู้ใช้งาน" required autofocus>
                </div>

                <div class="input-group">
                    <label for="password">
                        <i class="fas fa-lock"></i>
                    </label>
                    <input type="password" id="password" name="password" placeholder="รหัสผ่าน" required>
                    <button type="button" class="toggle-password" aria-label="แสดงรหัสผ่าน">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>

                <button type="submit" class="login-button">
                    <i class="fas fa-sign-in-alt"></i> เข้าสู่ระบบ
                </button>
            </form>
            <!--
            <div class="login-footer">
                <p>ลืมรหัสผ่าน? <a href="forgot-password.php">คลิกที่นี่</a></p>
                <p>© <?php echo date('Y'); ?> บริษัทของคุณ. สงวนลิขสิทธิ์.</p>
            </div>
            -->
        </div>
    </div>

    <script src="assets/js/login.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Toggle password visibility
            const togglePassword = document.querySelector('.toggle-password');
            if (togglePassword) {
                togglePassword.addEventListener('click', function () {
                    const passwordInput = document.getElementById('password');
                    const icon = this.querySelector('i');

                    if (passwordInput.type === 'password') {
                        passwordInput.type = 'text';
                        icon.classList.replace('fa-eye', 'fa-eye-slash');
                        this.setAttribute('aria-label', 'ซ่อนรหัสผ่าน');
                    } else {
                        passwordInput.type = 'password';
                        icon.classList.replace('fa-eye-slash', 'fa-eye');
                        this.setAttribute('aria-label', 'แสดงรหัสผ่าน');
                    }
                });
            }

            // Add focus effect to input groups
            const inputs = document.querySelectorAll('.input-group input');
            inputs.forEach(input => {
                input.addEventListener('focus', function () {
                    this.parentElement.style.borderColor = '#4361ee';
                });

                input.addEventListener('blur', function () {
                    this.parentElement.style.borderColor = '';
                });
            });
        });
    </script>
</body>

</html>