<?php
require __DIR__ . '/../config.php';
require_backend();
json_out(['ok' => true, 'role' => $_SESSION['role'] ?? 'admin']);
