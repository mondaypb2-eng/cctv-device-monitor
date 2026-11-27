<?php
header('Content-Type: application/json');
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

$ip = $_GET['ip'] ?? '';
if (!$ip) {
    echo json_encode(['success' => false, 'message' => 'Missing IP']);
    exit;
}
$traffic = getTrafficFromSNMP($ip);
echo json_encode([
    'success' => true,
    'in' => isset($traffic['in']) ? (int)$traffic['in'] : 0,
    'out' => isset($traffic['out']) ? (int)$traffic['out'] : 0
]);
exit;
