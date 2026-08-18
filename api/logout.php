<?php
require __DIR__ . '/config.php';
session_destroy();
json_out(['ok' => true, 'msg' => '已退出登录']);
