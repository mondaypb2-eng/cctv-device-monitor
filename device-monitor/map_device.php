<?php
require 'includes/config.php';
require_once 'includes/functions.php';

if (!isset($_SESSION)) session_start();

$deviceTypes = [];

try {
    $stmt = $conn->query("SELECT DISTINCT device_type FROM devices WHERE latitude IS NOT NULL AND longitude IS NOT NULL");
    $deviceTypes = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $stmt = $conn->query("SELECT * FROM devices WHERE latitude IS NOT NULL AND longitude IS NOT NULL");
    $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $devices = [];
    $deviceTypes = [];
}
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แผนที่อุปกรณ์เครือข่าย | ระบบจัดการอุปกรณ์</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/map_device.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.7.1/dist/leaflet.css" />
    <style>
        .filter-container {
            margin: 10px 0;
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .filter-select {
            padding: 6px 10px;
            font-size: 14px;
            border-radius: 5px;
        }

        .popup-video-wrapper {
            width: 370px;
            max-width: 95vw;
            margin: 10px 0 0 0;
        }

        .leaflet-marker-icon.cam-green {
            filter: hue-rotate(80deg) saturate(2) brightness(1.2);
        }

        .leaflet-marker-icon.cam-red {
            filter: hue-rotate(340deg) saturate(2) brightness(1.2);
        }
    </style>
</head>

<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>

        <div class="main-content">
            <header class="page-header">
                <h1><i class="fas fa-map-marked-alt"></i> แผนที่อุปกรณ์เครือข่าย</h1>
            </header>

            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-map-pin"></i> ตำแหน่งบนแผนที่</h2>
                    <div class="filter-container">
                        <label for="filter-type"><i class="fas fa-filter"></i> ประเภทอุปกรณ์:</label>
                        <select id="filter-type" class="filter-select">
                            <option value="all">ทั้งหมด</option>
                            <?php foreach ($deviceTypes as $type): ?>
                                <option value="<?= htmlspecialchars($type) ?>"><?= htmlspecialchars($type) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="card-body">
                    <div id="map-container" style="height: 700px;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Leaflet JS & hls.js -->
    <script src="https://unpkg.com/leaflet@1.7.1/dist/leaflet.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
    <script>
    const devices = <?= json_encode($devices, JSON_UNESCAPED_UNICODE) ?>;

    function getCustomIcon(device) {
        let type = device.device_type.toLowerCase(); // camera, printer, switch
        let status = device.status === 'Online' ? 'green' :
                     device.status === 'Offline' ? 'red' : 'gray';
        let iconUrl = `assets/icons/${type}-${status}.png`;

        return new L.Icon({
            iconUrl: iconUrl,
            shadowUrl: 'https://unpkg.com/leaflet@1.7.1/dist/images/marker-shadow.png',
            iconSize: [45, 45],
            iconAnchor: [45, 45],
            popupAnchor: [0, -38],
            shadowSize: [41, 41]
        });
    }

    let map;
    let markers = [];

    function initMap() {
        map = L.map('map-container').setView([13.10911, 99.95291], 10);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        updateMarkers('all');
    }

    function updateMarkers(type) {
        markers.forEach(marker => map.removeLayer(marker));
        markers = [];

        devices.forEach(device => {
            if (type === 'all' || device.device_type === type) {
                const isCamera = device.device_type === 'Camera';
                const streamName = 'camera' + device.ip_address.replace(/\./g, '_');
                const hlsUrl = `http://${window.location.hostname}:8888/${streamName}/index.m3u8`;

                let videoHtml = '';
                if (isCamera) {
                    videoHtml = `
                        <div class="popup-video-wrapper">
                            <video id="video_${streamName}" width="350" height="240" controls autoplay muted style="background:#000;"></video>
                            <div style="font-size:13px;color:#444;">Live HLS: ${hlsUrl}</div>
                        </div>
                    `;
                }

                let popupHtml = `
                    <div class="map-info-window">
                        <h3>${device.device_name}</h3>
                        <p><i class="fas fa-network-wired"></i> ${device.ip_address}</p>
                        <p><i class="fas fa-location-dot"></i> ${device.location || ''}</p>
                        <p><strong>ประเภท:</strong> ${device.device_type}</p>
                        <p><strong>สถานะ:</strong>
                            <span style="color: ${device.status === 'Online' ? 'green' : device.status === 'Offline' ? 'red' : 'gray'};">
                                <i class="fas ${device.status === 'Online' ? 'fa-circle-check' : device.status === 'Offline' ? 'fa-circle-xmark' : 'fa-circle-question'}"></i>
                                ${device.status}
                            </span>
                        </p>
                        ${videoHtml}
                    </div>
                `;

                const marker = L.marker([device.latitude, device.longitude], {
                    icon: getCustomIcon(device)
                })
                .addTo(map)
                .bindPopup(popupHtml);

                if (isCamera) {
                    marker.on('popupopen', function () {
                        setTimeout(function () {
                            const video = document.getElementById(`video_${streamName}`);
                            if (!video) return;
                            if (Hls.isSupported()) {
                                const hls = new Hls();
                                hls.loadSource(hlsUrl);
                                hls.attachMedia(video);
                            } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                                video.src = hlsUrl;
                            }
                        }, 200);
                    });
                }

                markers.push(marker);
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initMap();
        document.getElementById('filter-type').addEventListener('change', function () {
            updateMarkers(this.value);
        });
    });
</script>

</body>

</html>