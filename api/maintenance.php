<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

$maintenanceFile = __DIR__ . '/../maintenance.json';

if (!file_exists($maintenanceFile)) {
    echo json_encode(['gallery' => true, 'pages' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$data = json_decode(file_get_contents($maintenanceFile), true);
if (!is_array($data)) {
    echo json_encode(['gallery' => true, 'pages' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode($data, JSON_UNESCAPED_UNICODE);
