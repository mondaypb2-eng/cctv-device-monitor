# 📹 CCTV & Network Device Monitor

Web system for managing and monitoring CCTV cameras and network devices — built during my co-operative education (สหกิจศึกษา) internship.

เว็บไซต์สำหรับจัดการและตรวจสอบสถานะอุปกรณ์กล้องวงจรปิดและอุปกรณ์เครือข่าย พัฒนาระหว่างฝึกสหกิจศึกษา

## ✨ Features · ความสามารถ
- **Dashboard** — total / online / offline devices at a glance · ภาพรวมจำนวนอุปกรณ์และสถานะ
- **Status checks** — ping devices and record status history · ตรวจสถานะอุปกรณ์และเก็บประวัติ
- **Traffic (SNMP)** — inbound/outbound traffic per device via SNMP · ดูปริมาณ traffic ผ่าน SNMP
- **Live view** — generates a [MediaMTX](https://github.com/bluenviron/mediamtx) config to stream RTSP cameras to the browser · ดูภาพกล้องสดผ่านเว็บ
- **Remote reboot** — reboot cameras over ONVIF (Python) · สั่งรีบูตกล้องจากระยะไกล
- **Map** — device locations on a map (latitude/longitude) · แผนที่ตำแหน่งอุปกรณ์
- **Bulk import** — add devices from an Excel template · นำเข้าอุปกรณ์จากไฟล์ Excel
- **Activity log** and **admin / user roles** · บันทึกกิจกรรม และสิทธิ์ผู้ดูแล/ผู้ใช้
- **Flutter app** (`flutter_application_1`) — mobile client prototype

## 🛠️ Tech stack
PHP · MySQL · JavaScript · Python (ONVIF) · SNMP · MediaMTX · NSSM (Windows service) · Flutter

## 📁 Structure
```
device-monitor/
├── index.php            # login
├── all_page.php         # dashboard
├── add_device.php / edit_device.php
├── check_status.php / update_status.php
├── get_traffic.php      # SNMP traffic
├── gen_mediamtx.php     # build MediaMTX config from the device table
├── map_device.php / log.php
├── reboot_device.php → scripts/reboot_camera.py (ONVIF)
├── includes/            # config, shared functions, sidebar
└── flutter_application_1/
config/mediamtx.example.yml
```

## 🚀 Setup
1. Install XAMPP (Apache + MySQL) and copy `device-monitor/` into `htdocs/`
2. Create the `device_monitor` database and edit `device-monitor/includes/config.php`
3. Enable the PHP SNMP extension; `pip install onvif-zeep` for camera reboot
4. Download [MediaMTX](https://github.com/bluenviron/mediamtx/releases) and copy `config/mediamtx.example.yml` to `mediamtx.yml` beside it (or generate it with `gen_mediamtx.php`)
5. Optional: run MediaMTX as a Windows service with [NSSM](https://nssm.cc/)

> Real device IPs, camera credentials and the internship report are intentionally not included in this repository.
> ไม่ได้ใส่ IP จริง รหัสกล้อง และรายงานฉบับเต็มไว้ใน repo นี้
