<?php
session_start();

if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false]);
    exit;
}

$user_id = $_SESSION['user']['id'];
$db = new SQLite3('../database.db');

// Get user profile
$profile = $db->querySingle("SELECT * FROM user_profiles WHERE user_id = '{$user_id}'", true);

if ($profile) {
    echo json_encode(['success' => true, 'profile' => $profile]);
} else {
    // Return empty profile
    echo json_encode(['success' => true, 'profile' => [
        'phone' => '',
        'student_id' => '',
        'department' => '',
        'year' => '',
        'notifications_enabled' => 1
    ]]);
}

$db->close();
?>