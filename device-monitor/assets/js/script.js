// ฟังก์ชันตรวจสอบสถานะแบบ real-time
function checkStatusNow(ip, button) {
    const row = button.closest('tr');
    const statusElement = row.querySelector('.status-badge');
    const statusIcon = row.querySelector('.status-icon');
    const deviceTypeElement = row.querySelector('.device-type');

    // Save original state
    const originalStatus = statusElement.textContent;
    const originalClass = statusElement.className;
    const originalIconClass = statusIcon.className;

    // Set loading state
    statusElement.textContent = 'กำลังตรวจสอบ...';
    statusElement.className = 'status-badge checking';
    statusIcon.className = 'status-icon fas fa-spinner fa-spin';
    button.disabled = true;

    // Send AJAX request
    fetch(`check_status.php?ip=${encodeURIComponent(ip)}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const iconClass = getStatusIconClass(data.status);
                statusElement.className = `status-badge ${data.status.toLowerCase()}`;
                statusElement.innerHTML = `
                    <i class="status-icon ${iconClass}"></i>
                    ${data.status}
                `;

                showToast(`ตรวจสอบสถานะ ${ip} แล้ว: ${data.status}`, 'success');
            } else {
                throw new Error(data.message || 'เกิดข้อผิดพลาด');
            }
        })
        .catch(error => {
            statusElement.textContent = 'Error';
            statusElement.className = 'status-badge error';
            statusIcon.className = 'status-icon fas fa-exclamation-circle';
            showToast(error.message, 'error');
        })
        .finally(() => {
            setTimeout(() => {
                button.disabled = false;
            }, 3000);
        });
}

// ฟังก์ชันแสดง Toast notification
function showToast(message, type = 'info') {
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;

    const icon = type === 'success' ? 'fa-check-circle' :
                type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle';

    toast.innerHTML = `
        <i class="fas ${icon}"></i>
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
    switch (status) {
        case 'Online': return 'fas fa-check-circle';
        case 'Offline': return 'fas fa-times-circle';
        case 'Unknown': return 'fas fa-question-circle';
        default: return 'fas fa-exclamation-circle';
    }
}

// อัพเดทสถานะทุก 1 นาที
function startAutoUpdate() {
    setInterval(() => {
        document.querySelectorAll('.btn-check').forEach(btn => {
            const ip = btn.getAttribute('data-ip');
            checkStatusNow(ip, btn);
        });
    }, 60000);
}

// ซ่อน alert อัตโนมัติ
function setupAutoHideAlerts() {
    setTimeout(() => {
        const alertBox = document.querySelector('.alert');
        if (alertBox) {
            alertBox.style.opacity = '0';
            alertBox.style.transition = 'opacity 0.5s ease';
            setTimeout(() => alertBox.remove(), 500);
        }
    }, 3000);
}

// Initialize เมื่อหน้าเว็บโหลดเสร็จ
document.addEventListener('DOMContentLoaded', function() {
    startAutoUpdate();
    setupAutoHideAlerts();
    
    // จัดการประวัติเบราว์เซอร์
    if (window.history && window.history.pushState) {
        window.history.pushState(null, null, window.location.pathname);
        window.addEventListener('popstate', () => window.location.reload());
    }
});