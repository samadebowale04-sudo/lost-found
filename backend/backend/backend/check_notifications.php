<?php
session_start();
include "config.php";

if (!isset($_SESSION['user'])) {
    echo json_encode(['count' => 0]);
    exit;
}

$user_id = $_SESSION['user']['id'];
$db = new SQLite3('database.db');

$count = $db->querySingle("SELECT COUNT(*) FROM messages WHERE recipient_id = '{$user_id}' AND is_read = 0");

echo json_encode(['count' => $count ?: 0]);
$db->close();
?>